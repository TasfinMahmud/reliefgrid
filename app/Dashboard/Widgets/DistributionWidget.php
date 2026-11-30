<?php

namespace App\Dashboard\Widgets;

use App\Dashboard\AbstractWidget;
use App\Models\DistributionException;
use App\Models\DistributionIssuance;
use App\Models\DistributionSession;

/**
 * Feature 3 – open distribution sessions and today's handovers.
 */
class DistributionWidget extends AbstractWidget
{
    public function order(): int
    {
        return 25;
    }

    public function cards(): array
    {
        return [
            ['Open sessions', DistributionSession::open()->count(), route('distribution.sessions.index', ['status' => 'open']), 'distribution counters'],
            ['Handovers today', DistributionIssuance::whereDate('issued_at', today())->count(), route('distribution.sessions.index'), DistributionException::whereDate('occurred_at', today())->count().' exceptions'],
        ];
    }

    public function actions(): array
    {
        return [
            ['Open distribution session', route('distribution.sessions.create'), 'btn-outline-secondary', 'create', DistributionSession::class],
        ];
    }

    public function view(): ?string
    {
        return 'dashboard.widgets.distribution';
    }

    public function data(): array
    {
        return [
            'sessions' => DistributionSession::with(['point', 'cycle'])->withCount('issuances')
                ->orderByRaw("CASE WHEN status = 'open' THEN 0 ELSE 1 END")
                ->orderByDesc('session_date')->orderByDesc('id')->limit(5)->get(),
        ];
    }
}
