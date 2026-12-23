<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('orders:expire-unpaid')->everyFiveMinutes()->withoutOverlapping(10); // minutes: a deploy killing it mid-run must not hold the lock for a day
Schedule::command('model:prune')->daily();
