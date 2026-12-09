<?php

namespace App\Dashboard\Widgets;

use App\Dashboard\AbstractWidget;
use App\Models\ReviewFlag;

/**
 * Feature 4 – households waiting for a duplicate / anomaly review (management only).
 */
class ReviewWidget extends AbstractWidget
{
    public function order(): int
    {
        return 12;
    }

    public function cards(): array
    {
        if (! auth()->user()?->can('viewAny', ReviewFlag::class)) {
            return [];
        }
        $duplicates = ReviewFlag::pending()->duplicates()->count();
        $anomalies = ReviewFlag::pending()->anomalies()->count();

        return [
            ['Registrations to review', $duplicates + $anomalies, route('review.index'), "{$duplicates} possible duplicate(s), {$anomalies} anomaly(ies)"],
        ];
    }

    public function actions(): array
    {
        return [
            ['Check before registering', route('review.check'), 'btn-outline-secondary', 'check', ReviewFlag::class],
        ];
    }

    public function view(): ?string
    {
        return auth()->user()?->can('viewAny', ReviewFlag::class) ? 'dashboard.widgets.review' : null;
    }

    public function width(): int
    {
        return 6;
    }

    public function data(): array
    {
        return ['flags' => ReviewFlag::pending()->with(['household', 'relatedHousehold'])->orderByDesc('score')->orderByDesc('detected_at')->limit(5)->get()];
    }
}
