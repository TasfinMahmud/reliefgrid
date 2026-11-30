<?php

namespace App\Http\Controllers;

use App\Enums\DistributionExceptionType;
use App\Enums\DistributionSessionStatus;
use App\Models\AssistanceCycle;
use App\Models\DistributionPoint;
use App\Models\DistributionSession;
use App\Models\Warehouse;
use App\Services\DistributionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Feature 3 – open, follow and close distribution sessions.
 * The counter screen itself talks to DistributionCounterController.
 */
class DistributionSessionController extends Controller
{
    public function __construct(private readonly DistributionService $service) {}

    public function index(Request $request): View
    {
        $this->authorize('viewAny', DistributionSession::class);

        $sessions = DistributionSession::with(['point', 'cycle', 'warehouse', 'openedBy'])
            ->withCount(['issuances', 'exceptions'])
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')))
            ->when($request->filled('point_id'), fn ($q) => $q->where('distribution_point_id', $request->integer('point_id')))
            ->orderByDesc('session_date')->orderByDesc('id')
            ->paginate(20)->withQueryString();

        return view('distribution.sessions.index', [
            'sessions' => $sessions,
            'statuses' => DistributionSessionStatus::cases(),
            'points' => DistributionPoint::orderBy('code')->get(),
        ]);
    }

    public function create(Request $request): View
    {
        $this->authorize('create', DistributionSession::class);

        return view('distribution.sessions.create', [
            'points' => DistributionPoint::active()->with('warehouse')->orderBy('code')->get(),
            'cycles' => AssistanceCycle::active()->orderByDesc('starts_on')->get(),
            'warehouses' => Warehouse::where('is_active', true)->orderBy('code')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('create', DistributionSession::class);
        $data = $request->validate([
            'distribution_point_id' => ['required', 'integer', 'exists:distribution_points,id'],
            'assistance_cycle_id' => ['required', 'integer', 'exists:assistance_cycles,id'],
            'warehouse_id' => ['required', 'integer', 'exists:warehouses,id'],
            'session_date' => ['required', 'date', 'after_or_equal:today', 'before_or_equal:+30 days'],
        ], ['session_date.after_or_equal' => 'A session cannot be opened for a past date.']);

        $session = $this->service->openSession($data, $request->user());

        return redirect()->route('distribution.sessions.counter', $session)->with('success', "Session {$session->code} opened. Download the offline list before going to the field.");
    }

    public function show(DistributionSession $session): View
    {
        $this->authorize('view', $session);
        $session->load(['point.block', 'cycle', 'warehouse', 'openedBy', 'closedBy']);

        return view('distribution.sessions.show', [
            'session' => $session,
            'summary' => $this->service->summary($session),
            'issuances' => $session->issuances()->with(['household', 'issuedBy', 'lines.item'])->limit(100)->get(),
            'exceptions' => $session->exceptions()->with(['household', 'recordedBy'])->limit(100)->get(),
            'manualTypes' => DistributionExceptionType::manualOptions(),
        ]);
    }

    /** The counter screen: scan, verify, hand over – works offline once loaded. */
    public function counter(DistributionSession $session): View
    {
        $this->authorize('view', $session);
        $session->load(['point', 'cycle', 'warehouse']);

        return view('distribution.sessions.counter', [
            'session' => $session,
            'manualTypes' => DistributionExceptionType::manualOptions(),
            'config' => [
                'sessionId' => $session->id,
                'sessionCode' => $session->code,
                'open' => $session->isOpen(),
                'urls' => [
                    'manifest' => route('distribution.counter.manifest', $session),
                    'verify' => route('distribution.counter.verify', $session),
                    'issue' => route('distribution.counter.issue', $session),
                    'sync' => route('distribution.counter.sync', $session),
                    'exception' => route('distribution.counter.exception', $session),
                    'serviceWorker' => asset('distribution-sw.js'),
                    // the service worker controls every page below /distribution/
                    'scope' => rtrim(parse_url(url('/distribution'), PHP_URL_PATH) ?: '/distribution', '/').'/',
                ],
            ],
        ]);
    }

    public function exception(Request $request, DistributionSession $session): RedirectResponse
    {
        $this->authorize('operate', $session);
        $data = $request->validate([
            'type' => ['required', Rule::in(array_keys(DistributionExceptionType::manualOptions()))],
            'token_uid' => ['nullable', 'string', 'max:60'],
            'details' => ['required', 'string', 'min:5', 'max:1000'],
        ]);
        $this->service->recordException($session, $data, $request->user());

        return redirect()->route('distribution.sessions.show', $session)->with('success', 'Exception recorded.');
    }

    public function close(Request $request, DistributionSession $session): RedirectResponse
    {
        $this->authorize('close', $session);
        $data = $request->validate(['closing_notes' => ['nullable', 'string', 'max:2000']]);
        $this->service->closeSession($session, $request->user(), $data['closing_notes'] ?? null);

        return redirect()->route('distribution.sessions.show', $session)->with('success', "Session {$session->code} closed.");
    }
}
