<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Feature 16 – a shop registered to accept assistance vouchers.
 */
class Vendor extends Model
{
    protected $fillable = ['code', 'name', 'owner_name', 'phone', 'block_id', 'is_active', 'notes'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function block(): BelongsTo
    {
        return $this->belongsTo(Block::class);
    }

    public function redemptions(): HasMany
    {
        return $this->hasMany(VoucherRedemption::class)->orderByDesc('redeemed_at');
    }

    public function claims(): HasMany
    {
        return $this->hasMany(VendorClaim::class)->orderByDesc('submitted_at');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /** Redemptions not yet included in any (non-rejected) claim. */
    public function unclaimedRedemptions(): HasMany
    {
        return $this->hasMany(VoucherRedemption::class)->whereNull('vendor_claim_id');
    }

    public function getDisplayNameAttribute(): string
    {
        return "{$this->code} – {$this->name}";
    }
}
