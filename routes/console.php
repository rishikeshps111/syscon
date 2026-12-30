<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Storage;

Artisan::command('attendance-consolidate:cleanup-previews', function () {
    $disk = Storage::disk('local');
    foreach ($disk->files('attendance-consolidate/pending') as $path) {
        if ($disk->lastModified($path) < now()->subDay()->timestamp) {
            $disk->delete($path);
        }
    }
})->purpose('Remove expired attendance consolidate uploads');

Schedule::command('attendance-consolidate:cleanup-previews')->daily()->withoutOverlapping();

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('drivers:expired-license-alerts')->daily();
Schedule::command('drivers:document-expiry-notifications')
    ->dailyAt('07:00')
    ->withoutOverlapping();
Schedule::command('controllers:today-trip-notifications')
    ->dailyAt('21:00')
    ->withoutOverlapping();
Schedule::command('drivers:today-trip-notifications')
    ->dailyAt('21:00')
    ->withoutOverlapping();
Schedule::command('notifications:retry-failed')
    ->hourly()
    ->withoutOverlapping();
Schedule::command('trips:notify-delayed')
    ->everyFifteenMinutes()
    ->withoutOverlapping();
