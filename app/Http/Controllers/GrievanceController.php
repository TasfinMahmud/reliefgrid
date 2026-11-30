<?php

namespace App\Http\Controllers;

use App\Enums\GrievanceCategory;
use App\Enums\GrievanceStatus;
use App\Enums\GrievanceUrgency;
use App\Models\Block;
use App\Models\Grievance;
use App\Models\Household;
use App\Models\User;
use App\Services\GrievanceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Feature 11 – grievance register, case handling and accountability trail.
 */
class GrievanceController extends Controller
{
    public function __construct(private readonly GrievanceService $service) {}

    public function index(Request $request): View
    {
        $this->authorize('viewAny', Grievance::class);
        $user = $request->user();

        $grievances = Grievance::with(['assignee', 'block'])->visibleTo($user)
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')))
            ->when($request->filled('category'), fn ($q) => $q->where('category', $request->string('category')))
            ->when($request->filled('urgency'), fn ($q) => $q->where('urgency', $request->string('urgency')))
            ->when($request->boolean('overdue'), fn ($q) => $q->overdue())
            ->when($request->boolean('escalated'), fn ($q) => $q->where('escalation_level', '>', 0))
            ->when($request->boolean('mine'), fn ($q) => $q->where('assigned_to', $user->id))
            ->orderByRaw("CASE WHEN status IN ('open','assigned','in_progress') THEN 0 WHEN status = 'responded' THEN 1 ELSE 2 END")
            ->orderBy('due_at')
            ->paginate(20)->withQueryString();

        $visible = Grievance::visibleTo($user);

        return view('grievances.index', [
            'grievances' => $grievances,
            'counts' => [
                'awaiting' => (clone $visible)->awaitingResponse()->count(),
                'overdue' => (clone $visible)->overdue()->count(),
                'escalated' => (clone $visible)->awaitingResponse()->where('escalation_level', '>', 0)->count(),
                'mine' => (clone $visible)->awaitingResponse()->where('assigned_to', $user->id)->count(),
            ],
            'statuses' => GrievanceStatus::cases(),
            'categories' => GrievanceCategory::options(),
            'urgencies' => GrievanceUrgency::cases(),
        ]);
    }

    public function create(Request $request): View
    {
        $this->authorize('create', Grievance::class);

        return view('grievances.create', [
            'blocks' => Block::orderBy('code')->get(),
            'categories' => GrievanceCategory::options(),
            'urgencies' => GrievanceUrgency::cases(),
            'officers' => $request->user()->isManager() ? $this->officers() : collect(),
            'household' => $request->filled('household_id') ? Household::find($request->integer('household_id')) : null,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('create', Grievance::class);
        $data = $request->validate([
            'channel' => ['required', Rule::in(array_keys(Grievance::CHANNELS))],
            'language' => ['required', Rule::in(array_keys(Grievance::LANGUAGES))],
            'category' => ['required', Rule::enum(GrievanceCategory::class)],
            'urgency' => ['required', Rule::enum(GrievanceUrgency::class)],
            'subject' => ['required', 'string', 'min:5', 'max:150'],
            'description' => ['required', 'string', 'min:10', 'max:5000'],
            'household_code' => ['nullable', 'string', 'max:20'],
            'block_id' => ['nullable', 'integer', 'exists:blocks,id'],
            'anonymous' => ['nullable', 'boolean'],
            'complainant_name' => ['nullable', 'string', 'max:120'],
            'complainant_contact' => ['nullable', 'string', 'max:60'],
            'received_at' => ['nullable', 'date', 'before_or_equal:now'],
            'assigned_to' => ['nullable', 'integer', 'exists:users,id'],
        ]);

        if (! empty($data['household_code'])) {
            $household = Household::where('code', strtoupper(trim($data['household_code'])))->first();
            if (! $household) {
                return back()->withInput()->withErrors(['household_code' => 'No household with this code.']);
            }
            $data['household_id'] = $household->id;
        }
        if (! $request->user()->isManager()) {
            unset($data['assigned_to']); // only management routes cases at intake
        }
        $data['anonymous'] = $request->boolean('anonymous');

        $grievance = $this->service->receive($data, $request->user());

        return redirect()->route('grievances.show', $grievance)->with('success', "Grievance {$grievance->code} registered. Response due by {$grievance->due_at->format('d M Y H:i')}.");
    }

    public function show(Grievance $grievance): View
    {
        $this->authorize('view', $grievance);
        $grievance->load(['household.block', 'block', 'receivedBy', 'assignee', 'responseRecordedBy', 'closedBy', 'actions.user']);

        return view('grievances.show', [
            'grievance' => $grievance,
            'officers' => $this->officers(),
        ]);
    }

    public function assign(Request $request, Grievance $grievance): RedirectResponse
    {
        $this->authorize('assign', $grievance);
        $data = $request->validate([
            'assigned_to' => ['required', 'integer', 'exists:users,id'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);
        $this->service->assign($grievance, User::findOrFail($data['assigned_to']), $request->user(), $data['note'] ?? null);

        return redirect()->route('grievances.show', $grievance)->with('success', 'Case assigned.');
    }

    public function action(Request $request, Grievance $grievance): RedirectResponse
    {
        $this->authorize('act', $grievance);
        $data = $request->validate([
            'note' => ['required', 'string', 'min:5', 'max:2000'],
            'kind' => ['required', Rule::in(['action', 'note'])],
        ]);
        $this->service->recordAction($grievance, $data['note'], $request->user(), $data['kind'] === 'action');

        return redirect()->route('grievances.show', $grievance)->with('success', $data['kind'] === 'action' ? 'Action recorded.' : 'Note added.');
    }

    public function respond(Request $request, Grievance $grievance): RedirectResponse
    {
        $this->authorize('respond', $grievance);
        $data = $request->validate([
            'response_text' => ['required', 'string', 'min:10', 'max:3000'],
            'response_channel' => ['required', Rule::in(array_keys(Grievance::RESPONSE_CHANNELS))],
            'response_delivered_at' => ['required', 'date', 'before_or_equal:now'],
        ]);
        $this->service->recordResponse($grievance, $data, $request->user());

        return redirect()->route('grievances.show', $grievance)->with('success', 'Response recorded. The case can now be closed.');
    }

    public function close(Request $request, Grievance $grievance): RedirectResponse
    {
        $this->authorize('close', $grievance);
        $data = $request->validate(['closure_note' => ['nullable', 'string', 'max:1000']]);
        $this->service->close($grievance, $request->user(), $data['closure_note'] ?? null);

        return redirect()->route('grievances.show', $grievance)->with('success', "Grievance {$grievance->code} closed.");
    }

    public function reopen(Request $request, Grievance $grievance): RedirectResponse
    {
        $this->authorize('reopen', $grievance);
        $data = $request->validate(['reason' => ['required', 'string', 'min:10', 'max:1000']]);
        $this->service->reopen($grievance, $data['reason'], $request->user());

        return redirect()->route('grievances.show', $grievance)->with('success', 'Case reopened with a new deadline.');
    }

    public function escalate(Request $request): RedirectResponse
    {
        $this->authorize('escalate', Grievance::class);
        $count = $this->service->escalateOverdue();

        return redirect()->route('grievances.index')->with($count ? 'info' : 'success', $count ? "{$count} overdue case(s) escalated." : 'No overdue cases to escalate.');
    }

    private function officers()
    {
        return User::where('is_active', true)->orderBy('name')->get();
    }
}
