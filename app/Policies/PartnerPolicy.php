<?php

namespace App\Policies;

use App\Models\Partner;
use App\Models\User;

/**
 * Feature 8 permissions. Everyone can look up a service; the directory itself is
 * maintained by management (coordinators keep the partner agreements).
 */
class PartnerPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Partner $partner): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return $user->isManager();
    }

    public function update(User $user, Partner $partner): bool
    {
        return $user->isManager();
    }
}
