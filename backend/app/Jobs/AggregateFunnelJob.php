<?php

namespace App\Jobs;

use App\Domain\Analytics\Funnel\FunnelAggregator;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;

/**
 * T4 step 16 (T4 design 4): counts the Mini App funnel of one local day (the platform rows and the menu conversion
 * rows), or of one ended ISO week (every store's week row), on the `reports` queue
 * (App\Domain\Analytics\Funnel\FunnelAggregator). Queued by `analytics:funnel-aggregate` (routes/console.php): today
 * four times an hour; at night D-1 and D-2 again and the ended week they are in, alone in its job.
 *
 * Unique per day (or week): while one is queued or running a second of the same scope is not queued (a slow run and
 * the next quarter-hour would only pile up the same count). The lock is given back when the job ends and lasts at
 * most UNIQUE_SECONDS, so a worker that died cannot hold a day for long. Idempotent anyway (the scope's rows are
 * replaced in one transaction under an advisory lock). Tried once: the next scheduled run does the day again.
 * Switched off (config analytics.enabled): returns at once, no query. Never on a request's or the till's path.
 */
class AggregateFunnelJob implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public const UNIQUE_SECONDS = 600;

    public int $tries = 1;

    /** How long the uniqueness lock may outlive a worker that died (seconds) */
    public int $uniqueFor = self::UNIQUE_SECONDS;

    public int $timeout = 120;

    public bool $failOnTimeout = true;

    /**
     * @param  string  $date  a local day (Y-m-d); with $week, any day of the ISO week
     * @param  bool  $week  the week rows instead of the day's rows
     */
    public function __construct(
        public string $date,
        public bool $week = false,
    ) {
        $this->onQueue((string) config('orders.reports.queue', 'reports'));
    }

    public function uniqueId(): string
    {
        return $this->week ? FunnelAggregator::monday($this->date) . ':week' : $this->date . ':day';
    }

    public function handle(): void
    {
        if (!FunnelAggregator::enabled()) {
            return;
        }
        $done = $this->week ? app(FunnelAggregator::class)->week($this->date) : app(FunnelAggregator::class)->day($this->date);
        if ($done !== null && ($this->week || $done['skipped'] !== null)) {
            Log::info($done['skipped'] !== null ? 'Mini App funnel count skipped' : 'Mini App funnel week counted', $done);
        }
    }
}
