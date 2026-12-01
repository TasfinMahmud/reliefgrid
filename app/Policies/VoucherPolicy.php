<?php

namespace App\Policies;

use App\Enums\VoucherStatus;
use App\Models\User;
use App\Models\Voucher;

/**
 * Feature 16 – vouchers.
 */
class VoucherPolicy
{
    public function view(User $user, Voucher $voucher): bool
    {
        return true;
    }

    /** Field staff verify vouchers at the vendor's shop. */
    public function redeem(User $user): bool
    {
        return $user->isFieldOfficer() || $user->isManager();
    }

    public function cancel(User $user, Voucher $voucher): bool
    {
        return $user->isManager() && $voucher->status === VoucherStatus::Active;
    }
}
