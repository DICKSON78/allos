<?php

namespace App\Http\Controllers\Office;

use App\Http\Controllers\Controller;
use App\Mail\CandidateMail;
use App\Models\ApplicationNote;
use App\Models\Department;
use App\Models\Interview;
use App\Models\JobApplication;
use App\Models\PayProfile;
use App\Models\Room;
use App\Models\Setting;
use App\Models\User;
use App\Models\Vacancy;
use App\Services\EmployeeService;
use App\Services\RecruitmentService;
use App\Support\Access;
use App\Support\Csv;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

class CandidateController extends Controller
{
    public function __construct(private RecruitmentService $recruitment) {}

    public function index(Request $request): Response
    {
        $filter = $this->filter($request);

        return Inertia::render('office/recruitment/candidates', [
            'candidates' => $this->found($filter)->with('vacancy:id,title', 'cv:id,name,mime,size')->latest('id')->paginate(30)->withQueryString(),
            'filter' => $filter, ...$this->choices(),
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        return Csv::download('candidates-'.today()->toDateString(), ['Name', 'Email', 'Phone', 'Vacancy', 'Source', 'Referred by', 'Status', 'Reason', 'Applied', 'Closed'],
            $this->found($this->filter($request))->with('vacancy:id,title')->orderBy('id')->lazy()->map(fn ($a) => [$a->name, $a->email, $a->phone, $a->vacancy->title, $a->source, $a->referred_by, $a->status, $a->closed_reason, $a->created_at->toDateString(), $a->closed_at?->toDateString()]));
    }

    public function show(Request $request, JobApplication $candidate): Response
    {
        $user = $request->user();
        $pay = $user->can('payroll.view');
        $candidate->load('vacancy', 'cv:id,name,mime,size', 'attachments.user:id,name', 'user:id,name', 'interviews.meeting.room:id,name', 'interviews.meeting.attendees:id,name', 'interviews.scorecards.user:id,name');
        $offers = $candidate->offers()->with('department:id,name')->latest('id')->get();
        // Whoever opens the page has seen what the candidate wrote.
        $messages = $candidate->messages()->with('user:id,name', 'attachments:id,attachable_id,attachable_type,name,mime,size')->oldest('id')->get();
        $candidate->messages()->where('from_office', false)->whereNull('read_at')->update(['read_at' => now()]);
        $assessment = $candidate->assessment()->with('department:id,name,lead_id', 'department.lead:id,name', 'assessor:id,name', 'submitter:id,name', 'attachments')->first();

        return Inertia::render('office/recruitment/candidate', [
            'candidate' => [
                ...$candidate->only('id', 'vacancy_id', 'name', 'email', 'phone', 'message', 'status', 'source', 'referred_by', 'stage_at', 'created_at', 'closed_at', 'closed_reason', 'closed_note', 'cv', 'attachments', 'user', 'applicant_id', 'answers', 'profile'),
                'vacancy' => [...$candidate->vacancy->only('id', 'title', 'type', 'location'), 'display_status' => $candidate->vacancy->displayStatus(), 'criteria' => $candidate->vacancy->criteria()],
                'rating' => VacancyController::rating($candidate, $user), 'interviewed' => $candidate->interviews->contains(fn ($i) => $i->status === 'held' || $i->scorecards->isNotEmpty()),
            ],
            'interviews' => $candidate->interviews->sortBy('meeting.starts_at')->values()->map(fn ($i) => InterviewController::summary($i, $user)),
            // Pay is for those who see salaries anyway. The others only learn how far it is.
            'offers' => $offers->map(fn ($o) => [...$o->only($pay ? ['id', 'number', 'job_title', 'salary'] : ['id', 'number', 'job_title']), 'starts_on' => $o->starts_on->toDateString(), 'display_status' => $o->displayStatus()]),
            'canOffer' => $pay && $candidate->isOpen() && ! $candidate->offers()->live()->exists(),
            'offerStart' => $pay ? OfferController::start($candidate) : null,
            'messages' => $messages->map(fn ($m) => $m->only('id', 'from_office', 'body', 'user', 'created_at', 'read_at', 'attachments')),
            'notes' => $candidate->notes()->with('user:id,name')->latest('id')->get(),
            'activities' => $candidate->activities()->with('user:id,name')->latest('id')->limit(100)->get(),
            'others' => JobApplication::with('vacancy:id,title')->whereKeyNot($candidate->id)->where(fn ($q) => $q->where('email', $candidate->email)->orWhere('phone', $candidate->phone))->latest('id')->limit(10)->get(['id', 'vacancy_id', 'name', 'status', 'created_at']),
            'assessment' => $assessment ? AssessmentController::summary($assessment, $user) : null,
            'passMark' => config('office.recruitment.pass_mark'),
            'emails' => collect(['interview', 'more', 'rejected'])->mapWithKeys(fn ($k) => [$k => RecruitmentService::text($k, $candidate)]),
            'canMail' => Setting::canSendMail(), 'kinds' => Interview::KINDS, 'contracts' => PayProfile::CONTRACTS, 'roles' => Access::roles(),
            'users' => User::options(), 'rooms' => Room::orderBy('name')->get(['id', 'name']), 'departments' => Department::orderBy('name')->get(['id', 'name']),
            'departmentId' => Department::where('name', $candidate->vacancy->department)->value('id'),
            ...$this->choices(),
        ]);
    }

    /** Somebody who applied by email, on paper or through a colleague. */
    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $candidate = DB::transaction(function () use ($data, $request) {
            $candidate = JobApplication::create([...$data, 'status' => 'received', 'stage_at' => now()]);
            $this->keepCv($request, $candidate);
            $candidate->record('added the candidate');

            return $candidate;
        });

        return $this->done('Candidate added.', "/office/candidates/{$candidate->id}");
    }

    public function update(Request $request, JobApplication $candidate): RedirectResponse
    {
        $data = $this->validated($request, $candidate);
        DB::transaction(function () use ($candidate, $data, $request) {
            if ($candidate->status === 'hired' && $data['vacancy_id'] !== $candidate->vacancy_id) {
                throw ValidationException::withMessages(['vacancy_id' => 'This candidate is already hired for the vacancy.']);
            }

            $moved = $data['vacancy_id'] !== $candidate->vacancy_id;
            $candidate->update($data);
            $this->keepCv($request, $candidate);
            $candidate->record($moved ? 'moved the candidate to '.$candidate->vacancy()->value('title') : 'changed the details');
        });

        return $this->done('Candidate updated.');
    }

    public function destroy(JobApplication $candidate): RedirectResponse
    {
        $this->recruitment->delete($candidate);

        return $this->done('Candidate deleted.', "/office/vacancies/{$candidate->vacancy_id}");
    }

    public function move(Request $request, JobApplication $candidate): RedirectResponse
    {
        $this->recruitment->move($candidate, $request->validate(['status' => ['required', Rule::in(JobApplication::STAGES)]])['status']);

        return back();
    }

    public function reject(Request $request, JobApplication $candidate): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', Rule::in(JobApplication::REASONS)], 'note' => ['nullable', 'string', 'max:1000'], 'email' => ['boolean']]);
        $this->recruitment->close($candidate, 'rejected', $data['reason'], $data['note'] ?? null, $request->user());

        if ($data['email'] ?? false) {
            $this->recruitment->email($candidate, 'rejected');
        }

        return $this->done('Candidate rejected.');
    }

