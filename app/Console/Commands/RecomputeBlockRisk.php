<?php

namespace App\Console\Commands;

use App\Services\RiskScoringService;
use Illuminate\Console\Command;

/**
 * Feature 15 – rescore every block (e.g. after importing rainfall data).
 */
class RecomputeBlockRisk extends Command
{
    protected $signature = 'risk:recompute';

    protected $description = 'Recompute the flood and landslide risk score of every block (Feature 15)';

    public function handle(RiskScoringService $service): int
    {
        foreach ($service->computeAll() as $score) {
            $this->line(sprintf('%-6s %-9s flood %5.1f  landslide %5.1f', $score->block->code, $score->tier->label(), $score->flood_score, $score->landslide_score));
        }

        return self::SUCCESS;
    }
}
