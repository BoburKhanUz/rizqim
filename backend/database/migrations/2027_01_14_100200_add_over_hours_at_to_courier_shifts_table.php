<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // The one step takes its lock in a short transaction of its own, tried again (below)
    public $withinTransaction = false;

    private const LOCK_RETRY_SECONDS = 60;

    /**
     * Phase 7, K3-F2 (docs/PHASE7_PLAN.md 5.1): when a shift was found open past `courier.shift.max_hours` with an order not finished.
     * From then on it gets no new offer, and it ends with the last of those orders. Null: every other shift. No default and no
     * backfill: the next sweep marks a shift that is over its hours already. The code before this never reads the column.
     */
    public function up(): void
    {
        if (!Schema::hasColumn('courier_shifts', 'over_hours_at')) {
            $this->step(fn () => Schema::table('courier_shifts', fn (Blueprint $table) => $table->timestamp('over_hours_at')->nullable()));
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('courier_shifts', 'over_hours_at')) {
            $this->step(fn () => Schema::table('courier_shifts', fn (Blueprint $table) => $table->dropColumn('over_hours_at')));
        }
    }

    /** As locked() of 2027_01_10_100100: waits at most half of deadlock_timeout for its lock, and tries again for a minute. */
    private function step(callable $step): void
    {
        $deadlock = (int) DB::selectOne("SELECT setting::int AS ms FROM pg_settings WHERE name = 'deadlock_timeout'")->ms;
        $timeout = max(10, min(500, intdiv($deadlock, 2))) . 'ms';
        $retryUntil = microtime(true) + self::LOCK_RETRY_SECONDS;
        while (true) {
            try {
                DB::transaction(function () use ($step, $timeout) {
                    DB::statement("SET LOCAL lock_timeout = '{$timeout}'");
                    $step();
                });

                return;
            } catch (QueryException $e) {
                if ($e->getCode() !== '55P03' || microtime(true) >= $retryUntil) {
                    throw $e;
                }
                usleep(500_000);
            }
        }
    }
};
