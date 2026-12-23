<?php

namespace App\Jobs;

use App\Domain\Pos\Costing\Sweep\CostSweeper;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Wave A1 (tannarx kartasi, design 3.2): costs the sold lines of one store that have no cost row yet
 * (App\Domain\Pos\Costing\Sweep\CostSweeper), on the `sweep` queue (queueName(); wave S: its own queue and
 * worker, apart from the owners' nightly reports on `reports`). Queued only by `costing:sweep`
 * (routes/console.php, every five minutes) — never from a sale, a payment, a close, a receipt or a sync.
 *
 * Wave A2 (ombor daftari, design D2): the same run writes the lines' stock movements, the qozon postings and the
 * returns of voided lines; there is no second job. Two jobs of one store wait for each other at the store's ledger
 * lock (StockLedger::locked) and the second finds the lines costed.
 *
 * Unique per store and window: while one is queued or running a second for the same store is not queued (a slow run
 * and the next five minutes would only do the same work). A run with its own window (`--from`, the daily
 * `--catch-up`) has its own lock, so a repair by hand is queued although the scheduled job waits (money review S8);
 * two jobs of one store at once are harmless (the second waits for the ledger lock and finds the rows). The lock is
 * given back when the job ends (also when it fails or times out) and lasts at most UNIQUE_SECONDS: only a worker killed mid-run keeps it,
 * and then the store waits that long at most. An hour, not minutes (N7): while the queue is down the lock is what
 * keeps the scheduler from piling up one more job per store every time it expires.
 *
 * Tried once: the next scheduled run goes on where this one stopped. A run with a window goes on while there is more
 * (MAX_ROUNDS x CostSweeper::MAX_BATCHES batches), because its next run may be a day away. A failure here ends in
 * the log; a sale never waits for it.
 */
class CostSoldLines implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public const UNIQUE_SECONDS = 3600;

    /** A run with a window (--from, --catch-up) sweeps at most this many times in one job */
    public const MAX_ROUNDS = 5;

    public int $tries = 1;

    /** How long the uniqueness lock may outlive a worker that died (seconds) */
    public int $uniqueFor = self::UNIQUE_SECONDS;

    public int $timeout = 240;

    public bool $failOnTimeout = true;

    /**
     * @param  string|null  $from  a repair (costing:sweep --from): look back to this UTC moment instead of the windows
     */
    public function __construct(
        public int $storeId,
        public ?string $from = null,
    ) {
        // Review S1: the connection with a retry_after longer than $timeout (config/queue.php, `connections.sweep`)
        $this->onConnection(self::connectionName());
        $this->onQueue(self::queueName());
    }

    /**
     * Wave S: the sweep's own queue (config/queue.php `sweep.queue`, the compose service `queue-sweep`). It shared
     * `reports` with the owners' nightly reports, whose run at hundreds of stores made the five-minute sweeps wait.
     */
    public static function queueName(): string
    {
        $name = (string) config('queue.sweep.queue', 'sweep');

        return $name !== '' ? $name : 'sweep';
    }

    /**
     * The `sweep` connection: the default one (the same Redis or jobs table) with a retry_after above $timeout, so a
     * second sweep worker never takes a sweep that is still running. A configuration without it falls back to the
     * default connection (null).
     */
    public static function connectionName(): ?string
    {
        $name = (string) config('queue.sweep.connection', 'sweep');

        return $name !== '' && config("queue.connections.{$name}") !== null ? $name : null;
    }

    public function uniqueId(): string
    {
        return $this->from === null ? (string) $this->storeId : $this->storeId . ':' . $this->from;
    }

    public function handle(CostSweeper $sweeper): void
    {
        if ($this->from === null) {
            $sweeper->sweep($this->storeId);

            return;
        }
        $from = CarbonImmutable::parse($this->from, 'UTC');
        for ($round = 0; $round < self::MAX_ROUNDS; $round++) {
            if (!$sweeper->sweep($this->storeId, $from)['more']) {
                return;
            }
        }
    }
}
