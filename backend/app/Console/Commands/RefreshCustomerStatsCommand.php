<?php

namespace App\Console\Commands;

use App\Domain\Analytics\Customers\StoreCustomerRollup;
use App\Jobs\RefreshCustomerStatsJob;
use Illuminate\Console\Command;

/**
 * T4 step 13 (T4 design 4): queues the stores' customer rollup on `reports` (RefreshCustomerStatsJob: 50 stores a job
 * nightly, 10 a job with --full; a job out of its time budget queues the rest of its stores again). Scheduled Monday
 * to Saturday at 01:13 (the stores with recent orders, their recent customers) and on Sunday at 02:17 with --full
 * (every store, every row), Asia/Tashkent: routes/console.php. Does nothing while analytics.customers.enabled is off.
 */
class RefreshCustomerStatsCommand extends Command
{
    protected $signature = 'analytics:customers-refresh {--full : every store and every customer (the Sunday run), not only the recent ones}';

    protected $description = "Queue the rebuild of the stores' customer rollup (store_customer_stats, store_cohort_stats)";

    public function handle(StoreCustomerRollup $rollup): int
    {
        if (!config('analytics.customers.enabled')) {
            $this->info('analytics.customers.enabled is off: nothing queued.');

            return self::SUCCESS;
        }

        $full = (bool) $this->option('full');
        $storeIds = $rollup->dueStoreIds($full);
        foreach (array_chunk($storeIds, $full ? RefreshCustomerStatsJob::FULL_STORES : RefreshCustomerStatsJob::MAX_STORES) as $chunk) {
            RefreshCustomerStatsJob::dispatch($chunk, $full);
        }
        $this->info(count($storeIds) . ' store(s) queued for the customer rollup' . ($full ? ' (full)' : ''));

        return self::SUCCESS;
    }
}
