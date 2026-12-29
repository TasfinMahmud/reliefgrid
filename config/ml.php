<?php

/*
|--------------------------------------------------------------------------
| Optional ML service (Sprint 3)
|--------------------------------------------------------------------------
| Features 4 (duplicate detection), 6 (demand forecasting) and 10 (complaint
| triage) implement their models in PHP and work without any service. When a
| URL is set here they send the scoring step to the Python FastAPI service in
| ml-service/ instead (POST /duplicates, /forecast, /triage) and fall back to
| the PHP rules if it does not answer.
*/

return [
    'url' => env('ML_SERVICE_URL'),          // e.g. http://127.0.0.1:8100 – empty = local rules only
    'timeout' => (int) env('ML_SERVICE_TIMEOUT', 5),
];
