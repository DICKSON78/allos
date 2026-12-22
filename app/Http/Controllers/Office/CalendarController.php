<?php

namespace App\Http\Controllers\Office;

use App\Http\Controllers\Controller;
use App\Models\LeaveRequest;
use App\Models\Meeting;
use App\Models\Room;
use App\Models\Task;
use App\Models\User;
use App\Services\MeetingService;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class CalendarController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        $month = $request->validate(['month' => ['nullable', 'date_format:Y-m']])['month'] ?? now()->format('Y-m');
        $first = CarbonImmutable::createFromFormat('!Y-m', $month);
        [$from, $to] = [$first->startOfWeek(), $first->endOfMonth()->endOfWeek()];

        return Inertia::render('office/calendar', [
            'month' => $month,
            'meetings' => Meeting::visibleTo($user)->with('room:id,name', 'organizer:id,name', 'attendees:id,name')
                ->where('starts_at', '<=', $to)->where('ends_at', '>=', $from)->orderBy('starts_at')->get(),
            // Colleagues see who is away, not the kind of leave.
            'leave' => LeaveRequest::with('user:id,name')->where('status', 'approved')->whereDate('starts_on', '<=', $to)->whereDate('ends_on', '>=', $from)
                ->get()->map(fn ($l) => ['id' => $l->id, 'user' => $l->user->name, 'starts_on' => $l->starts_on->toDateString(), 'ends_on' => $l->ends_on->toDateString()]),
            'tasks' => Task::where('assignee_id', $user->id)->where('status', '!=', 'done')->whereBetween('due_on', [$from->toDateString(), $to->toDateString()])->get(['id', 'title', 'due_on']),
            'rooms' => Room::orderBy('name')->get(),
            'users' => User::options(),
        ]);
    }

    public function show(Request $request, int $meeting): Response
    {
        return Inertia::render('office/meeting', [
            'meeting' => Meeting::visibleTo($request->user())->with('room:id,name', 'organizer:id,name', 'attendees:id,name', 'interview:id,meeting_id')->findOrFail($meeting),
            'rooms' => Room::orderBy('name')->get(['id', 'name']), 'users' => User::options(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $meeting = $this->save($request, new Meeting(['organizer_id' => $request->user()->id]));

        return $this->done('Meeting scheduled.', "/office/meetings/{$meeting->id}");
    }

    public function update(Request $request, Meeting $meeting): RedirectResponse
    {
        $this->owns($request, $meeting);
        $this->save($request, $meeting);

        return $this->done('Meeting updated.');
    }

    public function minutes(Request $request, int $meeting): RedirectResponse
    {
        $meeting = Meeting::visibleTo($request->user())->findOrFail($meeting);
        $meeting->update($request->validate(['minutes' => ['nullable', 'string', 'max:50000']]));

        return $this->done('Minutes saved.');
    }

    public function destroy(Request $request, Meeting $meeting): RedirectResponse
    {
        $this->owns($request, $meeting);
        app(MeetingService::class)->cancel($meeting, $request->user());

        return $this->done('Meeting cancelled.', '/office/calendar');
    }

    public function storeRoom(Request $request): RedirectResponse
    {
        Room::create($this->room($request));

        return $this->done('Room added.');
    }

    public function updateRoom(Request $request, Room $room): RedirectResponse
    {
        $room->update($this->room($request, $room));

        return $this->done('Room updated.');
    }

    public function destroyRoom(Room $room): RedirectResponse
    {
        $room->delete();

        return $this->done('Room deleted.');
    }

    private function save(Request $request, Meeting $meeting): Meeting
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'], 'agenda' => ['nullable', 'string', 'max:10000'], 'link' => ['nullable', 'url:https,http', 'max:255'],
            'room_id' => ['nullable', 'exists:rooms,id'], 'starts_at' => ['required', 'date'], 'ends_at' => ['required', 'date', 'after:starts_at'],
            'attendee_ids' => ['array'], 'attendee_ids.*' => [$this->activeUser()],
        ]);
        $ids = array_unique([...array_map('intval', $data['attendee_ids'] ?? []), $meeting->organizer_id]);
        unset($data['attendee_ids']);

        return app(MeetingService::class)->save($meeting, $data, $ids, $request->user());
    }

    private function owns(Request $request, Meeting $meeting): void
    {
        abort_unless($meeting->organizer_id === $request->user()->id || $request->user()->can('office.manage'), 403);
        abort_if($meeting->interview()->exists(), 403, 'Change interviews on the page of the interview.');
    }

    private function room(Request $request, ?Room $room = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:255', Rule::unique('rooms')->ignore($room)],
            'capacity' => ['nullable', 'integer', 'min:1', 'max:1000'], 'location' => ['nullable', 'string', 'max:255'],
        ]);
    }
}
