<?php

namespace App\Enums;

/**
 * Feature 3 – why something did not go as planned at the distribution counter.
 *
 * The first group is detected automatically when a token is verified or an
 * issuance is recorded (online or replayed from the offline queue); the
 * second group is recorded manually by the counter staff.
 */
enum DistributionExceptionType: string
{
    // detected by the system
    case UnknownToken = 'unknown_token';
    case InactiveToken = 'inactive_token';
    case InactiveHousehold = 'inactive_household';
    case NotEntitled = 'not_entitled';
    case AlreadyCollected = 'already_collected';
    case OverEntitlement = 'over_entitlement';
    case StockShortage = 'stock_shortage';
    case SessionClosed = 'session_closed';

    // recorded by staff
    case DamagedCard = 'damaged_card';
    case IdentityMismatch = 'identity_mismatch';
    case ProxyRefused = 'proxy_refused';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::UnknownToken => 'Unknown card',
            self::InactiveToken => 'Card not active (lost / revoked / replaced)',
            self::InactiveHousehold => 'Household inactive',
            self::NotEntitled => 'Not entitled in this cycle',
            self::AlreadyCollected => 'Already collected (duplicate)',
            self::OverEntitlement => 'Requested more than remaining entitlement',
            self::StockShortage => 'Not enough stock',
            self::SessionClosed => 'Session closed',
            self::DamagedCard => 'Damaged / unreadable card',
            self::IdentityMismatch => 'Identity does not match',
            self::ProxyRefused => 'Proxy collection refused',
            self::Other => 'Other',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::AlreadyCollected, self::OverEntitlement => 'bg-danger',
            self::StockShortage => 'bg-warning text-dark',
            self::UnknownToken, self::InactiveToken, self::InactiveHousehold, self::NotEntitled, self::SessionClosed => 'bg-secondary',
            default => 'bg-info text-dark',
        };
    }

    /** Exception types counter staff can record by hand. */
    public static function manual(): array
    {
        return [self::DamagedCard, self::IdentityMismatch, self::ProxyRefused, self::Other];
    }

    /** @return array<string,string> */
    public static function manualOptions(): array
    {
        $out = [];
        foreach (self::manual() as $case) {
            $out[$case->value] = $case->label();
        }

        return $out;
    }
}
