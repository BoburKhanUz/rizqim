<?php

namespace App\Console\Commands;

use App\Domain\Pos\Costing\CostBooks;
use App\Domain\Pos\Costing\Sweep\CostSweeper;
use App\Jobs\CostSoldLines;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

/**
 * Wave A1 (tannarx kartasi, design 3.2): queues App\Jobs\CostSoldLines on the `reports` queue for every store that
 * has at least one recipe (scheduled every five minutes, routes/console.php). The command itself only reads the
 * list of stores and queues; the costing is the job's.
 *
 * By hand: `--store=` one store; `--from=YYYY-MM-DD` a repair (bills paid in shifts since that business day and
 * online orders placed since then, instead of the last days); `--sync` costs here, in this process, and prints the
 * counts. Safe to run again at any time: a line that has a cost row is never touched.
 */
class CostingSweep extends Command
{
    protected $signature = 'costing:sweep
        {--store= : only this store (id)}
        {--from= : look back to this day, YYYY-MM-DD (UTC), instead of the last days}
        {--sync : cost in this process instead of queueing, and print the counts}';

    protected $description = 'Queue the costing of sold lines (order_item_costs) for the stores that have recipes';

    public function handle(CostBooks $books, CostSweeper $sweeper): int
    {
        $from = $this->option('from');
        if ($from !== null) {
            $from = (string) $from;
            $day = preg_match('/^\d{4}-\d{2}-\d{2}$/', $from) === 1 ? CarbonImmutable::createFromFormat('!Y-m-d', $from, 'UTC') : null;
            if ($day === null || $day->format('Y-m-d') !== $from) {
                $this->error("Not a date (YYYY-MM-DD): {$from}");

                return self::INVALID;
            }
            $from = $day->format('Y-m-d H:i:s');
        }

        $store = $this->option('store');
        if ($store !== null && preg_match('/^[1-9]\d{0,17}$/', (string) $store) !== 1) {
            $this->error("Not a store id: {$store}");

            return self::INVALID;
        }
        $storeIds = $store !== null
            ? ($books->storeHasRecipes((int) $store) ? [(int) $store] : [])
            : $books->storesWithRecipes();

        foreach ($storeIds as $storeId) {
            if (!$this->option('sync')) {
                CostSoldLines::dispatch($storeId, $from);

                continue;
            }
            do {
                $done = $sweeper->sweep($storeId, $from !== null ? CarbonImmutable::parse($from, 'UTC') : null);
                $this->line("store {$storeId}: {$done['lines']} line(s): {$done['costed']} costed, {$done['partial']} partial, {$done['no_recipe']} without a recipe");
            } while ($done['more']);
        }
        $this->info(count($storeIds) . ' store(s) ' . ($this->option('sync') ? 'swept' : 'queued'));

        return self::SUCCESS;
    }
}
