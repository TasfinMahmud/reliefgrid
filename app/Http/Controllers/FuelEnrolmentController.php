<?php

namespace App\Http\Controllers;

use App\Enums\FuelEnrolmentStatus;
use App\Models\Block;
use App\Models\FuelEnrolment;
use App\Models\Household;
use App\Services\FuelService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Feature 17 – LPG enrolments, handovers and monitoring.
 */
class FuelEnrolmentController extends Controller
{
    public function __construct(private readonly FuelService $fuel) {}

    public function index(Request $request): View
    {
        $this->authorize('viewAny', FuelEnrolment::class);
        $enrolments = FuelEnrolment::with(['household', 'block'])
            ->when($request->filled('block'), fn ($q) => $q->where('block_id', $request->integer('block')))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')))
            ->when($request->filled('q'), fn ($q) => $q->whereHas('household', fn ($h) => $h->search($request->string('q'))))
            ->orderBy('block_id')->orderBy('id')->paginate(25)->withQueryString();
        $coverage = $this->fuel->coverage();

        return view('fuel.index', [
            'enrolments' => $enrolments,
            'coverage' => $coverage,
            'totals' => ['active' => FuelEnrolment::active()->count(), 'households' => $coverage->sum('households'), 'overdue' => $this->fuel->overdue()->count(), 'due' => $this->fuel->dueSoon()->count()],
            'blocks' => Block::orderBy('code')->get(),
            'statuses' => FuelEnrolmentStatus::cases(),
        ]);
    }

    public function monitoring(): View
    {
        $this->authorize('viewAny', FuelEnrolment::class);

        return view('fuel.monitoring', [
            'overdue' => $this->fuel->overdue(),
            'dueSoon' => $this->fuel->dueSoon(),
            'review' => $this->fuel->forReview(),
            'safety' => FuelEnrolment::active()->with(['household', 'block'])->get()->filter->safetyCheckDue()->values(),
        ]);
    }

    public function create(Request $request): View
    {
        $this->authorize('create', FuelEnrolment::class);

        return view('fuel.create', [
            'household' => $request->filled('household_id') ? Household::find($request->integer('household_id')) : null,
            'stock' => $this->fuel->stockByWarehouse(),
            'kit' => config('fuel.starter_kit'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('create', FuelEnrolment::class);
        $data = $request->validate([
            'household_code' => ['required', 'string', 'max:20'],
            'warehouse_id' => ['nullable', 'integer', 'exists:warehouses,id'],
            'cylinder_serial' => ['nullable', 'string', 'max:40'],
            'stove_serial' => ['nullable', 'string', 'max:40'],
            'enrolled_at' => ['nullable', 'date', 'before_or_equal:now'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);
        $household = Household::where('code', strtoupper(trim($data['household_code'])))->first();
        if (! $household) {
            return back()->withInput()->withErrors(['household_code' => 'No household with this code.']);
        }
        $enrolment = $this->fuel->enrol($household, $data, $request->user());

        return redirect()->route('fuel.show', $enrolment)->with('success', "{$household->code} enrolled ({$enrolment->code}): starter kit handed over, next refill due {$enrolment->nextRefillDue()->format('d M Y')}.");
    }

    public function show(FuelEnrolment $enrolment): View
    {
        $this->authorize('view', $enrolment);
        $enrolment->load(['household.block', 'block', 'enrolledBy', 'distributions.distributedBy', 'distributions.warehouse']);

        return view('fuel.show', ['enrolment' => $enrolment, 'stock' => $this->fuel->stockByWarehouse(), 'early' => $this->fuel->isEarly($enrolment, now())]);
    }

    public function refill(Request $request, FuelEnrolment $enrolment): RedirectResponse
    {
        $this->authorize('handover', $enrolment);
        $data = $request->validate([
            'warehouse_id' => ['nullable', 'integer', 'exists:warehouses,id'],
            'cylinder_serial_out' => ['nullable', 'string', 'max:40'],
            'cylinder_serial_in' => ['nullable', 'string', 'max:40'],
            'reason' => ['nullable', 'string', 'max:500'],
            'note' => ['nullable', 'string', 'max:500'],
            'distributed_at' => ['nullable', 'date', 'before_or_equal:now'],
        ]);
        $distribution = $this->fuel->refill($enrolment, $data, $request->user());

        return redirect()->route('fuel.show', $enrolment)->with('success', 'Refill recorded'.($distribution->early ? ' (early – reason kept for review)' : '').". Next refill due {$enrolment->fresh()->nextRefillDue()->format('d M Y')}.");
    }

    public function exchange(Request $request, FuelEnrolment $enrolment): RedirectResponse
    {
        $this->authorize('handover', $enrolment);
        $data = $request->validate([
            'type' => ['required', Rule::in(['exchange', 'return'])],
            'warehouse_id' => ['nullable', 'integer', 'exists:warehouses,id'],
            'cylinder_serial_out' => ['nullable', 'string', 'max:40'],
            'cylinder_serial_in' => ['nullable', 'string', 'max:40'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);
        $this->fuel->exchange($enrolment, $data['type'], $data, $request->user());

        return redirect()->route('fuel.show', $enrolment)->with('success', $data['type'] === 'exchange' ? 'Faulty cylinder exchanged.' : 'Cylinder returned.');
    }

    public function safety(Request $request, FuelEnrolment $enrolment): RedirectResponse
    {
        $this->authorize('handover', $enrolment);
        $data = $request->validate(['result' => ['required', Rule::in(['ok', 'issues'])], 'notes' => ['nullable', 'string', 'max:500', 'required_if:result,issues']]);
        $this->fuel->safetyCheck($enrolment, $data['result'], $data['notes'] ?? null, $request->user());

        return redirect()->route('fuel.show', $enrolment)->with('success', $data['result'] === 'ok' ? 'Safety check passed.' : 'Issues recorded – refills suspended until the stove or hose is fixed.');
    }

    public function reactivate(Request $request, FuelEnrolment $enrolment): RedirectResponse
    {
        $this->authorize('manage', $enrolment);
        $data = $request->validate(['note' => ['nullable', 'string', 'max:500']]);
        $this->fuel->reactivate($enrolment, $request->user(), $data['note'] ?? null);

        return redirect()->route('fuel.show', $enrolment)->with('success', 'Enrolment reactivated.');
    }

    public function exit(Request $request, FuelEnrolment $enrolment): RedirectResponse
    {
        $this->authorize('manage', $enrolment);
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:500']]);
        $this->fuel->exit($enrolment, $data['reason'], $request->user());

        return redirect()->route('fuel.show', $enrolment)->with('success', 'Household left the programme.');
    }
}
