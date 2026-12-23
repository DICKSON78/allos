<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('office:remind meetings')->everyMinute()->withoutOverlapping();
Schedule::command('office:chat')->everyMinute()->withoutOverlapping();
Schedule::command('office:remind daily')->weekdays()->at('08:00');
Schedule::command('office:repeat')->dailyAt('06:00')->withoutOverlapping();
