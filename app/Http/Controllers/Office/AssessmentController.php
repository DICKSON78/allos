<?php

namespace App\Http\Controllers\Office;

use App\Http\Controllers\Controller;
use App\Models\Assessment;
use App\Models\Department;
use App\Models\JobApplication;
use App\Models\User;
use App\Models\Vacancy;
use App\Notifications\OfficeNotification;
use App\Services\RecruitmentService;
use App\Support\Csv;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** After the interviews a department judges the candidates and puts the results into the system, one by one or as a table. */
class AssessmentController extends Controller
{
    private const WITH = ['department:id,name,lead_id', 'department.lead:id,name', 'assessor:id,name', 'submitter:id,name', 'attachments'];

    public function __construct(private RecruitmentService $recruitment) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        $all = Assessment::visibleTo($user)->with([...self::WITH, 'application:id,name,status,vacancy_id', 'application.vacancy:id,title']);
        $row = fn (Assessment $a) => [...self::summary($a, $user), 'candidate' => $a->application->only('id', 'name', 'status'), 'vacancy' => $a->application->vacancy->only('id', 'title')];

        return Inertia::render('office/recruitment/assessments', [
            'waiting' => (clone $all)->waiting()->orderByRaw('due_on IS NULL')->orderBy('due_on')->orderBy('id')->limit(500)->get()->map($row),
            'done' => (clone $all)->whereNotNull('submitted_at')->latest('submitted_at')->latest('id')->paginate(30)->through($row),
        ]);
    }

    public function show(Request $request, int $assessment): Response
    {
        $user = $request->user();
        $assessment = Assessment::visibleTo($user)->with([...self::WITH, 'application.vacancy', 'application.cv:id,name,mime,size', 'application.interviews.scorecards.user:id,name', 'application.interviews.meeting.attendees:id,name'])->findOrFail($assessment);
        $candidate = $assessment->application;

        return Inertia::render('office/recruitment/assessment', [
            'assessment' => self::summary($assessment, $user),
            'candidate' => [...$candidate->only('id', 'name', 'status', 'message', 'cv'), 'open' => $candidate->isOpen()],
            'vacancy' => $candidate->vacancy->only('id', 'title', 'body'),
            // What the interviewers gave, for the final word of the department.
            'cards' => $candidate->interviews->flatMap(fn ($i) => $i->cardsFor($user))->values(),
        ]);
    }

    /** Sends one candidate to a department, or changes a request that is not answered yet. */
    public function ask(Request $request, JobApplication $candidate): RedirectResponse
    {
        $data = $this->validated($request);
        abort_unless($candidate->isOpen(), 422, 'This application is closed already.');

        if ($candidate->assessment?->submitted_at) {
            throw ValidationException::withMessages(['department_id' => 'The department has given its result already.']);
        }

        $before = $candidate->assessment?->responsible()?->id;
        $assessment = Assessment::updateOrCreate(['job_application_id' => $candidate->id], [...$data, 'requested_by' => $request->user()->id]);
        $candidate->record("sent the candidate to {$this->place($data)} for assessment");
        $person = $assessment->fresh()->responsible();

        if ($person->id !== $before) {
            $this->tell($person, 'Candidate to assess', "{$candidate->name}, {$candidate->vacancy->title}", "/office/assessments/{$assessment->id}");
        }

        return $this->done('Sent to the department.');
    }

    /** Everybody who had an interview and was not sent to a department yet. */
    public function askAll(Request $request, Vacancy $vacancy): RedirectResponse
    {
        $data = $this->validated($request);
        $candidates = $vacancy->applications()->where('status', 'interview')->whereDoesntHave('assessment')->get();

        if ($candidates->isEmpty()) {
            throw ValidationException::withMessages(['department_id' => 'No candidate in the stage Interview is waiting for this.']);
        }

        DB::transaction(fn () => $candidates->each(function ($candidate) use ($data, $request) {
            $candidate->assessment()->create([...$data, 'requested_by' => $request->user()->id]);
            $candidate->record("sent the candidate to {$this->place($data)} for assessment");
        }));
        $person = User::find($data['assessor_id'] ?? null) ?? Department::find($data['department_id'])->lead;
        $this->tell($person, 'Candidates to assess', "{$candidates->count()} for {$vacancy->title}", '/office/assessments');

        return $this->done("{$candidates->count()} candidates sent.");
    }

    public function withdraw(JobApplication $candidate): RedirectResponse
    {
        abort_if((bool) $candidate->assessment?->submitted_at, 422, 'The department has given its result already.');
        $candidate->assessment()->delete();
        $candidate->record('withdrew the assessment');

        return $this->done('Assessment withdrawn.');
    }

    public function submit(Request $request, int $assessment): RedirectResponse
    {
        $assessment = Assessment::givenTo($request->user())->with('application')->findOrFail($assessment);
        abort_unless($assessment->application->isOpen(), 422, 'This application is closed already.');
        $data = $request->validate([
            'score' => ['required', 'numeric', 'between:0,100'], 'comment' => ['nullable', 'string', 'max:5000'],
            'file' => ['nullable', 'file', 'max:'.config('office.max_upload_kb')],
        ]);
        $this->save($assessment, (float) $data['score'], $data['comment'] ?? null, $request->user());

        if ($request->hasFile('file')) {
            $assessment->attach($request->file('file'), $request->user()->id);
        }

        $this->tellRecruiters($assessment->application->vacancy, "{$assessment->application->name} {$assessment->result} with {$assessment->score}%", "/office/candidates/{$assessment->job_application_id}");

        return $this->done('Result saved.');
    }

    public function detach(Request $request, int $assessment, int $file): RedirectResponse
    {
        $assessment = Assessment::givenTo($request->user())->with('application')->findOrFail($assessment);
        abort_unless($assessment->application->isOpen(), 422, 'This application is closed already.');
        AttachmentController::remove($assessment->attachments()->findOrFail($file));

        return $this->done('File removed.');
    }

    /** The candidates of one vacancy as a table to fill in. */
    public function template(Request $request, Vacancy $vacancy): StreamedResponse
    {
        $rows = $this->mine($request->user(), $vacancy);

        return Csv::download('results-'.$vacancy->slug, ['candidate', 'email', 'score', 'comment'], $rows->map(fn ($a) => [$a->application->name, $a->application->email, $a->score, $a->comment]));
    }

    /** All lines are saved, or none when one is wrong. Lines without a score are left for later. */
    public function import(Request $request, Vacancy $vacancy): RedirectResponse
    {
        $request->validate(['file' => ['required', 'file', 'max:1024']]);
        $mine = $this->mine($request->user(), $vacancy)->keyBy(fn ($a) => mb_strtolower($a->application->email));
        $lines = [];

        foreach (Csv::read($request->file('file'), ['email', 'score']) as $i => $row) {
            if ($row['score'] === null) {
                continue;
            }

            $email = mb_strtolower((string) $row['email']);
            $score = str_replace([',', '%', ' '], ['.', '', ''], $row['score']);
            $problem = match (true) {
                ! isset($mine[$email]) => "{$email} is not one of your candidates for this vacancy",
                isset($lines[$email]) => "{$email} is there twice",
                ! is_numeric($score) || $score < 0 || $score > 100 => 'the score must be between 0 and 100',
                default => null,
            };

            if ($problem) {
                throw ValidationException::withMessages(['file' => 'Line '.($i + 2).": {$problem}. Nothing was saved."]);
            }

            $lines[$email] = [(float) $score, isset($row['comment']) ? mb_substr($row['comment'], 0, 5000) : null];
        }

        if (! $lines) {
            throw ValidationException::withMessages(['file' => 'No line has a score.']);
        }

        DB::transaction(function () use ($lines, $mine, $request) {
            foreach ($lines as $email => [$score, $comment]) {
                $this->save($mine[$email], $score, $comment ?? $mine[$email]->comment, $request->user());
            }
        });
        $passed = collect($lines)->keys()->filter(fn ($email) => $mine[$email]->result === 'passed')->count();
        $this->tellRecruiters($vacancy, count($lines)." results for {$vacancy->title}, {$passed} passed", "/office/vacancies/{$vacancy->id}");

        return $this->done(count($lines).' results saved.');
    }

    private function save(Assessment $assessment, float $score, ?string $comment, User $by): void
    {
        $result = $score >= $assessment->pass_mark ? 'passed' : 'failed';
        $assessment->update(['score' => $score, 'result' => $result, 'comment' => $comment, 'submitted_by' => $by->id, 'submitted_at' => now()]);
        $assessment->application->record("gave the assessment: {$assessment->score}%, {$result}");
    }

    private function mine(User $user, Vacancy $vacancy)
    {
        $rows = Assessment::givenTo($user)->whereHas('application', fn ($q) => $q->open()->where('vacancy_id', $vacancy->id))->with('application')->get()->sortBy('application.name')->values();
        abort_if($rows->isEmpty(), 404);

        return $rows;
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'department_id' => ['required', 'exists:departments,id'], 'assessor_id' => ['nullable', $this->activeUser()], 'due_on' => ['nullable', 'date', 'after_or_equal:today'],
            'pass_mark' => ['required', 'integer', 'between:1,100'], 'instructions' => ['nullable', 'string', 'max:5000'],
        ]);
        $lead = Department::with('lead')->find($data['department_id'])->lead;

        if (empty($data['assessor_id']) && (! $lead || $lead->deactivated_at)) {
            throw ValidationException::withMessages(['assessor_id' => 'This department has no head yet. Choose who assesses the candidate.']);
        }

        return [...$data, 'assessor_id' => $data['assessor_id'] ?? null];
    }

    private function place(array $data): string
    {
        return Department::whereKey($data['department_id'])->value('name');
    }

    private function tell(User $person, string $title, string $body, string $url): void
    {
        if ($person->id !== auth()->id()) {
            $person->notify(new OfficeNotification($title, $body, $url, mail: true));
        }
    }

    private function tellRecruiters(Vacancy $vacancy, string $body, string $url): void
    {
        Notification::send($this->recruitment->team($vacancy)->where('id', '!=', auth()->id()), new OfficeNotification('Assessment results', $body, $url, mail: true));
    }

    /** @return array<string, mixed> */
    public static function summary(Assessment $a, User $user): array
    {
        $person = $a->responsible();

        return [
            ...$a->only('id', 'department_id', 'assessor_id', 'instructions', 'pass_mark', 'score', 'result', 'comment', 'submitted_at'), 'due_on' => $a->due_on?->toDateString(),
            'department' => $a->department?->name, 'person' => $person?->only('id', 'name'), 'submitted_by' => $a->submitter?->name,
            'files' => $a->attachments, 'mine' => $person?->id === $user->id,
        ];
    }
}
