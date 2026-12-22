<?php

namespace App\Services;

use App\Models\Attendance;
use App\Models\Holiday;
use App\Models\LeaveRequest;
use App\Models\Setting;
use App\Models\Shift;
use App\Models\Timesheet;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/** Compares what people did with their timetable. */
class AttendanceService
{
    private ?Collection $shifts = null;

    /** Signing is on unless an administrator switches it off. */
    public static function signatureRequired(): bool
    {
        return Setting::whereKey('attendance_signature')->value('value') !== '0';
    }

    public function shift(User $user): ?Shift
    {
        $this->shifts ??= Shift::all();

        return $this->shifts->firstWhere('id', $user->shift_id) ?? $this->shifts->firstWhere('is_default', true);
    }

    /** The day that is still open, which may have started yesterday on a night shift. */
    public function open(User $user): ?Attendance
    {
        return Attendance::where('user_id', $user->id)->whereNull('checked_out_at')->where('checked_in_at', '>=', now()->subHours(20))->latest('checked_in_at')->first();
    }

    /** What the screen shows for "today", also after midnight on a night shift. */
    public function current(User $user): ?Attendance
    {
        return $this->open($user) ?? Attendance::where('user_id', $user->id)->whereDate('date', $this->shift($user)?->dayOf(now()) ?? today())->first();
    }

    /** @param array{place: string, note?: string|null} $data */
    public function checkIn(User $user, array $data): Attendance
    {
        $day = $this->shift($user)?->dayOf(now()) ?? today();
        $this->mustBeOpen($user->id, $day->toDateString());

        // The unique index on user and date decides when somebody presses twice.
        return Attendance::createOrFirst(['user_id' => $user->id, 'date' => $day->toDateString()], [...$this->expected($user, $day), ...$data, 'checked_in_at' => now()]);
    }

    /** Adds or corrects a day by hand. Times are "08:00"; an end before the start is on the next day. */
    public function set(User $user, string $date, string $in, ?string $out, int $by, ?string $note = null): Attendance
    {
        $this->mustBeOpen($user->id, $date);
        $day = CarbonImmutable::parse($date);
        $start = $day->setTimeFromTimeString($in);
        $end = $out ? $day->setTimeFromTimeString($out) : null;

        if ($end && $end <= $start) {
            if (! $this->shift($user)?->overnight()) {
                throw ValidationException::withMessages(['out' => 'The end must be after the start.']);
            }

            $end = $end->addDay();
        }

        if (($end ?? $start)->isFuture()) {
            throw ValidationException::withMessages([$end ? 'out' : 'in' => 'This time is still to come.']);
        }

        $record = Attendance::firstOrNew(['user_id' => $user->id, 'date' => $date]);
        $record->fill([...($record->exists ? [] : $this->expected($user, $day)), 'checked_in_at' => $start, 'checked_out_at' => $end, 'edited_by' => $by, 'note' => $note ?? $record->note])->save();

        return $record;
    }

    public function mustBeOpen(int $userId, string $date): void
    {
        if (Timesheet::closed($userId, $date)) {
            throw ValidationException::withMessages(['date' => 'The timesheet of this month is signed. A manager has to return it first.']);
        }
    }

    /**
     * Every day of a month for each person, with totals.
     *
     * @param  Collection<int, User>  $users
     * @return Collection<int, array{days: list<array<string, mixed>>, totals: array<string, int>}> keyed by user id
     */
    public function month(Collection $users, CarbonImmutable $month): Collection
    {
        $end = $month->endOfMonth()->startOfDay();
        $ids = $users->pluck('id');
        $records = Attendance::whereIn('user_id', $ids)->whereBetween('date', [$month->toDateString(), $end->toDateString()])->get()->groupBy('user_id')
            ->map(fn ($g) => $g->keyBy(fn (Attendance $a) => $a->date->toDateString()));
        $holidays = Holiday::whereBetween('date', [$month->toDateString(), $end->toDateString()])->get()->keyBy(fn ($h) => $h->date->toDateString());
        $leave = LeaveRequest::with('type:id,name')->whereIn('user_id', $ids)->where('status', 'approved')->whereDate('starts_on', '<=', $end)->whereDate('ends_on', '>=', $month)->get()->groupBy('user_id');

        return $users->keyBy('id')->map(function (User $user) use ($month, $end, $records, $holidays, $leave) {
            $shift = $this->shift($user);
            // Nobody is absent before they had an account to check in with.
            $began = $user->created_at->startOfDay()->max($user->started_on ?? $user->created_at->startOfDay());
            $days = [];

            for ($day = $month; $day <= $end; $day = $day->addDay()) {
                $key = $day->toDateString();
                $record = $records->get($user->id)?->get($key);
                $off = $leave->get($user->id)?->first(fn ($l) => $l->starts_on <= $day && $l->ends_on >= $day);
                $holiday = $holidays->get($key);
                $status = match (true) {
                    $record !== null => match (true) {
                        ! $record->checked_out_at => $day->isToday() || $record->checked_in_at > now()->subHours(20) ? 'working' : 'no_check_out',
                        $record->late() > 0 => 'late',
                        default => 'present',
                    },
                    $holiday !== null => 'holiday',
                    $shift !== null && ! $shift->worksOn($day) => 'day_off',
                    $off !== null => 'leave',
                    $shift === null || $day < $began || ($user->deactivated_at && $day > $user->deactivated_at) => 'none',
                    $day->isToday() || $day->isFuture() => 'expected',
                    default => 'absent',
                };
                $days[] = [
                    'date' => $key, 'status' => $status, 'text' => $record?->note ?? ($status === 'holiday' ? $holiday->name : ($status === 'leave' ? $off->type->name : null)),
                    'in' => $record?->checked_in_at->format('H:i'), 'out' => $record?->checked_out_at?->format('H:i'), 'place' => $record?->place, 'edited' => (bool) $record?->edited_by,
                    'worked' => $record?->worked() ?? 0, 'late' => $record?->late() ?? 0, 'early' => $record?->early() ?? 0, 'extra' => $record?->extra() ?? 0,
                ];
            }

            $rows = collect($days);
            $count = fn (string ...$status) => $rows->whereIn('status', $status)->count();

            return ['days' => $days, 'totals' => [
                'present' => $count('present', 'late', 'working', 'no_check_out'), 'late_days' => $rows->where('late', '>', 0)->count(), 'absent' => $count('absent'), 'leave' => $count('leave'),
                'holidays' => $count('holiday'), 'open' => $count('no_check_out'), 'worked' => (int) $rows->sum('worked'), 'late' => (int) $rows->sum('late'), 'early' => (int) $rows->sum('early'), 'extra' => (int) $rows->sum('extra'),
            ]];
        });
    }

