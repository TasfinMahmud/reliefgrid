<?php

namespace App\Models;

use App\Enums\PlotStatus;
use App\Models\Concerns\HasRecordCode;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * Feature 18 – a piece of land being replanted: a slope above shelters, a woodlot,
 * a home-garden cluster. Plantings add seedlings, surveys measure how many survive.
 */
class ReforestationPlot extends Model
{
    use HasRecordCode;

    public const CODE_FORMAT = 'RP-%03d';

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

    /** The most recent survey (by date, then id) as a relation, so that lists can load it in one query. */
    public function newestSurvey(): HasOne
    {
        return $this->hasOne(SurvivalSurvey::class)->ofMany(['surveyed_on' => 'max', 'id' => 'max']);
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->where('status', '!=', PlotStatus::Closed->value);
    }

    /**
     * Load what the figures below need (seedlings planted, first planting, latest survey) together with
     * the plots, so a list of plots costs three queries instead of several per plot.
     */
    public function scopeWithFigures(Builder $query): Builder
    {
        return $query->withSum('plantings as planted_total', 'seedlings')
            ->withMin('plantings as first_planted_on', 'planted_on')
            ->with('newestSurvey');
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
        if (array_key_exists('planted_total', $this->attributes)) {
            return (int) $this->attributes['planted_total'];           // loaded by withFigures()
        }

        return (int) ($this->relationLoaded('plantings') ? $this->plantings->sum('seedlings') : $this->plantings()->sum('seedlings'));
    }

    public function latestSurvey(): ?SurvivalSurvey
    {
        if ($this->relationLoaded('newestSurvey')) {
            return $this->newestSurvey;
        }

        return $this->relationLoaded('surveys') ? $this->surveys->first() : $this->surveys()->first();   // the relation is ordered newest first
    }

    public function firstPlantedOn(): ?Carbon
    {
        $date = array_key_exists('first_planted_on', $this->attributes)
            ? $this->attributes['first_planted_on']
            : ($this->relationLoaded('plantings') ? $this->plantings->min('planted_on') : $this->plantings()->min('planted_on'));

        return $date ? Carbon::parse($date) : null;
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
        $last = $this->latestSurvey()?->surveyed_on ?? $this->firstPlantedOn();
        if (! $last) {
            return false;
        }

        return now()->startOfDay()->diffInDays(Carbon::parse($last)->startOfDay(), false) < -(int) config('reforestation.survey_interval_days');
    }
}
