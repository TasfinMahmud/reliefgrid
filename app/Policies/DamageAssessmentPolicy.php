<?php

namespace App\Policies;

use App\Models\DamageAssessment;
use App\Models\User;

/**
 * Feature 13 permissions. Shelter assessors grade damage; field officers can record an
 * assessment with photos when no assessor is on site; management can do everything.
 * A final assessment is read-only for everyone.
 */
class DamageAssessmentPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, DamageAssessment $assessment): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return $user->isShelterAssessor() || $user->isFieldOfficer() || $user->isManager();
    }

    public function update(User $user, DamageAssessment $assessment): bool
    {
        return ! $assessment->isFinal() && ($user->isManager() || $assessment->assessed_by === $user->id || $user->isShelterAssessor());
    }

    public function finalise(User $user, DamageAssessment $assessment): bool
    {
        return ! $assessment->isFinal() && ($user->isShelterAssessor() || $user->isManager());
    }
}
