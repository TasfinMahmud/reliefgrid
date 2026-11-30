<?php

use App\Http\Controllers\DistributionCounterController;
use App\Http\Controllers\DistributionPointController;
use App\Http\Controllers\DistributionSessionController;
use Illuminate\Support\Facades\Route;

/*
| Feature 3 – Distribution session and queue management.
| Loaded inside the authenticated route group of routes/web.php (see CONTRIBUTING.md).
| Everything lives under /distribution so the offline service worker can be scoped to it.
*/

Route::prefix('distribution')->name('distribution.')->group(function () {
    Route::resource('points', DistributionPointController::class)->except(['show', 'destroy'])->parameters(['points' => 'point']);

    Route::resource('sessions', DistributionSessionController::class)->only(['index', 'create', 'store', 'show'])->parameters(['sessions' => 'session']);
    Route::get('sessions/{session}/counter', [DistributionSessionController::class, 'counter'])->name('sessions.counter');
    Route::post('sessions/{session}/close', [DistributionSessionController::class, 'close'])->name('sessions.close');
    Route::post('sessions/{session}/exceptions', [DistributionSessionController::class, 'exception'])->name('sessions.exceptions');

    // JSON API for the counter screen
    Route::get('sessions/{session}/manifest', [DistributionCounterController::class, 'manifest'])->name('counter.manifest');
    Route::post('sessions/{session}/verify', [DistributionCounterController::class, 'verify'])->name('counter.verify');
    Route::post('sessions/{session}/issue', [DistributionCounterController::class, 'issue'])->name('counter.issue');
    Route::post('sessions/{session}/sync', [DistributionCounterController::class, 'sync'])->name('counter.sync');
    Route::post('sessions/{session}/counter-exceptions', [DistributionCounterController::class, 'exception'])->name('counter.exception');
});
