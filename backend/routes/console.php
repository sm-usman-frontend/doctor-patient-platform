<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Doctor subscription reminder, grace period aur account lock ka rozana check.
// Production server par Laravel scheduler ka cron lazmi hai, README dekho.
Schedule::command('subscriptions:check')->dailyAt('00:05')->withoutOverlapping();
