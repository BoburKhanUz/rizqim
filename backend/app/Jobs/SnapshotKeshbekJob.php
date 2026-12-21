<?php

namespace App\Jobs;

use App\Services\Finance\Reports\KeshbekDailySeries;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;

/**
 * T4 step 18 (T4 design 4): the nightly keshbek snapshot, on the `reports` queue at 00:07 Asia/Tashkent and again at
 * 06:07 (routes/console.php): yesterday's row of keshbek_daily_snapshots — the liability at the day's end, measured
 * from the live balances — and every stored day's movements restated from the ledgers
 * (App\Services\Finance\Reports\KeshbekDailySeries::refresh). A night it missed is filled in (as `backfilled`) by the
 * next run.
 *
 * Idempotent (one transaction under an advisory lock; a measured row is never rewritten), so a job delivered twice
 * writes nothing the second time. Review K4: tried three times (after 1 and 5 minutes: a deadlock, a database
 * restart), and the 06:07 schedule runs it once more — after a good night it finds the row and only restates
 * movements; after a failed one it measures the day the same morning instead of leaving it to be backfilled. The
 * liability a late run measures is exact (the live sum less the movements since the day's end); the holders are not
 * the day's any more and are left unknown (KeshbekDailySeries::HOLDERS_WINDOW_SECONDS). Reads the ledgers and the
 * balances in one read-only snapshot and writes only its own table: nothing on a request's, an order's or the till's
 * path. No switch: money aggregates for the finance page, like the month report (T4 design 1).
 */
class SnapshotKeshbekJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 3;

    /** @var list<int> seconds before the second and the third try */
    public array $backoff = [60, 300];

    public int $timeout = 120;

    public bool $failOnTimeout = true;

    public function __construct()
    {
        $this->onQueue((string) config('orders.reports.queue', 'reports'));
    }

    public function handle(): void
    {
        $done = app(KeshbekDailySeries::class)->refresh();

        if ($done['inserted'] > 1 || $done['updated'] > 0) {
            // More than yesterday's new row: a missed night was filled in, or a past day's movements changed
            Log::info('Keshbek daily snapshots restated', $done);
        }
    }
}
