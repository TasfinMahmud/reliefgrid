<?php

use App\Http\Controllers\ReviewFlagController;
use Illuminate\Support\Facades\Route;

/*
| Feature 4 – Duplicate and anomaly detection (household review queue).
| Loaded inside the authenticated route group of routes/web.php (see CONTRIBUTING.md).
| The nightly scan runs from the scheduler (routes/console.php: households:scan-duplicates).
*/

Route::prefix('review')->name('review.')->group(function () {
    Route::get('/', [ReviewFlagController::class, 'index'])->name('index');
    Route::get('check', [ReviewFlagController::class, 'check'])->name('check');
    Route::post('scan', [ReviewFlagController::class, 'scan'])->name('scan');
    Route::get('{flag}', [ReviewFlagController::class, 'show'])->name('show');
    Route::post('{flag}/confirm', [ReviewFlagController::class, 'confirm'])->name('confirm');
    Route::post('{flag}/dismiss', [ReviewFlagController::class, 'dismiss'])->name('dismiss');
    Route::post('{flag}/resolve', [ReviewFlagController::class, 'resolve'])->name('resolve');
});
