<?php

namespace App\Console\Commands;

use App\Services\GrievanceService;
use Illuminate\Console\Command;

/**
 * Feature 11 – escalate grievances whose response deadline has passed.
 * Scheduled every 15 minutes in routes/console.php (run `php artisan schedule:work` locally).
 */
class EscalateOverdueGrievances extends Command
{
    protected $signature = 'grievances:escalate';

    protected $description = 'Escalate grievances whose response deadline has passed (Feature 11)';

    public function handle(GrievanceService $service): int
    {
        $count = $service->escalateOverdue();
        $this->info($count === 0 ? 'No overdue grievances.' : "Escalated {$count} overdue grievance(s).");

        return self::SUCCESS;
    }
}
