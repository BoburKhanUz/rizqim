<?php

namespace App\Jobs;

use App\Domain\Analytics\Customers\PlatformCustomerRollup;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;

/**
 * T4 step 13 (T4 design 4): one step of a run of the platform's customer rollup (PlatformCustomerRollup), queued on
 * `reports` by `analytics:platform-customers-refresh` (nightly incremental, Sunday in full); never by a request.
 *
 * A run is a chain of small jobs, each queueing the next one, so the steps happen in order whatever the number of
 * workers and no job carries a list of users:
 * 1. customers: a batch of at most PlatformCustomerRollup::BATCH users after `afterUserId`, until none is left;
 * 2. (full run) the sweep of the rows of users that are gone;
 * 3. cohort cells: one order month per job (`months`), which read the customers' fresh rows. Nightly: the previous
 *    and the current month — and, when a batch saw a customer change cohort (`cohortFrom`, carried along the chain:
 *    review B 2), every month since that cohort.
 *
 * - The flag analytics.customers.enabled off: returns on the first line, no query, no write, nothing queued.
 * - Idempotent: every step is delete + insert under the rollup's advisory lock, and queues the next step as its last
 *   act. So a step is tried three times (a deadlock, a connection lost, a worker restarted; review B 3): a second try
 *   writes the same rows and queues the same next step. A timeout is not tried again (the same work would time out).
 * - A step that fails for good stops its run: the job is in failed_jobs and failed() logs where the chain stopped
 *   (the exception's class and SQLSTATE, not its message); `queue:retry` continues from that step, and the next
 *   night starts a run of its own. A run that reaches its end logs "Platform customer rollup finished" (info): no
 *   such line after a night is the thing to alert on.
 * - Runs as the queue's login role: it reads every store's orders and ledgers.
 */
class RefreshPlatformCustomerStatsJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 3;

    /**
     * Seconds before the second and the third try
     *
     * @var list<int>
     */
    public array $backoff = [30, 120];

    /** Below the reports worker's own limit (queue-reports: 150 s) */
    public int $timeout = 140;

    public bool $failOnTimeout = true;

    /**
     * @param  bool  $full  every user and every month (Sunday); false: the nightly window
     * @param  int  $afterUserId  the customers step continues after this user id
     * @param  string|null  $startedAt  when the run began (UTC, Y-m-d H:i:s); null: now (the first job of a run)
     * @param  list<string>|null  $months  the order months still to write (YYYY-MM-01); null while in the customers step
     * @param  string|null  $cohortFrom  (nightly, customers step) the earliest cohort month a customer of the batches so far left or joined
     */
    public function __construct(
        public bool $full = false,
        public int $afterUserId = 0,
        public ?string $startedAt = null,
        public ?array $months = null,
        public ?string $cohortFrom = null,
    ) {
        $this->onQueue((string) config('orders.reports.queue', 'reports'));
    }

    public function handle(PlatformCustomerRollup $rollup): void
    {
        if (!config('analytics.customers.enabled')) {
            return;
        }

        $startedAt = $this->startedAt ?? CarbonImmutable::now()->utc()->format('Y-m-d H:i:s');

        if ($this->months === null) {
            $batch = $rollup->refreshBatch($this->full, $this->afterUserId);
            $cohortFrom = PlatformCustomerRollup::earlierMonth($this->cohortFrom, $batch['cohort_from']);
            if ($batch['next'] !== null) {
                self::dispatch($this->full, $batch['next'], $startedAt, null, $cohortFrom);

                return;
            }

            $months = $this->full ? $rollup->cohortMonths(true) : $rollup->nightlyCohortMonths($cohortFrom);
            if ($this->full) {
                $rollup->sweep(CarbonImmutable::parse($startedAt, 'UTC'), $months);
            }
            $this->next($startedAt, $months);

            return;
        }

        $months = $this->months;
        $month = array_shift($months);
        if ($month !== null) {
            $rollup->refreshCohortMonth((string) $month);
        }
        $this->next($startedAt, $months);
    }

    public function failed(?\Throwable $e): void
    {
        Log::error('Platform customer rollup stopped: a step failed', [
            'full' => $this->full, 'started_at' => $this->startedAt, 'after_user_id' => $this->months === null ? $this->afterUserId : null,
            'months_left' => $this->months,
        ] + ($e === null ? ['exception' => null, 'sqlstate' => null] : RefreshCustomerStatsJob::describe($e)));
    }

    /**
     * Queues the job of the next order month, or — none left — logs the end of the run.
     *
     * @param  list<string>  $months
     */
    private function next(string $startedAt, array $months): void
    {
        if ($months !== []) {
            self::dispatch($this->full, 0, $startedAt, $months);

            return;
        }
        Log::info('Platform customer rollup finished', ['full' => $this->full, 'started_at' => $startedAt]);
    }
}
