<?php

namespace App\Console\Commands;

use App\Domain\Analytics\Campaigns\CampaignStatsRollup;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

/**
 * T4 step 17: fills campaign_daily_stats for the days before the hourly job existed, or rebuilds a range by hand (run
 * once after the deploy, after the customers' backfills; docs/OPERATIONS.md). The job's own code
 * (CampaignStatsRollup::refresh) over a wider range, a week per transaction, oldest first. DML only. Safe to run again
 * and to stop: every week is replaced whole, so a second run (or one started again with --from at the week it stopped
 * in) writes the same rows.
 *
 * Never before the first sign-up through a campaign: an earlier --from is moved to that day (nothing can be counted
 * before it, and a typed year would otherwise be hundreds of empty transactions). Mini App visits of a day older than
 * the stored events (analytics_events keeps about three months) cannot be counted again: a run keeps the count the day
 * already has and writes none for a day that never had a row (CampaignStatsRollup).
 */
class BackfillCampaignStatsCommand extends Command
{
    protected $signature = 'analytics:campaigns-backfill
        {--from= : first day, YYYY-MM-DD (Asia/Tashkent); default and earliest: the day of the first sign-up through a campaign}
        {--dry-run : count the rows, write nothing}';

    protected $description = 'Fill campaign_daily_stats for past days from the first touches, the events, the orders and the ledgers';

    public function handle(CampaignStatsRollup $rollup): int
    {
        if (!CampaignStatsRollup::enabled()) {
            $this->warn('Attribution is switched off (ANALYTICS_ATTRIBUTION_ENABLED / ANALYTICS_ENABLED): nothing to do.');

            return self::SUCCESS;
        }

        $today = CampaignStatsRollup::today();
        $from = $this->option('from');
        if ($from !== null) {
            $from = (string) $from;
            $day = preg_match('/^\d{4}-\d{2}-\d{2}$/', $from) === 1 ? CarbonImmutable::createFromFormat('!Y-m-d', $from, 'UTC') : null;
            if ($day === null || $day->format('Y-m-d') !== $from) {
                $this->error("Not a date (YYYY-MM-DD): {$from}");

                return self::INVALID;
            }
            if ($from > $today) {
                $this->error('--from is after today.');

                return self::INVALID;
            }
        }
        $firstDay = $rollup->firstDay();
        if ($firstDay === null) {
            $this->info('No customer has signed up through a campaign yet: nothing to fill.');

            return self::SUCCESS;
        }
        if ($from !== null && $from < $firstDay) {
            $this->line("--from {$from} is before the first sign-up through a campaign: starting at {$firstDay}.");
        }
        $from = max($from ?? $firstDay, $firstDay);
        if ($from > $today) {
            $this->info('The first sign-up through a campaign is after today: nothing to fill.');

            return self::SUCCESS;
        }

        $dryRun = (bool) $this->option('dry-run');
        $rows = 0;
        $last = CarbonImmutable::createFromFormat('!Y-m-d', $today, 'UTC');
        for ($start = CarbonImmutable::createFromFormat('!Y-m-d', $from, 'UTC'); $start->lessThanOrEqualTo($last); $start = $start->addDays(CampaignStatsRollup::MAX_DAYS)) {
            $days = (int) min(CampaignStatsRollup::MAX_DAYS, $start->diffInDays($last) + 1);
            $done = $rollup->refresh($start->toDateString(), $days, $dryRun);
            if ($done === null) {
                break;
            }
            $rows += $done['rows'];
            $this->line("{$done['from']} .. {$done['to']}: {$done['rows']} row(s)");
        }

        $this->info(($dryRun ? '[dry run] ' : '') . "{$from} .. {$today}: {$rows} row(s) " . ($dryRun ? 'to write' : 'written') . '.');

        return self::SUCCESS;
    }
}
