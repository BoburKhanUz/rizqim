<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // The table and its first rows each in a short transaction of their own (locked())
    public $withinTransaction = false;

    private const LOCK_RETRY_SECONDS = 60;

    /** Stores per baseline transaction */
    private const BASELINE_CHUNK = 1000;

    /** As TenantRls::POLICY when this migration was written (a migration does not follow later changes of the code) */
    private const POLICY = "store_id = nullif(current_setting('app.store_id', true), '')::bigint";

    private ?float $retryUntil = null;

    /**
     * Plan step 5 (docs/ANALYTICS_PLAN.md 4.8, T3 design 3 and 6): the restaurant availability journal. One row each
     * time a store or a branch stops or starts being available: `track` 1 = the owner's switch (stores.is_open),
     * 2 = the store's status / is_active (suspension, debt lock, moderation), 3 = a branch (status / is_active, with
     * branch_id); `kind` closed / opened / paused / resumed; `source` owner / admin / credit_lock / system / baseline / onboarding;
     * `actor_id` the member who did it (no foreign key: a journal). Written by the Store and Branch model hooks
     * (App\Domain\Stores\AvailabilityJournal), read by `closed_minutes` of GET /owner/reports/quality.
     *
     * store_id NOT NULL, under the policy `tenant` (TenantRls::TABLES). No customer data. A plain table: a handful of
     * rows per store and month, pruned after 13 months (StoreAvailabilityEvent::prunable()).
     *
     * First rows (at = now), per store: its status-track row, a `closed` row of the switch when it is off, and a
     * `paused` row for each of its branches that is not available. The status row is `resumed` / `paused` with source
     * `baseline` (the moment the journal knows the store from: a store suspended or debt-locked now is the platform's
     * downtime from here on), except a store that is pending, under review or rejected: it has never worked, so its
     * row is `paused` with source `onboarding` and the report counts nothing until it is first resumed. History before
     * this moment does not exist and is never guessed.
     *
     * Locks. The table is new; on existing tables the migration takes (1) the brief SHARE ROW EXCLUSIVE of the
     * foreign key on `stores` when the table is created, and (2) for every baseline row the foreign key's FOR KEY
     * SHARE lock of its `stores` row, held until that chunk's transaction commits. FOR KEY SHARE conflicts only with
     * FOR UPDATE (and a delete or a key change): the ledger's FOR NO KEY UPDATE locks (Store::ledgerLock: sales,
     * refunds, payouts) and plain updates of a store are neither delayed by it nor delay it. A transaction that takes
     * a store row FOR UPDATE (StoreActions, PlanMigration, SubscriptionService, device pairing) waits until the chunk
     * holding that store commits, and the chunk waits for such a transaction that came first. So the baseline goes in
     * chunks of BASELINE_CHUNK stores, each a short transaction of its own; each step waits at most
     * min(500 ms, deadlock_timeout / 2) for a lock and is tried again for up to a minute.
     *
     * Can be run again: the table is skipped when present, and the baseline is decided per store: a store that
     * already has a status-track row (a chunk committed by an earlier run, or a store created by the new code) is
     * left alone, switch and branches included.
     */
    public function up(): void
    {
        if (!Schema::hasTable('store_availability_events')) {
            $this->locked(function () {
                Schema::create('store_availability_events', function (Blueprint $table) {
                    $table->id();
                    $table->foreignId('store_id')->constrained('stores')->cascadeOnDelete();
                    $table->unsignedBigInteger('branch_id')->nullable();
                    $table->smallInteger('track');
                    $table->string('kind', 16);
                    $table->string('source', 16);
                    $table->timestamp('at');
                    $table->unsignedBigInteger('actor_id')->nullable();

                    // The report: a store's rows in time order (newest before a moment, all inside a period)
                    $table->index(['store_id', 'at']);
                });

                if (DB::getDriverName() === 'pgsql') {
                    DB::statement('CREATE POLICY tenant ON store_availability_events USING (' . self::POLICY . ')');
                    DB::statement('ALTER TABLE store_availability_events ENABLE ROW LEVEL SECURITY');
                }
            });
        }

        $last = (int) DB::table('stores')->max('id');
        for ($from = (int) DB::table('stores')->min('id'); $from >= 1 && $from <= $last; $from += self::BASELINE_CHUNK) {
            $this->locked(fn () => $this->baseline($from, min($last, $from + self::BASELINE_CHUNK - 1)));
        }
    }

    /**
     * The first rows of the stores with ids [$from, $to] that have no status-track row yet. The status rows go last:
     * they are what marks a store as done.
     */
    private function baseline(int $from, int $to): void
    {
        $now = now()->utc()->format('Y-m-d H:i:s');
        $columns = ['store_id', 'branch_id', 'track', 'kind', 'source', 'at'];
        $todo = fn (string $storeId) => fn ($query) => $query->whereBetween($storeId, [$from, $to])->whereNotExists(
            fn ($done) => $done->selectRaw('1')->from('store_availability_events as done')->whereColumn('done.store_id', $storeId)->where('done.track', 2),
        );

        DB::table('store_availability_events')->insertUsing($columns, DB::table('stores')->where($todo('stores.id'))->where('is_open', false)->selectRaw(
            "id, NULL::bigint, 1, 'closed', 'baseline', ?::timestamp",
            [$now],
        ));
        DB::table('store_availability_events')->insertUsing($columns, DB::table('branches')->where($todo('branches.store_id'))->whereRaw("NOT (status = 'active' AND is_active)")->selectRaw(
            "store_id, id, 3, 'paused', 'baseline', ?::timestamp",
            [$now],
        ));
        DB::table('store_availability_events')->insertUsing($columns, DB::table('stores')->where($todo('stores.id'))->selectRaw(
            "id, NULL::bigint, 2, CASE WHEN status = 'active' AND is_active THEN 'resumed' ELSE 'paused' END, "
            . "CASE WHEN status IN ('pending', 'under_review', 'rejected') THEN 'onboarding' ELSE 'baseline' END, ?::timestamp",
            [$now],
        ));
    }

    public function down(): void
    {
        $this->locked(fn () => Schema::dropIfExists('store_availability_events'));
    }

    /**
     * $step in a transaction of its own, waiting at most half of deadlock_timeout (at most 500 ms) for its locks; a
     * lock timeout (55P03) is tried again after a pause, for LOCK_RETRY_SECONDS in all, then it fails the migration.
     */
    private function locked(callable $step): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $step();

            return;
        }

        $deadlock = (int) DB::selectOne("SELECT setting::int AS ms FROM pg_settings WHERE name = 'deadlock_timeout'")->ms;
        $timeout = max(10, min(500, intdiv($deadlock, 2))) . 'ms';
        while (true) {
            try {
                DB::transaction(function () use ($step, $timeout) {
                    DB::statement("SET LOCAL lock_timeout = '{$timeout}'");
                    $step();
                });

                return;
            } catch (QueryException $e) {
                $this->retryUntil ??= microtime(true) + self::LOCK_RETRY_SECONDS;
                if ($e->getCode() !== '55P03' || microtime(true) >= $this->retryUntil) {
                    throw $e;
                }
                usleep(500_000);
            }
        }
    }
};
