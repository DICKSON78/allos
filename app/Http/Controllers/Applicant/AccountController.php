<?php

namespace App\Http\Controllers\Applicant;

use App\Http\Controllers\Controller;
use App\Http\Middleware\EnsureApplicant;
use App\Models\Applicant;
use App\Services\RecruitmentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** What applicants decide about their account and their data. */
class AccountController extends Controller
{
    public function edit(Request $request): Response
    {
        $me = $request->user('applicant');

        return Inertia::render('applicant/settings', ['account' => [...$me->only('email', 'job_alerts', 'created_at'), 'verified' => $me->email_verified_at !== null]]);
    }

    public function alerts(Request $request): RedirectResponse
    {
        $request->user('applicant')->update($request->validate(['job_alerts' => ['required', 'boolean']]));

        return $this->done('Saved.');
    }

    public function email(Request $request): RedirectResponse
    {
        $me = $request->user('applicant');
        $request->merge(['email' => Str::lower(trim((string) $request->input('email')))]);
        $data = $request->validate(['email' => ['required', 'email', 'max:255', Rule::unique('applicants')->ignore($me->id)], 'current_password' => ['required', 'current_password:applicant']]);

        if ($data['email'] !== $me->email) {
            // The old address learns of it, in case somebody else did this.
            $me->mail('Your email address was changed', "Dear {$me->name},\n\nThe email address of your applicant account is now {$data['email']}. If this was not you, please answer this email.");
            $me->update(['email' => $data['email'], 'email_verified_at' => null]);
            $me->sendVerification();
        }

        return $this->done('Your email address is saved.');
    }

    public function password(Request $request): RedirectResponse
    {
        $me = $request->user('applicant');
        $data = $request->validate(['current_password' => ['required', 'current_password:applicant'], 'password' => ['required', 'confirmed', Applicant::passwordRule()]]);
        $me->update(['password' => $data['password'], 'remember_token' => Str::random(60)]);
        EnsureApplicant::remember($request, $me);
        $request->session()->regenerate();

        return $this->done('Your new password is saved. Other devices are signed out.');
    }

    /** Everything that the person gave us and that we wrote to them. */
    public function export(Request $request): JsonResponse
    {
        $me = $request->user('applicant');

        return response()->json([
            'account' => $me->only('name', 'email', 'email_verified_at', 'job_alerts', 'consented_at', 'created_at'), 'profile' => $me->only(Applicant::PROFILE),
            'applications' => $me->applications()->with('vacancy', 'offers', 'interviews.meeting.room', 'messages')->get()->map(fn ($a) => [
                ...ApplicationController::summary($a), 'message' => $a->message, 'answers' => $a->answers, 'profile' => $a->profile,
                'interviews' => $a->interviews->map(fn ($i) => ApplicationController::interview($i->setRelation('application', $a))),
                'messages' => $a->messages->map->only('from_office', 'body', 'created_at'),
            ]),
        ], 200, ['Content-Disposition' => 'attachment; filename="my-data.json"'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    public function destroy(Request $request, RecruitmentService $recruitment): RedirectResponse
    {
        $request->validate(['current_password' => ['required', 'current_password:applicant']]);
        $me = $request->user('applicant');
        Auth::guard('applicant')->logout();
        $request->session()->regenerate();
        $recruitment->forget($me);

        return $this->done('Your account and your data are deleted.', '/careers');
    }

    public function askStop(Request $request, Applicant $applicant): Response
    {
        return Inertia::render('applicant/stop-alerts', ['active' => $applicant->job_alerts, 'action' => $request->getRequestUri()]);
    }

    public function stop(Applicant $applicant): RedirectResponse
    {
        $applicant->update(['job_alerts' => false]);

        return back();
    }
}
