<?php

namespace App\Console\Commands;

use App\Jobs\RefreshPlatformCustomerStatsJob;
use Illuminate\Console\Command;

/**
 * T4 step 13 (T4 design 4): starts a run of the platform's customer rollup on `reports` (RefreshPlatformCustomerStatsJob:
 * the customers in batches, then the cohort cells, each job queueing the next). Scheduled Monday to Saturday at 01:43 and on
 * Sunday at 02:47 with --full, Asia/Tashkent: routes/console.php. Does nothing while analytics.customers.enabled is off.
 */
class RefreshPlatformCustomerStatsCommand extends Command
{
    protected $signature = 'analytics:platform-customers-refresh {--full : every customer and every cohort month (the Sunday run)}';

    protected $description = "Queue a run of the platform's customer rollup (platform_customer_stats, platform_cohort_stats)";

    public function handle(): int
    {
        if (!config('analytics.customers.enabled')) {
            $this->info('analytics.customers.enabled is off: nothing queued.');

            return self::SUCCESS;
        }

        $full = (bool) $this->option('full');
        RefreshPlatformCustomerStatsJob::dispatch($full);
        $this->info('The platform customer rollup is queued' . ($full ? ' (full)' : ''));

        return self::SUCCESS;
    }
}
