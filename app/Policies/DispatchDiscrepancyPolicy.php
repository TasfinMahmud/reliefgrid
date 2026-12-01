<?php

namespace App\Policies;

use App\Models\DispatchDiscrepancy;
use App\Models\User;

/**
 * Feature 7 – delivery discrepancies are reviewed by management.
 */
class DispatchDiscrepancyPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function resolve(User $user, DispatchDiscrepancy $discrepancy): bool
    {
        return $user->isManager() && $discrepancy->isOpen();
    }
}
