<?php

namespace App\Enums;

/**
 * Feature 19 – what a manager decided about a flagged access pattern.
 */
enum AccessFlagStatus: string
{
    case Open = 'open';
    case Justified = 'justified';
    case Escalated = 'escalated';
    case Dismissed = 'dismissed';

    public function label(): string
    {
        return ucfirst($this->value);
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Open => 'bg-warning text-dark',
            self::Justified => 'bg-success',
            self::Escalated => 'bg-danger',
            self::Dismissed => 'bg-secondary',
        };
    }
}
