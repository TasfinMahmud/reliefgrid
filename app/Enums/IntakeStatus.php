<?php

namespace App\Enums;

/**
 * Feature 10 – where a complaint is in the triage inbox.
 */
enum IntakeStatus: string
{
    case New = 'new';
    case Reviewed = 'reviewed';
    case Converted = 'converted';
    case Dismissed = 'dismissed';

    public function label(): string
    {
        return match ($this) {
            self::New => 'To triage',
            self::Reviewed => 'Reviewed',
            self::Converted => 'Grievance opened',
            self::Dismissed => 'Dismissed',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::New => 'bg-warning text-dark',
            self::Reviewed => 'bg-info text-dark',
            self::Converted => 'bg-success',
            self::Dismissed => 'bg-secondary',
        };
    }

    public function isOpen(): bool
    {
        return in_array($this, [self::New, self::Reviewed], true);
    }
}
