<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // The table is created in a short transaction of its own (locked())
    public $withinTransaction = false;

    private const LOCK_RETRY_SECONDS = 60;

    /** As TenantRls::POLICY when this migration was written (a migration does not follow later changes of the code) */
    private const POLICY = "store_id = nullif(current_setting('app.store_id', true), '')::bigint";

    private ?float $retryUntil = null;

    /**
     * T4 step 13 (docs/ANALYTICS_PLAN.md rows 13-14; T4 design 3): store_cohort_stats — a store's cohort table. One
     * row per month of first order (`cohort_month`, the first day of the store's local month) and month offset
     * (0 = the cohort's own month): how many of the cohort's customers ordered in that month, their delivered orders
     * and revenue. Rebuilt by the reports queue with store_customer_stats.
     *
     * No personal data (counts and sums). store_id NOT NULL, under the policy `tenant` (TenantRls::TABLES).
     *
     * A new, empty table with no foreign key (the rows are replaced wholesale by the job): no lock is taken on any
     * existing table; nothing is added to orders, users, payments or the ledgers. The create still runs with the
     * usual short lock wait and retry. Can be run again (a table that exists is left alone).
     */
    public function up(): void
    {
        if (Schema::hasTable('store_cohort_stats')) {
            return;
        }

        $this->locked(function () {
            Schema::create('store_cohort_stats', function (Blueprint $table) {
                $table->unsignedBigInteger('store_id');
                $table->date('cohort_month');
                $table->smallInteger('month_offset');
                $table->integer('customers')->default(0);
                $table->integer('orders')->default(0);
                $table->decimal('revenue', 16, 2)->default(0);
                $table->timestamp('computed_at');

                $table->primary(['store_id', 'cohort_month', 'month_offset']);
            });

            if (DB::getDriverName() === 'pgsql') {
                DB::statement('CREATE POLICY tenant ON store_cohort_stats USING (' . self::POLICY . ')');
                DB::statement('ALTER TABLE store_cohort_stats ENABLE ROW LEVEL SECURITY');
            }
        });
    }

    public function down(): void
    {
        $this->locked(fn () => Schema::dropIfExists('store_cohort_stats'));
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
