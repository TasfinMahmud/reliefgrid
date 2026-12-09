<?php

namespace App\Models;

use App\Enums\ServiceCategory;
use App\Enums\ServiceStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Feature 8 – one service a partner offers (a clinic, a legal aid desk, a child-friendly
 * space…) with the blocks it covers and, if limited, how many people it takes per day.
 */
class PartnerService extends Model
{
    protected $fillable = [
        'code', 'partner_id', 'name', 'category', 'description', 'location', 'opening_hours', 'daily_capacity',
        'referral_required', 'status', 'valid_from', 'valid_to', 'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'category' => ServiceCategory::class,
            'status' => ServiceStatus::class,
            'referral_required' => 'boolean',
            'daily_capacity' => 'integer',
            'valid_from' => 'date',
            'valid_to' => 'date',
        ];
    }

    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class);
    }

    public function blocks(): BelongsToMany
    {
        return $this->belongsToMany(Block::class)->orderBy('code');
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /** Feature 9 referrals to this service (relation exists even before Feature 9 is installed). */
    public function referrals(): HasMany
    {
        return $this->hasMany(Referral::class);
    }

    /** Active, inside its validity dates, and run by an active partner. */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', ServiceStatus::Active->value)
            ->where(fn (Builder $q) => $q->whereNull('valid_from')->orWhereDate('valid_from', '<=', now()->toDateString()))
            ->where(fn (Builder $q) => $q->whereNull('valid_to')->orWhereDate('valid_to', '>=', now()->toDateString()))
            ->whereHas('partner', fn (Builder $q) => $q->where('is_active', true));
    }

    public function scopeCoveringBlock(Builder $query, Block|int $block): Builder
    {
        $id = $block instanceof Block ? $block->id : $block;

        return $query->whereHas('blocks', fn (Builder $q) => $q->where('blocks.id', $id));
    }

    public function isActive(): bool
    {
        return $this->status === ServiceStatus::Active
            && ($this->valid_from === null || $this->valid_from->lte(now()->startOfDay()))
            && ($this->valid_to === null || $this->valid_to->gte(now()->startOfDay()))
            && ($this->partner?->is_active ?? true);
    }

    public function getDisplayNameAttribute(): string
    {
        return "{$this->code} · {$this->name}";
    }

    public static function nextCode(): string
    {
        return sprintf('SVC-%05d', (int) static::max('id') + 1);
    }
}
