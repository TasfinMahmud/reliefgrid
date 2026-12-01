<?php

namespace App\Enums;

/**
 * Feature 16 – vendor claim settlement.
 *
 *   reconciled (claimed = verified) ---------------------> settled
 *   discrepancy (claimed ≠ verified) -> approved (review) -> settled
 *            \______________________________ rejected (redemptions released for a new claim)
 */
enum ClaimStatus: string
{
    case Reconciled = 'reconciled';
    case Discrepancy = 'discrepancy';
    case Approved = 'approved';
    case Settled = 'settled';
    case Rejected = 'rejected';

    public function label(): string
    {
        return match ($this) {
            self::Reconciled => 'Reconciled – ready to pay',
            self::Discrepancy => 'Discrepancy – needs review',
            self::Approved => 'Approved after review',
            self::Settled => 'Settled',
            self::Rejected => 'Rejected',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Reconciled => 'bg-info text-dark',
            self::Discrepancy => 'bg-danger',
            self::Approved => 'bg-primary',
            self::Settled => 'bg-success',
            self::Rejected => 'bg-dark',
        };
    }

    public function isPayable(): bool
    {
        return in_array($this, [self::Reconciled, self::Approved], true);
    }

    public function isOpen(): bool
    {
        return in_array($this, [self::Reconciled, self::Discrepancy, self::Approved], true);
    }
}
