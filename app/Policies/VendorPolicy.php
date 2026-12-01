<?php

namespace App\Policies;

use App\Models\User;
use App\Models\Vendor;

/**
 * Feature 16 – vendor registration is a management task.
 */
class VendorPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return $user->isManager();
    }

    public function update(User $user, Vendor $vendor): bool
    {
        return $user->isManager();
    }
}
