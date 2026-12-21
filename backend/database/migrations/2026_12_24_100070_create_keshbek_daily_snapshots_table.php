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
     * T4 step 18 (docs/ANALYTICS_PLAN.md row 18; T4 design 0 C1, 3): keshbek_daily_snapshots — one row per Tashkent
     * day: the keshbek liability at the day's end (the sum of customers' balances), how many customers hold one, and
     * the day's movements by the buckets of the monthly keshbek report (issued, clawed back, legacy store-paid,
     * redeemed, returned). Written by the nightly snapshot job; the admin finance page draws the daily series.
     * `backfilled`: the row was computed afterwards from the ledgers (the backfill), not by the job at that day's end;
     * the report's `backfilled_from` is the first day with backfilled = false after backfilled rows.
     *
     * No personal data (sums). Admin only, not under row-level security.
     *
     * A new, empty table with no foreign key (the rows are replaced wholesale by the job): no lock is taken on any
     * existing table; nothing is added to orders, users, payments or the ledgers. The create still runs with the
     * usual short lock wait and retry. Can be run again (a table that exists is left alone).
     */
    public function up(): void
    {
        if (Schema::hasTable('keshbek_daily_snapshots')) {
            return;
        }

        $this->locked(function () {
            Schema::create('keshbek_daily_snapshots', function (Blueprint $table) {
                $table->date('date')->primary();
                $table->decimal('liability', 16, 2);
                $table->integer('holders')->default(0);
                $table->decimal('issued', 16, 2)->default(0);
                $table->decimal('clawed_back', 16, 2)->default(0);
                $table->decimal('legacy_store_paid', 16, 2)->default(0);
                $table->decimal('redeemed', 16, 2)->default(0);
                $table->decimal('returned', 16, 2)->default(0);
                $table->boolean('backfilled')->default(false);
                $table->timestamp('computed_at');
            });
        });
    }

    public function down(): void
    {
        $this->locked(fn () => Schema::dropIfExists('keshbek_daily_snapshots'));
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
