<?php

namespace App\Console\Commands;

use App\Domain\Pos\Costing\CostBooks;
use App\Domain\Pos\Costing\Sweep\CostSweeper;
use App\Jobs\CostSoldLines;
use Carbon\CarbonImmutable;
use Illuminate\Bus\UniqueLock;
use Illuminate\Console\Command;
use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Support\Facades\Cache;

/**
 * Wave A1 (tannarx kartasi, design 3.2): queues App\Jobs\CostSoldLines on the `sweep` queue (wave S: its own
 * queue and worker, CostSoldLines::queueName()) for every store that
 * has at least one recipe (scheduled every five minutes, routes/console.php). The command itself only reads the
 * list of stores and queues; the costing is the job's.
 *
 * `--catch-up` (scheduled once a day): the same with a window of CostSweeper::CATCH_UP_DAYS, for what the
 * five-minute runs passed (the queue was down longer than their lookback, a bill paid late in an old shift, an online
 * order delivered more than a week after it was placed).
 *
 * By hand: `--store=` one store; `--from=YYYY-MM-DD` a repair (bills paid in shifts since that business day and
 * online orders placed since then, instead of the last days); `--sync` costs here, in this process, and prints the
 * counts. Safe to run again at any time: a line that has a cost row is never touched. A job is unique per store and
 * window (App\Jobs\CostSoldLines): one that is already waiting is not queued twice, and the command says how many
 * were really queued.
 *
 * Wave A2 (ombor daftari): the same job deducts stock (CostSweeper: a line's movements with its cost row, the qozons,
 * the returns of voided lines); `--sync` prints the ledger rows written. A repair with `--from` never deducts a line
 * twice (a line that has movements keeps them).
 */
class CostingSweep extends Command
{
    protected $signature = 'costing:sweep
        {--store= : only this store (id)}
        {--from= : look back to this day, YYYY-MM-DD (UTC), instead of the last days}
        {--catch-up : look back the catch-up window (35 days) instead of the last days}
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
        } elseif ($this->option('catch-up')) {
            $from = CostSweeper::catchUpSince()->format('Y-m-d H:i:s');
        }

        $store = $this->option('store');
        if ($store !== null && preg_match('/^[1-9]\d{0,17}$/', (string) $store) !== 1) {
            $this->error("Not a store id: {$store}");

            return self::INVALID;
        }
        $storeIds = $store !== null
            ? ($books->storeHasRecipes((int) $store) ? [(int) $store] : [])
            : $books->storesWithRecipes();

        $queued = 0;
        foreach ($storeIds as $storeId) {
            if (!$this->option('sync')) {
                // Asked here, not left to the dispatcher: the command must not say "queued" for a job its lock refused
                $job = new CostSoldLines($storeId, $from);
                if ((new UniqueLock(Cache::driver()))->acquire($job)) {
                    app(Dispatcher::class)->dispatch($job);
                    $queued++;
                }

                continue;
            }
            do {
                $done = $sweeper->sweep($storeId, $from !== null ? CarbonImmutable::parse($from, 'UTC') : null);
                $stock = $sweeper->stock();
                $this->line("store {$storeId}: {$done['lines']} line(s): {$done['costed']} costed, {$done['partial']} partial, {$done['no_recipe']} without a recipe"
                    . "; stock ledger: {$stock['movements']} sale row(s), {$stock['batch_postings']} batch row(s), {$stock['returns']} return row(s)");
            } while ($done['more']);
        }
        if ($this->option('sync')) {
            $this->info(count($storeIds) . ' store(s) swept');
        } else {
            $waiting = count($storeIds) - $queued;
            $this->info("{$queued} store(s) queued" . ($waiting > 0 ? ", {$waiting} already waiting (the same job is queued or running)" : ''));
        }

        return self::SUCCESS;
    }
}
