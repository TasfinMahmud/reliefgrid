<?php

namespace App\Policies;

use App\Models\Referral;
use App\Models\User;

/**
 * Feature 9 permissions. Anyone who meets households can refer; the referral is then
 * followed by the person who made it or by management. Protection referrals are
 * confidential: only management and the referrer can open them.
 */
class ReferralPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Referral $referral): bool
    {
        return $user->isManager() || $referral->referred_by === $user->id || ! $referral->isConfidential();
    }

    public function create(User $user): bool
    {
        return $user->isFieldOfficer() || $user->isShelterAssessor() || $user->isManager();
    }

    /** Record the partner's answer, the start of the service, notes. */
    public function act(User $user, Referral $referral): bool
    {
        return $referral->isOpen() && ($user->isManager() || $referral->referred_by === $user->id || ($user->isFieldOfficer() && ! $referral->isConfidential()));
    }

    public function close(User $user, Referral $referral): bool
    {
        return $this->act($user, $referral);
    }
}
