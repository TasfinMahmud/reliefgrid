<?php

namespace App\Models;

use App\Enums\VoucherStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * Feature 16 – a value voucher for one household. The code is opaque (no
 * personal data) and printed as a QR code; the balance is always derived from
 * its redemptions.
 */
class Voucher extends Model
{
    protected $fillable = [
        'voucher_programme_id', 'household_id', 'code', 'value', 'status', 'issued_at',
        'cancelled_by', 'cancelled_at', 'cancel_reason',
    ];

    protected function casts(): array
    {
        return [
            'status' => VoucherStatus::class,
            'value' => 'decimal:2',
            'issued_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    public function programme(): BelongsTo
    {
        return $this->belongsTo(VoucherProgramme::class, 'voucher_programme_id');
    }

    public function household(): BelongsTo
    {
        return $this->belongsTo(Household::class);
    }

    public function redemptions(): HasMany
    {
        return $this->hasMany(VoucherRedemption::class)->orderByDesc('redeemed_at');
    }

    public function redeemedAmount(): float
    {
        return round((float) $this->redemptions()->sum('amount'), 2);
    }

    public function balance(): float
    {
        return round(max(0, (float) $this->value - $this->redeemedAmount()), 2);
    }

    public static function generateCode(): string
    {
        do {
            $code = 'CV-'.strtoupper(Str::random(12));
        } while (static::where('code', $code)->exists());

        return $code;
    }
}
