<?php

namespace App\Enums;

/**
 * Feature 16 – an active voucher can be redeemed (in parts) until its balance reaches zero.
 */
enum VoucherStatus: string
{
    case Active = 'active';
    case Redeemed = 'redeemed';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Active => 'Active',
            self::Redeemed => 'Fully redeemed',
            self::Cancelled => 'Cancelled',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Active => 'bg-success',
            self::Redeemed => 'bg-secondary',
            self::Cancelled => 'bg-danger',
        };
    }
}
