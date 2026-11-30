<?php

namespace App\Http\Controllers;

use App\Enums\RiskTier;
use App\Models\Block;
use App\Models\BlockRiskProfile;
use App\Models\BlockRiskScore;
use App\Models\RainfallReading;
use App\Services\RiskScoringService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Feature 15 – block risk overview, drivers, inputs and priorities.
 */
class RiskController extends Controller
{
    public function __construct(private readonly RiskScoringService $service) {}

    public function index(Request $request): View
    {
        $this->authorize('viewAny', BlockRiskScore::class);
        $current = $this->service->current();
        $scored = $current->pluck('block_id');

        return view('risk.index', [
            'scores' => $request->filled('tier') ? $current->where('tier', RiskTier::tryFrom($request->string('tier'))) : $current,
            'unscored' => Block::whereNotIn('id', $scored)->orderBy('code')->get(),
            'tiers' => RiskTier::cases(),
            'counts' => $current->countBy(fn ($s) => $s->tier->value),
        ]);
    }

    public function show(Block $block): View
    {
        $this->authorize('viewAny', BlockRiskScore::class);

        return view('risk.show', [
            'block' => $block,
            'score' => BlockRiskScore::where('block_id', $block->id)->latest('id')->first(),
            'history' => BlockRiskScore::where('block_id', $block->id)->latest('id')->limit(12)->get(),
            'profile' => BlockRiskProfile::where('block_id', $block->id)->first() ?? new BlockRiskProfile(['drainage' => 'fair', 'vegetation_cover' => 'moderate']),
            'rainfall' => RainfallReading::with('recordedBy')->where('block_id', $block->id)->orderByDesc('reading_date')->limit(14)->get(),
        ]);
    }

    public function profile(Request $request, Block $block): RedirectResponse
    {
        $this->authorize('record', BlockRiskScore::class);
        $data = $request->validate([
            'slope_degrees' => ['required', 'numeric', 'min:0', 'max:80'],
            'height_above_stream_m' => ['nullable', 'numeric', 'min:0', 'max:500'],
            'distance_to_stream_m' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'drainage' => ['required', Rule::in(array_keys(BlockRiskProfile::DRAINAGE))],
            'vegetation_cover' => ['required', Rule::in(array_keys(BlockRiskProfile::VEGETATION))],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);
        $score = $this->service->updateProfile($block, $data, $request->user());

        return redirect()->route('risk.blocks.show', $block)->with('success', "Terrain saved. {$block->code} is now {$score->tier->label()} risk.");
    }

    public function rainfallForm(Request $request): View
    {
        $this->authorize('record', BlockRiskScore::class);
        $date = $request->date('date') ?? now();

        return view('risk.rainfall', [
            'date' => $date,
            'blocks' => Block::orderBy('code')->get(),
            'existing' => RainfallReading::whereDate('reading_date', $date->toDateString())->pluck('rainfall_mm', 'block_id'),
        ]);
    }

    public function rainfall(Request $request): RedirectResponse
    {
        $this->authorize('record', BlockRiskScore::class);
        $data = $request->validate([
            'reading_date' => ['required', 'date', 'before_or_equal:today', 'after:-1 year'],
            'source' => ['required', Rule::in(['gauge', 'manual'])],
            'rainfall' => ['required', 'array'],
            'rainfall.*' => ['nullable', 'numeric', 'min:0', 'max:1000'],
        ], ['reading_date.before_or_equal' => 'Rainfall cannot be recorded for a future date.']);

        $saved = $this->service->recordRainfall($data['reading_date'], $data['rainfall'], $request->user(), $data['source']);
        if ($saved === 0) {
            return back()->withInput()->withErrors(['rainfall' => 'Enter the rainfall of at least one block.']);
        }

        return redirect()->route('risk.index')->with('success', "{$saved} reading(s) saved and the blocks rescored.");
    }

    public function recompute(Request $request): RedirectResponse
    {
        $this->authorize('recompute', BlockRiskScore::class);
        $scores = $this->service->computeAll($request->user());

        return redirect()->route('risk.index')->with('success', $scores->count().' blocks rescored.');
    }

    public function priorities(): View
    {
        $this->authorize('viewAny', BlockRiskScore::class);

        return view('risk.priorities', [
            'blocks' => $this->service->prepositioning(),
            'repairs' => $this->service->repairQueue(),
        ]);
    }
}
