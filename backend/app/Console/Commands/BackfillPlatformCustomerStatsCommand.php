<?php

namespace App\Console\Commands;

use App\Domain\Analytics\Customers\PlatformCustomerRollup;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

/**
 * T4 step 13 (T4 design 4, "Backfill"): fills the platform's customer rollup from the orders and the ledgers, in this
 * process, on the day analytics.customers.enabled is switched on (docs/OPERATIONS.md 39; after
 * analytics:customers-backfill, before the campaigns' one). The same code as the Sunday run (PlatformCustomerRollup:
 * every user in batches, the sweep, every cohort month): DML only, each batch and month in its own transaction, safe
 * to run again and beside the nightly job. Stopped half-way: run it again with --after=<the last user id it printed>
 * (the cohort months are always written in full, after the customers).
 */
class BackfillPlatformCustomerStatsCommand extends Command
{
    protected $signature = 'analytics:platform-customers-backfill
        {--after=0 : continue the customers after this user id}
        {--dry-run : print what would be written, write nothing}';

    protected $description = "Rebuild the platform's customer rollup (platform_customer_stats, platform_cohort_stats) from all orders";

    public function handle(PlatformCustomerRollup $rollup): int
    {
        if (!config('analytics.customers.enabled')) {
            $this->error('analytics.customers.enabled is off (ANALYTICS_CUSTOMERS_ENABLED): nothing written.');

            return self::FAILURE;
        }

        if ($this->option('dry-run')) {
            $preview = $rollup->preview();
            $this->info("{$preview['customers']} customer row(s) would be written from {$preview['delivered_orders']} delivered order(s); {$preview['rows_now']} row(s) now (dry run: nothing written).");

            return self::SUCCESS;
        }

        $after = max(0, (int) $this->option('after'));
        $startedAt = CarbonImmutable::now()->utc();
        $rows = 0;
        $cursor = $after;
        do {
            $batch = $rollup->refreshBatch(true, $cursor);
            $rows += $batch['rows'];
            if ($batch['next'] !== null) {
                $cursor = $batch['next'];
                $this->line("customers up to user id {$cursor}: {$rows} row(s) so far");
            }
        } while ($batch['next'] !== null);

        $months = $rollup->cohortMonths(true);
        // The rows of users that are gone (also in a run continued with --after: the sweep goes by the users table)
        $swept = $rollup->sweep($startedAt, $months);
        $cells = 0;
        foreach ($months as $month) {
            $cells += $rollup->refreshCohortMonth($month);
        }

        $this->info("{$rows} customer row(s) and {$cells} cohort cell(s) written over " . count($months) . " month(s); {$swept} stale row(s) removed.");

        return self::SUCCESS;
    }
}
