<?php

use Illuminate\Support\Facades\Schedule;

// Feature 19 – review yesterday's access to personal records every morning and prune old rows.
Schedule::command('access:review --prune')->dailyAt('06:10')->withoutOverlapping();
