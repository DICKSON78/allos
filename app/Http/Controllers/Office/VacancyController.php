<?php

namespace App\Http\Controllers\Office;

use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\Interview;
use App\Models\JobApplication;
use App\Models\Setting;
use App\Models\User;
use App\Models\Vacancy;
use App\Services\RecruitmentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class VacancyController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('office/recruitment/vacancies', [
            'vacancies' => Vacancy::with('owner:id,name')->withCount(['applications', 'applications as open_count' => fn ($q) => $q->open(), 'applications as new_count' => fn ($q) => $q->where('status', 'received'), 'applications as hired_count' => fn ($q) => $q->where('status', 'hired')])
                ->latest('id')->get()->map($this->summary(...)),
            'interviews' => Interview::where('status', 'planned')->whereHas('meeting', fn ($q) => $q->whereBetween('starts_at', [now(), now()->addWeek()]))->count(),
            ...$this->choices(),
        ]);
    }

    public function show(Request $request, Vacancy $vacancy): Response
    {
        $user = $request->user();
        $vacancy->load('owner:id,name')->loadCount(['applications', 'applications as hired_count' => fn ($q) => $q->where('status', 'hired')]);
        $candidates = $vacancy->applications()->with('interviews.meeting.attendees:id,name', 'interviews.scorecards')
            ->with(['offers' => fn ($q) => $q->select('id', 'job_application_id', 'status', 'valid_until')->latest('id')])->with('assessment:id,job_application_id,result')->oldest('stage_at')->orderBy('id')->limit(2000)->get();

        return Inertia::render('office/recruitment/vacancy', [
            'vacancy' => $this->summary($vacancy),
            'candidates' => $candidates->map(fn ($a) => [
                ...$a->only('id', 'name', 'email', 'phone', 'status', 'source', 'closed_reason', 'stage_at', 'created_at'),
                'rating' => self::rating($a, $user), 'offer' => $a->offers->first()?->displayStatus(),
                'assessment' => $a->assessment ? ($a->assessment->result ?? 'assessing') : null,
                'next' => $a->interviews->where('status', 'planned')->pluck('meeting.starts_at')->filter(fn ($d) => $d->isFuture())->min(),
            ]),
            'canMail' => Setting::canSendMail(), 'departments' => Department::orderBy('name')->get(['id', 'name']), 'users' => User::options(),
            'departmentId' => Department::where('name', $vacancy->department)->value('id'), 'passMark' => config('office.recruitment.pass_mark'),
            ...$this->choices(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $vacancy = Vacancy::create([...$data, 'slug' => Vacancy::freeSlug($data['title'])]);

        return $this->done('Vacancy saved.', "/office/vacancies/{$vacancy->id}");
    }

    public function update(Request $request, Vacancy $vacancy): RedirectResponse
    {
        $vacancy->update($this->validated($request, $vacancy));

        return $this->done('Vacancy saved.');
    }

    /** What applicants are asked. Answers that were given keep the words of their question. */
    public function questions(Request $request, Vacancy $vacancy): RedirectResponse
    {
        $list = $request->validate([
            'questions' => ['array', 'max:15'], 'questions.*.text' => ['required', 'string', 'max:300', 'distinct'], 'questions.*.kind' => ['required', Rule::in(Vacancy::QUESTIONS)],
            'questions.*.required' => ['boolean'], 'questions.*.options' => ['required_if:questions.*.kind,choice', 'array', 'max:12'], 'questions.*.options.*' => ['required', 'string', 'max:120'],
        ], ['questions.*.options.required_if' => 'Write at least two choices.', 'questions.*.text.distinct' => 'This question is there twice.'], ['questions.*.text' => 'question', 'questions.*.options.*' => 'choice'])['questions'] ?? [];
        $questions = [];

        foreach ($list as $i => $q) {
            $options = $q['kind'] === 'choice' ? array_values(array_unique(array_map(trim(...), $q['options'] ?? []))) : [];

            if ($q['kind'] === 'choice' && count($options) < 2) {
                throw ValidationException::withMessages(["questions.{$i}.options" => 'Write at least two choices.']);
            }

            $questions[] = ['text' => trim($q['text']), 'kind' => $q['kind'], 'required' => (bool) ($q['required'] ?? false), 'options' => $options];
        }

        $vacancy->update(['questions' => $questions ?: null]);

        return $this->done('Questions saved.');
    }

    /** Stops the search, or starts it again. */
    public function toggle(Vacancy $vacancy): RedirectResponse
    {
        $vacancy->update(['closed_at' => $vacancy->closed_at ? null : now()]);

        return $this->done($vacancy->closed_at ? 'Vacancy closed. The advert is no longer on the website.' : 'Vacancy opened again.');
    }

    /** Usually after somebody was chosen: one answer for all who are still waiting. */
    public function rejectRest(Request $request, Vacancy $vacancy, RecruitmentService $recruitment): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', Rule::in(JobApplication::REASONS)], 'email' => ['boolean']]);
        $waiting = $vacancy->applications()->open()->whereDoesntHave('offers', fn ($q) => $q->whereIn('status', ['pending', 'approved', 'sent', 'accepted']))->with('vacancy')->get();
        DB::transaction(function () use ($waiting, $data, $request, $recruitment) {
            foreach ($waiting as $application) {
                $recruitment->close($application, 'rejected', $data['reason'], null, $request->user());

                if ($data['email'] ?? false) {
                    $recruitment->email($application, 'rejected');
                }
            }
        });

        return $this->done("{$waiting->count()} candidates rejected.");
    }

    public function destroy(Vacancy $vacancy, RecruitmentService $recruitment): RedirectResponse
    {
        DB::transaction(function () use ($vacancy, $recruitment) {
            $vacancy->applications->each($recruitment->delete(...));
            $vacancy->delete();
        });

        return $this->done('Vacancy deleted.', '/office/vacancies');
    }

    /** The average of all points, unless this person still has to give their own. */
    public static function rating(JobApplication $application, User $user): ?float
    {
        $cards = collect();

        foreach ($application->interviews as $interview) {
            $shown = $interview->cardsFor($user);

            if ($shown->count() < $interview->scorecards->count()) {
                return null;
            }

            $cards = $cards->concat($shown);
        }

        $points = $cards->flatMap(fn ($c) => array_values($c->scores));

        return $points->isEmpty() ? null : round($points->avg(), 1);
    }

    private function summary(Vacancy $v): array
    {
        return [...$v->toArray(), 'criteria' => $v->criteria(), 'questions' => $v->questions ?? [], 'published' => $v->published_at !== null, 'display_status' => $v->displayStatus()];
    }

    /** @return array<string, mixed> */
    private function choices(): array
    {
        return [
            'types' => Vacancy::TYPES, 'kinds' => Vacancy::QUESTIONS, 'defaults' => config('office.recruitment.criteria'), 'reasons' => JobApplication::REASONS, 'sources' => JobApplication::SOURCES,
            'recruiters' => User::active()->permission('careers.manage')->orderBy('name')->get(['id', 'name'])->map->only('id', 'name')->values(),
        ];
    }

    private function validated(Request $request, ?Vacancy $vacancy = null): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'], 'department' => ['nullable', 'string', 'max:255'], 'location' => ['required', 'string', 'max:255'],
            'type' => ['required', Rule::in(Vacancy::TYPES)], 'summary' => ['nullable', 'string', 'max:300'], 'body' => ['required', 'string', 'max:50000'],
            'closes_on' => ['nullable', 'date'], 'published' => ['boolean'], 'openings' => ['nullable', 'integer', 'min:1', 'max:500'],
            'owner_id' => ['nullable', $this->activeUser()], 'criteria' => ['nullable', 'string', 'max:2000'],
        ]);
        $published = $data['published'] ?? false;
        unset($data['published']);
        // One on each line.
        $criteria = collect(preg_split('/\R/', $data['criteria'] ?? ''))->map(fn ($c) => mb_substr(trim($c), 0, 80))->filter()->unique()->take(12)->values()->all();

        return [...$data, 'openings' => $data['openings'] ?? $vacancy?->openings ?? 1, 'criteria' => $criteria ?: null, 'published_at' => $published ? ($vacancy?->published_at ?? now()) : null];
    }
}
