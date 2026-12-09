<?php

namespace App\Policies;

use App\Models\PartnerService;
use App\Models\User;

/**
 * Feature 8 permissions for services.
 */
class PartnerServicePolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, PartnerService $service): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return $user->isManager();
    }

    public function update(User $user, PartnerService $service): bool
    {
        return $user->isManager();
    }
}
