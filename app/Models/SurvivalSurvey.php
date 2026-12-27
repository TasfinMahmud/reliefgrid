<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Feature 18 – a survival count on a plot: a sample of seedlings is checked and the share alive recorded.
 */
class SurvivalSurvey extends Model
{
    protected $fillable = ['reforestation_plot_id', 'surveyed_on', 'sampled', 'alive', 'survival_pct', 'avg_height_cm', 'issues', 'action_needed', 'surveyed_by', 'notes'];

    protected function casts(): array
    {
        return ['surveyed_on' => 'date', 'sampled' => 'integer', 'alive' => 'integer', 'survival_pct' => 'decimal:1', 'avg_height_cm' => 'decimal:1', 'issues' => 'array'];
    }

    public function plot(): BelongsTo
    {
        return $this->belongsTo(ReforestationPlot::class, 'reforestation_plot_id');
    }

    public function surveyedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'surveyed_by');
    }

    public function issueLabels(): array
    {
        $all = config('reforestation.issues');

        return array_map(fn ($k) => $all[$k] ?? $k, $this->issues ?? []);
    }

    public function actionLabel(): string
    {
        return config('reforestation.actions')[$this->action_needed] ?? ucfirst($this->action_needed);
    }

    public function isBelowThreshold(): bool
    {
        return (float) $this->survival_pct < (float) config('reforestation.survival_threshold_pct');
    }
}
