<?php

use App\Http\Controllers\DamageAssessmentController;
use Illuminate\Support\Facades\Route;

/*
| Feature 13 – Damage severity grading from photos.
| Loaded inside the authenticated route group of routes/web.php (see CONTRIBUTING.md).
*/

Route::prefix('damage')->name('damage.')->group(function () {
    Route::get('/', [DamageAssessmentController::class, 'index'])->name('index');
    Route::get('new', [DamageAssessmentController::class, 'create'])->name('create');
    Route::post('/', [DamageAssessmentController::class, 'store'])->name('store');
    Route::get('{assessment}', [DamageAssessmentController::class, 'show'])->name('show');
    Route::put('{assessment}', [DamageAssessmentController::class, 'update'])->name('update');
    Route::post('{assessment}/photos', [DamageAssessmentController::class, 'addPhotos'])->name('photos');
    Route::get('{assessment}/photos/{photo}', [DamageAssessmentController::class, 'photo'])->name('photos.show');
    Route::post('{assessment}/finalise', [DamageAssessmentController::class, 'finalise'])->name('finalise');
});
