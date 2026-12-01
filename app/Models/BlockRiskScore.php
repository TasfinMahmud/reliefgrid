<?php

namespace App\Models;

use App\Enums\RiskTier;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Feature 15 – a computed flood/landslide score for a block, with its drivers.
 * Scores are never overwritten; the latest one per block is the current tier.
 */
class BlockRiskScore extends Model
{
    protected $fillable = ['block_id', 'flood_score', 'landslide_score', 'overall_score', 'tier', 'drivers', 'inputs', 'computed_at', 'computed_by'];

    protected function casts(): array
    {
        return [
            'tier' => RiskTier::class,
            'flood_score' => 'decimal:1',
            'landslide_score' => 'decimal:1',
            'overall_score' => 'decimal:1',
            'drivers' => 'array',
            'inputs' => 'array',
            'computed_at' => 'datetime',
        ];
    }

    public function block(): BelongsTo
    {
        return $this->belongsTo(Block::class);
    }

    public function computedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'computed_by');
    }

    /** Only the most recent score of every block. */
    public function scopeLatestPerBlock(Builder $query): Builder
    {
        return $query->whereIn('id', static::query()->selectRaw('MAX(id)')->groupBy('block_id'));
    }

    /** The hazard with the higher score. */
    public function mainHazard(): string
    {
        return (float) $this->landslide_score >= (float) $this->flood_score ? 'landslide' : 'flood';
    }

    /** Biggest contributing factor across both hazards. */
    public function topDriver(): ?array
    {
        return collect($this->drivers)->sortByDesc('points')->first();
    }
}
