<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('appointments:dispatch-reminders')->hourly();
Schedule::command('notifications:dispatch-reminders')->everyFifteenMinutes()->withoutOverlapping();
Schedule::command('subscriptions:send-renewal-reminders')->dailyAt('09:00')->withoutOverlapping();
Schedule::command('subscriptions:process-expiry')->hourly()->withoutOverlapping();
Schedule::command('sanctum:prune-expired --hours=24')->daily();

Schedule::command('data:prune')->dailyAt('03:15')->withoutOverlapping();
Schedule::command('auth:clear-resets')->daily();
Schedule::command('queue:prune-batches --hours=48')->daily();

Schedule::command('monitor:heartbeat')->everyMinute();
Schedule::command('monitor:check')->everyFiveMinutes()->withoutOverlapping();
