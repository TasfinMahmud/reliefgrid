<?php

namespace App\Dashboard\Widgets;

use App\Dashboard\AbstractWidget;
use App\Models\Referral;

/**
 * Feature 9 – referrals waiting for the partner's reply, and the overdue ones.
 */
class ReferralWidget extends AbstractWidget
{
    public function order(): int
    {
        return 64;
    }

    public function cards(): array
    {
        $user = auth()->user();
        $visible = Referral::visibleTo($user);

        return [
            ['Referrals awaiting reply', (clone $visible)->awaitingFeedback()->count(), route('referrals.index'), (clone $visible)->overdue()->count().' overdue'],
        ];
    }

    public function actions(): array
    {
        return [
            ['Refer someone', route('referrals.create'), 'btn-outline-secondary', 'create', Referral::class],
        ];
    }

    public function view(): ?string
    {
        return 'dashboard.widgets.referrals';
    }

    public function data(): array
    {
        return ['referrals' => Referral::visibleTo(auth()->user())->awaitingFeedback()->with(['service', 'household'])->orderBy('feedback_due_at')->limit(5)->get()];
    }
}
