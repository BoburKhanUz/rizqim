<?php

namespace App\Console\Commands;

use App\Services\Finance\Reports\KeshbekDailySeries;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

/**
 * T4 step 18: fills keshbek_daily_snapshots for the days before the nightly job existed (run once after the deploy;
 * docs/OPERATIONS.md), or repairs the series by hand. The job's own code with a wider scope
 * (KeshbekDailySeries::refresh): the past days are computed back from the ledgers and marked `backfilled`; measured
 * rows keep their liability; every stored day's movements are restated. DML only, one transaction, safe to run again
 * (a second run changes nothing). The series starts at the first keshbek movement's day and never before the
 * platform's first day (its first user or order: a movement dated to the year 1900 by a bad payload time does not
 * make a row per day since). The latest closed day is measured by this run; its `holders` only when the run is
 * within an hour of that day's end (KeshbekDailySeries::HOLDERS_WINDOW_SECONDS).
 */
class BackfillKeshbekSnapshotsCommand extends Command
{
    protected $signature = 'analytics:keshbek-backfill
        {--from= : first day, YYYY-MM-DD (Asia/Tashkent); default and earliest: the day of the first keshbek movement (never before the first user or order)}
        {--dry-run : compute and print the counts, write nothing}';

    protected $description = 'Fill keshbek_daily_snapshots for past days from the ledgers (rows marked backfilled) and restate the stored days';

    public function handle(KeshbekDailySeries $series): int
    {
        $from = $this->option('from');
        if ($from !== null) {
            $from = (string) $from;
            $day = preg_match('/^\d{4}-\d{2}-\d{2}$/', $from) === 1 ? CarbonImmutable::createFromFormat('!Y-m-d', $from, 'UTC') : null;
            if ($day === null || $day->format('Y-m-d') !== $from) {
                $this->error("Not a date (YYYY-MM-DD): {$from}");

                return self::INVALID;
            }
            if ($from > KeshbekDailySeries::lastClosedDay()) {
                $this->error('--from is after the latest closed day (yesterday).');

                return self::INVALID;
            }
        }

        $dryRun = (bool) $this->option('dry-run');
        $done = $series->refresh(true, $from, $dryRun);

        $this->info(($dryRun ? '[dry run] ' : '') . "{$done['from']} .. {$done['to']}: {$done['inserted']} day(s) " . ($dryRun ? 'to insert' : 'inserted')
            . ", {$done['updated']} " . ($dryRun ? 'to update' : 'updated') . ", {$done['unchanged']} unchanged; {$done['backfilled']} of them backfilled.");

        return self::SUCCESS;
    }
}
