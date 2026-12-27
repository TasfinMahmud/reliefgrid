<?php

use App\Http\Controllers\FuelEnrolmentController;
use Illuminate\Support\Facades\Route;

/*
| Feature 17 – Clean fuel (LPG) distribution tracking.
| Loaded inside the authenticated route group of routes/web.php (see CONTRIBUTING.md).
*/

Route::prefix('fuel')->name('fuel.')->group(function () {
    Route::get('/', [FuelEnrolmentController::class, 'index'])->name('index');
    Route::get('monitoring', [FuelEnrolmentController::class, 'monitoring'])->name('monitoring');
    Route::get('enrol', [FuelEnrolmentController::class, 'create'])->name('create');
    Route::post('/', [FuelEnrolmentController::class, 'store'])->name('store');
    Route::get('{enrolment}', [FuelEnrolmentController::class, 'show'])->name('show');
    Route::post('{enrolment}/refill', [FuelEnrolmentController::class, 'refill'])->name('refill');
    Route::post('{enrolment}/exchange', [FuelEnrolmentController::class, 'exchange'])->name('exchange');
    Route::post('{enrolment}/safety', [FuelEnrolmentController::class, 'safety'])->name('safety');
    Route::post('{enrolment}/reactivate', [FuelEnrolmentController::class, 'reactivate'])->name('reactivate');
    Route::post('{enrolment}/exit', [FuelEnrolmentController::class, 'exit'])->name('exit');
});
