<?php

namespace App\Models;

use App\Enums\FuelEnrolmentStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Feature 17 – a household in the clean fuel programme: its stove and cylinder,
 * its refill rhythm, and when it was last checked for safety.
 */
class FuelEnrolment extends Model
{
    protected $fillable = [
        'code', 'household_id', 'block_id', 'cylinder_size_kg', 'refill_interval_days', 'stove_serial', 'current_cylinder_serial', 'status',
        'enrolled_at', 'enrolled_by', 'last_refill_at', 'refill_count', 'early_refill_count', 'last_safety_check_at', 'safety_check_result',
        'safety_notes', 'exit_reason', 'exited_at', 'notes',
    ];

    protected function casts(): array
    {
        return [
            'status' => FuelEnrolmentStatus::class,
            'cylinder_size_kg' => 'integer',
            'refill_interval_days' => 'integer',
            'refill_count' => 'integer',
            'early_refill_count' => 'integer',
            'enrolled_at' => 'datetime',
            'last_refill_at' => 'datetime',
            'last_safety_check_at' => 'datetime',
            'exited_at' => 'datetime',
        ];
    }

    public function household(): BelongsTo
    {
        return $this->belongsTo(Household::class);
    }

    public function block(): BelongsTo
    {
        return $this->belongsTo(Block::class);
    }

    public function enrolledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'enrolled_by');
    }

    public function distributions(): HasMany
    {
        return $this->hasMany(FuelDistribution::class)->orderByDesc('distributed_at')->orderByDesc('id');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', FuelEnrolmentStatus::Active->value);
    }

    public function isActive(): bool
    {
        return $this->status === FuelEnrolmentStatus::Active;
    }

    /** The last handover of a full cylinder (starter kit or refill). */
    public function lastFillAt(): ?Carbon
    {
        return $this->last_refill_at ?? $this->enrolled_at;
    }

    public function nextRefillDue(): ?Carbon
    {
        return $this->lastFillAt()?->copy()->addDays($this->refill_interval_days);
    }

    /** Days since the last full cylinder was handed over. */
    public function daysSinceLastFill(?Carbon $now = null): ?int
    {
        $last = $this->lastFillAt();

        return $last ? (int) $last->diffInDays($now ?? now(), false) : null;
    }

    public function isOverdue(?Carbon $now = null): bool
    {
        $days = $this->daysSinceLastFill($now);

        return $this->isActive() && $days !== null && $days > $this->refill_interval_days * (float) config('fuel.overdue_ratio');
    }

    public function isDueSoon(?Carbon $now = null): bool
    {
        $due = $this->nextRefillDue();

        return $this->isActive() && $due !== null && ! $this->isOverdue($now) && $due->lte(($now ?? now())->copy()->addDays((int) config('fuel.due_soon_days')));
    }

    public function safetyCheckDue(?Carbon $now = null): bool
    {
        $last = $this->last_safety_check_at ?? $this->enrolled_at;

        return $this->isActive() && $last->copy()->addDays((int) config('fuel.safety_check_days'))->lte($now ?? now());
    }

    public static function nextCode(): string
    {
        return sprintf('FE-%05d', (int) static::max('id') + 1);
    }
}
