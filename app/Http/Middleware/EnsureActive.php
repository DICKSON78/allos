<?php

namespace App\Http\Middleware;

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

        Cache::put("seen:{$user->id}", true, now()->addMinutes(10));

        return $next($request);
    }
}
