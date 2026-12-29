<?php

namespace App\Http\Controllers;

use App\Enums\DispatchStatus;
use App\Http\Requests\Dispatch\AddLineDispatchRequest;
use App\Http\Requests\Dispatch\AssignVehicleDispatchRequest;
use App\Http\Requests\Dispatch\CancelDispatchRequest;
use App\Http\Requests\Dispatch\DepartDispatchRequest;
use App\Http\Requests\Dispatch\ReceiveDispatchRequest;
use App\Http\Requests\Dispatch\StoreDispatchRequest;
use App\Http\Requests\Dispatch\TrackDispatchRequest;
use App\Models\Block;
use App\Models\Dispatch;
use App\Models\DispatchLine;
use App\Models\StockBatch;
use App\Models\Vehicle;
use App\Models\Warehouse;
use App\Services\DispatchService;
use App\Services\StockService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

/**
 * Feature 7 – plan, dispatch, track and receive last-mile deliveries.
 */
class DispatchController extends Controller
{
    public function __construct(private readonly DispatchService $service) {}

    public function index(Request $request): View
    {
        $this->authorize('viewAny', Dispatch::class);

        $dispatches = Dispatch::with(['warehouse', 'destinationBlock', 'vehicle'])
            ->withCount(['lines', 'discrepancies'])
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')))
            ->when($request->filled('warehouse_id'), fn ($q) => $q->where('warehouse_id', $request->integer('warehouse_id')))
            ->orderByRaw("CASE status WHEN 'planned' THEN 1 WHEN 'dispatched' THEN 0 WHEN 'in_transit' THEN 0 WHEN 'arrived' THEN 0 ELSE 2 END")
            ->orderByDesc('planned_for')->orderByDesc('id')
            ->paginate(20)->withQueryString();

        return view('dispatches.index', [
            'dispatches' => $dispatches,
            'statuses' => DispatchStatus::cases(),
            'warehouses' => Warehouse::orderBy('code')->get(),
        ]);
    }

    public function create(): View
    {
        $this->authorize('create', Dispatch::class);

        return view('dispatches.create', [
            'warehouses' => Warehouse::where('is_active', true)->orderBy('code')->get(),
            'blocks' => Block::orderBy('code')->get(),
            'vehicles' => Vehicle::active()->orderBy('registration_number')->get(),
            'pointSuggestions' => $this->pointSuggestions(),
        ]);
    }

    public function store(StoreDispatchRequest $request): RedirectResponse
    {
        $this->authorize('create', Dispatch::class);
        $data = $request->validated();

        $dispatch = $this->service->plan($data, $request->user());

        return redirect()->route('dispatches.show', $dispatch)->with('success', "Dispatch {$dispatch->code} planned. Now add the items to load.");
    }

    public function show(Dispatch $dispatch): View
    {
        $this->authorize('view', $dispatch);
        $dispatch->load(['warehouse', 'destinationBlock', 'vehicle', 'createdBy', 'dispatchedBy', 'receivedBy',
            'lines.item', 'lines.batch', 'events.user', 'discrepancies.item', 'discrepancies.resolvedBy']);

        return view('dispatches.show', [
            'dispatch' => $dispatch,
            'batches' => $dispatch->isPlanned() ? $this->plannableBatches($dispatch) : collect(),
            'vehicles' => Vehicle::active()->orderBy('registration_number')->get(),
        ]);
    }

    /** Printable manifest that travels with the driver. */
    public function manifest(Dispatch $dispatch): View
    {
        $this->authorize('view', $dispatch);
        $dispatch->load(['warehouse', 'destinationBlock', 'vehicle', 'createdBy', 'dispatchedBy', 'lines.item', 'lines.batch']);

        return view('dispatches.manifest', ['dispatch' => $dispatch]);
    }

