<?php

namespace App\Providers;

use App\Listeners\RecordSignIns;
use App\Models\Setting;
use App\Support\AuditLog;
use App\Support\PollBroadcaster;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->resolving('mail.manager', fn () => rescue(Setting::applyMail(...)));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        // Every write goes through validated or hand-built arrays, never $request->all().
        Model::unguard();
        Model::preventLazyLoading(! app()->isProduction());

        Broadcast::extend('poll', fn () => new PollBroadcaster);
        Event::subscribe(RecordSignIns::class);
        Event::listen(['eloquent.created: *', 'eloquent.updated: *', 'eloquent.deleted: *'], fn (string $event, array $models) => AuditLog::record(Str::between($event, 'eloquent.', ':'), $models[0]));

        RateLimiter::for('contact', fn (Request $request) => [
            Limit::perMinute(3)->by($request->ip()),
            Limit::perDay(20)->by($request->ip()),
        ]);
        RateLimiter::for('apply', fn (Request $request) => Limit::perHour(10)->by($request->ip()));
        RateLimiter::for('errors', fn (Request $request) => Limit::perMinute(5)->by($request->ip()));
        RateLimiter::for('hooks', fn (Request $request) => [Limit::perMinute(60)->by($request->route('token')), Limit::perMinute(120)->by($request->ip())]);
        RateLimiter::for('chat', fn (Request $request) => Limit::perMinute(60)->by($request->user()?->id));

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
