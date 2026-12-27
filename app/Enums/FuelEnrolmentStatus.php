<?php

namespace App\Enums;

/**
 * Feature 17 – whether a household currently receives LPG refills.
 */
enum FuelEnrolmentStatus: string
{
    case Active = 'active';
    case Suspended = 'suspended';
    case Exited = 'exited';

    public function label(): string
    {
        return ucfirst($this->value);
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Active => 'bg-success',
            self::Suspended => 'bg-warning text-dark',
            self::Exited => 'bg-secondary',
        };
    }
}
