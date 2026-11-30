<?php

namespace App\Enums;

/**
 * Feature 11 – what a grievance is about. Sensitive categories are only visible
 * to management, the officer the case is assigned to and the person who received it.
 */
enum GrievanceCategory: string
{
    case Assistance = 'assistance';
    case Exclusion = 'exclusion';
    case Shelter = 'shelter';
    case Services = 'services';
    case StaffConduct = 'staff_conduct';
    case Safety = 'safety';
    case Feedback = 'feedback';

    public function label(): string
    {
        return match ($this) {
            self::Assistance => 'Assistance quality / quantity',
            self::Exclusion => 'Exclusion from assistance',
            self::Shelter => 'Shelter',
            self::Services => 'WASH, health and other services',
            self::StaffConduct => 'Staff conduct',
            self::Safety => 'Safety and protection',
            self::Feedback => 'Suggestion / other feedback',
        };
    }

    public function isSensitive(): bool
    {
        return in_array($this, [self::StaffConduct, self::Safety], true);
    }

    /** @return array<string,string> */
    public static function options(): array
    {
        $out = [];
        foreach (self::cases() as $case) {
            $out[$case->value] = $case->label();
        }

        return $out;
    }

    /** @return string[] */
    public static function sensitiveValues(): array
    {
        return array_map(fn (self $c) => $c->value, array_filter(self::cases(), fn (self $c) => $c->isSensitive()));
    }
}
