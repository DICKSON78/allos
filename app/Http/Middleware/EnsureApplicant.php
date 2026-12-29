<?php

namespace App\Http\Middleware;

use App\Models\Applicant;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Lets only signed-in applicants through.
 *
 * It asks its own guard and never makes it the usual one, so the rest of the system does not mistake an applicant for a colleague.
 */
class EnsureApplicant
{
    private const KEY = 'applicant_password';

    public function handle(Request $request, Closure $next): Response
    {
        $guard = Auth::guard('applicant');
        /** @var Applicant|null $applicant */
        $applicant = $guard->user();

        // A new password ends the sessions that began with the old one.
        if ($applicant && ($applicant->blocked_at || $request->session()->get(self::KEY, self::mark($applicant)) !== self::mark($applicant))) {
            $guard->logout();
            $request->session()->forget(self::KEY);
            $applicant = null;
        }

        if (! $applicant) {
            $request->isMethod('GET') && $request->session()->put('applicant_next', $request->getRequestUri());

            return $request->expectsJson() && ! $request->hasHeader('X-Inertia') ? abort(401) : redirect('/applicant/login', 303);
        }

        self::remember($request, $applicant);

        $response = $next($request);
        $response->headers->add(['X-Robots-Tag' => 'noindex, nofollow', 'Cache-Control' => 'private, no-store']);

        return $response;
    }

    public static function remember(Request $request, Applicant $applicant): void
    {
        $request->session()->put(self::KEY, self::mark($applicant));
    }

    private static function mark(Applicant $applicant): string
    {
        return hash('sha256', $applicant->password);
    }
}