    public function addLine(AddLineDispatchRequest $request, Dispatch $dispatch): RedirectResponse
    {
        $this->authorize('update', $dispatch);
        $data = $request->validated();
        $batch = StockBatch::with('item')->findOrFail($data['stock_batch_id']);
        $this->service->addLine($dispatch, $batch, (float) $data['quantity'], $request->user());

        return redirect()->route('dispatches.show', $dispatch)->with('success', "{$batch->item->name} added to the load.");
    }

    public function removeLine(Dispatch $dispatch, DispatchLine $line): RedirectResponse
    {
        $this->authorize('update', $dispatch);
        $this->service->removeLine($dispatch, $line);

        return redirect()->route('dispatches.show', $dispatch)->with('success', 'Line removed.');
    }

    public function assignVehicle(AssignVehicleDispatchRequest $request, Dispatch $dispatch): RedirectResponse
    {
        $this->authorize('update', $dispatch);
        $data = $request->validated();
        $this->service->assignVehicle($dispatch, Vehicle::findOrFail($data['vehicle_id']), $request->user());

        return redirect()->route('dispatches.show', $dispatch)->with('success', 'Vehicle assigned.');
    }

    public function depart(DepartDispatchRequest $request, Dispatch $dispatch): RedirectResponse
    {
        $this->authorize('depart', $dispatch);
        $data = $request->validated();
        $this->service->depart($dispatch, $request->user(), $data['note'] ?? null);

        return redirect()->route('dispatches.show', $dispatch)->with('success', "Dispatch {$dispatch->code} is on its way. Stock has been issued from {$dispatch->warehouse->code}.");
    }

    public function track(TrackDispatchRequest $request, Dispatch $dispatch): RedirectResponse
    {
        $this->authorize('track', $dispatch);
        $data = $request->validated();
        $this->service->track($dispatch, DispatchStatus::from($data['status']), $request->user(), $data['note'] ?? null, $data['location'] ?? null);

        return redirect()->route('dispatches.show', $dispatch)->with('success', 'Tracking updated.');
    }

    public function receive(ReceiveDispatchRequest $request, Dispatch $dispatch): RedirectResponse
    {
        $this->authorize('receive', $dispatch);
        $data = $request->validated();
        $this->service->confirmReceipt($dispatch, $data['received'], $data['received_by_name'], $request->user(), $data['receipt_notes'] ?? null, $data['condition'] ?? []);
        $open = $dispatch->discrepancies()->count();

        return redirect()->route('dispatches.show', $dispatch)->with($open ? 'info' : 'success',
            $open ? "Receipt confirmed. {$open} discrepancy record(s) created for review." : 'Receipt confirmed – all quantities match.');
    }

    public function cancel(CancelDispatchRequest $request, Dispatch $dispatch): RedirectResponse
    {
        $this->authorize('update', $dispatch);
        $data = $request->validated();
        $this->service->cancel($dispatch, $data['cancel_reason'], $request->user());

        return redirect()->route('dispatches.show', $dispatch)->with('success', "Dispatch {$dispatch->code} cancelled.");
    }

    /** Batches of the dispatching warehouse with what is still free to plan. */
    private function plannableBatches(Dispatch $dispatch): Collection
    {
        return app(StockService::class)->warehouseBatches($dispatch->warehouse)
            ->reject(fn ($row) => $row['batch']->isExpired())
            ->map(fn ($row) => $row + ['free' => $this->service->freeQuantity($row['batch'], $dispatch->id)])
            ->filter(fn ($row) => $row['free'] > 0)
            ->values();
    }

    /** Distribution point names (Feature 3) offered as suggestions, when that feature is installed. */
    private function pointSuggestions(): Collection
    {
        $class = 'App\\Models\\DistributionPoint';
        if (! class_exists($class) || ! Schema::hasTable('distribution_points')) {
            return collect();
        }

        return $class::where('is_active', true)->orderBy('code')->get()->map(fn ($p) => $p->code.' '.$p->name);
    }
}
