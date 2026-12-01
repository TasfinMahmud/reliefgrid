<?php

namespace App\Models;

use App\Enums\VoucherProgrammeStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Feature 16 – a round of value vouchers for the households entitled in an assistance cycle.
 * Voucher value = base value + per-member value × household size, capped at the maximum.
 */
class VoucherProgramme extends Model
{
    protected $fillable = [
        'code', 'name', 'assistance_cycle_id', 'currency', 'base_value', 'per_member_value', 'max_value',
        'valid_from', 'valid_until', 'status', 'created_by', 'issued_by', 'issued_at', 'closed_by', 'closed_at', 'notes',
    ];

    protected function casts(): array
    {
        return [
            'status' => VoucherProgrammeStatus::class,
            'base_value' => 'decimal:2',
            'per_member_value' => 'decimal:2',
            'max_value' => 'decimal:2',
            'valid_from' => 'date',
            'valid_until' => 'date',
            'issued_at' => 'datetime',
            'closed_at' => 'datetime',
        ];
    }

    public function cycle(): BelongsTo
    {
        return $this->belongsTo(AssistanceCycle::class, 'assistance_cycle_id');
    }

    public function vouchers(): HasMany
    {
        return $this->hasMany(Voucher::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function issuedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by');
    }

    public function isDraft(): bool
    {
        return $this->status === VoucherProgrammeStatus::Draft;
    }

    public function isIssued(): bool
    {
        return $this->status === VoucherProgrammeStatus::Issued;
    }

    /** Vouchers can be redeemed only while issued and within the validity window. */
    public function isRedeemableOn(\DateTimeInterface $date): bool
    {
        $day = $date->format('Y-m-d');

        return $this->isIssued() && $day >= $this->valid_from->toDateString() && $day <= $this->valid_until->toDateString();
    }

    public function valueFor(int $householdSize): float
    {
        $value = (float) $this->base_value + (float) $this->per_member_value * max(1, $householdSize);
        if ($this->max_value !== null) {
            $value = min($value, (float) $this->max_value);
        }

        return round($value, 2);
    }

    public function money(float|string|null $amount): string
    {
        return $this->currency.' '.number_format((float) $amount, 2);
    }

    public static function nextCode(): string
    {
        return sprintf('VP-%05d', ((int) static::max('id')) + 1);
    }
}
