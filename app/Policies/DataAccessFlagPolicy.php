<?php

namespace App\Policies;

use App\Models\DataAccessFlag;
use App\Models\User;

/**
 * Feature 19 permissions. Management (admin, coordinator) reviews the log and the flags;
 * every user may see their own access trail.
 */
class DataAccessFlagPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isManager();
    }

    public function view(User $user, DataAccessFlag $flag): bool
    {
        return $user->isManager();
    }

    /** Justify, escalate or dismiss. */
    public function review(User $user, DataAccessFlag $flag): bool
    {
        return $user->isManager() && $flag->isOpen() && $flag->user_id !== $user->id;
    }

    public function export(User $user): bool
    {
        return $user->isManager();
    }
}
