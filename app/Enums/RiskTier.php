<?php

namespace App\Enums;

/**
 * Feature 15 – risk tier of a block (from the higher of its flood and landslide scores).
 */
enum RiskTier: string
{
    case Low = 'low';
    case Moderate = 'moderate';
    case High = 'high';
    case Severe = 'severe';

    public static function fromScore(float $score): self
    {
        $t = config('risk.tiers');

        return match (true) {
            $score >= $t['severe'] => self::Severe,
            $score >= $t['high'] => self::High,
            $score >= $t['moderate'] => self::Moderate,
            default => self::Low,
        };
    }

    public function label(): string
    {
        return ucfirst($this->value);
    }

    public function rank(): int
    {
        return match ($this) {
            self::Severe => 4,
            self::High => 3,
            self::Moderate => 2,
            self::Low => 1,
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Severe => 'bg-danger',
            self::High => 'bg-warning text-dark',
            self::Moderate => 'bg-info text-dark',
            self::Low => 'bg-success',
        };
    }

    /** What to do with the tier: used for pre-positioning and repair priorities. */
    public function guidance(): string
    {
        return match ($this) {
            self::Severe => 'Pre-position shelter and flood materials now, confirm evacuation site capacity and repair damaged shelters first.',
            self::High => 'Pre-position materials within 48 hours and prioritise open repairs in this block.',
            self::Moderate => 'Keep stock at the nearest hub and monitor rainfall daily.',
            self::Low => 'Routine monitoring.',
        };
    }
}
