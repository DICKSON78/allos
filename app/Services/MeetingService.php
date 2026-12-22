<?php

namespace App\Services;

use App\Models\Meeting;
use App\Models\Room;
use App\Models\User;
use App\Notifications\OfficeNotification;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

class MeetingService
{
    /**
     * Saves the meeting unless its room is taken, and tells the people who are new in it or have a new time.
     *
     * @param  list<int>  $people
     * @param  (Closure(Meeting): mixed)|null  $also  Saved together with the meeting, before anybody is told.
     */
    public function save(Meeting $meeting, array $data, array $people, User $by, ?Closure $also = null): Meeting
    {
        [$changes, $moved] = DB::transaction(function () use ($data, $meeting, $people, $also) {
            if (! empty($data['room_id'])) {
                // Locking the room makes two simultaneous bookings queue up behind each other.
                Room::lockForUpdate()->find($data['room_id']);
                $taken = Meeting::where('room_id', $data['room_id'])->whereKeyNot($meeting->id)
                    ->where('starts_at', '<', CarbonImmutable::parse($data['ends_at']))->where('ends_at', '>', CarbonImmutable::parse($data['starts_at']))->exists();

                if ($taken) {
                    throw ValidationException::withMessages(['room_id' => 'The room is already booked at this time.']);
                }
            }

            $meeting->fill($data);
            $moved = $meeting->exists && $meeting->isDirty('starts_at');
            $meeting->reminded_at = $meeting->isDirty('starts_at') ? null : $meeting->reminded_at;
            $meeting->save();
            $also && $also($meeting);

            return [$meeting->attendees()->sync($people), $moved];
        });

        $when = "{$meeting->title}, {$meeting->starts_at->format('j M Y H:i')}";
        $url = $meeting->url();
        Notification::send(User::whereIn('id', $changes['attached'])->whereKeyNot($by->id)->get(), new OfficeNotification('Meeting invitation', $when, $url, mail: true));

        if ($moved) {
            Notification::send(User::whereIn('id', array_diff($people, $changes['attached']))->whereKeyNot($by->id)->get(), new OfficeNotification('Meeting moved to another time', $when, $url, mail: true));
        }

        return $meeting;
    }

    public function cancel(Meeting $meeting, User $by, string $title = 'Meeting cancelled'): void
    {
        Notification::send($meeting->attendees()->whereKeyNot($by->id)->get(), new OfficeNotification($title, $meeting->title, '/office/calendar', mail: true));
        $meeting->delete();
    }
}
