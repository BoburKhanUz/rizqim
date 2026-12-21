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

    private ?float $retryUntil = null;

    /**
     * T4 step 13 (docs/ANALYTICS_PLAN.md rows 13, 15; T4 design 3): platform_cohort_stats — RIZQIM's cohort table.
     * One row per segment (`all`, `organic`, `referral`, `campaign:<id>`), month of first order (`cohort_month`, the
     * first day of the Tashkent month) and month offset: customers who ordered in that month, their delivered
     * orders, GMV and RIZQIM's commission. Rebuilt by the reports queue from platform_customer_stats.
     *
     * No personal data (counts and sums). Admin only: no store_id, not under row-level security. The primary key
     * leads with `segment`: a request reads one segment's months.
     *
     * A new, empty table with no foreign key (the rows are replaced wholesale by the job): no lock is taken on any
     * existing table; nothing is added to orders, users, payments or the ledgers. The create still runs with the
     * usual short lock wait and retry. Can be run again (a table that exists is left alone).
     */
    public function up(): void
    {
        if (Schema::hasTable('platform_cohort_stats')) {
            return;
        }

        $this->locked(function () {
            Schema::create('platform_cohort_stats', function (Blueprint $table) {
                $table->date('cohort_month');
                $table->smallInteger('month_offset');
                $table->string('segment', 24);
                $table->integer('customers')->default(0);
                $table->integer('orders')->default(0);
                $table->decimal('gmv', 16, 2)->default(0);
                $table->decimal('commission', 16, 2)->default(0);
                $table->timestamp('computed_at');

                $table->primary(['segment', 'cohort_month', 'month_offset']);
            });
        });
    }

    public function down(): void
    {
        $this->locked(fn () => Schema::dropIfExists('platform_cohort_stats'));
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
