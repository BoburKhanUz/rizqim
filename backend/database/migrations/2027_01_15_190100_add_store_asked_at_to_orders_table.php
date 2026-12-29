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
     * When the store was asked to decide an order that was paid too late to be accepted by itself: at the payment, or,
     * when it was closed by its hours, at its opening (`store_decides_from`, AskStoreAtOpeningJob). Null: every other
     * order, and one the store is still to be asked about. No default and no backfill; the code before this never reads it.
     */
    public function up(): void
    {
        if (!Schema::hasColumn('orders', 'store_asked_at')) {
            $this->step(fn () => Schema::table('orders', fn (Blueprint $table) => $table->timestamp('store_asked_at')->nullable()));
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('orders', 'store_asked_at')) {
            $this->step(fn () => Schema::table('orders', fn (Blueprint $table) => $table->dropColumn('store_asked_at')));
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
