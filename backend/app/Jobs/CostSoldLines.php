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
 * (App\Domain\Pos\Costing\Sweep\CostSweeper), on the `reports` queue. Queued only by `costing:sweep`
 * (routes/console.php, every five minutes) — never from a sale, a payment, a close, a receipt or a sync.
 *
 * Unique per store: while one is queued or running a second for the same store is not queued (a slow run and the
 * next five minutes would only do the same work). The lock is given back when the job ends and lasts at most
 * UNIQUE_SECONDS, so a worker that died cannot hold a store for long. Idempotent anyway (INSERT ... ON CONFLICT DO
 * NOTHING; a line is costed at its own sale instant, whenever the job runs). Tried once: the next scheduled run goes
 * on where this one stopped. A failure here ends in the log; a sale never waits for it.
 */
class CostSoldLines implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public const UNIQUE_SECONDS = 600;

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
        $this->onQueue((string) config('orders.reports.queue', 'reports'));
    }

    public function uniqueId(): string
    {
        return (string) $this->storeId;
    }

    public function handle(CostSweeper $sweeper): void
    {
        $sweeper->sweep($this->storeId, $this->from !== null ? CarbonImmutable::parse($this->from, 'UTC') : null);
    }
}
