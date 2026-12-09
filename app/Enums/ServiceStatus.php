<?php

namespace App\Enums;

/**
 * Feature 8 – whether a partner service currently accepts people.
 */
enum ServiceStatus: string
{
    case Active = 'active';
    case Suspended = 'suspended';
    case Closed = 'closed';

    public function label(): string
    {
        return ucfirst($this->value);
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Active => 'bg-success',
            self::Suspended => 'bg-warning text-dark',
            self::Closed => 'bg-secondary',
        };
    }
}
