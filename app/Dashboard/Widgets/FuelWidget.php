<?php

namespace App\Dashboard\Widgets;

use App\Dashboard\AbstractWidget;
use App\Models\FuelEnrolment;
use App\Services\FuelService;

/**
 * Feature 17 – LPG coverage and overdue refills.
 */
class FuelWidget extends AbstractWidget
{
    public function __construct(private readonly FuelService $fuel) {}

    public function order(): int
    {
        return 36;
    }

    public function cards(): array
    {
        $overdue = $this->fuel->overdue()->count();

        return [
            ['LPG households', FuelEnrolment::active()->count(), route('fuel.index'), $overdue.' overdue refill(s)'],
        ];
    }

    public function actions(): array
    {
        return [
            ['Enrol for LPG', route('fuel.create'), 'btn-outline-secondary', 'create', FuelEnrolment::class],
        ];
    }

    public function view(): ?string
    {
        return 'dashboard.widgets.fuel';
    }

    public function data(): array
    {
        return ['overdue' => $this->fuel->overdue()->take(4), 'dueSoon' => $this->fuel->dueSoon()->take(4)];
    }
}
