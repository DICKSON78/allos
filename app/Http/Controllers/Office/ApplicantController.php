<?php

namespace App\Http\Controllers\Office;

use App\Http\Controllers\Controller;
use App\Models\Applicant;
use App\Models\JobApplication;
use App\Models\Setting;
use App\Models\Vacancy;
use App\Services\RecruitmentService;
use App\Support\AuditLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password as Broker;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Everybody with an account in the applicant portal, also those who did not apply for the job that is open now. */
class ApplicantController extends Controller
{
    public function index(Request $request): Response
    {
        $filter = $request->validate(['search' => ['nullable', 'string', 'max:100'], 'city' => ['nullable', 'string', 'max:100'], 'blocked' => ['nullable', 'boolean']]);
        $found = Applicant::query()
            ->when($filter['blocked'] ?? false, fn ($q) => $q->whereNotNull('blocked_at'), fn ($q) => $q->whereNull('blocked_at'))
            ->when($filter['city'] ?? null, fn ($q, $city) => $q->where('city', 'like', "%{$city}%"))
            // Each word has to be found somewhere: "laravel arusha". Lists are kept as JSON, which tells capitals apart.
            ->when($filter['search'] ?? null, function ($q, $search) {
                foreach (preg_split('/\s+/', trim($search)) as $word) {
                    $like = '%'.Str::lower($word).'%';
                    $q->where(fn ($q) => $q->where('name', 'like', $like)->orWhere('email', 'like', $like)->orWhere('phone', 'like', $like)->orWhere('headline', 'like', $like)->orWhere('city', 'like', $like)
                        ->orWhereRaw('LOWER(skills) LIKE ?', [$like])->orWhereRaw('LOWER(experience) LIKE ?', [$like])->orWhereRaw('LOWER(education) LIKE ?', [$like]));
                }
            });

        return Inertia::render('office/recruitment/applicants', [
            'applicants' => $found->withCount('applications')->with('cv:id,name,mime,size')->latest('id')->paginate(30)->withQueryString()
                ->through(fn ($a) => [...$a->only('id', 'name', 'email', 'phone', 'city', 'headline', 'applications_count', 'created_at', 'cv'), 'skills' => array_slice($a->skills ?? [], 0, 6)]),
            'filter' => ['search' => $filter['search'] ?? null, 'city' => $filter['city'] ?? null, 'blocked' => (bool) ($filter['blocked'] ?? false)],
        ]);
    }

    public function show(Applicant $applicant): Response
    {
        $applied = $applicant->applications()->with('vacancy:id,title')->latest('id')->get();

        return Inertia::render('office/recruitment/applicant', [
            'applicant' => [
                ...$applicant->only('id', 'name', 'email', 'phone', 'created_at', 'email_verified_at', 'blocked_at', 'job_alerts'), 'cv' => $applicant->cv?->only('id', 'name', 'mime', 'size'), 'profile' => $applicant->only(Applicant::PROFILE),
            ],
            'applications' => $applied->map(fn ($a) => [...$a->only('id', 'status', 'created_at'), 'vacancy' => $a->vacancy->title]),
            'vacancies' => Vacancy::open()->whereNotIn('id', $applied->pluck('vacancy_id'))->latest('id')->get(['id', 'title'])->map(fn ($v) => ['id' => $v->id, 'name' => $v->title]),
            'canMail' => Setting::canSendMail(),
        ]);
    }

    public function invite(Request $request, Applicant $applicant): RedirectResponse
    {
        abort_unless(Setting::canSendMail(), 409, 'Email is not set up yet. An administrator can do it under Settings.');
        $data = $request->validate(['vacancy_id' => ['required', Rule::in(Vacancy::open()->pluck('id'))], 'message' => ['nullable', 'string', 'max:3000']]);
        $vacancy = Vacancy::findOrFail($data['vacancy_id']);
        $applicant->mail("A job that may suit you: {$vacancy->title}", trim("Dear {$applicant->name},\n\nWe have seen your profile and would like to invite you to apply for the position of {$vacancy->title}.\n\n".($data['message'] ?? '')), 'See the job', url("/careers/{$vacancy->slug}"));

        return $this->done('Invitation sent.');
    }

    /** For somebody who does not get our emails. The office hands over the link after making sure who asks. */
    public function link(Applicant $applicant): RedirectResponse
    {
        abort_if($applicant->blocked_at !== null, 409, 'This account is blocked.');
        AuditLog::write('password_link', 'Applicant', $applicant->id, $applicant->name);
        Inertia::flash('link', $applicant->resetUrl(Broker::broker('applicants')->createToken($applicant)));

        return back();
    }

    public function block(Applicant $applicant): RedirectResponse
    {
        $applicant->update(['blocked_at' => $applicant->blocked_at ? null : now()]);

        return $this->done($applicant->blocked_at ? 'Account blocked. This person cannot sign in.' : 'Account opened again.');
    }

    /** When somebody asks us to delete everything. */
    public function destroy(Applicant $applicant, RecruitmentService $recruitment): RedirectResponse
    {
        $recruitment->forget($applicant);

        return $this->done('Account deleted.', '/office/applicants');
    }

    /** The conversation with one candidate, for the page of the application. */
    public function write(Request $request, JobApplication $candidate, RecruitmentService $recruitment): RedirectResponse
    {
        $data = $request->validate(['body' => ['required', 'string', 'max:5000'], 'file' => ['nullable', 'file', 'max:'.config('office.max_upload_kb')]]);
        abort_unless($candidate->applicant_id !== null, 409, 'This person has no account. Write an email instead.');
        $recruitment->write($candidate, $data['body'], $request->file('file'), $request->user());

        return back();
    }
}
