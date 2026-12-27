<?php

namespace App\Console\Commands;

use App\Services\AccessReviewService;
use Illuminate\Console\Command;

/**
 * Feature 19 – run the access-review rules over the last days and, optionally, prune old log rows.
 * Scheduled daily in routes/schedules/access.php (run `php artisan schedule:work` locally).
 */
class ReviewDataAccess extends Command
{
    protected $signature = 'access:review {--prune : Also delete log rows older than the retention period}';

    protected $description = 'Flag unusual access to personal records for review (Feature 19)';

    public function handle(AccessReviewService $service): int
    {
        $created = $service->review();
        $this->info($created === 0 ? 'No new access flags.' : "Raised {$created} new access flag(s).");
        if ($this->option('prune')) {
            $pruned = $service->prune();
            $this->info("Pruned {$pruned} log row(s) older than ".config('access.retention_days').' days.');
        }

        return self::SUCCESS;
    }
}
