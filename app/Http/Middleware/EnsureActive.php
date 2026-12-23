<?php

namespace App\Http\Middleware;

use App\Support\Access;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

/** Ends the session of a deactivated account and remembers when active people were last seen. */
class EnsureActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user?->deactivated_at !== null) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();

            return $request->expectsJson() ? abort(401) : redirect()->route('login');
        }

        // Somebody else knows the first password, so nothing opens before it is replaced.
        if ($user->must_change_password && ! $request->is('new-password')) {
            return $request->expectsJson() ? abort(403, 'Choose your own password first.') : redirect('/new-password');
        }

        // The company may ask for a code from the phone. Until that is set up, only the page for it opens.
        if (! $request->is('new-password', 'two-factor') && ! $user->hasEnabledTwoFactorAuthentication() && Access::needsTwoFactor($user)) {
            return $request->expectsJson() ? abort(403, 'Set up sign-in with your phone first.') : redirect('/two-factor');
        }

        Cache::put("seen:{$user->id}", true, now()->addMinutes(10));

        return $next($request);
    }
}
