<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('horizon:snapshot')->everyFiveMinutes();

Schedule::command('sources:schedule')
    ->everyMinute()
    ->withoutOverlapping(5)
    ->onOneServer();

Schedule::command('ingestion:dispatch-pending-fetches')
    ->everyFiveMinutes()
    ->withoutOverlapping(5)
    ->onOneServer();

Schedule::command('ingestion:finalize-stuck-runs')
    ->everyTenMinutes()
    ->withoutOverlapping(10)
    ->onOneServer();

Schedule::command('ingestion:prune-raw')
    ->daily()
    ->withoutOverlapping(30)
    ->onOneServer();

Schedule::command('notifications:dispatch')
    ->everyMinute()
    ->withoutOverlapping(5)
    ->onOneServer();

Schedule::command('summaries:dispatch')
    ->everyFiveMinutes()
    ->withoutOverlapping(10)
    ->onOneServer();

Schedule::command('notifications:digest')
    ->hourly()
    ->withoutOverlapping(15)
    ->onOneServer();

// After the source runs of the hour: today so far, yesterday, and any day not built yet.
Schedule::command('analytics:build')
    ->hourlyAt(20)
    ->withoutOverlapping(15)
    ->onOneServer();

// Retention (docs/09, section 6): after the raw prune, before the working day.
Schedule::command('retention:purge')
    ->dailyAt('02:30')
    ->withoutOverlapping(30)
    ->onOneServer();

Schedule::command('queue:prune-failed --hours=720')
    ->daily()
    ->onOneServer();

// Only once a key is configured: an unencrypted backup is never written.
Schedule::command('backup:create')
    ->dailyAt('12:30')
    ->when(static fn (): bool => filled(config('sift.backup.key')))
    ->withoutOverlapping(60)
    ->onOneServer();
