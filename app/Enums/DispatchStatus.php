<?php

namespace App\Enums;

/**
 * Feature 7 – lifecycle of a last-mile dispatch.
 *
 *   planned -> dispatched -> in_transit -> arrived -> delivered
 *      \            \______________________/
 *       `-> cancelled   (receipt can be confirmed from dispatched/in_transit/arrived)
 */
enum DispatchStatus: string
{
    case Planned = 'planned';
    case Dispatched = 'dispatched';
    case InTransit = 'in_transit';
    case Arrived = 'arrived';
    case Delivered = 'delivered';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Planned => 'Planned',
            self::Dispatched => 'Dispatched',
            self::InTransit => 'In transit',
            self::Arrived => 'Arrived',
            self::Delivered => 'Delivered',
            self::Cancelled => 'Cancelled',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Planned => 'bg-secondary',
            self::Dispatched => 'bg-primary',
            self::InTransit => 'bg-info text-dark',
            self::Arrived => 'bg-warning text-dark',
            self::Delivered => 'bg-success',
            self::Cancelled => 'bg-dark',
        };
    }

    /** Stock has left the warehouse and the vehicle is busy. */
    public function isOnTheRoad(): bool
    {
        return in_array($this, [self::Dispatched, self::InTransit, self::Arrived], true);
    }

    /** @return list<self> */
    public function allowedNext(): array
    {
        return match ($this) {
            self::Planned => [self::Dispatched, self::Cancelled],
            self::Dispatched => [self::InTransit, self::Arrived, self::Delivered],
            self::InTransit => [self::InTransit, self::Arrived, self::Delivered],
            self::Arrived => [self::Delivered],
            self::Delivered, self::Cancelled => [],
        };
    }

    public function canTransitionTo(self $next): bool
    {
        return in_array($next, $this->allowedNext(), true);
    }
}
