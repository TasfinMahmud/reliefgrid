<?php

namespace App\Dashboard\Widgets;

use App\Dashboard\AbstractWidget;
use App\Models\ReforestationPlot;
use App\Services\ReforestationService;

/**
 * Feature 18 – seedlings planted, survival and plots needing a visit.
 */
class ReforestationWidget extends AbstractWidget
{
    public function __construct(private readonly ReforestationService $reforestation) {}

    public function order(): int
    {
        return 38;
    }

    public function cards(): array
    {
        $t = $this->reforestation->totals();

        return [
            ['Seedlings alive', number_format($t['alive']), route('reforestation.index'), $t['survival'] !== null ? $t['survival'].'% survival · '.$t['replant'].' plot(s) to replant' : $t['planted'].' planted, no survey yet'],
        ];
    }

    public function actions(): array
    {
        return [
            ['Register a plot', route('reforestation.create'), 'btn-outline-secondary', 'create', ReforestationPlot::class],
        ];
    }

    public function view(): ?string
    {
        return 'dashboard.widgets.reforestation';
    }

    public function data(): array
    {
        return ['attention' => $this->reforestation->needsAttention()->take(5)];
    }
}
