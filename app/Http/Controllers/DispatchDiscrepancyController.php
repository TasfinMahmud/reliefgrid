<?php

namespace App\Http\Controllers;

use App\Enums\DiscrepancyStatus;
use App\Models\DispatchDiscrepancy;
use App\Services\DispatchService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Feature 7 – review queue for delivery discrepancies.
 */
class DispatchDiscrepancyController extends Controller
{
    public function index(Request $request): View
    {
        $this->authorize('viewAny', DispatchDiscrepancy::class);
        $status = $request->input('status', DiscrepancyStatus::Open->value);

        $discrepancies = DispatchDiscrepancy::with(['dispatch.destinationBlock', 'dispatch.vehicle', 'item', 'resolvedBy'])
            ->when($status !== 'all', fn ($q) => $q->where('status', $status))
            ->orderByDesc('created_at')->paginate(25)->withQueryString();

        return view('dispatches.discrepancies', ['discrepancies' => $discrepancies, 'status' => $status]);
    }

    public function resolve(Request $request, DispatchDiscrepancy $discrepancy, DispatchService $service): RedirectResponse
    {
        $this->authorize('resolve', $discrepancy);
        $data = $request->validate(['resolution_note' => ['required', 'string', 'min:10', 'max:1000']]);
        $service->resolveDiscrepancy($discrepancy, $data['resolution_note'], $request->user());

        return back()->with('success', 'Discrepancy resolved.');
    }
}
