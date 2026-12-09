<?php

use App\Http\Controllers\DemandForecastController;
use Illuminate\Support\Facades\Route;

/*
| Feature 6 – Demand forecasting per distribution point.
| Loaded inside the authenticated route group of routes/web.php (see CONTRIBUTING.md).
| A weekly run is scheduled in routes/console.php (forecast:generate).
*/

Route::prefix('forecasts')->name('forecasts.')->group(function () {
    Route::get('/', [DemandForecastController::class, 'index'])->name('index');
    Route::post('generate', [DemandForecastController::class, 'generate'])->name('generate');
    Route::get('points/{point}', [DemandForecastController::class, 'point'])->name('point');
});
