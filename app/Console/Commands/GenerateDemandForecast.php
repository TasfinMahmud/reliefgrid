<?php

namespace App\Console\Commands;

use App\Services\DemandForecastService;
use Illuminate\Console\Command;

/**
 * Feature 6 – generate the demand forecast for every active distribution point.
 * Scheduled weekly in routes/console.php (run `php artisan schedule:work` locally).
 */
class GenerateDemandForecast extends Command
{
    protected $signature = 'forecast:generate {--horizon= : Days ahead (default from config/forecast.php)}';

    protected $description = 'Forecast demand per distribution point and compare it with stock (Feature 6)';

    public function handle(DemandForecastService $service): int
    {
        $horizon = (int) ($this->option('horizon') ?: config('forecast.default_horizon'));
        if (! in_array($horizon, config('forecast.horizons'), true)) {
            $this->error('Horizon must be one of: '.implode(', ', config('forecast.horizons')).' days.');

            return self::FAILURE;
        }
        $run = $service->generate($horizon, null, null, 'Scheduled run');
        $this->info(sprintf('%s: %d line(s) for the next %d days, %d with a stock shortfall (%s).',
            $run->code, $run->summary['lines'], $run->horizon_days, $run->summary['shortfalls'], $run->method));

        return self::SUCCESS;
    }
}
