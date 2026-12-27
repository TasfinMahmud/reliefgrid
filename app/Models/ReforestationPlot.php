<?php

namespace App\Models;

use App\Enums\PlotStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Feature 18 – a piece of land being replanted: a slope above shelters, a woodlot,
 * a home-garden cluster. Plantings add seedlings, surveys measure how many survive.
 */
class ReforestationPlot extends Model
{
    protected $fillable = [
        'code', 'block_id', 'name', 'purpose', 'area_ha', 'latitude', 'longitude', 'target_seedlings',
        'partner_id', 'managed_by', 'status', 'notes', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'status' => PlotStatus::class,
            'area_ha' => 'decimal:2',
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
            'target_seedlings' => 'integer',
        ];
    }

    public function block(): BelongsTo
    {
        return $this->belongsTo(Block::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function plantings(): HasMany
    {
        return $this->hasMany(PlantingRecord::class)->orderByDesc('planted_on')->orderByDesc('id');
    }

    public function surveys(): HasMany
    {
        return $this->hasMany(SurvivalSurvey::class)->orderByDesc('surveyed_on')->orderByDesc('id');
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->where('status', '!=', PlotStatus::Closed->value);
    }

    /** Feature 8 partner managing the plot, when that feature is installed. */
    public function partner(): ?Partner
    {
        if (! $this->partner_id || ! class_exists(Partner::class)) {
            return null;
        }

        return Partner::find($this->partner_id);
    }

    public function purposeLabel(): string
    {
        return config('reforestation.purposes')[$this->purpose] ?? ucfirst(str_replace('_', ' ', $this->purpose));
    }

    public function seedlingsPlanted(): int
    {
        return (int) $this->plantings()->sum('seedlings');
    }

    public function latestSurvey(): ?SurvivalSurvey
    {
        return $this->surveys()->first();
    }

    /** Survival rate of the latest survey, if any. */
    public function survivalPct(): ?float
    {
        $survey = $this->latestSurvey();

        return $survey ? (float) $survey->survival_pct : null;
    }

    /** Seedlings believed alive: planted × latest survival rate (or all, before a survey). */
    public function seedlingsAlive(): int
    {
        $planted = $this->seedlingsPlanted();
        $pct = $this->survivalPct();

        return $pct === null ? $planted : (int) round($planted * $pct / 100);
    }

    public function targetProgressPct(): ?int
    {
        if (! $this->target_seedlings) {
            return null;
        }

        return (int) min(100, round($this->seedlingsPlanted() / $this->target_seedlings * 100));
    }

    public function needsReplanting(): bool
    {
        $pct = $this->survivalPct();

        return $pct !== null && $pct < (float) config('reforestation.survival_threshold_pct');
    }

    /** A planted plot that has not been surveyed within the survey interval. */
    public function surveyOverdue(): bool
    {
        if ($this->status !== PlotStatus::Planted) {
            return false;
        }
        $last = $this->latestSurvey()?->surveyed_on ?? $this->plantings()->min('planted_on');
        if (! $last) {
            return false;
        }

        return now()->startOfDay()->diffInDays(Carbon::parse($last)->startOfDay(), false) < -(int) config('reforestation.survey_interval_days');
    }

    public static function nextCode(): string
    {
        return sprintf('RP-%03d', (int) static::max('id') + 1);
    }
}
