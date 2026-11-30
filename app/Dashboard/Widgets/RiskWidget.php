<?php

namespace App\Dashboard\Widgets;

use App\Dashboard\AbstractWidget;
use App\Enums\RiskTier;
use App\Models\BlockRiskScore;
use App\Services\RiskScoringService;

/**
 * Feature 15 – blocks at high or severe risk.
 */
class RiskWidget extends AbstractWidget
{
    public function __construct(private readonly RiskScoringService $service) {}

    public function order(): int
    {
        return 52;
    }

    public function cards(): array
    {
        $high = BlockRiskScore::latestPerBlock()->whereIn('tier', [RiskTier::High->value, RiskTier::Severe->value])->count();

        return [
            ['High-risk blocks', $high, route('risk.index'), 'high or severe flood/landslide tier'],
        ];
    }

    public function actions(): array
    {
        return [
            ['Record rainfall', route('risk.rainfall'), 'btn-outline-secondary', 'record', BlockRiskScore::class],
        ];
    }

    public function view(): ?string
    {
        return 'dashboard.widgets.risk';
    }

    public function data(): array
    {
        return ['scores' => $this->service->current()->take(5)];
    }
}
