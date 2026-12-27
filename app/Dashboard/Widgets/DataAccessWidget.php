<?php

namespace App\Dashboard\Widgets;

use App\Dashboard\AbstractWidget;
use App\Models\DataAccessFlag;
use App\Models\DataAccessLog;
use App\Services\AccessReviewService;

/**
 * Feature 19 – open access flags for managers; each user's own recent trail otherwise.
 */
class DataAccessWidget extends AbstractWidget
{
    public function __construct(private readonly AccessReviewService $access) {}

    public function order(): int
    {
        return 95;
    }

    public function cards(): array
    {
        $summary = $this->access->summary();
        $user = auth()->user();

        return $user?->isManager()
            ? [['Access flags open', $summary['open_flags'], route('access.index'), $summary['today'].' record view(s) today']]
            : [['My record views', DataAccessLog::where('user_id', $user?->id)->between(now()->subDays(6)->startOfDay(), now()->endOfDay())->count(), route('access.mine'), 'last 7 days, logged for review']];
    }

    public function actions(): array
    {
        return [
            ['Access review', route('access.index'), 'btn-outline-secondary', 'viewAny', DataAccessFlag::class],
        ];
    }

    public function view(): ?string
    {
        return 'dashboard.widgets.access';
    }

    public function data(): array
    {
        $user = auth()->user();

        return [
            'manager' => (bool) $user?->isManager(),
            'flags' => $user?->isManager() ? DataAccessFlag::with('user')->open()->orderByDesc('detected_at')->limit(5)->get() : collect(),
            'mine' => $user && ! $user->isManager() ? DataAccessLog::where('user_id', $user->id)->orderByDesc('accessed_at')->limit(5)->get() : collect(),
        ];
    }
}
