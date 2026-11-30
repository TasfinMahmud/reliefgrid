<?php

use App\Http\Controllers\GrievanceController;
use Illuminate\Support\Facades\Route;

/*
| Feature 11 – Grievance resolution and accountability loop.
| Loaded inside the authenticated route group of routes/web.php (see CONTRIBUTING.md).
| Automatic escalation runs from the scheduler (routes/console.php: grievances:escalate).
*/

Route::post('grievances/escalate', [GrievanceController::class, 'escalate'])->name('grievances.escalate');
Route::resource('grievances', GrievanceController::class)->only(['index', 'create', 'store', 'show']);
Route::post('grievances/{grievance}/assign', [GrievanceController::class, 'assign'])->name('grievances.assign');
Route::post('grievances/{grievance}/actions', [GrievanceController::class, 'action'])->name('grievances.actions');
Route::post('grievances/{grievance}/respond', [GrievanceController::class, 'respond'])->name('grievances.respond');
Route::post('grievances/{grievance}/close', [GrievanceController::class, 'close'])->name('grievances.close');
Route::post('grievances/{grievance}/reopen', [GrievanceController::class, 'reopen'])->name('grievances.reopen');
