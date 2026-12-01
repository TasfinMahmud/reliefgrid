<?php

use App\Http\Controllers\DispatchController;
use App\Http\Controllers\DispatchDiscrepancyController;
use App\Http\Controllers\VehicleController;
use Illuminate\Support\Facades\Route;

/*
| Feature 7 – Last-mile dispatch and delivery confirmation.
| Loaded inside the authenticated route group of routes/web.php (see CONTRIBUTING.md).
*/

Route::resource('vehicles', VehicleController::class)->except(['show', 'destroy']);

Route::get('dispatches/discrepancies', [DispatchDiscrepancyController::class, 'index'])->name('dispatches.discrepancies');
Route::post('dispatches/discrepancies/{discrepancy}/resolve', [DispatchDiscrepancyController::class, 'resolve'])->name('dispatches.discrepancies.resolve');

Route::resource('dispatches', DispatchController::class)->only(['index', 'create', 'store', 'show']);
Route::get('dispatches/{dispatch}/manifest', [DispatchController::class, 'manifest'])->name('dispatches.manifest');
Route::post('dispatches/{dispatch}/lines', [DispatchController::class, 'addLine'])->name('dispatches.lines.store');
Route::delete('dispatches/{dispatch}/lines/{line}', [DispatchController::class, 'removeLine'])->name('dispatches.lines.destroy');
Route::post('dispatches/{dispatch}/vehicle', [DispatchController::class, 'assignVehicle'])->name('dispatches.vehicle');
Route::post('dispatches/{dispatch}/depart', [DispatchController::class, 'depart'])->name('dispatches.depart');
Route::post('dispatches/{dispatch}/track', [DispatchController::class, 'track'])->name('dispatches.track');
Route::post('dispatches/{dispatch}/receive', [DispatchController::class, 'receive'])->name('dispatches.receive');
Route::post('dispatches/{dispatch}/cancel', [DispatchController::class, 'cancel'])->name('dispatches.cancel');
