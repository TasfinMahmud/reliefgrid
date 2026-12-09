<?php

namespace App\Enums;

/**
 * Feature 9 – how fast the partner must take the person; sets the feedback deadline.
 */
enum ReferralUrgency: string
{
    case Emergency = 'emergency';
    case Urgent = 'urgent';
    case Routine = 'routine';

    public function label(): string
    {
        return ucfirst($this->value);
    }

    /** Days until the partner's reply (accept/decline) and first contact are due. */
    public function feedbackDays(): int
    {
        return match ($this) {
            self::Emergency => 1,
            self::Urgent => 3,
            self::Routine => 7,
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Emergency => 'bg-danger',
            self::Urgent => 'bg-warning text-dark',
            self::Routine => 'bg-light text-dark border',
        };
    }
}
