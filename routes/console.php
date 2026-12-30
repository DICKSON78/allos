<?php

use App\Models\Audit;
use App\Models\ErrorReport;
use App\Models\LoginBlock;
use App\Models\SignIn;
use App\Services\HealthService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('office:remind meetings')->everyMinute()->withoutOverlapping();
Schedule::command('office:chat')->everyMinute()->withoutOverlapping();
Schedule::command('office:support')->everyMinute()->withoutOverlapping(10);
Schedule::command('office:support --mailbox')->everyMinute()->withoutOverlapping(10)->runInBackground();
Schedule::command('office:crm')->everyMinute()->withoutOverlapping(15)->runInBackground();
Schedule::command('office:crm --mailbox')->everyMinute()->withoutOverlapping(10)->runInBackground();
Schedule::command('office:crm --score')->dailyAt('05:00');
Schedule::command('office:remind daily')->weekdays()->at('08:00');
Schedule::command('office:repeat')->dailyAt('06:00')->withoutOverlapping();
// Looks every half hour, so a computer that was off at night makes its backup in the morning.
Schedule::command('office:backup --due')->everyThirtyMinutes()->withoutOverlapping(120)->runInBackground();
Schedule::command('office:backup --check')->weeklyOn(1, '12:15')->withoutOverlapping(120)->runInBackground();
Schedule::call(HealthService::beat(...))->everyMinute()->name('heartbeat');
Schedule::call(function () {
    Audit::where('created_at', '<', now()->subMonths(config('office.keep.audits')))->toBase()->delete();
    SignIn::where('created_at', '<', now()->subMonths(config('office.keep.sign_ins')))->delete();
    LoginBlock::where('created_at', '<', now()->subMonths(config('office.keep.sign_ins')))->whereNotNull('until')->delete();
    ErrorReport::whereNotNull('resolved_at')->where('last_at', '<', now()->subMonths(config('office.keep.errors')))->delete();
})->dailyAt('03:30')->name('old logs');
