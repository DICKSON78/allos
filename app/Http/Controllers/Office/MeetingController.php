<?php

namespace App\Http\Controllers\Office;

use App\Http\Controllers\Controller;
use App\Models\Meeting;
use App\Models\MeetingAction;
use App\Models\Project;
use App\Models\Room;
use App\Models\Setting;
use App\Models\User;
use App\Models\Visitor;
use App\Notifications\OfficeNotification;
use App\Services\MeetingService;
use App\Services\TaskService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Meetings are private to the people in them. The organizer changes them, everybody in them writes minutes. */
class MeetingController extends Controller
{
    public function __construct(private MeetingService $meetings) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        $data = $request->validate(['week' => ['nullable', 'date_format:Y-m-d'], 'search' => ['nullable', 'string', 'max:100']]);
        $from = CarbonImmutable::parse($data['week'] ?? today())->startOfWeek();
        $all = fn () => Meeting::visibleTo($user)->with('room:id,name', 'organizer:id,name', 'attendees:id,name');

        return Inertia::render('office/meetings/index', [
            'week' => $from->toDateString(), 'search' => $data['search'] ?? '',
            'meetings' => $all()->where('starts_at', '<', $from->addWeek())->where('ends_at', '>', $from)->orderBy('starts_at')->get(),
            'waiting' => $all()->where('starts_at', '>', now())->whereHas('attendees', fn ($q) => $q->whereKey($user->id)->whereNull('meeting_user.answer'))->orderBy('starts_at')->get()
                // A series is asked about once.
                ->groupBy(fn (Meeting $m) => $m->series ?? $m->id)->map(fn ($g) => [...$g->first()->toArray(), 'more' => $g->count() - 1])->values(),
            'actions' => MeetingAction::open()->with('user:id,name', 'task:id,status', 'meeting:id,title')->where('user_id', $user->id)->orderByRaw('due_on IS NULL')->orderBy('due_on')->get()->map->summary(),
            'list' => $all()->when($data['search'] ?? null, fn ($q, $s) => $q->where(fn ($o) => $o->where('title', 'like', "%{$s}%")->orWhere('minutes', 'like', "%{$s}%")->orWhere('agenda', 'like', "%{$s}%")))
                ->latest('starts_at')->paginate(20)->withQueryString(),
            ...$this->choices(),
        ]);
    }

    public function show(Request $request, int $meeting): Response
    {
        $user = $request->user();
        $meeting = Meeting::visibleTo($user)->with('room:id,name', 'organizer:id,name', 'attendees:id,name', 'interview:id,meeting_id', 'attachments.user:id,name', 'actions.user:id,name', 'actions.task:id,status', 'guests:id,meeting_id,name,organization,phone,email,checked_in_at')->findOrFail($meeting);

        return Inertia::render('office/meetings/show', [
            'meeting' => [...$meeting->attributesToArray(), ...$meeting->only('room', 'organizer', 'attendees', 'interview', 'attachments', 'guests'), 'actions' => $meeting->actions->sortBy('id')->values()->map->summary()],
            'later' => $meeting->series ? Meeting::where('series', $meeting->series)->where('starts_at', '>', $meeting->starts_at)->count() : 0,
            'projects' => $user->can('open.projects') ? Project::visibleTo($user)->where('status', 'active')->where('is_template', false)->orderBy('name')->get()->filter(fn ($p) => $user->can('contribute', $p))->map->only('id', 'name')->values() : [],
            'canMail' => Setting::canSendMail(),
            ...$this->choices(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        [$data, $people] = $this->validated($request, $user->id);
        $repeat = $request->validate(['repeat' => ['nullable', Rule::in(MeetingService::REPEATS)], 'repeat_until' => ['nullable', 'required_with:repeat', 'date', 'after:starts_at', 'before:'.now()->addMonths(13)->toDateString()]]);
        $meeting = new Meeting(['organizer_id' => $user->id]);
        empty($repeat['repeat']) ? $this->meetings->save($meeting, $data, $people, $user) : $this->meetings->repeat($meeting, $data, $people, $user, $repeat['repeat'], $repeat['repeat_until']);

        return $this->done('Meeting scheduled.', "/office/meetings/{$meeting->id}");
    }

    public function update(Request $request, Meeting $meeting): RedirectResponse
    {
        $this->owns($request, $meeting);
        [$data, $people] = $this->validated($request, $meeting->organizer_id);
        $meeting->series && $request->boolean('following') ? $this->meetings->saveFollowing($meeting, $data, $people, $request->user()) : $this->meetings->save($meeting, $data, $people, $request->user());

        return $this->done('Meeting updated.');
    }

    public function destroy(Request $request, Meeting $meeting): RedirectResponse
    {
        $this->owns($request, $meeting);
        $meeting->series && $request->boolean('following') ? $this->meetings->cancelFollowing($meeting, $request->user()) : $this->meetings->cancel($meeting, $request->user());

        return $this->done('Meeting cancelled.', '/office/meetings');
    }

    /** While somebody plans: who is busy, which rooms are free and when everybody could. */
    public function check(Request $request): JsonResponse
    {
        $data = $request->validate([
            'starts_at' => ['required', 'date'], 'ends_at' => ['required', 'date', 'after:starts_at'], 'room_id' => ['nullable', 'integer'], 'except' => ['nullable', 'integer'],
            'people' => ['array', 'max:200'], 'people.*' => ['integer'],
        ]);

        return response()->json($this->meetings->check(CarbonImmutable::parse($data['starts_at']), CarbonImmutable::parse($data['ends_at']),
            array_values(array_unique([...array_map('intval', $data['people'] ?? []), $request->user()->id])), isset($data['room_id']) ? (int) $data['room_id'] : null, isset($data['except']) ? (int) $data['except'] : null));
    }

    public function answer(Request $request, int $meeting): RedirectResponse
    {
        $user = $request->user();
        $meeting = $user->meetings()->findOrFail($meeting);
        abort_if($meeting->ends_at->isPast(), 422, 'This meeting is over.');
        $data = $request->validate(['answer' => ['required', Rule::in(['yes', 'maybe', 'no'])], 'note' => ['nullable', 'string', 'max:255'], 'following' => ['boolean']]);
        $before = $meeting->pivot->answer;
        $meeting->attendees()->updateExistingPivot($user->id, ['answer' => $data['answer'], 'note' => $data['note'] ?? null]);

        // One answer for the whole series leaves the ones already answered as they are.
        if ($meeting->series && $request->boolean('following')) {
            $later = Meeting::where('series', $meeting->series)->where('starts_at', '>', $meeting->starts_at)->pluck('id');
            DB::table('meeting_user')->where('user_id', $user->id)->whereIn('meeting_id', $later)->whereNull('answer')->update(['answer' => $data['answer'], 'note' => $data['note'] ?? null]);
        }

        // The organizer hears about those who may be missing, not about every yes.
        if ($data['answer'] !== 'yes' && $data['answer'] !== $before && $meeting->organizer_id !== $user->id) {
            $meeting->load('organizer')->organizer->notify(new OfficeNotification($data['answer'] === 'no' ? "{$user->name} cannot come" : "{$user->name} may come", implode('. ', array_filter(["{$meeting->title}, {$meeting->starts_at->format('j M Y H:i')}", $data['note'] ?? null])), $meeting->url()));
        }

        return $this->done('Answer saved.');
    }

    /** Who was there. */
    public function attendance(Request $request, Meeting $meeting): RedirectResponse
    {
        $this->owns($request, $meeting);
        abort_if($meeting->starts_at->isFuture(), 422, 'The meeting has not started yet.');
        $data = $request->validate(['user_id' => ['required', 'integer'], 'attended' => ['required', 'boolean']]);
        $meeting->attendees()->updateExistingPivot($data['user_id'], ['attended' => $data['attended']]);

        return back();
    }

    public function minutes(Request $request, int $meeting): RedirectResponse
    {
        $this->mine($request, $meeting)->update($request->validate(['minutes' => ['nullable', 'string', 'max:50000']]));

        return $this->done('Minutes saved.');
    }

    public function sendMinutes(Request $request, int $meeting): RedirectResponse
    {
        $meeting = $this->mine($request, $meeting);
        abort_unless(filled($meeting->minutes), 422, 'Write the minutes first.');
        $meeting->update(['minutes_sent_at' => now()]);
        Notification::send($meeting->attendees()->whereNull('deactivated_at')->whereKeyNot($request->user()->id)->get(), new OfficeNotification("Minutes: {$meeting->title}", mb_strimwidth($meeting->minutes, 0, 160, '…'), $meeting->url(), mail: true));

        return $this->done('Everybody in the meeting can read the minutes now.');
    }

    public function storeAction(Request $request, int $meeting, TaskService $tasks): RedirectResponse
    {
        $meeting = $this->mine($request, $meeting);
        $data = $request->validate(['title' => ['required', 'string', 'max:255'], 'user_id' => ['required', $this->activeUser()], 'due_on' => ['nullable', 'date'], 'project_id' => ['nullable', 'integer']]);
        $by = $request->user();
        $project = isset($data['project_id']) ? Project::findOrFail($data['project_id']) : null;

        if ($project) {
            $this->authorize('contribute', $project);

            if (! $project->members()->whereKey($data['user_id'])->exists()) {
                throw ValidationException::withMessages(['user_id' => 'This person is not in the project. Choose somebody else, or leave the project empty.']);
            }
        }

        unset($data['project_id']);
        DB::transaction(function () use ($meeting, $data, $project, $tasks, $by) {
            // The task tells its assignee by itself.
            $task = $project ? $tasks->create($project, ['title' => $data['title'], 'description' => "From the meeting {$meeting->title}, ".url($meeting->url()), 'assignee_id' => (int) $data['user_id'], 'due_on' => $data['due_on'] ?? null], $by->id) : null;
            $meeting->actions()->create([...$data, 'task_id' => $task?->id, 'created_by' => $by->id]);
        });

        if (! $project && (int) $data['user_id'] !== $by->id) {
            User::find($data['user_id'])->notify(new OfficeNotification('Action point for you', "{$data['title']} ({$meeting->title})", '/office/meetings', mail: true));
        }

        return $this->done('Action point added.');
    }

    /** Finished, or not after all. The person who does it need not have been in the meeting. */
    public function toggleAction(Request $request, MeetingAction $action): RedirectResponse
    {
        $action->load('meeting');
        abort_unless($action->user_id === $request->user()->id || $action->created_by === $request->user()->id || $action->meeting->organizer_id === $request->user()->id, 403);
        abort_if((bool) $action->task_id, 422, 'Finish the task in its project.');
        $action->update(['done_at' => $action->done_at ? null : now()]);

        return back();
    }

    public function destroyAction(Request $request, MeetingAction $action): RedirectResponse
    {
        $action->load('meeting');
        abort_unless($action->created_by === $request->user()->id || $action->meeting->organizer_id === $request->user()->id, 403);
        $action->delete();

        return $this->done('Action point removed.');
    }

    public function storeGuest(Request $request, Meeting $meeting): RedirectResponse
    {
        $this->owns($request, $meeting);
        abort_if($meeting->ends_at->isPast(), 422, 'This meeting is over.');
        $data = $request->validate(['name' => ['required', 'string', 'max:255'], 'organization' => ['nullable', 'string', 'max:255'], 'phone' => ['nullable', 'string', 'max:40'], 'email' => ['nullable', 'email', 'max:255']]);
        $guest = $meeting->guests()->create([...$data, 'purpose' => 'Meeting', 'host_id' => $meeting->organizer_id, 'expected_at' => $meeting->starts_at]);
        $this->meetings->invite($guest, $meeting);

        return $this->done('Guest added. The reception expects them.');
    }

    public function destroyGuest(Request $request, Meeting $meeting, Visitor $guest): RedirectResponse
    {
        $this->owns($request, $meeting);
        abort_if((bool) $guest->checked_in_at, 422, 'This guest is here already.');
        $this->meetings->invite($guest, $meeting, 'cancelled');
        $guest->delete();

        return $this->done('Guest removed.');
    }

    public function attach(Request $request, int $meeting): RedirectResponse
    {
        $this->mine($request, $meeting)->attach($request->validate(['file' => ['required', 'file', 'max:'.config('office.max_upload_kb')]])['file'], $request->user()->id);

        return $this->done('File added.');
    }

    public function detach(Request $request, int $meeting, int $file): RedirectResponse
    {
        $meeting = $this->mine($request, $meeting);
        $file = $meeting->attachments()->findOrFail($file);
        abort_unless($file->user_id === $request->user()->id || $meeting->organizer_id === $request->user()->id, 403);
        AttachmentController::remove($file);

        return $this->done('File removed.');
    }

    public function calendarFile(Request $request, int $meeting): \Illuminate\Http\Response
    {
        return response(MeetingService::ics($this->mine($request, $meeting)), 200, ['Content-Type' => 'text/calendar; charset=UTF-8', 'Content-Disposition' => 'attachment; filename="meeting.ics"']);
    }

    /** One day of all rooms. What a meeting is about stays with the people in it. */
    public function rooms(Request $request): Response
    {
        $date = CarbonImmutable::parse($request->validate(['date' => ['nullable', 'date_format:Y-m-d']])['date'] ?? today());
        $own = Meeting::visibleTo($request->user())->whereNotNull('room_id')->where('starts_at', '<', $date->addDay())->where('ends_at', '>', $date)->pluck('title', 'id');

        return Inertia::render('office/meetings/rooms', [
            'date' => $date->toDateString(),
            'bookings' => Meeting::with('organizer:id,name')->whereNotNull('room_id')->where('starts_at', '<', $date->addDay())->where('ends_at', '>', $date)->orderBy('starts_at')->get()
                ->map(fn ($m) => [...$m->only('id', 'room_id', 'starts_at', 'ends_at'), 'organizer' => $m->organizer->name, 'title' => $own[$m->id] ?? null]),
            ...$this->choices(),
        ]);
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

    /** @return array{rooms: mixed, users: mixed} */
    private function choices(): array
    {
        return ['rooms' => Room::orderBy('name')->get(['id', 'name', 'capacity', 'location']), 'users' => User::options()];
    }

    /** @return array{0: array<string, mixed>, 1: list<int>} */
    private function validated(Request $request, int $organizer): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'], 'agenda' => ['nullable', 'string', 'max:10000'], 'link' => ['nullable', 'url:https,http', 'max:255'],
            'room_id' => ['nullable', 'exists:rooms,id'], 'starts_at' => ['required', 'date'], 'ends_at' => ['required', 'date', 'after:starts_at'],
            'attendee_ids' => ['array'], 'attendee_ids.*' => [$this->activeUser()],
        ]);
        $people = array_values(array_unique([...array_map('intval', $data['attendee_ids'] ?? []), $organizer]));
        unset($data['attendee_ids']);

        return [$data, $people];
    }

    private function mine(Request $request, int $meeting): Meeting
    {
        return Meeting::visibleTo($request->user())->findOrFail($meeting);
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
