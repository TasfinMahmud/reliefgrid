<?php

use App\Http\Controllers\ReforestationController;
use Illuminate\Support\Facades\Route;

/*
| Feature 18 – Reforestation tracking.
| Loaded inside the authenticated route group of routes/web.php (see CONTRIBUTING.md).
*/

Route::prefix('reforestation')->name('reforestation.')->group(function () {
    Route::get('/', [ReforestationController::class, 'index'])->name('index');
    Route::get('plots/new', [ReforestationController::class, 'create'])->name('create');
    Route::post('plots', [ReforestationController::class, 'store'])->name('store');
    Route::get('plots/{plot}', [ReforestationController::class, 'show'])->name('show');
    Route::get('plots/{plot}/edit', [ReforestationController::class, 'edit'])->name('edit');
    Route::put('plots/{plot}', [ReforestationController::class, 'update'])->name('update');
    Route::post('plots/{plot}/plantings', [ReforestationController::class, 'planting'])->name('planting');
    Route::post('plots/{plot}/surveys', [ReforestationController::class, 'survey'])->name('survey');
    Route::post('plots/{plot}/close', [ReforestationController::class, 'close'])->name('close');
    Route::post('plots/{plot}/reopen', [ReforestationController::class, 'reopen'])->name('reopen');
});
