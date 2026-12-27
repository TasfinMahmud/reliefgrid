<?php

namespace App\Policies;

use App\Models\FuelEnrolment;
use App\Models\User;

/**
 * Feature 17 permissions. Field officers run the fuel point (enrol, refill, check);
 * warehouse officers hand over cylinders too; management can also suspend / exit.
 */
class FuelEnrolmentPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, FuelEnrolment $enrolment): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return $user->isFieldOfficer() || $user->isManager();
    }

    /** Refills, returns, exchanges, safety checks. */
    public function handover(User $user, FuelEnrolment $enrolment): bool
    {
        return $enrolment->isActive() && ($user->isFieldOfficer() || $user->isWarehouseOfficer() || $user->isManager());
    }

    public function manage(User $user, FuelEnrolment $enrolment): bool
    {
        return $user->isManager();
    }
}
