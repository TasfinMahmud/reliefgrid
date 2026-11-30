<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Feature 11 – escalate grievances automatically when their response deadline is missed.
Schedule::command('grievances:escalate')->everyFifteenMinutes()->withoutOverlapping();
