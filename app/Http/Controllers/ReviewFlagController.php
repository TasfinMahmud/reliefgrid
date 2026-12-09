<?php

namespace App\Http\Controllers;

use App\Enums\ReviewFlagStatus;
use App\Enums\ReviewFlagType;
use App\Models\Block;
use App\Models\Household;
use App\Models\ReviewFlag;
use App\Services\DuplicateDetectionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Feature 4 – review queue for possible duplicates and anomalies, and the
 * pre-registration look-alike check.
 */
class ReviewFlagController extends Controller
{
    public function __construct(private readonly DuplicateDetectionService $service) {}

    public function index(Request $request): View
    {
        $this->authorize('viewAny', ReviewFlag::class);
        $status = $request->string('status')->toString() ?: 'pending';

        $flags = ReviewFlag::with(['household.block', 'relatedHousehold.block', 'reviewedBy'])
            ->when($status !== 'all', fn ($q) => $q->where('status', $status))
            ->when($request->filled('type'), fn ($q) => $q->where('type', $request->string('type')))
            ->orderByRaw("CASE WHEN status = 'pending' THEN 0 ELSE 1 END")
            ->orderByDesc('score')->orderByDesc('detected_at')
            ->paginate(25)->withQueryString();

        return view('review.index', [
            'flags' => $flags,
            'status' => $status,
            'counts' => [
                'duplicates' => ReviewFlag::pending()->duplicates()->count(),
                'anomalies' => ReviewFlag::pending()->anomalies()->count(),
                'confirmed' => ReviewFlag::where('status', ReviewFlagStatus::Confirmed->value)->count(),
                'dismissed' => ReviewFlag::where('status', ReviewFlagStatus::Dismissed->value)->count(),
            ],
            'statuses' => ReviewFlagStatus::cases(),
            'types' => ReviewFlagType::cases(),
            'lastScan' => ReviewFlag::max('last_seen_at'),
        ]);
    }

    public function show(ReviewFlag $flag): View
    {
        $this->authorize('view', $flag);
        $flag->load(['household.block', 'household.activeToken', 'household.registeredBy', 'relatedHousehold.block', 'relatedHousehold.activeToken', 'relatedHousehold.registeredBy', 'reviewedBy']);

        return view('review.show', [
            'flag' => $flag,
            'otherFlags' => ReviewFlag::involving($flag->household_id)->whereKeyNot($flag->id)->with(['household', 'relatedHousehold'])->latest('detected_at')->limit(10)->get(),
        ]);
    }

    public function confirm(Request $request, ReviewFlag $flag): RedirectResponse
    {
        $this->authorize('review', $flag);
        $data = $request->validate([
            'keep' => ['required', 'integer', Rule::in([$flag->household_id, $flag->related_household_id])],
            'note' => ['nullable', 'string', 'max:1000'],
        ], ['keep.in' => 'Choose which of the two households to keep.']);

        $flag = $this->service->confirmDuplicate($flag, Household::findOrFail($data['keep']), $request->user(), $data['note'] ?? null);

        return redirect()->route('review.show', $flag)->with('success', 'Duplicate confirmed: '.$flag->resolution.'.');
    }

    public function dismiss(Request $request, ReviewFlag $flag): RedirectResponse
    {
        $this->authorize('review', $flag);
        $data = $request->validate(['note' => ['required', 'string', 'min:5', 'max:1000']]);
        $this->service->dismiss($flag, $request->user(), $data['note']);

        return redirect()->route('review.index')->with('success', 'Flag dismissed.');
    }

    public function resolve(Request $request, ReviewFlag $flag): RedirectResponse
    {
        $this->authorize('review', $flag);
        $data = $request->validate(['note' => ['required', 'string', 'min:5', 'max:1000']]);
        $this->service->resolveAnomaly($flag, $request->user(), $data['note']);

        return redirect()->route('review.index')->with('success', 'Anomaly resolved.');
    }

    public function scan(Request $request): RedirectResponse
    {
        $this->authorize('scan', ReviewFlag::class);
        $stats = $this->service->scan($request->user());

        return redirect()->route('review.index')->with('success', sprintf(
            'Scan finished: %d pair(s) compared, %d possible duplicate(s) and %d anomaly(ies) flagged (%d new), %d cleared.',
            $stats['compared'], $stats['duplicates'], $stats['anomalies'], $stats['new'], $stats['cleared']));
    }

    /** Look-alike check before registering a household. */
    public function check(Request $request): View
    {
        $this->authorize('check', ReviewFlag::class);
        $data = $request->validate([
            'head_name' => ['nullable', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:30'],
            'block_id' => ['nullable', 'integer', 'exists:blocks,id'],
            'shelter_number' => ['nullable', 'string', 'max:30'],
            'head_age' => ['nullable', 'integer', 'min:1', 'max:120'],
            'household_size' => ['nullable', 'integer', 'min:1', 'max:60'],
        ]);
        $searched = collect($data)->filter(fn ($v) => $v !== null && $v !== '')->isNotEmpty();

        return view('review.check', [
            'input' => $data,
            'blocks' => Block::orderBy('code')->get(),
            'matches' => $searched ? $this->service->matchesFor($data) : collect(),
            'searched' => $searched,
        ]);
    }
}
