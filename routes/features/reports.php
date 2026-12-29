<?php

use App\Http\Controllers\ReportController;
use Illuminate\Support\Facades\Route;

/*
| Feature 20 – Coordination and donor dashboards with export.
| Loaded inside the authenticated route group of routes/web.php (see CONTRIBUTING.md).
| The donor pages are the one public exception: they drop the auth middleware and are keyed by an
| expiring token; they show aggregated figures only and are rate-limited per visitor
| (config/reporting.php, limiter "donor-report" in AppServiceProvider).
*/

Route::prefix('reports')->name('reports.')->group(function () {
    Route::get('/', [ReportController::class, 'index'])->name('index');
    Route::get('print', [ReportController::class, 'print'])->name('print');
    Route::get('export', [ReportController::class, 'export'])->name('export');
    Route::post('shares', [ReportController::class, 'storeShare'])->name('shares.store');
    Route::post('shares/{share}/revoke', [ReportController::class, 'revokeShare'])->name('shares.revoke');

    Route::get('donor/{share:token}', [ReportController::class, 'donor'])->name('donor')->withoutMiddleware(['auth', 'active'])->middleware('throttle:donor-report');
    Route::get('donor/{share:token}/csv', [ReportController::class, 'donorExport'])->name('donor.export')->withoutMiddleware(['auth', 'active'])->middleware('throttle:donor-report');
});
