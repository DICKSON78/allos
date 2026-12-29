<?php

namespace App\Http\Controllers\Applicant;

use App\Http\Controllers\Controller;
use App\Http\Middleware\EnsureApplicant;
use App\Models\Applicant;
use App\Models\Setting;
use App\Models\Vacancy;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Password as Broker;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** The way in for applicants. The office has its own, which this one never mentions. */
class AuthController extends Controller
{
    public function login(Request $request): Response|RedirectResponse
    {
        return $this->page($request, 'login');
    }

    public function register(Request $request): Response|RedirectResponse
    {
        return $this->page($request, 'register');
    }

    public function signIn(Request $request): RedirectResponse
    {
        $data = $request->validate(['email' => ['required', 'string', 'max:255'], 'password' => ['required', 'string', 'max:255'], 'remember' => ['boolean']]);
        $guard = Auth::guard('applicant');
        $credentials = ['email' => Str::lower(trim($data['email'])), 'password' => $data['password']];

        if (! $guard->attemptWhen($credentials, fn (Applicant $a) => $a->blocked_at === null, $data['remember'] ?? false)) {
            throw ValidationException::withMessages(['email' => 'This email address and password do not belong together.']);
        }

        return $this->enter($request, $guard->user());
    }

    public function signUp(Request $request): RedirectResponse
    {
        $request->merge(['email' => Str::lower(trim((string) $request->input('email')))]);

        // Hidden from people; only programs fill it in.
        if ($request->filled('website')) {
            return $this->done('Your account is ready.', '/careers');
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'], 'email' => ['required', 'email', 'max:255', 'unique:applicants'], 'phone' => ['required', 'string', 'max:40'],
            'password' => ['required', 'confirmed', Applicant::passwordRule()], 'consent' => ['accepted'], 'job_alerts' => ['boolean'],
        ], ['email.unique' => 'There is an account with this address already. Sign in, or choose a new password.', 'consent.accepted' => 'We need your permission to keep your details.']);
        unset($data['consent']);
        $applicant = Applicant::create([...$data, 'consented_at' => now()]);
        $applicant->sendVerification();
        Auth::guard('applicant')->login($applicant);

        return $this->enter($request, $applicant);
    }

    public function signOut(Request $request): RedirectResponse
    {
        // Only this account leaves. A colleague may be signed in to the office in the same browser.
        Auth::guard('applicant')->logout();
        $request->session()->regenerate();
        $request->session()->regenerateToken();

        return redirect('/careers');
    }

    public function forgot(Request $request): Response
    {
        return Inertia::render('applicant/forgot-password', ['status' => $request->session()->get('status'), 'canMail' => Setting::canSendMail()]);
    }

    public function sendLink(Request $request): RedirectResponse
    {
        $data = $request->validate(['email' => ['required', 'email', 'max:255']]);
        Setting::canSendMail() && Broker::broker('applicants')->sendResetLink(['email' => Str::lower($data['email']), 'blocked_at' => null]);

        // The same answer for every address, so nobody can ask who has applied here.
        return back()->with('status', 'If this address has an account, a link is on its way to it.');
    }

    public function choose(Request $request, string $token): Response
    {
        return Inertia::render('applicant/reset-password', ['token' => $token, 'email' => (string) $request->query('email')]);
    }

    public function reset(Request $request): RedirectResponse
    {
        $data = $request->validate(['token' => ['required', 'string'], 'email' => ['required', 'email'], 'password' => ['required', 'confirmed', Applicant::passwordRule()]]);
        $status = Broker::broker('applicants')->reset(['blocked_at' => null, ...$data, 'email' => Str::lower($data['email']), 'password_confirmation' => $request->input('password_confirmation')], function (Applicant $applicant, string $password) {
            $applicant->update(['password' => $password, 'remember_token' => Str::random(60)]);
            event(new PasswordReset($applicant));
        });

        if ($status !== Broker::PASSWORD_RESET) {
            throw ValidationException::withMessages(['email' => 'This link is old or was used already. Ask for a new one.']);
        }

        return $this->done('Your new password is saved. Sign in with it.', '/applicant/login');
    }

    /** Only in the account itself: a stranger who used the address of somebody else gains nothing when that person opens the link. */
    public function verify(Request $request, int $applicant, string $hash): RedirectResponse
    {
        /** @var Applicant $me */
        $me = $request->user('applicant');
        abort_unless($me->id === $applicant && hash_equals(sha1($me->email), $hash), 403, 'This link belongs to another account or address.');

        if (! $me->email_verified_at) {
            $me->update(['email_verified_at' => now()]);
            $me->claimApplications();
        }

        return $this->done('Your email address is confirmed.', $request->session()->pull('applicant_after', '/applicant'));
    }

    public function resend(Request $request): RedirectResponse
    {
        $request->user('applicant')->sendVerification();

        return $this->done('We have sent you a new link.');
    }

    private function page(Request $request, string $name): Response|RedirectResponse
    {
        // From an advert: bring the person back to it.
        $job = Vacancy::open()->where('slug', (string) $request->query('job'))->first(['title', 'slug']);
        $job && $request->session()->put('applicant_next', "/careers/{$job->slug}#apply");

        if ($request->user('applicant')) {
            return redirect($request->session()->pull('applicant_next', '/applicant'));
        }

        return Inertia::render("applicant/{$name}", ['job' => $job?->only('title', 'slug')]);
    }

    private function enter(Request $request, Applicant $applicant): RedirectResponse
    {
        EnsureApplicant::remember($request, $applicant);
        $next = $request->session()->pull('applicant_next', '/applicant');

        // The advert waits until the address is confirmed.
        if ($applicant->mustVerify() && str_starts_with($next, '/careers/')) {
            $request->session()->put('applicant_after', $next);
        }

        return redirect($next);
    }
}
