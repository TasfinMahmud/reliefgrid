<?php

namespace App\Console\Commands;

use App\Services\DuplicateDetectionService;
use Illuminate\Console\Command;

/**
 * Feature 4 – compare every active household and queue possible duplicates and anomalies.
 * Scheduled nightly in routes/console.php (run `php artisan schedule:work` locally).
 */
class ScanHouseholdDuplicates extends Command
{
    protected $signature = 'households:scan-duplicates';

    protected $description = 'Flag possible duplicate registrations and anomalies for review (Feature 4)';

    public function handle(DuplicateDetectionService $service): int
    {
        $stats = $service->scan();
        $this->info(sprintf('%d pair(s) compared: %d possible duplicate(s), %d anomaly(ies), %d new flag(s), %d cleared.',
            $stats['compared'], $stats['duplicates'], $stats['anomalies'], $stats['new'], $stats['cleared']));

        return self::SUCCESS;
    }
}
