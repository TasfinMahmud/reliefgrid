<?php

namespace App\Enums;

/**
 * Feature 11 – grievance lifecycle.
 *
 *   open -> assigned -> in_progress -> responded -> closed
 *                                         (closed can be reopened -> in_progress)
 * A case can only be closed after a response has been delivered back to the complainant.
 */
enum GrievanceStatus: string
{
    case Open = 'open';
    case Assigned = 'assigned';
    case InProgress = 'in_progress';
    case Responded = 'responded';
    case Closed = 'closed';

    public function label(): string
    {
        return match ($this) {
            self::Open => 'Open – not assigned',
            self::Assigned => 'Assigned',
            self::InProgress => 'In progress',
            self::Responded => 'Response delivered',
            self::Closed => 'Closed',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Open => 'bg-secondary',
            self::Assigned => 'bg-info text-dark',
            self::InProgress => 'bg-primary',
            self::Responded => 'bg-warning text-dark',
            self::Closed => 'bg-success',
        };
    }

    /** Statuses that still count against the response deadline. */
    public static function awaitingResponse(): array
    {
        return [self::Open->value, self::Assigned->value, self::InProgress->value];
    }
}
