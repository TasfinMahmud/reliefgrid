<?php

namespace App\Dashboard\Widgets;

use App\Dashboard\AbstractWidget;
use App\Enums\IntakeStatus;
use App\Models\ComplaintIntake;

/**
 * Feature 10 – complaints waiting to be triaged.
 */
class TriageWidget extends AbstractWidget
{
    public function order(): int
    {
        return 69;
    }

    public function cards(): array
    {
        $visible = ComplaintIntake::visibleTo(auth()->user());
        $new = (clone $visible)->where('status', IntakeStatus::New->value)->count();
        $critical = (clone $visible)->where('status', IntakeStatus::New->value)->where('suggested_urgency', 'critical')->count();

        return [
            ['Complaints to triage', $new, route('triage.index'), $critical.' suggested critical'],
        ];
    }

    public function actions(): array
    {
        return [
            ['Log complaint', route('triage.create'), 'btn-outline-secondary', 'create', ComplaintIntake::class],
        ];
    }

    public function view(): ?string
    {
        return 'dashboard.widgets.triage';
    }

    public function data(): array
    {
        return ['intakes' => ComplaintIntake::visibleTo(auth()->user())->where('status', IntakeStatus::New->value)
            ->orderByRaw("CASE suggested_urgency WHEN 'critical' THEN 0 WHEN 'high' THEN 1 WHEN 'normal' THEN 2 ELSE 3 END")
            ->orderByDesc('received_at')->limit(5)->get()];
    }
}
