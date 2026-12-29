<?php

/*
|--------------------------------------------------------------------------
| Optional ML service (Sprints 3 and 4)
|--------------------------------------------------------------------------
| Features 4 (duplicate detection), 6 (demand forecasting), 10 (complaint
| triage) and 13 (damage grading) implement their models in PHP and work
| without any service. When a URL is set here they send the scoring step to
| the Python FastAPI service in ml-service/ instead (POST /duplicates,
| /forecast, /triage, /damage) and fall back to the PHP rules if it does not
| answer. After a connection that failed the service is left alone for
| `retry_after` seconds (App\Support\MlService). The automated tests always
| run without a service (phpunit.xml clears the URL).
*/

return [
    'url' => env('ML_SERVICE_URL'),          // e.g. http://127.0.0.1:8100 – empty = local rules only
    'timeout' => (int) env('ML_SERVICE_TIMEOUT', 5),
    'retry_after' => (int) env('ML_SERVICE_RETRY_AFTER', 60),
];
