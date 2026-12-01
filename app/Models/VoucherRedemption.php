<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Feature 16 – a (partial) redemption of a voucher at a vendor.
 */
class VoucherRedemption extends Model
{
    protected $fillable = ['voucher_id', 'vendor_id', 'amount', 'redeemed_at', 'recorded_by', 'token_checked', 'vendor_claim_id'];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'redeemed_at' => 'datetime',
            'token_checked' => 'boolean',
        ];
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class);
    }

    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }

    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function claim(): BelongsTo
    {
        return $this->belongsTo(VendorClaim::class, 'vendor_claim_id');
    }
}
