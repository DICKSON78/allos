<?php

namespace App\Http\Middleware;

use App\Support\Access;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Keeps people out of modules that were closed for them. What they may do inside is checked by each route. */
class EnsureModule
{
    public function handle(Request $request, Closure $next): Response
    {
        $needed = Access::needed((string) $request->segment(2));
        // Everybody may read their own file, and set when they want to be left alone.
        $own = $request->segment(2) === 'people' && $request->segment(3) === (string) $request->user()->id
            || $request->is('office/chat/status', 'office/chat/quiet');

        abort_if($needed && ! $own && ! $request->user()->can($needed), 403, 'This module is not open for you. Ask an administrator.');

        return $next($request);
    }
}
