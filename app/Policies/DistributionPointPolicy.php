<?php

namespace App\Policies;

use App\Models\DistributionPoint;
use App\Models\User;

/**
 * Feature 3 – distribution points are reference data managed by coordinators/admins.
 */
class DistributionPointPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return $user->isManager();
    }

    public function update(User $user, DistributionPoint $point): bool
    {
        return $user->isManager();
    }
}
