<?php

use Illuminate\Support\Facades\Schedule;

// Feature 6 – weekly demand forecast for every distribution point (Monday, before the week's dispatches are planned).
Schedule::command('forecast:generate')->weeklyOn(1, '03:00')->withoutOverlapping();
