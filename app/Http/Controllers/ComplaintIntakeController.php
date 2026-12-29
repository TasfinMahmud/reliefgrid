<?php

namespace App\Http\Controllers;

use App\Enums\IntakeStatus;
use App\Http\Requests\Triage\ConvertComplaintIntakeRequest;
use App\Http\Requests\Triage\DismissComplaintIntakeRequest;
use App\Http\Requests\Triage\ReviewComplaintIntakeRequest;
use App\Http\Requests\Triage\StoreComplaintIntakeRequest;
use App\Models\Block;
use App\Models\ComplaintIntake;
use App\Models\Household;
use App\Services\ComplaintTriageService;
use App\Services\GrievanceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Feature 10 – the triage inbox: log complaints, see the suggestion, decide.
 */
class ComplaintIntakeController extends Controller
{
    public function __construct(private readonly ComplaintTriageService $triage) {}

    public function index(Request $request): View
    {
        $this->authorize('viewAny', ComplaintIntake::class);
        $user = $request->user();
        $status = $request->string('status')->toString() ?: 'open';
        $intakes = ComplaintIntake::with(['loggedBy', 'suggestedBlock', 'repeatOf'])->visibleTo($user)
            ->when($status === 'open', fn ($q) => $q->open())
            ->when($status !== 'open' && $status !== 'all', fn ($q) => $q->where('status', $status))
            ->when($request->filled('category'), fn ($q) => $q->where(fn ($w) => $w->where('final_category', $request->string('category'))->orWhere(fn ($x) => $x->whereNull('final_category')->where('suggested_category', $request->string('category')))))
            ->when($request->filled('language'), fn ($q) => $q->where('language', $request->string('language')))
            ->when($request->boolean('repeats'), fn ($q) => $q->whereNotNull('repeat_of_id'))
            ->orderByRaw("CASE suggested_urgency WHEN 'critical' THEN 0 WHEN 'high' THEN 1 WHEN 'normal' THEN 2 ELSE 3 END")
            ->orderByDesc('received_at')
            ->paginate(20)->withQueryString();
        $visible = ComplaintIntake::visibleTo($user);

        return view('triage.index', [
            'intakes' => $intakes,
            'status' => $status,
            'counts' => [
                'new' => (clone $visible)->where('status', IntakeStatus::New->value)->count(),
                'critical' => (clone $visible)->open()->where('suggested_urgency', 'critical')->count(),
                'sensitive' => (clone $visible)->open()->where('sensitive', true)->count(),
                'repeats' => (clone $visible)->open()->whereNotNull('repeat_of_id')->count(),
            ],
            'accuracy' => $this->triage->accuracy(),
            'categories' => collect(config('triage.categories'))->map(fn ($c) => $c['label']),
            'statuses' => IntakeStatus::cases(),
            'languages' => ComplaintIntake::LANGUAGES,
        ]);
    }

    public function create(): View
    {
        $this->authorize('create', ComplaintIntake::class);

        return view('triage.create', ['channels' => ComplaintIntake::CHANNELS]);
    }

    public function store(StoreComplaintIntakeRequest $request): RedirectResponse
    {
        $this->authorize('create', ComplaintIntake::class);
        $data = $request->validated();

        if ($data['mode'] === 'batch') {
            $items = $this->triage->parseBatch($data['batch'] ?? '', $data['channel']);
            if ($items === []) {
                return back()->withInput()->withErrors(['batch' => 'No complaint found – each line needs at least 5 characters.']);
            }
            $created = $this->triage->receiveMany($items, $request->user());

            return redirect()->route('triage.index')->with('success', $created->count().' complaint(s) logged and triaged.');
        }

        $intake = $this->triage->receive(['channel' => $data['channel'], 'sender' => $data['sender'] ?? null, 'raw_text' => $data['raw_text'], 'received_at' => $data['received_at'] ?? null], $request->user());

        return redirect()->route('triage.show', $intake)->with('success', "Complaint {$intake->code} logged. Suggested: {$intake->categoryLabel()}, ".ucfirst($intake->suggested_urgency).' urgency.');
    }

    public function show(ComplaintIntake $intake): View
    {
        $this->authorize('view', $intake);
        $intake->load(['loggedBy', 'reviewedBy', 'suggestedBlock', 'repeatOf', 'repeats']);

        return view('triage.show', [
            'intake' => $intake,
            'grievance' => $intake->grievance(),
            'categories' => collect(config('triage.categories'))->map(fn ($c) => $c['label']),
            'urgencies' => ComplaintIntake::URGENCIES,
            'blocks' => Block::orderBy('code')->get(),
            'canConvert' => class_exists(GrievanceService::class),
        ]);
    }

    public function review(ReviewComplaintIntakeRequest $request, ComplaintIntake $intake): RedirectResponse
    {
        $this->authorize('triage', $intake);
        $data = $request->validated();
        $this->triage->review($intake, $data['category'], $data['urgency'], $request->user(), $data['note'] ?? null);

        return redirect()->route('triage.show', $intake)->with('success', 'Triage saved: '.$intake->categoryLabel().', '.ucfirst($data['urgency']).' urgency.');
    }

    public function convert(ConvertComplaintIntakeRequest $request, ComplaintIntake $intake): RedirectResponse
    {
        $this->authorize('triage', $intake);
        $data = $request->validated();
        if (! empty($data['household_code'])) {
            $household = Household::where('code', strtoupper(trim($data['household_code'])))->first();
            if (! $household) {
                return back()->withInput()->withErrors(['household_code' => 'No household with this code.']);
            }
            $data['household_id'] = $household->id;
        }
        $intake = $this->triage->convert($intake, $data['category'], $data['urgency'], $request->user(), $data);
        $grievance = $intake->grievance();

        return redirect()->route('grievances.show', $grievance)->with('success', "Grievance {$grievance->code} opened from complaint {$intake->code}. Response due by {$grievance->due_at->format('d M Y H:i')}.");
    }

    public function dismiss(DismissComplaintIntakeRequest $request, ComplaintIntake $intake): RedirectResponse
    {
        $this->authorize('triage', $intake);
        $data = $request->validated();
        $this->triage->dismiss($intake, $data['reason'], $request->user());

        return redirect()->route('triage.index')->with('success', "Complaint {$intake->code} dismissed.");
    }
}
