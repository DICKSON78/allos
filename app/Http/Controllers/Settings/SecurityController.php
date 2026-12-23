<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\PasswordUpdateRequest;
use App\Http\Requests\Settings\TwoFactorAuthenticationRequest;
use App\Models\SignIn;
use App\Support\Access;
use App\Support\Device;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;
use Laravel\Fortify\Features;

class SecurityController extends Controller
{
    /** The first sign-in with a password that the office gave out. */
    public function first(Request $request): Response|RedirectResponse
    {
        return $request->user()->must_change_password
            ? Inertia::render('auth/new-password', ['email' => $request->user()->email, 'passwordRules' => Password::defaults()->toPasswordRulesString()])
            : redirect('/office');
    }

    public function storeFirst(Request $request): RedirectResponse
    {
        abort_unless($request->user()->must_change_password, 403);
        $data = $request->validate(['password' => ['required', 'confirmed', Password::defaults(), function ($key, $value, $fail) use ($request) {
            if (Hash::check($value, $request->user()->password)) {
                $fail('Choose a password that is different from the first one.');
            }
        }]]);
        $request->user()->update(['password' => $data['password'], 'must_change_password' => false]);
        $request->session()->regenerate();

        return redirect('/office');
    }

    /**
     * Show the user's security settings page.
     */
    public function edit(TwoFactorAuthenticationRequest $request): Response
    {
        $props = [
            'canManageTwoFactor' => Features::canManageTwoFactorAuthentication(),
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
            'mustHave' => Access::needsTwoFactor($request->user()),
            'sessions' => DB::table('sessions')->where('user_id', $request->user()->id)->where('last_activity', '>', now()->subMinutes(config('session.lifetime'))->unix())->latest('last_activity')->get()
                ->map(fn ($s) => ['id' => hash('sha256', $s->id), 'device' => Device::name($s->user_agent), 'ip' => $s->ip_address, 'at' => Date::createFromTimestamp($s->last_activity), 'here' => $s->id === $request->session()->getId()]),
            'history' => SignIn::where(['guard' => 'web', 'user_id' => $request->user()->id])->latest('id')->limit(20)->get(['id', 'result', 'device', 'ip', 'created_at']),
        ];

        if (Features::canManageTwoFactorAuthentication()) {
            $request->ensureStateIsValid();

            $props['twoFactorEnabled'] = $request->user()->hasEnabledTwoFactorAuthentication();
            $props['requiresConfirmation'] = Features::optionEnabled(Features::twoFactorAuthentication(), 'confirm');
        }

        return Inertia::render('settings/security', $props);
    }

    /**
     * Update the user's password.
     */
    public function update(PasswordUpdateRequest $request): RedirectResponse
    {
        $request->user()->update([
            'password' => $request->password, 'must_change_password' => false,
        ]);

        // Whoever knew the old password is out.
        $request->user()->endSessions($request->session()->getId());

        return $this->done('Password updated. Your other devices are signed out.');
    }

    /** Ends one session, or all of them except this one. */
    public function endSession(Request $request, ?string $session = null): RedirectResponse
    {
        $user = $request->user();

        if ($session === null) {
            $user->endSessions($request->session()->getId());

            return $this->done('Your other devices are signed out.');
        }

        // The page only knows a fingerprint, so an address can never take over a session.
        $id = DB::table('sessions')->where('user_id', $user->id)->pluck('id')->first(fn ($id) => hash_equals(hash('sha256', $id), $session)) ?? abort(404);
        DB::table('sessions')->where('id', $id)->delete();
        // "Remember me" would sign that device in again at once.
        $user->forceFill(['remember_token' => Str::random(60)])->save();

        return $this->done('Signed out.');
    }

    /** The page for people who have to use a code from the phone and did not set it up yet. */
    public function twoFactor(Request $request): Response
    {
        return Inertia::render('auth/two-factor-setup', ['enabled' => $request->user()->hasEnabledTwoFactorAuthentication()]);
    }
}
