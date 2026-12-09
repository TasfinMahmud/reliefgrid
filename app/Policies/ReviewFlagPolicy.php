<?php

namespace App\Policies;

use App\Models\ReviewFlag;
use App\Models\User;

/**
 * Feature 4 permissions. Reviewing is a management decision (a confirmed duplicate
 * deactivates a household); the pre-registration check is for the registration desk.
 */
class ReviewFlagPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isManager();
    }

    public function view(User $user, ReviewFlag $flag): bool
    {
        return $user->isManager();
    }

    public function review(User $user, ReviewFlag $flag): bool
    {
        return $user->isManager() && $flag->isPending();
    }

    public function scan(User $user): bool
    {
        return $user->isManager();
    }

    /** Field officers check for look-alikes before they register a household. */
    public function check(User $user): bool
    {
        return $user->isFieldOfficer() || $user->isManager();
    }
}
