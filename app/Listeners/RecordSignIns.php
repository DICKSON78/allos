<?php

namespace App\Listeners;

use App\Models\SignIn;
use App\Models\User;
use App\Notifications\OfficeNotification;
use App\Services\LoginGuard;
use App\Support\Access;
use App\Support\Device;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Events\Dispatcher;
use Illuminate\Support\Str;
use Laravel\Fortify\Events\TwoFactorAuthenticationFailed;

/** Keeps the history of who came in, from where, and who tried. */
class RecordSignIns
{
    /** @return array<class-string, string> */
    public function subscribe(Dispatcher $events): array
    {
        return [Login::class => 'login', Failed::class => 'failed', Logout::class => 'logout', TwoFactorAuthenticationFailed::class => 'wrongCode', PasswordReset::class => 'reset'];
    }

    public function login(Login $event): void
    {
        $user = $event->user;
        $device = Device::name(request()->userAgent());
        $before = SignIn::where(['guard' => $event->guard, 'user_id' => $user->getAuthIdentifier(), 'result' => 'signed_in']);
        // The very first sign-in is not a surprise, a second browser may be.
        $new = $before->exists() && ! (clone $before)->where('device', $device)->exists();
        $this->add($event->guard, 'signed_in', $user);

        if ($user instanceof User) {
            LoginGuard::succeeded($user);
            LoginGuard::remember($user);

            if ($new) {
                $user->notify(new OfficeNotification('New sign-in to your account', "{$device}, address ".request()->ip().'. Was it not you? Change your password and end the other sessions.', '/settings/security', mail: true));
            }

            // They typed the password a moment ago, so setting up the phone does not ask for it again.
            if (! $user->hasEnabledTwoFactorAuthentication() && request()->hasSession() && Access::needsTwoFactor($user)) {
                request()->session()->put('auth.password_confirmed_at', now()->unix());
            }
        }
    }

    public function failed(Failed $event): void
    {
        $email = (string) ($event->credentials['email'] ?? '');
        // The sign-in page does not say whose account it was.
        $user = $event->user ?? ($event->guard === 'web' ? User::firstWhere('email', Str::lower($email)) : null);
        $this->add($event->guard, 'wrong_password', $user, $email);

        if ($event->guard === 'web') {
            LoginGuard::failed($email, $user instanceof User ? $user : null);
        }
    }

    public function logout(Logout $event): void
    {
        $event->user && $this->add($event->guard, 'signed_out', $event->user);
    }

    public function wrongCode(TwoFactorAuthenticationFailed $event): void
    {
        $this->add('web', 'wrong_code', $event->user);
        LoginGuard::failed($event->user->email, $event->user);
    }

    public function reset(PasswordReset $event): void
    {
        $this->add($event->user instanceof User ? 'web' : Str::snake(class_basename($event->user)), 'password_reset', $event->user);
        $event->user instanceof User && LoginGuard::freed($event->user);
    }

    private function add(string $guard, string $result, ?Authenticatable $user, string $email = ''): void
    {
        SignIn::create([
            'guard' => $guard, 'user_id' => $user?->getAuthIdentifier(), 'email' => Str::limit($user->email ?? Str::lower($email), 250), 'result' => $result,
            'ip' => request()->ip(), 'device' => Device::name(request()->userAgent()), 'created_at' => now(),
        ]);
    }
}
