<?php

namespace App\Policies;

use App\Models\ReportShare;
use App\Models\User;

/**
 * Feature 20 permissions. Every staff member can read the coordination dashboard and export it;
 * only management creates and revokes donor links.
 */
class ReportSharePolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return $user->isManager();
    }

    public function revoke(User $user, ReportShare $share): bool
    {
        return $user->isManager();
    }
}
