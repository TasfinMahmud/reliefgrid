<?php

use App\Http\Controllers\PartnerController;
use App\Http\Controllers\PartnerServiceController;
use Illuminate\Support\Facades\Route;

/*
| Feature 8 – Partner service mapping.
| Loaded inside the authenticated route group of routes/web.php (see CONTRIBUTING.md).
*/

Route::prefix('partners')->name('partners.')->group(function () {
    Route::get('services', [PartnerServiceController::class, 'index'])->name('services.index');
    Route::get('services/map', [PartnerServiceController::class, 'map'])->name('services.map');
    Route::get('services/{service}', [PartnerServiceController::class, 'show'])->name('services.show');
    Route::get('services/{service}/edit', [PartnerServiceController::class, 'edit'])->name('services.edit');
    Route::put('services/{service}', [PartnerServiceController::class, 'update'])->name('services.update');
    Route::post('services/{service}/status', [PartnerServiceController::class, 'status'])->name('services.status');

    Route::get('/', [PartnerController::class, 'index'])->name('index');
    Route::get('create', [PartnerController::class, 'create'])->name('create');
    Route::post('/', [PartnerController::class, 'store'])->name('store');
    Route::get('{partner}', [PartnerController::class, 'show'])->name('show');
    Route::get('{partner}/edit', [PartnerController::class, 'edit'])->name('edit');
    Route::put('{partner}', [PartnerController::class, 'update'])->name('update');
    Route::get('{partner}/services/create', [PartnerServiceController::class, 'create'])->name('services.create');
    Route::post('{partner}/services', [PartnerServiceController::class, 'store'])->name('services.store');
});
