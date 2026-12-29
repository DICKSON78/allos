<?php

namespace App\Http\Controllers\Applicant;

use App\Http\Controllers\Controller;
use App\Models\Interview;
use App\Models\JobApplication;
use App\Models\JobOffer;
use App\Models\Vacancy;
use App\Services\RecruitmentService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Applications as their owner sees them. Notes, points, results and reasons of the office never come here. */
class ApplicationController extends Controller
{
    public function __construct(private RecruitmentService $recruitment) {}

    public function store(Request $request, string $slug): RedirectResponse
    {
        $me = $request->user('applicant');
        $vacancy = Vacancy::published()->where('slug', $slug)->firstOrFail();

        if (! $vacancy->isOpen()) {
            throw ValidationException::withMessages(['cv' => 'Applications for this position are closed.']);
        }

        if ($me->mustVerify()) {
            throw ValidationException::withMessages(['cv' => 'Confirm your email address first. The link is in the email that we sent you.']);
        }

        if ($vacancy->applications()->where(fn ($q) => $q->where('applicant_id', $me->id)->orWhere('email', $me->email))->exists()) {
            throw ValidationException::withMessages(['cv' => 'You have already applied for this position.']);
        }

        $questions = $vacancy->questions ?? [];
        $rules = $names = [];

        foreach ($questions as $i => $q) {
            $names["answers.{$i}"] = 'answer';
            $rules["answers.{$i}"] = [$q['required'] ? 'required' : 'nullable', 'string', ...match ($q['kind']) {
                'long' => ['max:3000'], 'yes_no' => [Rule::in(['yes', 'no'])], 'choice' => [Rule::in($q['options'])], default => ['max:255'],
            }];
        }

        $data = $request->validate([
            'message' => ['nullable', 'string', 'max:5000'], 'source' => ['nullable', Rule::in(JobApplication::SOURCES)], 'answers' => ['nullable', 'array'], ...$rules,
            'cv' => [$me->cv_id ? 'nullable' : 'required', 'file', 'mimes:pdf,doc,docx', 'max:5120'],
        ], [], $names);
        $answers = [];

        // With the words of today, so changing a question later does not change what was answered.
        foreach ($questions as $i => $q) {
            if (filled($data['answers'][$i] ?? null)) {
                $answers[] = ['question' => $q['text'], 'kind' => $q['kind'], 'answer' => $data['answers'][$i]];
            }
        }

        try {
            $application = $this->recruitment->apply($me, $vacancy, $data, $answers, $request->file('cv'));
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['cv' => 'You have already applied for this position.']); // two clicks at once
        }

