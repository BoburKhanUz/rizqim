<?php

namespace App\Console\Commands;

use App\Domain\Analytics\Customers\StoreCustomerRollup;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * T4 step 13 (T4 design 4, "Backfill"): fills the stores' customer rollup from the orders, in this process, on the day
 * analytics.customers.enabled is switched on (docs/OPERATIONS.md 39; run before analytics:platform-customers-backfill).
 * The same code as the Sunday run (StoreCustomerRollup::refreshStore, full), store by store in id order: DML only, each
 * store in its own transaction, safe to run again and beside the nightly job. Stopped half-way: run it again with
 * --after=<the last store id it printed>.
 */
class BackfillCustomerStatsCommand extends Command
{
    protected $signature = 'analytics:customers-backfill
        {--store= : one store id only}
        {--after=0 : continue after this store id}
        {--dry-run : print what would be written, write nothing}';

    protected $description = "Rebuild the stores' customer rollup (store_customer_stats, store_cohort_stats) from all orders";

    public function handle(StoreCustomerRollup $rollup): int
    {
        if (!config('analytics.customers.enabled')) {
            $this->error('analytics.customers.enabled is off (ANALYTICS_CUSTOMERS_ENABLED): nothing written.');

            return self::FAILURE;
        }

        $store = $this->option('store');
        if ($store !== null && (!ctype_digit((string) $store) || !DB::table('stores')->where('id', (int) $store)->exists())) {
            $this->error("No such store: {$store}");

            return self::INVALID;
        }
        $after = (int) $this->option('after');
        $storeIds = $store !== null ? [(int) $store] : array_values(array_filter($rollup->dueStoreIds(true), fn (int $id) => $id > $after));
        $dry = (bool) $this->option('dry-run');

        $totals = ['customers' => 0, 'cohort_cells' => 0];
        foreach ($storeIds as $storeId) {
            if ($dry) {
                $preview = $rollup->preview($storeId);
                $totals['customers'] += $preview['customers'];
                $this->line("store {$storeId}: {$preview['customers']} customer(s) from {$preview['delivered_orders']} delivered order(s); {$preview['rows_now']} row(s) now");

                continue;
            }
            $written = $rollup->refreshStore($storeId, true);
            $totals['customers'] += $written['customers'];
            $totals['cohort_cells'] += $written['cohort_cells'];
            $this->line("store {$storeId}: {$written['customers']} customer row(s), {$written['cohort_cells']} cohort cell(s)");
        }

        $this->info($dry
            ? count($storeIds) . " store(s), {$totals['customers']} customer row(s) would be written (dry run: nothing written)."
            : count($storeIds) . " store(s) rebuilt: {$totals['customers']} customer row(s), {$totals['cohort_cells']} cohort cell(s).");

        return self::SUCCESS;
    }
}
