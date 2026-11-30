<?php

namespace App\Enums;

/**
 * Feature 11 – urgency sets the service-level deadline for a response.
 */
enum GrievanceUrgency: string
{
    case Critical = 'critical';
    case High = 'high';
    case Normal = 'normal';
    case Low = 'low';

    public function label(): string
    {
        return ucfirst($this->value);
    }

    /** Hours allowed until a response must be delivered to the complainant. */
    public function slaHours(): int
    {
        return match ($this) {
            self::Critical => 24,
            self::High => 72,
            self::Normal => 7 * 24,
            self::Low => 14 * 24,
        };
    }

    public function slaLabel(): string
    {
        $hours = $this->slaHours();

        return $hours < 72 ? $hours.' hours' : ($hours / 24).' days';
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Critical => 'bg-danger',
            self::High => 'bg-warning text-dark',
            self::Normal => 'bg-info text-dark',
            self::Low => 'bg-light text-dark border',
        };
    }
}