        return $this->done('Your application has been sent.', "/applicant/applications/{$application->id}");
    }

    public function show(Request $request, int $application): Response
    {
        $a = $this->find($request, $application);
        $a->load('vacancy', 'offers', 'interviews.meeting.room', 'cv:id,name', 'messages.attachments:id,attachable_id,attachable_type,name');
        $a->messages()->where('from_office', true)->whereNull('read_at')->update(['read_at' => now()]);

        return Inertia::render('applicant/application', [
            'application' => [...self::summary($a), 'message' => $a->message, 'answers' => $a->answers ?? [], 'cv' => $a->cv?->only('id', 'name')],
            'stages' => JobApplication::PUBLIC_STAGES,
            'interviews' => $a->interviews->sortBy('meeting.starts_at')->map(fn ($i) => self::interview($i->setRelation('application', $a)))->values(),
            'offers' => $a->offers->whereNotNull('sent_at')->where('status', '!=', 'withdrawn')->map(self::offer(...))->values(),
            'messages' => $a->messages->sortBy('id')->map(fn ($m) => [...$m->only('id', 'from_office', 'body', 'created_at', 'read_at'), 'files' => $m->attachments->map->only('id', 'name')])->values(),
            // An answer to the offer comes first, so we know what the person means.
            'canWithdraw' => $a->isOpen() && ! $a->offers->contains(fn ($o) => in_array($o->status, ['sent', 'accepted'], true)),
        ]);
    }

    public function write(Request $request, int $application): RedirectResponse
    {
        $data = $request->validate(['body' => ['required', 'string', 'max:5000'], 'file' => ['nullable', 'file', 'mimes:pdf,doc,docx,jpg,jpeg,png', 'max:5120']]);
        $this->recruitment->write($this->find($request, $application), $data['body'], $request->file('file'), null);

        return back();
    }

    public function answer(Request $request, int $application, int $interview): RedirectResponse
    {
        $data = $request->validate(['answer' => ['required', Rule::in(Interview::ANSWERS)], 'note' => ['nullable', 'required_if:answer,other_time', 'string', 'max:1000']], ['note.required_if' => 'Write when you can come.']);
        $a = $this->find($request, $application);
        $i = $a->interviews()->with('meeting')->findOrFail($interview);

        if (! $a->isOpen() || $i->status !== 'planned' || $i->meeting->starts_at->isPast()) {
            throw ValidationException::withMessages(['answer' => 'This interview can no longer be answered.']);
        }

        $i->update(['candidate_answer' => $data['answer'], 'candidate_note' => $data['note'] ?? null, 'answered_at' => now()]);
        $words = ['yes' => 'will come to the interview', 'no' => 'cannot come to the interview', 'other_time' => 'asks for another time for the interview'][$data['answer']];
        $a->record("the candidate {$words}");
        $this->recruitment->tell($a, 'Answer about an interview', "The candidate {$words}, {$i->meeting->starts_at->format('j M Y H:i')}".(filled($data['note'] ?? null) ? ": {$data['note']}" : ''));

        return $this->done('Thank you. We have received your answer.');
    }

    public function withdraw(Request $request, int $application): RedirectResponse
    {
        $note = $request->validate(['note' => ['nullable', 'string', 'max:1000']])['note'] ?? null;
        $a = $this->find($request, $application);

        if ($a->offers()->where('status', 'sent')->exists()) {
            throw ValidationException::withMessages(['note' => 'There is a job offer for you. Please answer it first.']);
        }

        // An offer that nobody sent yet is a secret of the office, and of no use any more.
        $a->offers()->whereIn('status', ['pending', 'approved'])->get()->each(fn ($o) => $o->update(['status' => 'withdrawn', 'decided_at' => now()]));
        $this->recruitment->close($a, 'withdrawn', null, $note, null);
        $this->recruitment->tell($a, 'A candidate withdrew', (string) $note);

        return $this->done('Your application is withdrawn.');
    }

    /** Somebody else's application does not exist for this person. */
    private function find(Request $request, int $id): JobApplication
    {
        return $request->user('applicant')->applications()->with('vacancy')->findOrFail($id);
    }

    public static function summary(JobApplication $a): array
    {
        return [
            'id' => $a->id, 'status' => $a->publicStatus(), 'open' => $a->isOpen(), 'applied_at' => $a->created_at, 'unread' => $a->unread ?? 0,
            'job' => [...$a->vacancy->only('title', 'slug', 'location', 'type'), 'public' => (bool) $a->vacancy->published_at?->isPast()],
        ];
    }

    public static function interview(Interview $i): array
    {
        return [
            ...$i->only('id', 'kind', 'status', 'candidate_answer', 'candidate_note'), 'starts_at' => $i->meeting->starts_at, 'ends_at' => $i->meeting->ends_at, 'place' => $i->place(),
            'link' => $i->kind === 'video' ? $i->meeting->link : null, 'can_answer' => $i->status === 'planned' && $i->meeting->starts_at->isFuture() && $i->application->isOpen(),
        ];
    }

    public static function offer(JobOffer $o): array
    {
        return ['number' => $o->number, 'job_title' => $o->job_title, 'valid_until' => $o->valid_until->toDateString(), 'status' => $o->displayStatus(), 'url' => $o->publicUrl()];
    }
}
