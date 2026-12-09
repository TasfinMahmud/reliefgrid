<?php

namespace App\Policies;

use App\Models\User;

/**
 * Feature 6 permissions. Everyone can read a forecast; generating one is for the
 * people who move stock (warehouse officers) and management.
 */
class DemandForecastRunPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function generate(User $user): bool
    {
        return $user->isWarehouseOfficer() || $user->isManager();
    }
}
