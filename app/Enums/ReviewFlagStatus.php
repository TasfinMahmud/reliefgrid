<?php

namespace App\Enums;

/**
 * Feature 4 – lifecycle of a review flag. Only a person moves a flag out of "pending";
 * "cleared" is set by a rescan when the data no longer matches.
 */
enum ReviewFlagStatus: string
{
    case Pending = 'pending';
    case Confirmed = 'confirmed';
    case Dismissed = 'dismissed';
    case Cleared = 'cleared';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Needs review',
            self::Confirmed => 'Confirmed',
            self::Dismissed => 'Dismissed',
            self::Cleared => 'Cleared by rescan',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Pending => 'bg-warning text-dark',
            self::Confirmed => 'bg-danger',
            self::Dismissed => 'bg-secondary',
            self::Cleared => 'bg-light text-dark border',
        };
    }

    public function isOpen(): bool
    {
        return $this === self::Pending;
    }
}
