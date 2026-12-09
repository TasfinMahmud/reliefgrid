<?php

namespace App\Enums;

/**
 * Feature 9 – life of a referral: sent to the partner, answered, served, closed.
 */
enum ReferralStatus: string
{
    case Pending = 'pending';
    case Accepted = 'accepted';
    case Declined = 'declined';
    case InService = 'in_service';
    case Completed = 'completed';
    case Closed = 'closed';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Awaiting partner reply',
            self::Accepted => 'Accepted',
            self::Declined => 'Declined',
            self::InService => 'Receiving service',
            self::Completed => 'Completed',
            self::Closed => 'Closed',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Pending => 'bg-warning text-dark',
            self::Accepted => 'bg-primary',
            self::Declined => 'bg-danger',
            self::InService => 'bg-info text-dark',
            self::Completed => 'bg-success',
            self::Closed => 'bg-secondary',
        };
    }

    /** Still needs a reply or a first contact from the partner. */
    public function awaitsFeedback(): bool
    {
        return in_array($this, [self::Pending, self::Accepted], true);
    }

    public function isOpen(): bool
    {
        return ! in_array($this, [self::Declined, self::Completed, self::Closed], true);
    }

    /** @return string[] */
    public static function awaitingValues(): array
    {
        return [self::Pending->value, self::Accepted->value];
    }
}
