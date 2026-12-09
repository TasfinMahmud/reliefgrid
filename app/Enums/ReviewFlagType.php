<?php

namespace App\Enums;

/**
 * Feature 4 – what a review flag is about.
 */
enum ReviewFlagType: string
{
    case Duplicate = 'duplicate';
    case Anomaly = 'anomaly';

    public function label(): string
    {
        return match ($this) {
            self::Duplicate => 'Possible duplicate',
            self::Anomaly => 'Anomaly',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Duplicate => 'bg-warning text-dark',
            self::Anomaly => 'bg-info text-dark',
        };
    }
}
