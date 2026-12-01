<?php

use App\Http\Controllers\RiskController;
use Illuminate\Support\Facades\Route;

/*
| Feature 15 – Risk scoring by block.
| Loaded inside the authenticated route group of routes/web.php (see CONTRIBUTING.md).
*/

Route::prefix('risk')->name('risk.')->group(function () {
    Route::get('/', [RiskController::class, 'index'])->name('index');
    Route::post('recompute', [RiskController::class, 'recompute'])->name('recompute');
    Route::get('priorities', [RiskController::class, 'priorities'])->name('priorities');
    Route::get('rainfall', [RiskController::class, 'rainfallForm'])->name('rainfall');
    Route::post('rainfall', [RiskController::class, 'rainfall'])->name('rainfall.store');
    Route::get('blocks/{block}', [RiskController::class, 'show'])->name('blocks.show');
    Route::post('blocks/{block}/profile', [RiskController::class, 'profile'])->name('blocks.profile');
});
