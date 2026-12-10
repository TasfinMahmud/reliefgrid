<?php

namespace App\Policies;

use App\Models\ComplaintIntake;
use App\Models\User;

/**
 * Feature 10 permissions. Anyone on the help desk can log a complaint; triage
 * decisions are taken by field officers and management. Sensitive complaints are
 * only visible to management and the person who logged them.
 */
class ComplaintIntakePolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, ComplaintIntake $intake): bool
    {
        return $user->isManager() || ! $intake->sensitive || $intake->logged_by === $user->id;
    }

    public function create(User $user): bool
    {
        return true;
    }

    public function triage(User $user, ComplaintIntake $intake): bool
    {
        return $intake->isOpen() && $this->view($user, $intake) && ($user->isFieldOfficer() || $user->isManager());
    }
}
