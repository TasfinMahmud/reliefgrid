<?php

namespace App\Enums;

/**
 * Feature 7 – a delivery discrepancy stays open until a coordinator records how it was resolved.
 */
enum DiscrepancyStatus: string
{
    case Open = 'open';
    case Resolved = 'resolved';

    public function label(): string
    {
        return ucfirst($this->value);
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Open => 'bg-danger',
            self::Resolved => 'bg-success',
        };
    }
}
