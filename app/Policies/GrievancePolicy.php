<?php

namespace App\Policies;

use App\Enums\GrievanceStatus;
use App\Models\Grievance;
use App\Models\User;

/**
 * Feature 11 permissions. Any staff member can receive a complaint; sensitive
 * cases (staff conduct, safety) are only visible to the people involved.
 */
class GrievancePolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Grievance $grievance): bool
    {
        return ! $grievance->category->isSensitive() || $this->involved($user, $grievance);
    }

    public function create(User $user): bool
    {
        return true;
    }

    public function assign(User $user, Grievance $grievance): bool
    {
        return $user->isManager() && ! $grievance->isClosed();
    }

    /** Record actions and notes: the assigned officer or management. */
    public function act(User $user, Grievance $grievance): bool
    {
        return ! $grievance->isClosed() && ($user->isManager() || $grievance->assigned_to === $user->id);
    }

    public function respond(User $user, Grievance $grievance): bool
    {
        return in_array($grievance->status->value, GrievanceStatus::awaitingResponse(), true)
            && $grievance->assigned_to !== null
            && ($user->isManager() || $grievance->assigned_to === $user->id);
    }

    public function close(User $user, Grievance $grievance): bool
    {
        return $grievance->status === GrievanceStatus::Responded && ($user->isManager() || $grievance->assigned_to === $user->id);
    }

    public function reopen(User $user, Grievance $grievance): bool
    {
        return $user->isManager() && in_array($grievance->status, [GrievanceStatus::Responded, GrievanceStatus::Closed], true);
    }

    /** Run the escalation check by hand (it also runs on the scheduler). */
    public function escalate(User $user): bool
    {
        return $user->isManager();
    }

    private function involved(User $user, Grievance $grievance): bool
    {
        return $user->isManager() || $grievance->assigned_to === $user->id || $grievance->received_by === $user->id;
    }
}
