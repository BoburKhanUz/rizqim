<?php

namespace App\Jobs;

use App\Domain\Analytics\Campaigns\CampaignStatsRollup;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * T4 step 17 (T4 design 4): rewrites campaign_daily_stats for $days Asia/Tashkent days starting at $from, on the
 * `reports` queue (App\Domain\Analytics\Campaigns\CampaignStatsRollup). Queued by `analytics:campaigns-refresh`
 * (routes/console.php): today every hour; at night the last 35 days, on Sunday every day since the first sign-up
 * through a campaign; a week per job.
 *
 * Idempotent (the days' rows are replaced in one transaction under an advisory lock), so a job delivered twice or run
 * next to another only repeats the work. A run waits for the lock at most CampaignStatsRollup::LOCK_WAIT (another run,
 * a privacy request's erasure) and then fails; the job is tried twice, half a minute apart, and what still fails is
 * done again by the next scheduled run. Switched off (config analytics.attribution.enabled): returns at once, no
 * query. Never on a request's, an order's or the till's path.
 */
class RefreshCampaignStatsJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 2;

    /** Seconds before the second try */
    public int $backoff = 30;

    public int $timeout = 120;

    public bool $failOnTimeout = true;

    /**
     * @param  string  $from  the first Tashkent day (Y-m-d)
     * @param  int  $days  how many days from it (at most CampaignStatsRollup::MAX_DAYS)
     */
    public function __construct(
        public string $from,
        public int $days = 1,
    ) {
        $this->onQueue((string) config('orders.reports.queue', 'reports'));
    }

    public function handle(): void
    {
        if (!CampaignStatsRollup::enabled()) {
            return;
        }
        app(CampaignStatsRollup::class)->refresh($this->from, $this->days);
    }
}
