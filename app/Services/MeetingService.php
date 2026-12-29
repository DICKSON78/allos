<?php

namespace App\Services;

use App\Mail\GuestMail;
use App\Models\Holiday;
use App\Models\LeaveRequest;
use App\Models\Meeting;
use App\Models\Room;
use App\Models\Setting;
use App\Models\User;
use App\Models\Visitor;
use App\Notifications\OfficeNotification;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class MeetingService
{
    public const REPEATS = ['daily', 'weekly', 'biweekly', 'monthly'];

    /**
     * Saves the meeting unless its room is taken, and tells the people who are new in it or have a new time.
     *
     * @param  list<int>  $people
     * @param  (Closure(Meeting): mixed)|null  $also  Saved together with the meeting, before anybody is told.
     */
    public function save(Meeting $meeting, array $data, array $people, User $by, ?Closure $also = null): Meeting
    {
        $changes = DB::transaction(fn () => $this->write($meeting, $data, $people, $also));
        $this->tell($meeting, $people, $changes, $by);

        return $meeting;
    }

    /** The same meeting again and again until a day. All of them are booked, or none when the room is taken once. */
    public function repeat(Meeting $meeting, array $data, array $people, User $by, string $rule, string $until): Meeting
    {
        [$starts, $ends] = [CarbonImmutable::parse($data['starts_at']), CarbonImmutable::parse($data['ends_at'])];
        $last = CarbonImmutable::parse($until)->endOfDay();
        $days = [];

        for ($n = 0; $n <= 400; $n++) {
            $day = match ($rule) {
                'daily' => $starts->addDays($n), 'weekly' => $starts->addWeeks($n), 'biweekly' => $starts->addWeeks($n * 2), 'monthly' => $starts->addMonthsNoOverflow($n),
            };

            if ($day->gt($last)) {
                break;
            }

            if ($rule !== 'daily' || $day->isWeekday()) {
                $days[] = $day;
            }
        }

        if (count($days) < 2 || count($days) > 60) {
            throw ValidationException::withMessages(['repeat_until' => $days && count($days) > 60 ? 'That makes more than 60 meetings. Choose an earlier day.' : 'Choose a day after the second meeting.']);
        }

        $meeting->series = (string) Str::uuid();
        $length = $starts->diffInSeconds($ends);
        $changes = DB::transaction(function () use ($days, $length, $meeting, $data, $people) {
            foreach ($days as $i => $day) {
                $one = $i ? new Meeting(['organizer_id' => $meeting->organizer_id, 'series' => $meeting->series]) : $meeting;
                $made = $this->write($one, [...$data, 'starts_at' => $day, 'ends_at' => $day->addSeconds((int) $length)], $people, null, true);
                $changes ??= $made;
            }

            return $changes;
        });
        $this->tell($meeting, $people, $changes, $by, count($days));

        return $meeting;
    }

    /** Changes this meeting and all later ones of the series. They keep their distance from each other. */
    public function saveFollowing(Meeting $meeting, array $data, array $people, User $by): Meeting
    {
        $before = $meeting->starts_at->toImmutable();
        [$starts, $ends] = [CarbonImmutable::parse($data['starts_at']), CarbonImmutable::parse($data['ends_at'])];
        $shift = (int) $before->diffInSeconds($starts);
        $length = (int) $starts->diffInSeconds($ends);
        $all = $this->following($meeting)->with('attendees')->orderBy('starts_at', $shift > 0 ? 'desc' : 'asc')->get();
        $changes = DB::transaction(function () use ($all, $meeting, $shift, $length, $data, $people) {
            foreach ($all as $one) {
                $day = $one->starts_at->toImmutable()->addSeconds($shift);
                $made = $this->write($one->is($meeting) ? $meeting : $one, [...$data, 'starts_at' => $day, 'ends_at' => $day->addSeconds($length)], $people, null, true);
                $changes = $one->is($meeting) ? $made : ($changes ?? null);
            }

            return $changes;
        });
        $this->tell($meeting, $people, $changes, $by, $all->count());

        return $meeting;
    }

    public function cancel(Meeting $meeting, ?User $by, string $title = 'Meeting cancelled'): void
    {
        $this->remove(collect([$meeting]), $by, $title);
    }

    public function cancelFollowing(Meeting $meeting, User $by): void
    {
        $this->remove($this->following($meeting)->orderBy('starts_at')->get(), $by, 'Meetings cancelled');
    }

    /** People from outside get the time by email, and the reception expects them. */
    public function invite(Visitor $guest, Meeting $meeting, string $why = 'invited'): void
    {
        if (! $guest->email || ! Setting::canSendMail()) {
            return;
        }

        $meeting->loadMissing('room', 'organizer');
        $company = Setting::company();
        $place = array_filter([$meeting->room ? "{$meeting->room->name}, {$company['address']}" : null, $meeting->link]);
        [$subject, $text] = match ($why) {
            'moved' => ["New time: {$meeting->title}", 'The meeting has a new time.'],
            'cancelled' => ["Cancelled: {$meeting->title}", 'This meeting will not take place.'],
            default => ["Invitation: {$meeting->title}", "{$meeting->organizer->name} of {$company['name']} invites you to a meeting."],
        };
        $facts = "**{$meeting->title}**\n\n{$meeting->starts_at->format('l j F Y, H:i')} – {$meeting->ends_at->format('H:i')}\n\n".implode("\n\n", $place);
        Mail::to($guest->email)->queue((new GuestMail($subject, "Dear {$guest->name},\n\n{$text}\n\n{$facts}", $why === 'cancelled' ? null : self::ics($meeting)))->afterCommit());
    }

    /** For the calendar on a phone or computer. */
    public static function ics(Meeting $meeting): string
    {
        $text = fn (?string $v) => str_replace(['\\', ';', ',', "\r\n", "\n"], ['\\\\', '\;', '\,', '\n', '\n'], (string) $v);
        $time = fn ($d) => $d->copy()->utc()->format('Ymd\THis\Z');
        $meeting->loadMissing('room');
        $lines = [
            'BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//Allos//Office//EN', 'METHOD:PUBLISH', 'BEGIN:VEVENT', "UID:meeting-{$meeting->id}@".parse_url(config('app.url'), PHP_URL_HOST),
            'DTSTAMP:'.$time($meeting->updated_at), 'DTSTART:'.$time($meeting->starts_at), 'DTEND:'.$time($meeting->ends_at), 'SUMMARY:'.$text($meeting->title),
            ...($meeting->agenda ? ['DESCRIPTION:'.$text($meeting->agenda)] : []), ...($meeting->room || $meeting->link ? ['LOCATION:'.$text($meeting->room?->name ?? $meeting->link)] : []), ...($meeting->link ? ["URL:{$meeting->link}"] : []),
            'END:VEVENT', 'END:VCALENDAR',
        ];

        // Lines of the format are at most 75 bytes long; longer ones go on after a space.
        return implode("\r\n", array_map(fn ($l) => rtrim(implode("\r\n ", self::cut($l))), $lines))."\r\n";
    }

    /**
     * Who cannot come, which rooms are free, and the next times that suit everybody.
     *
     * @param  list<int>  $people
     * @return array{busy: list<array{id: int, name: string, why: string}>, rooms: list<int>, slots: list<array{starts_at: string, ends_at: string}>}
     */
    public function check(CarbonImmutable $starts, CarbonImmutable $ends, array $people, ?int $room, ?int $except): array
    {
        $horizon = $starts->addDays(15)->endOfDay();
        $meetings = Meeting::with(['attendees' => fn ($q) => $q->whereIn('users.id', $people)])->when($except, fn ($q) => $q->whereKeyNot($except))
            ->where('ends_at', '>', $starts->startOfDay())->where('starts_at', '<', $horizon)
            ->where(fn ($q) => $q->whereNotNull('room_id')->orWhereHas('attendees', fn ($a) => $a->whereIn('users.id', $people)))->get();
        $leave = LeaveRequest::whereIn('user_id', $people)->where('status', 'approved')->whereDate('ends_on', '>=', $starts)->whereDate('starts_on', '<=', $horizon)->get();
        $holidays = Holiday::whereBetween('date', [$starts->toDateString(), $horizon->toDateString()])->pluck('date')->map(fn ($d) => $d->toDateString())->all();
        // People who said no to a meeting are free at that time.
        $inMeeting = fn ($from, $to) => $meetings->filter(fn ($m) => $m->starts_at < $to && $m->ends_at > $from)->flatMap(fn ($m) => $m->attendees->reject(fn ($a) => $a->pivot->answer === 'no')->pluck('id'))->unique();
        $away = fn ($from, $to) => $leave->filter(fn ($l) => $l->starts_on->startOfDay() <= $to && $l->ends_on->copy()->endOfDay() >= $from)->pluck('user_id')->unique();
        $taken = fn ($from, $to) => $meetings->filter(fn ($m) => $m->room_id && $m->starts_at < $to && $m->ends_at > $from)->pluck('room_id')->unique();
        [$here, $gone] = [$inMeeting($starts, $ends), $away($starts, $ends)];
        $busy = User::whereIn('id', $here->merge($gone))->orderBy('name')->get(['id', 'name'])->map(fn ($u) => ['id' => $u->id, 'name' => $u->name, 'why' => $gone->contains($u->id) ? 'away' : 'meeting'])->all();

        $slots = [];
        $length = (int) min(8 * 60, max(15, $starts->diffInMinutes($ends)));

        for ($day = $starts->startOfDay(); $day <= $horizon && count($slots) < 4; $day = $day->addDay()) {
            if ($day->isWeekend() || in_array($day->toDateString(), $holidays, true)) {
                continue;
            }

            for ($from = $day->setTime(8, 0); count($slots) < 4 && $from->addMinutes($length) <= $day->setTime(17, 0); $from = $from->addMinutes(30)) {
                $to = $from->addMinutes($length);

                if ($from > now() && $from >= $starts->startOfDay() && ! $from->equalTo($starts) && $inMeeting($from, $to)->isEmpty() && $away($from, $to)->isEmpty() && ! ($room && $taken($from, $to)->contains($room))) {
                    $slots[] = ['starts_at' => $from->toIso8601String(), 'ends_at' => $to->toIso8601String()];
                    $from = $from->addMinutes(max(0, $length - 30)); // not four times nearly the same
                }
            }
        }

        return ['busy' => $busy, 'rooms' => Room::whereNotIn('id', $taken($starts, $ends))->pluck('id')->all(), 'slots' => $slots];
    }

    /** @return array{new: list<int>, moved: bool} */
    private function write(Meeting $meeting, array $data, array $people, ?Closure $also, bool $series = false): array
    {
        if (! empty($data['room_id'])) {
            // Locking the room makes two simultaneous bookings queue up behind each other.
            Room::lockForUpdate()->find($data['room_id']);
            $starts = CarbonImmutable::parse($data['starts_at']);
            $taken = Meeting::where('room_id', $data['room_id'])->whereKeyNot($meeting->id)
                ->where('starts_at', '<', CarbonImmutable::parse($data['ends_at']))->where('ends_at', '>', $starts)->exists();

            if ($taken) {
                throw ValidationException::withMessages(['room_id' => $series ? "The room is already booked on {$starts->format('j M Y')} at this time." : 'The room is already booked at this time.']);
            }
        }

        $meeting->fill($data);
        $moved = $meeting->exists && $meeting->isDirty('starts_at');
        $meeting->reminded_at = $meeting->isDirty('starts_at') ? null : $meeting->reminded_at;
        $meeting->save();
        $also && $also($meeting);
        $changes = $meeting->attendees()->sync($people);

        if ($moved) {
            // A yes was for the old time.
            DB::table('meeting_user')->where('meeting_id', $meeting->id)->update(['answer' => null, 'note' => null]);
            $meeting->guests()->whereNull('checked_in_at')->update(['expected_at' => $meeting->starts_at]);
            $meeting->guests()->whereNull('checked_in_at')->get()->each(fn ($g) => $this->invite($g, $meeting, 'moved'));
        }

        $meeting->attendees()->updateExistingPivot($meeting->organizer_id, ['answer' => 'yes']);

        return ['new' => $changes['attached'], 'moved' => $moved];
    }

    /** @param array{new: list<int>, moved: bool} $changes */
    private function tell(Meeting $meeting, array $people, array $changes, User $by, int $times = 1): void
    {
        $when = "{$meeting->title}, {$meeting->starts_at->format('j M Y H:i')}".($times > 1 ? " and {$this->more($times - 1)}" : '');
        $url = $meeting->url();
        Notification::send(User::whereIn('id', $changes['new'])->whereKeyNot($by->id)->get(), new OfficeNotification('Meeting invitation', $when, $url, mail: true));

        if ($changes['moved']) {
            Notification::send(User::whereIn('id', array_diff($people, $changes['new']))->whereKeyNot($by->id)->get(), new OfficeNotification('Meeting moved to another time', $when, $url, mail: true));
        }
    }

    private function more(int $n): string
    {
        return $n === 1 ? '1 later one' : "{$n} later ones";
    }

    private function following(Meeting $meeting)
    {
        return Meeting::where(fn ($q) => $q->whereKey($meeting->id)->orWhere(fn ($o) => $o->whereNotNull('series')->where('series', $meeting->series)->where('starts_at', '>', $meeting->starts_at)));
    }

    /** @param Collection<int, Meeting> $meetings */
    private function remove(Collection $meetings, ?User $by, string $title): void
    {
        $first = $meetings->first();
        $people = User::whereKeyNot($by->id ?? 0)->whereHas('meetings', fn ($q) => $q->whereIn('meetings.id', $meetings->pluck('id')))->get();
        DB::transaction(fn () => $meetings->each(function (Meeting $m) {
            if ($m->starts_at->isFuture()) {
                $m->guests()->whereNull('checked_in_at')->get()->each(fn ($g) => $this->invite($g, $m, 'cancelled'));
            }

            $m->delete();
        }));
        Notification::send($people, new OfficeNotification($title, "{$first->title}, {$first->starts_at->format('j M Y H:i')}".($meetings->count() > 1 ? " and {$this->more($meetings->count() - 1)}" : ''), '/office/meetings', mail: true));
    }

    /** @return list<string> */
    private static function cut(string $line): array
    {
        $parts = [];

        while (strlen($line) > 73) {
            $part = mb_strcut($line, 0, 73);
            $parts[] = $part;
            $line = substr($line, strlen($part));
        }

        return [...$parts, $line];
    }
}
