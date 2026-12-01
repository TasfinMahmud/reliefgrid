<?php

use App\Http\Controllers\VendorClaimController;
use App\Http\Controllers\VendorController;
use App\Http\Controllers\VoucherController;
use App\Http\Controllers\VoucherProgrammeController;
use Illuminate\Support\Facades\Route;

/*
| Feature 16 – Cash and voucher assistance.
| Loaded inside the authenticated route group of routes/web.php (see CONTRIBUTING.md).
*/

Route::prefix('cash')->name('cash.')->group(function () {
    Route::resource('vendors', VendorController::class)->except(['show', 'destroy']);

    Route::resource('programmes', VoucherProgrammeController::class)->only(['index', 'create', 'store', 'show'])->parameters(['programmes' => 'programme']);
    Route::post('programmes/{programme}/issue', [VoucherProgrammeController::class, 'issue'])->name('programmes.issue');
    Route::post('programmes/{programme}/close', [VoucherProgrammeController::class, 'close'])->name('programmes.close');
    Route::get('programmes/{programme}/print', [VoucherProgrammeController::class, 'print'])->name('programmes.print');

    Route::get('redeem', [VoucherController::class, 'redeemForm'])->name('redeem');
    Route::post('redeem', [VoucherController::class, 'redeem'])->name('redeem.store');
    Route::get('vouchers/{voucher}', [VoucherController::class, 'show'])->name('vouchers.show');
    Route::get('vouchers/{voucher}/card', [VoucherController::class, 'card'])->name('vouchers.card');
    Route::post('vouchers/{voucher}/cancel', [VoucherController::class, 'cancel'])->name('vouchers.cancel');

    Route::resource('claims', VendorClaimController::class)->only(['index', 'create', 'store', 'show'])->parameters(['claims' => 'claim']);
    Route::post('claims/{claim}/approve', [VendorClaimController::class, 'approve'])->name('claims.approve');
    Route::post('claims/{claim}/reject', [VendorClaimController::class, 'reject'])->name('claims.reject');
    Route::post('claims/{claim}/settle', [VendorClaimController::class, 'settle'])->name('claims.settle');
});
