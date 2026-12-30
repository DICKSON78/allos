<?php

use App\Http\Controllers\WebhookController;
use App\Http\Middleware\EnsureActive;
use App\Http\Middleware\EnsureApplicant;
use App\Http\Middleware\EnsureModule;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\SecurityHeaders;
use App\Models\ErrorReport;
use App\Services\LoginGuard;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function () {
            Route::middleware(['web', 'auth', 'active', 'module'])->prefix('office')->name('office.')->group(__DIR__.'/../routes/office.php');
            // Other apps post here with the secret in the address, without a session.
            Route::post('hooks/{token}', WebhookController::class)->middleware('throttle:hooks');
        },
    )
    ->withBroadcasting(__DIR__.'/../routes/channels.php', ['middleware' => ['web', 'auth', 'active']])
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias(['active' => EnsureActive::class, 'applicant' => EnsureApplicant::class, 'module' => EnsureModule::class]);

        // Strangers do not learn from an office address where the sign-in page is.
        $middleware->redirectGuestsTo(fn (Request $request) => LoginGuard::knows($request) ? route('login') : abort(404));
        // Mail programs post here themselves when somebody presses their own button to unsubscribe.
        $middleware->preventRequestForgery(except: ['unsubscribe/*']);
        $middleware->append(SecurityHeaders::class);
        $middleware->web(append: [
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // A signature may carry the password that unlocks it.
        $exceptions->dontFlash(['signature']);
        // Nothing may go wrong while writing down what went wrong.
        $exceptions->report(function (Throwable $e) {
            try {
                ErrorReport::fromException($e);
            } catch (Throwable) {
            }
        });
        $exceptions->respond(function (Response $response, Throwable $e, Request $request) {
            $status = $response->getStatusCode();
            $web = $request->hasSession() && ! ($request->expectsJson() && ! $request->hasHeader('X-Inertia'));

            if (! $web || ! in_array($status, [403, 404, 409, 419, 422, 429], true) || $response instanceof RedirectResponse) {
                return $response;
            }

            $message = $status === 419 ? 'The page was open for too long. Try again.' : ($status === 429 ? 'Too many tries. Wait a little and try again.' : ($e instanceof HttpExceptionInterface ? $e->getMessage() : ''));

            // After a button the person stays on the page and reads why it did not work.
            if ($request->hasHeader('X-Inertia') && ! $request->isMethod('GET')) {
                Inertia::flash('toast', ['type' => 'error', 'message' => $message ?: 'That did not work.']);

                return back(303);
            }

            // The sign-in check and missing records stop a request before the page gets its usual data.
            if (Inertia::getShared('auth') === null) {
                Inertia::share(app(HandleInertiaRequests::class)->share($request));
            }

            return Inertia::render('site/error', ['status' => $status, 'message' => $status === 404 ? '' : $message, 'office' => $request->user() && $request->is('office', 'office/*', 'settings/*')])->toResponse($request)->setStatusCode($status);
        });
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
