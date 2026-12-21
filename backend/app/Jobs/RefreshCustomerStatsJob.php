<?php

namespace App\Jobs;

use App\Domain\Analytics\Customers\StoreCustomerRollup;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;

/**
 * T4 step 13 (T4 design 4): rebuilds the customer rollup (store_customer_stats, store_cohort_stats) of its stores, one
 * after another, each in its own transaction (StoreCustomerRollup::refreshStore). Queued on `reports` by
 * `analytics:customers-refresh` (nightly incremental: MAX_STORES a job; Sunday in full: FULL_STORES a job); never by a
 * request.
 *
 * - The flag analytics.customers.enabled off: returns on the first line, no query, no write.
 * - Idempotent and safe to run twice or beside a backfill: each store is rewritten under its advisory lock.
 * - Runs as the queue's login role, which the policy `tenant` of the two tables does not bind (a job the sync queue
 *   runs inline inside a tenant request runs as the login role too: RevisionPostgresConnection).
 * - One store's failure does not stop the others: it is logged — the exception's class and SQLSTATE, never its
 *   message (a unique violation's names the customer: "Key (store_id, user_id)=(..)", and carries the bindings) — and
 *   the job fails at the end, to be seen in failed_jobs (not tried again by itself: the next night's run covers the
 *   same stores).
 * - Time (reviews A N4, B 4): the worker kills a job at `timeout`, and the stores it had not reached would wait for
 *   the next night. So after BUDGET_SECONDS of work the job queues the stores it has not started as a new job and
 *   ends; one store is always done first, so a chain of such jobs always moves on. A job that is killed anyway (one
 *   store alone took longer than the timeout) logs the stores it had not finished (failed()): rebuild them with
 *   `analytics:customers-backfill --store=<id>`, which has no time limit.
 */
class RefreshCustomerStatsJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    /** Stores in a nightly job (the customers of the last weeks) */
    public const MAX_STORES = 50;

    /** Stores in a job of the full run (every customer and every order of each): smaller, so less waits on one job */
    public const FULL_STORES = 10;

    /** After this many seconds of work the stores not started yet are queued as a new job */
    public const BUDGET_SECONDS = 90;

    public int $tries = 1;

    /** Below the reports worker's own limit (queue-reports: 150 s) */
    public int $timeout = 140;

    public bool $failOnTimeout = true;

    /**
     * The stores the job running in this process has not finished, for failed(): the worker's timeout handler builds
     * a new instance of the job from its payload, in the same process, and calls failed() on that.
     *
     * @var list<int>|null
     */
    private static ?array $unfinished = null;

    /**
     * @param  list<int>  $storeIds  at most MAX_STORES
     * @param  bool  $full  every row of the store (Sunday); false: the customers who ordered lately (nightly)
     */
    public function __construct(
        public array $storeIds,
        public bool $full = false,
    ) {
        $this->onQueue((string) config('orders.reports.queue', 'reports'));
    }

    public function handle(StoreCustomerRollup $rollup): void
    {
        if (!config('analytics.customers.enabled')) {
            return;
        }

        $storeIds = array_map('intval', array_slice($this->storeIds, 0, self::MAX_STORES));
        $deadline = CarbonImmutable::now()->addSeconds(self::BUDGET_SECONDS);
        $failed = [];
        try {
            foreach ($storeIds as $position => $storeId) {
                self::$unfinished = array_slice($storeIds, $position);
                if ($position > 0 && CarbonImmutable::now()->greaterThanOrEqualTo($deadline)) {
                    self::dispatch(self::$unfinished, $this->full);
                    Log::info('Customer rollup: time budget spent, the remaining stores are queued again', ['store_ids' => self::$unfinished, 'full' => $this->full]);
                    break;
                }
                try {
                    $rollup->refreshStore($storeId, $this->full);
                } catch (\Throwable $e) {
                    $failed[] = $storeId;
                    Log::error('Customer rollup failed for a store', ['store_id' => $storeId, 'full' => $this->full] + self::describe($e));
                }
            }
        } finally {
            self::$unfinished = null;
        }

        if ($failed !== []) {
            throw new \RuntimeException('Customer rollup failed for store(s) ' . implode(', ', $failed));
        }
    }

    /**
     * The job is in failed_jobs. Killed at the timeout: the stores from the one it was on were not rebuilt (the log
     * names them). Failed at its end (a store's exception, logged above): every store was tried, nothing to add.
     */
    public function failed(?\Throwable $e): void
    {
        if (self::$unfinished === null) {
            return;
        }
        Log::error('Customer rollup job failed: these stores were not finished', ['store_ids' => self::$unfinished, 'full' => $this->full, 'exception' => $e === null ? null : $e::class]);
        self::$unfinished = null;
    }

    /**
     * What the log may say of an exception: its class and, of a database error, the SQLSTATE. Not the message.
     *
     * @return array{exception: class-string, sqlstate: string|null}
     */
    public static function describe(\Throwable $e): array
    {
        return ['exception' => $e::class, 'sqlstate' => $e instanceof QueryException ? (string) $e->getCode() : null];
    }
}
