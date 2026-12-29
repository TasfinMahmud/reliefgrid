<?php

namespace App\Http\Controllers;

use App\Enums\PlotStatus;
use App\Http\Requests\Reforestation\CloseReforestationRequest;
use App\Http\Requests\Reforestation\PlantingReforestationRequest;
use App\Http\Requests\Reforestation\PlotRequest;
use App\Http\Requests\Reforestation\SurveyReforestationRequest;
use App\Models\Block;
use App\Models\Partner;
use App\Models\ReforestationPlot;
use App\Services\ReforestationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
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
        $plots = ReforestationPlot::with('block')->withFigures()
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

    public function store(PlotRequest $request): RedirectResponse
    {
        $this->authorize('create', ReforestationPlot::class);
        $plot = $this->reforestation->createPlot($request->validated(), $request->user());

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

    public function update(PlotRequest $request, ReforestationPlot $plot): RedirectResponse
    {
        $this->authorize('update', $plot);
        $this->reforestation->updatePlot($plot, $request->validated());

        return redirect()->route('reforestation.show', $plot)->with('success', 'Plot updated.');
    }

    public function planting(PlantingReforestationRequest $request, ReforestationPlot $plot): RedirectResponse
    {
        $this->authorize('record', $plot);
        $data = $request->validated();
        $record = $this->reforestation->recordPlanting($plot, $data, $request->user());

        return redirect()->route('reforestation.show', $plot)->with('success', "{$record->seedlings} {$record->species} seedlings recorded; {$plot->fresh()->seedlingsPlanted()} planted on this plot so far.");
    }

    public function survey(SurveyReforestationRequest $request, ReforestationPlot $plot): RedirectResponse
    {
        $this->authorize('record', $plot);
        $data = $request->validated();
        $survey = $this->reforestation->recordSurvey($plot, $data, $request->user());
        $message = "Survival {$survey->survival_pct}% ({$survey->alive} of {$survey->sampled} alive).";
        if ($survey->isBelowThreshold()) {
            $message .= ' Below the '.config('reforestation.survival_threshold_pct').'% threshold: plan a replanting round.';
        } elseif ($plot->fresh()->status === PlotStatus::Established) {
            $message .= ' The plot now counts as established.';
        }

        return redirect()->route('reforestation.show', $plot)->with('success', $message);
    }

    public function close(CloseReforestationRequest $request, ReforestationPlot $plot): RedirectResponse
    {
        $this->authorize('manage', $plot);
        $data = $request->validated();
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
    private function formOptions(): array
    {
        return [
            'blocks' => Block::orderBy('code')->get(),
            'purposes' => config('reforestation.purposes'),
            'partners' => class_exists(Partner::class) && Schema::hasTable('partners') ? Partner::active()->orderBy('name')->get() : collect(),
        ];
    }
}
