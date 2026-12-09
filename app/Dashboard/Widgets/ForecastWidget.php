<?php

namespace App\Dashboard\Widgets;

use App\Dashboard\AbstractWidget;
use App\Models\DemandForecastRun;
use App\Services\DemandForecastService;

/**
 * Feature 6 – stock shortfalls against the latest demand forecast.
 */
class ForecastWidget extends AbstractWidget
{
    public function __construct(private readonly DemandForecastService $service) {}

    public function order(): int
    {
        return 33;
    }

    public function cards(): array
    {
        $run = $this->service->latest();
        $short = $run ? $run->shortfalls()->count() : 0;

        return [
            ['Forecast shortfalls', $short, route('forecasts.index', ['short' => 1]), $run ? "next {$run->horizon_days} days · {$run->code}" : 'no forecast yet'],
        ];
    }

    public function actions(): array
    {
        return [
            ['Demand forecast', route('forecasts.index'), 'btn-outline-secondary', 'viewAny', DemandForecastRun::class],
        ];
    }

    public function view(): ?string
    {
        return 'dashboard.widgets.forecasts';
    }

    public function data(): array
    {
        $run = $this->service->latest();

        return ['run' => $run, 'lines' => $run ? $run->lines()->with(['point', 'item'])->limit(5)->get() : collect()];
    }
}
