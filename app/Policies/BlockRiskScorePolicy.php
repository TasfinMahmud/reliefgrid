<?php

namespace App\Policies;

use App\Models\User;

/**
 * Feature 15 permissions.
 */
class BlockRiskScorePolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    /** Field staff and management enter rainfall readings and terrain surveys. */
    public function record(User $user): bool
    {
        return $user->isFieldOfficer() || $user->isManager();
    }

    /** Rescoring every block at once is a management action. */
    public function recompute(User $user): bool
    {
        return $user->isManager();
    }
}