    /**
     * Working minutes each person has between two days, without holidays and approved leave.
     *
     * @param  Collection<int, User>  $users
     * @return Collection<int, int> keyed by user id
     */
    public function available(Collection $users, CarbonImmutable $from, CarbonImmutable $to): Collection
    {
        $holidays = Holiday::whereBetween('date', [$from->toDateString(), $to->toDateString()])->get()->map(fn ($h) => $h->date->toDateString())->all();
        $leave = LeaveRequest::whereIn('user_id', $users->pluck('id'))->where('status', 'approved')->whereDate('starts_on', '<=', $to)->whereDate('ends_on', '>=', $from)->get()->groupBy('user_id');

        return $users->keyBy('id')->map(function (User $user) use ($from, $to, $holidays, $leave) {
            $shift = $this->shift($user);
            $minutes = 0;

            for ($day = $from; $shift && $day <= $to; $day = $day->addDay()) {
                if ($shift->worksOn($day) && ! in_array($day->toDateString(), $holidays, true) && ! $leave->get($user->id)?->first(fn ($l) => $l->starts_on <= $day && $l->ends_on >= $day)) {
                    [$in, $out] = $shift->times($day);
                    $minutes += (int) $in->diffInMinutes($out) - $shift->break_minutes;
                }
            }

            return $minutes;
        });
    }

    /** @return array<string, mixed> */
    private function expected(User $user, CarbonImmutable $day): array
    {
        $shift = $this->shift($user);
        $rest = ['break_minutes' => $shift->break_minutes ?? 0, 'grace_minutes' => $shift->grace_minutes ?? 0];

        if (! $shift || ! $shift->worksOn($day) || Holiday::whereDate('date', $day)->exists()) {
            return $rest;
        }

        [$in, $out] = $shift->times($day);

        return [...$rest, 'expected_in' => $in, 'expected_out' => $out];
    }

    /** Holidays with a fixed date in mainland Tanzania, and Easter. Eid and Maulid depend on the moon. */
    public static function usualHolidays(int $year): array
    {
        [$a, $b, $c] = [$year % 19, intdiv($year, 100), $year % 100];
        $h = (19 * $a + $b - intdiv($b, 4) - intdiv($b - intdiv($b + 8, 25) + 1, 3) + 15) % 30;
        $l = (32 + 2 * ($b % 4) + 2 * intdiv($c, 4) - $h - $c % 4) % 7;
        $n = $h + $l - 7 * intdiv($a + 11 * $h + 22 * $l, 451) + 114;
        $easter = CarbonImmutable::create($year, intdiv($n, 31), $n % 31 + 1);

        return [
            "{$year}-01-01" => "New Year's Day", "{$year}-01-12" => 'Zanzibar Revolution Day', "{$year}-04-07" => 'Karume Day', "{$year}-04-26" => 'Union Day', "{$year}-05-01" => "Workers' Day",
            "{$year}-07-07" => 'Saba Saba', "{$year}-08-08" => 'Nane Nane', "{$year}-10-14" => 'Nyerere Day', "{$year}-12-09" => 'Independence Day', "{$year}-12-25" => 'Christmas Day', "{$year}-12-26" => 'Boxing Day',
            $easter->subDays(2)->toDateString() => 'Good Friday', $easter->toDateString() => 'Easter Sunday', $easter->addDay()->toDateString() => 'Easter Monday',
        ];
    }
}
