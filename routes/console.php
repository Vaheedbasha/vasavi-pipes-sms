<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Hostinger: a single cron entry runs `php artisan schedule:run` every minute.
Schedule::command('sms:backup')->dailyAt('02:00')->onOneServer()->withoutOverlapping();
Schedule::command('sms:recycle-purge')->dailyAt('03:00')->withoutOverlapping();
