<?php

namespace App\Dashboard\Widgets;

use App\Dashboard\AbstractWidget;
use App\Enums\DispatchStatus;
use App\Models\Dispatch;
use App\Models\DispatchDiscrepancy;

/**
 * Feature 7 – deliveries on the road and discrepancies awaiting review.
 */
class DispatchWidget extends AbstractWidget
{
    public function order(): int
    {
        return 35;
    }

    public function cards(): array
    {
        $onRoad = [DispatchStatus::Dispatched->value, DispatchStatus::InTransit->value, DispatchStatus::Arrived->value];

        return [
            ['Dispatches on the road', Dispatch::whereIn('status', $onRoad)->count(), route('dispatches.index'), Dispatch::where('status', DispatchStatus::Planned->value)->count().' planned'],
            ['Delivery discrepancies', DispatchDiscrepancy::open()->count(), route('dispatches.discrepancies'), 'awaiting review'],
        ];
    }

    public function actions(): array
    {
        return [
            ['Plan dispatch', route('dispatches.create'), 'btn-outline-secondary', 'create', Dispatch::class],
        ];
    }

    public function view(): ?string
    {
        return 'dashboard.widgets.dispatch';
    }

    public function data(): array
    {
        return [
            'dispatches' => Dispatch::with(['destinationBlock', 'vehicle'])->active()
                ->orderBy('planned_for')->limit(6)->get(),
        ];
    }
}
