<?php

namespace App\Http\Controllers;

use App\Enums\AlertSeverity;
use App\Enums\HazardType;
use App\Http\Requests\Preparedness\CancelHazardAlertRequest;
use App\Http\Requests\Preparedness\StoreHazardAlertRequest;
use App\Models\Block;
use App\Models\HazardAlert;
use App\Services\PreparednessService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Feature 14 – Block-level hazard alerts.
 */
class HazardAlertController extends Controller
{
    public function __construct(private readonly PreparednessService $service) {}

    public function index(Request $request): View
    {
        $this->authorize('viewAny', HazardAlert::class);
        $this->service->expireAlerts();

        $alerts = HazardAlert::with(['blocks', 'issuedBy'])
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')))
            ->when($request->filled('block_id'), fn ($q) => $q->whereHas('blocks', fn ($b) => $b->where('blocks.id', $request->integer('block_id'))))
            ->orderByDesc('issued_at')->paginate(20)->withQueryString();

        // Active alerts summarised per block for the "alert board".
        $board = Block::orderBy('code')->with(['hazardAlerts' => fn ($q) => $q->currentlyActive()])->get();

        return view('alerts.index', ['alerts' => $alerts, 'board' => $board, 'blocks' => Block::orderBy('code')->get()]);
    }

    public function create(): View
    {
        $this->authorize('create', HazardAlert::class);

        return view('alerts.create', [
            'blocks' => Block::orderBy('code')->get(),
            'hazardTypes' => HazardType::options(),
            'severities' => AlertSeverity::cases(),
        ]);
    }

    public function store(StoreHazardAlertRequest $request): RedirectResponse
    {
        $this->authorize('create', HazardAlert::class);
        $data = $request->validated();

        $alert = $this->service->issueAlert($data, $request->user());

        return redirect()->route('alerts.show', $alert)->with('success', "Alert issued to {$alert->blocks()->count()} block(s).");
    }

    public function show(HazardAlert $alert): View
    {
        $this->authorize('view', $alert);
        $alert->load(['blocks', 'issuedBy', 'cancelledBy', 'incidents.block']);

        return view('alerts.show', ['alert' => $alert]);
    }

    public function cancel(CancelHazardAlertRequest $request, HazardAlert $alert): RedirectResponse
    {
        $this->authorize('cancel', $alert);
        $data = $request->validated();
        $this->service->cancelAlert($alert, $request->user(), $data['cancel_reason']);

        return redirect()->route('alerts.show', $alert)->with('success', 'Alert cancelled.');
    }
}
