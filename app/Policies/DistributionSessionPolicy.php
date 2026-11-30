<?php

namespace App\Policies;

use App\Models\DistributionSession;
use App\Models\User;

/**
 * Feature 3 permissions.
 */
class DistributionSessionPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, DistributionSession $session): bool
    {
        return true;
    }

    /** Open a session: field staff and management. */
    public function create(User $user): bool
    {
        return $this->counterStaff($user);
    }

    /** Scan tokens and hand over items while the session is open. */
    public function operate(User $user, DistributionSession $session): bool
    {
        return $this->counterStaff($user) && $session->isOpen();
    }

    /**
     * Upload writes queued by an offline device. Allowed after closing too: the
     * service only accepts writes that happened while the session was open.
     */
    public function sync(User $user, DistributionSession $session): bool
    {
        return $this->counterStaff($user);
    }

    public function close(User $user, DistributionSession $session): bool
    {
        return $session->isOpen() && ($user->isManager() || $session->opened_by === $user->id);
    }

    private function counterStaff(User $user): bool
    {
        return $user->isFieldOfficer() || $user->isWarehouseOfficer() || $user->isManager();
    }
}
