<?php

namespace App\Models;

use App\Enums\ReviewFlagStatus;
use App\Enums\ReviewFlagType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Feature 4 – a finding for human review: two households that look like the same
 * family registered twice, or a single registration with implausible data.
 */
class ReviewFlag extends Model
{
    protected $table = 'household_review_flags';

    protected $fillable = [
        'fingerprint', 'type', 'household_id', 'related_household_id', 'rule', 'score', 'signals', 'status',
        'detected_at', 'last_seen_at', 'reviewed_by', 'reviewed_at', 'review_note', 'resolution',
    ];

    protected function casts(): array
    {
        return [
            'type' => ReviewFlagType::class,
            'status' => ReviewFlagStatus::class,
            'score' => 'decimal:1',
            'signals' => 'array',
            'detected_at' => 'datetime',
            'last_seen_at' => 'datetime',
            'reviewed_at' => 'datetime',
        ];
    }

    public function household(): BelongsTo
    {
        return $this->belongsTo(Household::class);
    }

    public function relatedHousehold(): BelongsTo
    {
        return $this->belongsTo(Household::class, 'related_household_id');
    }

    public function reviewedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function scopePending(Builder $query): Builder
    {
        return $query->where('status', ReviewFlagStatus::Pending->value);
    }

    public function scopeDuplicates(Builder $query): Builder
    {
        return $query->where('type', ReviewFlagType::Duplicate->value);
    }

    public function scopeAnomalies(Builder $query): Builder
    {
        return $query->where('type', ReviewFlagType::Anomaly->value);
    }

    /** Flags involving a household on either side. */
    public function scopeInvolving(Builder $query, Household|int $household): Builder
    {
        $id = $household instanceof Household ? $household->id : $household;

        return $query->where(fn (Builder $q) => $q->where('household_id', $id)->orWhere('related_household_id', $id));
    }

    public function isDuplicate(): bool
    {
        return $this->type === ReviewFlagType::Duplicate;
    }

    public function isPending(): bool
    {
        return $this->status === ReviewFlagStatus::Pending;
    }

    /** "Very likely" above the configured band, otherwise "likely". */
    public function likelihood(): string
    {
        return (float) $this->score >= (float) config('duplicates.very_likely') ? 'very likely' : 'likely';
    }

    public static function duplicateFingerprint(int $a, int $b): string
    {
        return 'dup:'.min($a, $b).':'.max($a, $b);
    }

    /** Who produced a duplicate's score: the ML service's model, or the local point rules. */
    public function scoredBy(): string
    {
        return $this->rule === 'ml-service' ? 'ML service' : 'point rules';
    }

    public static function anomalyFingerprint(int $household, string $rule): string
    {
        return 'anomaly:'.$household.':'.$rule;
    }
}
