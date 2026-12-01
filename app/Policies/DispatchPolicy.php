<?php

namespace App\Policies;

use App\Enums\DispatchStatus;
use App\Models\Dispatch;
use App\Models\User;

/**
 * Feature 7 permissions.
 */
class DispatchPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Dispatch $dispatch): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return $user->isWarehouseOfficer() || $user->isManager();
    }

    /** Edit lines, assign the vehicle or cancel – only while planned. */
    public function update(User $user, Dispatch $dispatch): bool
    {
        return ($user->isWarehouseOfficer() || $user->isManager()) && $dispatch->isPlanned();
    }

    /** Departure issues stock, so it belongs to the people who operate the warehouse. */
    public function depart(User $user, Dispatch $dispatch): bool
    {
        return ($user->isWarehouseOfficer() || $user->isAdmin()) && $dispatch->isPlanned();
    }

    public function track(User $user, Dispatch $dispatch): bool
    {
        return ($user->isWarehouseOfficer() || $user->isFieldOfficer() || $user->isManager())
            && in_array($dispatch->status, [DispatchStatus::Dispatched, DispatchStatus::InTransit], true);
    }

    /** Receipt is confirmed at the destination, by someone other than the dispatcher. */
    public function receive(User $user, Dispatch $dispatch): bool
    {
        return ($user->isFieldOfficer() || $user->isManager() || $user->isWarehouseOfficer())
            && $dispatch->status->canTransitionTo(DispatchStatus::Delivered)
            && ($dispatch->dispatched_by !== $user->id || $user->isAdmin());
    }
}
