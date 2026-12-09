<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Feature 6 – forecast of one item at one distribution point for the run's horizon.
 */
class DemandForecastLine extends Model
{
    protected $fillable = [
        'demand_forecast_run_id', 'distribution_point_id', 'item_id', 'history', 'weeks_with_history', 'weekly_rate', 'trend',
        'forecast_qty', 'planned_qty', 'uplift_pct', 'recommended_qty', 'stock_available', 'shortfall', 'confidence', 'drivers',
    ];

    protected function casts(): array
    {
        return [
            'history' => 'array',
            'drivers' => 'array',
            'weeks_with_history' => 'integer',
            'weekly_rate' => 'decimal:2',
            'trend' => 'decimal:2',
            'forecast_qty' => 'decimal:2',
            'planned_qty' => 'decimal:2',
            'uplift_pct' => 'decimal:1',
            'recommended_qty' => 'decimal:2',
            'stock_available' => 'decimal:2',
            'shortfall' => 'decimal:2',
        ];
    }

    public function run(): BelongsTo
    {
        return $this->belongsTo(DemandForecastRun::class, 'demand_forecast_run_id');
    }

    public function point(): BelongsTo
    {
        return $this->belongsTo(DistributionPoint::class, 'distribution_point_id');
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    public function hasShortfall(): bool
    {
        return (float) $this->shortfall > 0;
    }

    /** Share of the recommended quantity covered by stock, 0–100. */
    public function coveragePct(): int
    {
        $recommended = (float) $this->recommended_qty;
        if ($recommended <= 0) {
            return 100;
        }

        return (int) min(100, round((float) $this->stock_available / $recommended * 100));
    }

    public function confidenceBadgeClass(): string
    {
        return match ($this->confidence) {
            'high' => 'bg-success',
            'medium' => 'bg-info text-dark',
            default => 'bg-light text-dark border',
        };
    }
}
