<?php

namespace App\Dashboard\Widgets;

use App\Dashboard\AbstractWidget;
use App\Models\ReportShare;
use App\Services\ReportingService;

/**
 * Feature 20 – this month at a glance and the donor links in circulation.
 */
class ReportingWidget extends AbstractWidget
{
    public function __construct(private readonly ReportingService $reporting) {}

    public function order(): int
    {
        return 90;
    }

    public function cards(): array
    {
        return [
            ['Donor links active', ReportShare::active()->count(), route('reports.index'), 'coordination dashboard & exports'],
        ];
    }

    public function actions(): array
    {
        return [
            ['Coordination report', route('reports.index'), 'btn-outline-secondary', 'viewAny', ReportShare::class],
        ];
    }

    public function view(): ?string
    {
        return 'dashboard.widgets.reports';
    }

    public function data(): array
    {
        $period = $this->reporting->period('this_month');

        return ['period' => $period, 'headline' => $this->reporting->headline($period['from'], $period['to'])];
    }
}
