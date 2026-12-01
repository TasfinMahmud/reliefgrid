<?php

namespace App\Policies;

use App\Models\User;
use App\Models\VoucherProgramme;

/**
 * Feature 16 – voucher programmes are planned and issued by management.
 */
class VoucherProgrammePolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, VoucherProgramme $programme): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return $user->isManager();
    }

    public function issue(User $user, VoucherProgramme $programme): bool
    {
        return $user->isManager() && $programme->isDraft();
    }

    public function close(User $user, VoucherProgramme $programme): bool
    {
        return $user->isManager() && $programme->isIssued();
    }
}
