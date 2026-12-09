<?php

namespace App\Enums;

/**
 * Feature 8 – what a partner service offers. The "core" categories are the ones every
 * block should have within reach; a block without one shows as a coverage gap.
 */
enum ServiceCategory: string
{
    case Health = 'health';
    case Nutrition = 'nutrition';
    case Protection = 'protection';
    case Legal = 'legal';
    case Education = 'education';
    case Wash = 'wash';
    case Livelihoods = 'livelihoods';
    case Psychosocial = 'psychosocial';
    case Disability = 'disability';
    case Shelter = 'shelter';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Health => 'Health',
            self::Nutrition => 'Nutrition',
            self::Protection => 'Protection',
            self::Legal => 'Legal aid',
            self::Education => 'Education',
            self::Wash => 'WASH',
            self::Livelihoods => 'Livelihoods',
            self::Psychosocial => 'Psychosocial support',
            self::Disability => 'Disability services',
            self::Shelter => 'Shelter',
            self::Other => 'Other',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Health => 'bg-danger',
            self::Nutrition => 'bg-warning text-dark',
            self::Protection => 'bg-dark',
            self::Legal => 'bg-light text-dark border',
            self::Education => 'bg-secondary',
            self::Wash => 'bg-info text-dark',
            self::Livelihoods => 'bg-success',
            self::Psychosocial => 'bg-primary',
            self::Disability => 'bg-light text-dark border',
            self::Shelter => 'bg-light text-dark border',
            self::Other => 'bg-light text-dark border',
        };
    }

    /** Services every block should be able to reach. */
    public function isCore(): bool
    {
        return in_array($this, [self::Health, self::Nutrition, self::Protection, self::Wash, self::Psychosocial], true);
    }

    /** @return self[] */
    public static function core(): array
    {
        return array_values(array_filter(self::cases(), fn (self $c) => $c->isCore()));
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
}
