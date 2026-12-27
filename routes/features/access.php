<?php

use App\Http\Controllers\DataAccessController;
use Illuminate\Support\Facades\Route;

/*
| Feature 19 – Data-access review (privacy audit).
| Loaded inside the authenticated route group of routes/web.php (see CONTRIBUTING.md).
*/

Route::prefix('access')->name('access.')->group(function () {
    Route::get('/', [DataAccessController::class, 'index'])->name('index');
    Route::get('mine', [DataAccessController::class, 'mine'])->name('mine');
    Route::get('log', [DataAccessController::class, 'log'])->name('log');
    Route::get('log/export', [DataAccessController::class, 'export'])->name('log.export');
    Route::post('run', [DataAccessController::class, 'run'])->name('run');
    Route::get('flags/{flag}', [DataAccessController::class, 'show'])->name('show');
    Route::post('flags/{flag}', [DataAccessController::class, 'decide'])->name('decide');
});
