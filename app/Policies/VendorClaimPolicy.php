<?php

namespace App\Policies;

use App\Models\User;
use App\Models\VendorClaim;

/**
 * Feature 16 – vendor claims: submitted by field staff, reviewed and paid by a different manager.
 */
class VendorClaimPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, VendorClaim $claim): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return $user->isFieldOfficer() || $user->isManager();
    }

    public function review(User $user, VendorClaim $claim): bool
    {
        return $user->isManager() && $claim->status->isOpen() && $this->notSubmitter($user, $claim);
    }

    public function settle(User $user, VendorClaim $claim): bool
    {
        return $user->isManager() && $claim->status->isPayable() && $this->notSubmitter($user, $claim);
    }

    private function notSubmitter(User $user, VendorClaim $claim): bool
    {
        return $claim->submitted_by !== $user->id || $user->isAdmin();
    }
}
