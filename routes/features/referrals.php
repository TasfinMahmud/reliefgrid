<?php

use App\Http\Controllers\ReferralController;
use Illuminate\Support\Facades\Route;

/*
| Feature 9 – Referral management (people sent to Feature 8 partner services).
| Loaded inside the authenticated route group of routes/web.php (see CONTRIBUTING.md).
*/

Route::resource('referrals', ReferralController::class)->only(['index', 'create', 'store', 'show']);
Route::post('referrals/{referral}/decide', [ReferralController::class, 'decide'])->name('referrals.decide');
Route::post('referrals/{referral}/start', [ReferralController::class, 'start'])->name('referrals.start');
Route::post('referrals/{referral}/complete', [ReferralController::class, 'complete'])->name('referrals.complete');
Route::post('referrals/{referral}/close', [ReferralController::class, 'close'])->name('referrals.close');
Route::post('referrals/{referral}/notes', [ReferralController::class, 'note'])->name('referrals.notes');
