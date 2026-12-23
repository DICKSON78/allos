<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

/** Tells the browser what these pages may load, and that no other site may show them in a frame. */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        // The Vite server of a developer uses another address and inline scripts.
        $strict = ! Vite::isRunningHot();
        $strict && Vite::useCspNonce();
        $response = $next($request);
        $headers = [
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'SAMEORIGIN',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
            'Permissions-Policy' => 'camera=(self), microphone=(self), display-capture=(self), geolocation=(), payment=(), usb=()',
            'Cross-Origin-Opener-Policy' => 'same-origin',
        ];

        if ($request->isSecure()) {
            $headers['Strict-Transport-Security'] = 'max-age=31536000';
        }

        if ($strict) {
            $reverb = config('broadcasting.default') === 'reverb' ? config('broadcasting.connections.reverb.options') : null;
            $live = $reverb ? ($reverb['useTLS'] ?? false ? 'wss' : 'ws')."://{$reverb['host']}:{$reverb['port']}" : '';
            $headers['Content-Security-Policy'] = implode('; ', [
                "default-src 'self'", "script-src 'self' 'nonce-".Vite::cspNonce()."'", "style-src 'self' 'unsafe-inline'", "img-src 'self' data: blob:", "media-src 'self' blob:", "font-src 'self' data:",
                trim("connect-src 'self' {$live}"), "object-src 'none'", "base-uri 'self'", "form-action 'self'", "frame-ancestors 'self'",
            ]);
        }

        foreach ($headers as $name => $value) {
            // Pages behind a secret link set stricter rules of their own.
            $response->headers->has($name) || $response->headers->set($name, $value);
        }

        $response->headers->remove('X-Powered-By');

        return $response;
    }
}
