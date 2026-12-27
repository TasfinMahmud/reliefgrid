<?php

namespace App\Enums;

/**
 * Feature 18 – where a reforestation plot is in its life.
 */
enum PlotStatus: string
{
    case Planned = 'planned';
    case Planted = 'planted';
    case Established = 'established';
    case Closed = 'closed';

    public function label(): string
    {
        return ucfirst($this->value);
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Planned => 'bg-secondary',
            self::Planted => 'bg-info text-dark',
            self::Established => 'bg-success',
            self::Closed => 'bg-dark',
        };
    }
}
