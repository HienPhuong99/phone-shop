<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('orders:expire-unpaid')->everyFiveMinutes()->withoutOverlapping(10); // minutes: a deploy killing it mid-run must not hold the lock for a day
Schedule::command('model:prune')->daily();
