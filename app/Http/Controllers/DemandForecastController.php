<?php

namespace App\Http\Controllers;

use App\Models\DemandForecastRun;
use App\Models\DistributionPoint;
use App\Services\DemandForecastService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Feature 6 – forecast runs, the per-point view and the shortfall list.
 */
class DemandForecastController extends Controller
{
    public function __construct(private readonly DemandForecastService $service) {}

    public function index(Request $request): View
    {
        $this->authorize('viewAny', DemandForecastRun::class);
        $run = $request->filled('run') ? DemandForecastRun::findOrFail($request->integer('run')) : $this->service->latest();
        $lines = $run?->lines()->with(['point.block', 'point.warehouse', 'item'])
            ->when($request->filled('point'), fn ($q) => $q->where('distribution_point_id', $request->integer('point')))
            ->when($request->boolean('short'), fn ($q) => $q->where('shortfall', '>', 0))
            ->get() ?? collect();

        return view('forecasts.index', [
            'run' => $run,
            'runs' => DemandForecastRun::with('generatedBy')->latest('generated_at')->latest('id')->limit(10)->get(),
            'lines' => $lines,
            'byPoint' => $lines->groupBy('distribution_point_id'),
            'points' => DistributionPoint::orderBy('code')->get(),
            'horizons' => config('forecast.horizons'),
            'defaultHorizon' => (int) config('forecast.default_horizon'),
            'totals' => [
                'recommended' => $lines->sum(fn ($l) => (float) $l->recommended_qty),
                'shortfalls' => $lines->filter->hasShortfall()->count(),
                'short_qty' => $lines->sum(fn ($l) => (float) $l->shortfall),
            ],
        ]);
    }

    public function point(Request $request, DistributionPoint $point): View
    {
        $this->authorize('viewAny', DemandForecastRun::class);
        $run = $request->filled('run') ? DemandForecastRun::findOrFail($request->integer('run')) : $this->service->latest();
        $lines = $run ? $run->lines()->with('item')->where('distribution_point_id', $point->id)->orderBy('item_id')->get() : collect();

        return view('forecasts.point', [
            'point' => $point->load(['block', 'warehouse']),
            'run' => $run,
            'lines' => $lines,
            'households' => $this->service->catchment($point)->count(),
            'uplift' => $this->service->uplift($point),
        ]);
    }

    public function generate(Request $request): RedirectResponse
    {
        $this->authorize('generate', DemandForecastRun::class);
        $data = $request->validate([
            'horizon_days' => ['required', 'integer', Rule::in(config('forecast.horizons'))],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);
        $run = $this->service->generate((int) $data['horizon_days'], $request->user(), null, $data['notes'] ?? null);
        $summary = $run->summary;

        return redirect()->route('forecasts.index', ['run' => $run->id])->with('success', sprintf(
            '%s generated for the next %d days: %d point/item line(s), %d with a stock shortfall (%s).',
            $run->code, $run->horizon_days, $summary['lines'], $summary['shortfalls'], $run->method === 'ml-service' ? 'ML service' : 'local smoothing'));
    }
}
