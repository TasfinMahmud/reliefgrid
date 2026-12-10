<?php

use App\Http\Controllers\ComplaintIntakeController;
use Illuminate\Support\Facades\Route;

/*
| Feature 10 – Complaint triage (Bangla/English complaints classified for the Feature 11 grievance queue).
| Loaded inside the authenticated route group of routes/web.php (see CONTRIBUTING.md).
*/

Route::prefix('triage')->name('triage.')->group(function () {
    Route::get('/', [ComplaintIntakeController::class, 'index'])->name('index');
    Route::get('new', [ComplaintIntakeController::class, 'create'])->name('create');
    Route::post('/', [ComplaintIntakeController::class, 'store'])->name('store');
    Route::get('{intake}', [ComplaintIntakeController::class, 'show'])->name('show');
    Route::post('{intake}/review', [ComplaintIntakeController::class, 'review'])->name('review');
    Route::post('{intake}/convert', [ComplaintIntakeController::class, 'convert'])->name('convert');
    Route::post('{intake}/dismiss', [ComplaintIntakeController::class, 'dismiss'])->name('dismiss');
});
