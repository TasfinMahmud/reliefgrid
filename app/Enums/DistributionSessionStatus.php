<?php

namespace App\Enums;

/**
 * Feature 3 – a distribution session is open while the counter is serving households.
 */
enum DistributionSessionStatus: string
{
    case Open = 'open';
    case Closed = 'closed';

    public function label(): string
    {
        return ucfirst($this->value);
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Open => 'bg-success',
            self::Closed => 'bg-dark',
        };
    }
}
