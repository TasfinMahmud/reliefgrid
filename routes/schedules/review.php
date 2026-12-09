<?php

use Illuminate\Support\Facades\Schedule;

// Feature 4 – nightly duplicate and anomaly scan of the household register.
Schedule::command('households:scan-duplicates')->dailyAt('02:00')->withoutOverlapping();
