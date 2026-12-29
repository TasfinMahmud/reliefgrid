<?php

namespace App\Http\Controllers;

use App\Enums\ReferralStatus;
use App\Enums\ReferralUrgency;
use App\Enums\ServiceCategory;
use App\Http\Requests\Referrals\CloseReferralRequest;
use App\Http\Requests\Referrals\CompleteReferralRequest;
use App\Http\Requests\Referrals\DecideReferralRequest;
use App\Http\Requests\Referrals\NoteReferralRequest;
use App\Http\Requests\Referrals\StartReferralRequest;
use App\Http\Requests\Referrals\StoreReferralRequest;
use App\Models\Block;
use App\Models\Grievance;
use App\Models\Household;
use App\Models\PartnerService;
use App\Models\Referral;
use App\Services\PartnerDirectoryService;
use App\Services\ReferralService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Feature 9 – referral list, intake and follow-up.
 */
class ReferralController extends Controller
{
    public function __construct(private readonly ReferralService $service, private readonly PartnerDirectoryService $directory) {}

    public function index(Request $request): View
    {
        $this->authorize('viewAny', Referral::class);
        $user = $request->user();
        $referrals = Referral::with(['service.partner', 'household', 'block', 'referredBy'])->visibleTo($user)
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')))
            ->when($request->filled('category'), fn ($q) => $q->whereHas('service', fn ($s) => $s->where('category', $request->string('category'))))
            ->when($request->filled('service'), fn ($q) => $q->where('partner_service_id', $request->integer('service')))
            ->when($request->boolean('overdue'), fn ($q) => $q->overdue())
            ->when($request->boolean('mine'), fn ($q) => $q->where('referred_by', $user->id))
            ->orderByRaw("CASE WHEN status IN ('pending','accepted') THEN 0 WHEN status = 'in_service' THEN 1 ELSE 2 END")
            ->orderBy('feedback_due_at')
            ->paginate(20)->withQueryString();
        $visible = Referral::visibleTo($user);

        return view('referrals.index', [
            'referrals' => $referrals,
            'counts' => [
                'awaiting' => (clone $visible)->awaitingFeedback()->count(),
                'overdue' => (clone $visible)->overdue()->count(),
                'in_service' => (clone $visible)->where('status', ReferralStatus::InService->value)->count(),
                'mine' => (clone $visible)->open()->where('referred_by', $user->id)->count(),
            ],
            'statuses' => ReferralStatus::cases(),
            'categories' => ServiceCategory::options(),
            'services' => PartnerService::orderBy('name')->get(),
        ]);
    }

    public function create(Request $request): View
    {
        $this->authorize('create', Referral::class);
        $household = $request->filled('household_id') ? Household::find($request->integer('household_id')) : null;
        $grievance = $request->filled('grievance') && class_exists(Grievance::class) ? Grievance::find($request->integer('grievance')) : null;
        $household ??= $grievance?->household;
        $blockId = old('block_id', $household?->block_id ?? $grievance?->block_id);

        return view('referrals.create', [
            'household' => $household,
            'grievance' => $grievance,
            'blocks' => Block::orderBy('code')->get(),
            'blockId' => $blockId,
            'services' => $this->directory->reachable(null),
            'selectedService' => old('partner_service_id', $request->integer('service') ?: null),
            'urgencies' => ReferralUrgency::cases(),
            'capacity' => fn (PartnerService $s) => $this->service->capacity($s),
        ]);
    }

    public function store(StoreReferralRequest $request): RedirectResponse
    {
        $this->authorize('create', Referral::class);
        $data = $request->validated();

        if (! empty($data['household_code'])) {
            $household = Household::where('code', strtoupper(trim($data['household_code'])))->first();
            if (! $household) {
                return back()->withInput()->withErrors(['household_code' => 'No household with this code.']);
            }
            $data['household_id'] = $household->id;
        }
        $referral = $this->service->create($data, $request->user());

        return redirect()->route('referrals.show', $referral)->with('success', "Referral {$referral->code} sent to {$referral->service->name}. Partner reply due by {$referral->feedback_due_at->format('d M Y H:i')}.");
    }

    public function show(Referral $referral): View
    {
        $this->authorize('view', $referral);
        $referral->load(['service.partner', 'service.blocks', 'household.block', 'block', 'referredBy', 'closedBy', 'events.user']);

        return view('referrals.show', ['referral' => $referral, 'grievance' => $referral->grievance(), 'capacity' => $this->service->capacity($referral->service, $referral->referred_at)]);
    }

    public function decide(DecideReferralRequest $request, Referral $referral): RedirectResponse
    {
        $this->authorize('act', $referral);
        $data = $request->validated();
        $this->service->decide($referral, $data['decision'] === 'accepted', $data['feedback'] ?? null, $request->user());

        return redirect()->route('referrals.show', $referral)->with('success', 'Partner reply recorded: '.$data['decision'].'.');
    }

    public function start(StartReferralRequest $request, Referral $referral): RedirectResponse
    {
        $this->authorize('act', $referral);
        $data = $request->validated();
        $this->service->start($referral, $data['note'] ?? null, $request->user());

        return redirect()->route('referrals.show', $referral)->with('success', 'Service started.');
    }

    public function complete(CompleteReferralRequest $request, Referral $referral): RedirectResponse
    {
        $this->authorize('act', $referral);
        $data = $request->validated();
        $this->service->complete($referral, $data['outcome'], $request->user());

        return redirect()->route('referrals.show', $referral)->with('success', 'Referral completed.');
    }

    public function close(CloseReferralRequest $request, Referral $referral): RedirectResponse
    {
        $this->authorize('close', $referral);
        $data = $request->validated();
        $this->service->close($referral, $data['reason'], $request->user());

        return redirect()->route('referrals.show', $referral)->with('success', 'Referral closed.');
    }

    public function note(NoteReferralRequest $request, Referral $referral): RedirectResponse
    {
        $this->authorize('act', $referral);
        $data = $request->validated();
        $this->service->note($referral, $data['note'], $request->user());

        return redirect()->route('referrals.show', $referral)->with('success', 'Note added.');
    }
}
