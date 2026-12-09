<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Feature 11 – escalate grievances automatically when their response deadline is missed.
Schedule::command('grievances:escalate')->everyFifteenMinutes()->withoutOverlapping();

// Feature schedules: a feature registers its own scheduled jobs in routes/schedules/<feature>.php
// (loaded here so routes/console.php is not edited by every feature).
foreach (glob(__DIR__.'/schedules/*.php') ?: [] as $featureSchedule) {
    require $featureSchedule;
}
