<?php

namespace App\Enums;

/**
 * Feature 13 – how badly a shelter is damaged, from the checklist score.
 */
enum DamageGrade: string
{
    case Minor = 'minor';
    case Moderate = 'moderate';
    case Major = 'major';
    case Destroyed = 'destroyed';

    public function label(): string
    {
        return ucfirst($this->value);
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Minor => 'bg-success',
            self::Moderate => 'bg-info text-dark',
            self::Major => 'bg-warning text-dark',
            self::Destroyed => 'bg-danger',
        };
    }

    public function rank(): int
    {
        return match ($this) {
            self::Minor => 1,
            self::Moderate => 2,
            self::Major => 3,
            self::Destroyed => 4,
        };
    }

    public static function fromScore(float $score): self
    {
        foreach (config('damage.grades') as $grade => $threshold) {
            if ($score >= $threshold) {
                return self::from($grade);
            }
        }

        return self::Minor;
    }
}
