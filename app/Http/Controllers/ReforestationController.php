<?php

namespace App\Http\Controllers;

use App\Enums\PlotStatus;
use App\Models\Block;
use App\Models\Partner;
use App\Models\ReforestationPlot;
use App\Services\ReforestationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Feature 18 – plots, plantings and survival surveys.
 */
class ReforestationController extends Controller
{
    public function __construct(private readonly ReforestationService $reforestation) {}

    public function index(Request $request): View
    {
        $this->authorize('viewAny', ReforestationPlot::class);
        $plots = ReforestationPlot::with('block')
            ->when($request->filled('block'), fn ($q) => $q->where('block_id', $request->integer('block')))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')))
            ->when($request->filled('purpose'), fn ($q) => $q->where('purpose', $request->string('purpose')))
            ->orderBy('block_id')->orderBy('code')->get();

        return view('reforestation.index', [
            'plots' => $plots,
            'totals' => $this->reforestation->totals(),
            'byBlock' => $this->reforestation->byBlock(),
            'attention' => $this->reforestation->needsAttention(),
            'species' => $this->reforestation->species()->take(6),
            'blocks' => Block::orderBy('code')->get(),
            'statuses' => PlotStatus::cases(),
            'purposes' => config('reforestation.purposes'),
        ]);
    }

    public function create(): View
    {
        $this->authorize('create', ReforestationPlot::class);

        return view('reforestation.create', ['plot' => null] + $this->formOptions());
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('create', ReforestationPlot::class);
        $plot = $this->reforestation->createPlot($this->validatePlot($request), $request->user());

        return redirect()->route('reforestation.show', $plot)->with('success', "Plot {$plot->code} registered. Record the first planting when the seedlings go in.");
    }

    public function show(ReforestationPlot $plot): View
    {
        $this->authorize('view', $plot);
        $plot->load(['block', 'createdBy', 'plantings.plantedBy', 'surveys.surveyedBy']);

        return view('reforestation.show', [
            'plot' => $plot,
            'expected' => $this->reforestation->expectedSeedlings($plot),
            'vegetation' => $this->reforestation->vegetationCover()[$plot->block_id] ?? null,
            'issues' => config('reforestation.issues'),
            'actions' => config('reforestation.actions'),
        ]);
    }

    public function edit(ReforestationPlot $plot): View
    {
        $this->authorize('update', $plot);

        return view('reforestation.create', ['plot' => $plot] + $this->formOptions());
    }

    public function update(Request $request, ReforestationPlot $plot): RedirectResponse
    {
        $this->authorize('update', $plot);
        $this->reforestation->updatePlot($plot, $this->validatePlot($request));

        return redirect()->route('reforestation.show', $plot)->with('success', 'Plot updated.');
    }

    public function planting(Request $request, ReforestationPlot $plot): RedirectResponse
    {
        $this->authorize('record', $plot);
        $data = $request->validate([
            'planted_on' => ['required', 'date', 'before_or_equal:today'],
            'species' => ['required', 'string', 'max:120'],
            'seedlings' => ['required', 'integer', 'min:1', 'max:1000000'],
            'source' => ['nullable', 'string', 'max:120'],
            'participants' => ['nullable', 'integer', 'min:0', 'max:65000'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);
        try {
            $record = $this->reforestation->recordPlanting($plot, $data, $request->user());
        } catch (\RuntimeException $e) {
            return back()->withErrors(['seedlings' => $e->getMessage()]);
        }

        return redirect()->route('reforestation.show', $plot)->with('success', "{$record->seedlings} {$record->species} seedlings recorded; {$plot->fresh()->seedlingsPlanted()} planted on this plot so far.");
    }

    public function survey(Request $request, ReforestationPlot $plot): RedirectResponse
    {
        $this->authorize('record', $plot);
        $data = $request->validate([
            'surveyed_on' => ['required', 'date', 'before_or_equal:today'],
            'sampled' => ['required', 'integer', 'min:1', 'max:1000000'],
            'alive' => ['required', 'integer', 'min:0', 'lte:sampled'],
            'avg_height_cm' => ['nullable', 'numeric', 'min:0', 'max:5000'],
            'issues' => ['nullable', 'array'],
            'issues.*' => [Rule::in(array_keys(config('reforestation.issues')))],
            'action_needed' => ['nullable', Rule::in(array_keys(config('reforestation.actions')))],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);
        try {
            $survey = $this->reforestation->recordSurvey($plot, $data, $request->user());
        } catch (\RuntimeException $e) {
            return back()->withErrors(['sampled' => $e->getMessage()]);
        }
        $message = "Survival {$survey->survival_pct}% ({$survey->alive} of {$survey->sampled} alive).";
        if ($survey->isBelowThreshold()) {
            $message .= ' Below the '.config('reforestation.survival_threshold_pct').'% threshold: plan a replanting round.';
        } elseif ($plot->fresh()->status === PlotStatus::Established) {
            $message .= ' The plot now counts as established.';
        }

        return redirect()->route('reforestation.show', $plot)->with('success', $message);
    }

    public function close(Request $request, ReforestationPlot $plot): RedirectResponse
    {
        $this->authorize('manage', $plot);
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:300']]);
        $this->reforestation->close($plot, $data['reason'] ?? null);

        return redirect()->route('reforestation.show', $plot)->with('success', 'Plot closed.');
    }

    public function reopen(ReforestationPlot $plot): RedirectResponse
    {
        $this->authorize('manage', $plot);
        $this->reforestation->reopen($plot);

        return redirect()->route('reforestation.show', $plot)->with('success', 'Plot reopened.');
    }

    /** @return array<string,mixed> */
    private function validatePlot(Request $request): array
    {
        return $request->validate([
            'block_id' => ['required', 'integer', 'exists:blocks,id'],
            'name' => ['required', 'string', 'max:120'],
            'purpose' => ['required', Rule::in(array_keys(config('reforestation.purposes')))],
            'area_ha' => ['required', 'numeric', 'min:0.01', 'max:10000'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'target_seedlings' => ['nullable', 'integer', 'min:1', 'max:10000000'],
            'partner_id' => ['nullable', 'integer', class_exists(Partner::class) ? 'exists:partners,id' : 'min:1'],
            'managed_by' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);
    }

    /** @return array<string,mixed> */
    private function formOptions(): array
    {
        return [
            'blocks' => Block::orderBy('code')->get(),
            'purposes' => config('reforestation.purposes'),
            'partners' => class_exists(Partner::class) && Schema::hasTable('partners') ? Partner::active()->orderBy('name')->get() : collect(),
        ];
    }
}