    public function withdraw(Request $request, JobApplication $candidate): RedirectResponse
    {
        $this->recruitment->close($candidate, 'withdrawn', null, $request->validate(['note' => ['nullable', 'string', 'max:1000']])['note'] ?? null, $request->user());

        return $this->done('Saved.');
    }

    /** Hires the candidate and opens the account at once. The department must have passed the candidate before. */
    public function employ(Request $request, JobApplication $candidate, EmployeeService $employees): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->canAny(['people.manage', 'users.manage']), 403);
        $access = $user->can('users.manage');
        $offer = $candidate->offers()->where('status', 'accepted')->latest('id')->first();
        // What was agreed in a signed offer is not typed again.
        $pays = ! $offer && $user->can('payroll.manage');
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'], 'email' => ['required', 'email', 'max:255', Rule::unique('users')], 'phone' => ['nullable', 'string', 'max:40'],
            'job_title' => ['required', 'string', 'max:255'], 'department_id' => ['nullable', 'exists:departments,id'],
            ...($access ? ['role' => ['required', Rule::in(Access::roles())]] : []),
            ...($offer ? [] : ['started_on' => ['required', 'date']]),
            ...($pays ? ['contract_type' => ['required', Rule::in(PayProfile::CONTRACTS)], 'contract_ends_on' => ['nullable', 'date', 'required_if:contract_type,fixed_term', 'after:started_on'], 'salary' => ['nullable']] : []),
        ], ['contract_ends_on.required_if' => 'A fixed-term contract needs a last day.']);
        $contract = $pays ? ['type' => $data['contract_type'], 'ends_on' => $data['contract_ends_on'] ?? null, 'salary' => filled($data['salary'] ?? null) ? $this->money($data['salary'], 'TZS', 'salary') : null] : null;
        $role = $access ? $data['role'] : null;
        unset($data['role'], $data['contract_type'], $data['contract_ends_on'], $data['salary']);
        $made = DB::transaction(function () use ($candidate, $employees, $user, $data, $role, $contract) {
            $this->recruitment->hire($candidate);
            $made = $employees->create($user, $data, $role);
            $this->recruitment->join($candidate, $made['user'], $user, $contract);

            return $made;
        });
        Inertia::flash('accounts', [$made['account']]);

        return $this->done('Employee created.');
    }

    public function email(Request $request, JobApplication $candidate): RedirectResponse
    {
        $data = $request->validate(['subject' => ['required', 'string', 'max:255'], 'body' => ['required', 'string', 'max:10000']]);

        if (! Setting::canSendMail()) {
            throw ValidationException::withMessages(['subject' => 'Email is not set up yet. An administrator can do it under Settings.']);
        }

        try {
            Mail::to($candidate->email)->send(new CandidateMail($data['subject'], $data['body']));
        } catch (TransportExceptionInterface $e) {
            report($e);

            throw ValidationException::withMessages(['subject' => 'The email could not be sent. Check the mail settings and try again.']);
        }

        $candidate->record("emailed: {$data['subject']}");

        return $this->done('Email sent.');
    }

    public function storeNote(Request $request, JobApplication $candidate): RedirectResponse
    {
        $candidate->notes()->create([...$request->validate(['body' => ['required', 'string', 'max:5000']]), 'user_id' => $request->user()->id]);

        return $this->done('Note added.');
    }

    public function updateNote(Request $request, ApplicationNote $note): RedirectResponse
    {
        abort_unless($note->user_id === $request->user()->id, 403);
        $note->update($request->validate(['body' => ['required', 'string', 'max:5000']]));

        return $this->done('Note updated.');
    }

    public function destroyNote(Request $request, ApplicationNote $note): RedirectResponse
    {
        abort_unless($note->user_id === $request->user()->id, 403);
        $note->delete();

        return $this->done('Note deleted.');
    }

    public function attach(Request $request, JobApplication $candidate): RedirectResponse
    {
        $candidate->attach($request->validate(['file' => ['required', 'file', 'max:'.config('office.max_upload_kb')]])['file'], $request->user()->id);

        return $this->done('File added.');
    }

    public function detach(JobApplication $candidate, int $file): RedirectResponse
    {
        AttachmentController::remove($candidate->attachments()->findOrFail($file));

        return $this->done('File removed.');
    }

    private function keepCv(Request $request, JobApplication $candidate): void
    {
        if ($request->hasFile('cv')) {
            $candidate->update(['cv_id' => $candidate->attach($request->file('cv'), $request->user()->id)->id]);
        }
    }

    /** @return array{status: ?string, vacancy: ?int, search: ?string} */
    private function filter(Request $request): array
    {
        $data = $request->validate(['status' => ['nullable', Rule::in(JobApplication::STATUSES)], 'vacancy' => ['nullable', 'integer'], 'search' => ['nullable', 'string', 'max:100']]);

        return ['status' => $data['status'] ?? null, 'vacancy' => isset($data['vacancy']) ? (int) $data['vacancy'] : null, 'search' => $data['search'] ?? null];
    }

    /** @return Builder<JobApplication> */
    private function found(array $filter): Builder
    {
        return JobApplication::query()
            ->when($filter['status'], fn ($q, $status) => $q->where('status', $status))
            ->when($filter['vacancy'], fn ($q, $id) => $q->where('vacancy_id', $id))
            ->when($filter['search'], fn ($q, $s) => $q->where(fn ($o) => $o->where('name', 'like', "%{$s}%")->orWhere('email', 'like', "%{$s}%")->orWhere('phone', 'like', "%{$s}%")));
    }

    /** @return array<string, mixed> */
    private function choices(): array
    {
        return ['vacancies' => Vacancy::latest('id')->get(['id', 'title'])->map(fn ($v) => ['id' => $v->id, 'name' => $v->title]), 'statuses' => JobApplication::STATUSES, 'sources' => JobApplication::SOURCES, 'reasons' => JobApplication::REASONS];
    }

    private function validated(Request $request, ?JobApplication $candidate = null): array
    {
        $data = $request->validate([
            'vacancy_id' => ['required', 'exists:vacancies,id'], 'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('job_applications')->where('vacancy_id', $request->input('vacancy_id'))->ignore($candidate)],
            'phone' => ['required', 'string', 'max:40'], 'source' => ['required', Rule::in(JobApplication::SOURCES)], 'referred_by' => ['nullable', 'string', 'max:255'],
            'message' => ['nullable', 'string', 'max:5000'], 'cv' => ['nullable', 'file', 'mimes:pdf,doc,docx', 'max:'.config('office.max_upload_kb')],
        ], ['email.unique' => 'There is already an application for this vacancy with this email address.']);
        unset($data['cv']);

        return [...$data, 'vacancy_id' => (int) $data['vacancy_id']];
    }
}
