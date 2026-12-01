<?php

namespace App\Policies;

use App\Models\User;
use App\Models\Vehicle;

/**
 * Feature 7 – the vehicle register.
 */
class VehiclePolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return $user->isManager() || $user->isWarehouseOfficer();
    }

    public function update(User $user, Vehicle $vehicle): bool
    {
        return $user->isManager() || $user->isWarehouseOfficer();
    }
}
