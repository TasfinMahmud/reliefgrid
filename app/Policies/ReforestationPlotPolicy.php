<?php

namespace App\Policies;

use App\Models\ReforestationPlot;
use App\Models\User;

/**
 * Feature 18 permissions. Field officers register plots and record plantings and surveys;
 * management can also close or reopen a plot.
 */
class ReforestationPlotPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, ReforestationPlot $plot): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return $user->isFieldOfficer() || $user->isManager();
    }

    public function update(User $user, ReforestationPlot $plot): bool
    {
        return $user->isFieldOfficer() || $user->isManager();
    }

    /** Plantings and survival surveys. */
    public function record(User $user, ReforestationPlot $plot): bool
    {
        return $user->isFieldOfficer() || $user->isManager();
    }

    public function manage(User $user, ReforestationPlot $plot): bool
    {
        return $user->isManager();
    }
}
