<?php

namespace App\Models;

use App\Enums\ClaimStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Feature 16 – a vendor's claim for redeemed vouchers, reconciled against the
 * redemptions recorded in ReliefGrid. Only the verified amount is ever paid.
 */
class VendorClaim extends Model
{
    protected $fillable = [
        'code', 'vendor_id', 'period_from', 'period_to', 'claimed_amount', 'verified_amount', 'difference',
        'redemption_count', 'invoice_reference', 'status', 'submitted_by', 'submitted_at', 'reviewed_by', 'reviewed_at',
        'review_note', 'settled_by', 'settled_at', 'settled_amount', 'payment_reference',
    ];

    protected function casts(): array
    {
        return [
            'status' => ClaimStatus::class,
            'period_from' => 'date',
            'period_to' => 'date',
            'claimed_amount' => 'decimal:2',
            'verified_amount' => 'decimal:2',
            'difference' => 'decimal:2',
            'settled_amount' => 'decimal:2',
            'redemption_count' => 'integer',
            'submitted_at' => 'datetime',
            'reviewed_at' => 'datetime',
            'settled_at' => 'datetime',
        ];
    }

    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }

    public function redemptions(): HasMany
    {
        return $this->hasMany(VoucherRedemption::class)->orderBy('redeemed_at');
    }

    public function submittedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    public function reviewedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function settledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'settled_by');
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereIn('status', [ClaimStatus::Reconciled->value, ClaimStatus::Discrepancy->value, ClaimStatus::Approved->value]);
    }

    public static function nextCode(): string
    {
        return sprintf('CLM-%05d', ((int) static::max('id')) + 1);
    }
}
