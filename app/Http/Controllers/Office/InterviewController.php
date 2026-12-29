<?php

namespace App\Http\Controllers\Office;

use App\Http\Controllers\Controller;
use App\Models\Interview;
use App\Models\JobApplication;
use App\Models\Meeting;
use App\Models\Room;
use App\Models\Scorecard;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\OfficeNotification;
use App\Services\MeetingService;
use App\Services\RecruitmentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Recruiters plan interviews. Interviewers, who may be anybody in the office, read the CV and give points. */
class InterviewController extends Controller
{
    public function __construct(private MeetingService $meetings, private RecruitmentService $recruitment) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        $all = Interview::visibleTo($user)->with('application.vacancy', 'meeting.room:id,name', 'meeting.attendees:id,name', 'scorecards.user:id,name')
            ->join('meetings', 'meetings.id', '=', 'interviews.meeting_id')->select('interviews.*');
        $row = fn ($i) => [...self::summary($i, $user), 'candidate' => $i->application->only('id', 'name', 'status'), 'vacancy' => $i->application->vacancy->title];

        return Inertia::render('office/recruitment/interviews', [
            'waiting' => Interview::waitingFor($user)->pluck('id'),
            'coming' => (clone $all)->where('meetings.ends_at', '>=', now())->orderBy('meetings.starts_at')->limit(200)->get()->map($row),
            'past' => (clone $all)->where('meetings.ends_at', '<', now())->orderByDesc('meetings.starts_at')->paginate(20)->through($row),
        ]);
    }

    public function show(Request $request, int $interview): Response
    {
        $user = $request->user();
        $interview = Interview::visibleTo($user)->with('application.vacancy', 'application.cv:id,name,mime,size', 'meeting.room:id,name', 'meeting.attendees:id,name', 'scorecards.user:id,name')->findOrFail($interview);
        $candidate = $interview->application;

        return Inertia::render('office/recruitment/interview', [
            'interview' => self::summary($interview, $user),
            'candidate' => [...$candidate->only('id', 'name', 'status', 'message', 'cv'), 'open' => $candidate->isOpen()],
            'vacancy' => [...$candidate->vacancy->only('id', 'title', 'body'), 'criteria' => $candidate->vacancy->criteria()],
            'recommendations' => Scorecard::RECOMMENDATIONS, 'kinds' => Interview::KINDS,
            'users' => User::options(), 'rooms' => Room::orderBy('name')->get(['id', 'name']), 'canMail' => Setting::canSendMail(),
        ]);
    }

    public function store(Request $request, JobApplication $candidate): RedirectResponse
    {
        if (! $candidate->isOpen()) {
            throw ValidationException::withMessages(['starts_at' => 'This application is closed.']);
        }

        [$kind, $meeting, $people, $email] = $this->validated($request);
        $interview = DB::transaction(function () use ($candidate, $kind, $meeting, $people, $request) {
            $new = new Meeting(['organizer_id' => $request->user()->id, 'title' => mb_substr("Interview: {$candidate->name}, {$candidate->vacancy->title}", 0, 255)]);
            $this->meetings->save($new, $meeting, $people, $request->user(), function ($m) use ($candidate, $kind, $people) {
                $candidate->interviews()->create(['meeting_id' => $m->id, 'kind' => $kind]);
                $this->expect($m, $candidate, $kind, $people);
            });
            $candidate->record("planned an interview on {$new->starts_at->format('j M Y H:i')}");

            if (in_array($candidate->status, ['received', 'shortlisted'], true)) {
                $this->recruitment->move($candidate, 'interview');
            }

            return $new->interview()->first();
        });
        $this->tellCandidate($interview, $email);

        return $this->done('Interview planned.');
    }

    public function update(Request $request, Interview $interview): RedirectResponse
    {
        [$kind, $data, $people, $email] = $this->validated($request);
        $gone = $interview->scorecards()->whereNotIn('user_id', $people)->with('user:id,name')->first();

        if ($gone) {
            throw ValidationException::withMessages(['attendee_ids' => "{$gone->user->name} has given points already and has to stay."]);
        }

        DB::transaction(function () use ($interview, $kind, $data, $people, $request) {
            // A yes to the old time is no yes to the new one.
            $moved = ! $interview->meeting->starts_at->equalTo($data['starts_at']);
            $interview->update(['kind' => $kind, ...($moved ? ['candidate_answer' => null, 'candidate_note' => null, 'answered_at' => null] : [])]);
            $this->meetings->save($interview->meeting, $data, $people, $request->user(), fn ($m) => $this->expect($m, $interview->application, $kind, $people));
            $interview->application->record("changed the interview on {$interview->meeting->starts_at->format('j M Y H:i')}");
        });
        $this->tellCandidate($interview, $email);

        return $this->done('Interview updated.');
    }

    /** The reception knows about candidates who come to the office. */
    private function expect(Meeting $meeting, JobApplication $candidate, string $kind, array $people): void
    {
        $meeting->guests()->whereNull('checked_in_at')->delete();

        if ($kind === 'in_person' && $meeting->ends_at->isFuture() && $meeting->guests()->doesntExist()) {
            $meeting->guests()->create(['name' => $candidate->name, 'phone' => $candidate->phone, 'purpose' => 'Interview', 'host_id' => $people[0], 'expected_at' => $meeting->starts_at]);
        }
    }

    /** Whether the candidate came. */
    public function mark(Request $request, Interview $interview): RedirectResponse
    {
        $status = $request->validate(['status' => ['required', Rule::in(['planned', 'held', 'no_show'])]])['status'];

        if ($status !== 'planned' && $interview->meeting->starts_at->isFuture()) {
            throw ValidationException::withMessages(['status' => 'The interview has not started yet.']);
        }

        if ($status === 'no_show' && $interview->scorecards()->exists()) {
            throw ValidationException::withMessages(['status' => 'There are points for this interview, so the candidate was there.']);
        }

        $interview->update(['status' => $status]);
        $interview->application->record(['planned' => 'reopened the interview', 'held' => 'noted that the interview took place', 'no_show' => 'noted that the candidate did not come'][$status]);

        return $this->done('Saved.');
    }

    public function destroy(Request $request, Interview $interview): RedirectResponse
    {
        if ($interview->scorecards()->exists()) {
            throw ValidationException::withMessages(['interview' => 'There are points for this interview, so it has to stay.']);
        }

        DB::transaction(function () use ($interview, $request) {
            $interview->application->record("cancelled the interview on {$interview->meeting->starts_at->format('j M Y H:i')}");
            $this->meetings->cancel($interview->meeting, $request->user(), 'Interview cancelled');
        });

        return $this->done('Interview cancelled.', "/office/candidates/{$interview->job_application_id}");
    }

    /** The points of the person signed in. They can be changed until the application is closed. */
    public function score(Request $request, int $interview): RedirectResponse
    {
        $user = $request->user();
        $interview = Interview::with('application.vacancy', 'meeting.attendees')->findOrFail($interview);
        abort_unless($interview->hasInterviewer($user), 403);

        if (! $interview->application->isOpen() || $interview->status === 'no_show' || $interview->meeting->starts_at->isFuture()) {
            throw ValidationException::withMessages(['scores' => 'Points can be given from the start of the interview until the application is closed.']);
        }

        $data = $request->validate([
            'scores' => ['required', 'array'], 'scores.*' => ['required', 'integer', 'between:1,5'],
            'recommendation' => ['required', Rule::in(Scorecard::RECOMMENDATIONS)], 'comment' => ['nullable', 'string', 'max:5000'],
        ]);
        $scores = [];

        foreach ($interview->application->vacancy->criteria() as $i => $name) {
            if (! isset($data['scores'][$i])) {
                throw ValidationException::withMessages(['scores' => "Give points for: {$name}."]);
            }

            $scores[$name] = (int) $data['scores'][$i];
        }

        $new = $interview->scorecards()->where('user_id', $user->id)->doesntExist();
        $interview->scorecards()->updateOrCreate(['user_id' => $user->id], ['scores' => $scores, 'recommendation' => $data['recommendation'], 'comment' => $data['comment'] ?? null]);

        if ($interview->status === 'planned') {
            $interview->update(['status' => 'held']);
        }

        if ($new) {
            $interview->application->record('gave points for the interview');

            if ($interview->scorecards()->count() >= $interview->meeting->attendees->count()) {
                Notification::send($this->recruitment->team($interview->application->vacancy)->where('id', '!=', $user->id),
                    new OfficeNotification('All interview points are in', "{$interview->application->name}, {$interview->application->vacancy->title}", "/office/candidates/{$interview->job_application_id}"));
            }
        }

        return $this->done('Your points are saved.');
    }

    /** What this person may see of an interview. */
    public static function summary(Interview $i, User $user): array
    {
        $cards = $i->cardsFor($user);

        return [
            ...$i->only('id', 'kind', 'status', 'candidate_answer', 'candidate_note'), ...$i->meeting->only('starts_at', 'ends_at', 'room_id', 'room', 'link', 'agenda'), 'meeting_id' => $i->meeting_id,
            'interviewers' => $i->meeting->attendees->map(fn ($a) => [...$a->only('id', 'name'), 'done' => $i->scorecards->contains('user_id', $a->id)])->values(),
            'mine' => $i->hasInterviewer($user), 'started' => $i->meeting->starts_at->isPast(), 'hidden' => $i->scorecards->count() - $cards->count(),
            'scorecards' => $cards->map(fn ($c) => [...$c->only('id', 'user', 'scores', 'recommendation', 'comment'), 'average' => round(collect($c->scores)->avg(), 1)])->values(),
        ];
    }

    private function tellCandidate(Interview $interview, bool $email): void
    {
        if (! $email) {
            return;
        }

        $m = $interview->meeting()->with('room')->first();
        $where = $interview->setRelation('meeting', $m)->place();
        $this->recruitment->email($interview->application->load('vacancy'), 'interview', "Date: {$m->starts_at->format('l, j F Y')}\nTime: {$m->starts_at->format('H:i')} to {$m->ends_at->format('H:i')}\n{$where}");
    }

    /** @return array{string, array<string, mixed>, list<int>, bool} */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'kind' => ['required', Rule::in(Interview::KINDS)], 'starts_at' => ['required', 'date'], 'ends_at' => ['required', 'date', 'after:starts_at'],
            'room_id' => ['nullable', 'exists:rooms,id'], 'link' => ['nullable', 'url:https,http', 'max:255'], 'agenda' => ['nullable', 'string', 'max:10000'],
            'attendee_ids' => ['required', 'array', 'min:1'], 'attendee_ids.*' => [$this->activeUser()], 'email' => ['boolean'],
        ], ['attendee_ids.required' => 'Choose at least one interviewer.']);

        return [$data['kind'], ['room_id' => null, 'link' => null, 'agenda' => null, ...array_diff_key($data, array_flip(['kind', 'attendee_ids', 'email']))], array_values(array_unique(array_map('intval', $data['attendee_ids']))), $data['email'] ?? false];
    }
}
