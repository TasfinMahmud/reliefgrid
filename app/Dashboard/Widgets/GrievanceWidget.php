<?php

namespace App\Dashboard\Widgets;

use App\Dashboard\AbstractWidget;
use App\Models\Grievance;

/**
 * Feature 11 – open, overdue and escalated grievances.
 */
class GrievanceWidget extends AbstractWidget
{
    public function order(): int
    {
        return 55;
    }

    public function cards(): array
    {
        $user = auth()->user();
        $visible = Grievance::visibleTo($user);

        return [
            ['Open grievances', (clone $visible)->awaitingResponse()->count(), route('grievances.index'), (clone $visible)->awaitingResponse()->where('escalation_level', '>', 0)->count().' escalated'],
            ['Overdue grievances', (clone $visible)->overdue()->count(), route('grievances.index', ['overdue' => 1]), 'response deadline missed'],
        ];
    }

    public function actions(): array
    {
        return [
            ['Register grievance', route('grievances.create'), 'btn-outline-secondary', 'create', Grievance::class],
        ];
    }

    public function view(): ?string
    {
        return 'dashboard.widgets.grievances';
    }

    public function data(): array
    {
        $user = auth()->user();

        return [
            'cases' => Grievance::with('assignee')->visibleTo($user)->awaitingResponse()
                ->when(! $user->isManager(), fn ($q) => $q->where('assigned_to', $user->id))
                ->orderBy('due_at')->limit(6)->get(),
            'mine' => ! $user->isManager(),
        ];
    }
}
