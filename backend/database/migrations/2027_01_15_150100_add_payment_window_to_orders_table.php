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
     * Until when an online order may be paid, when that is before the usual config('orders.unpaid_online_ttl_minutes') (the
     * branch closes sooner), and from when its store is expected to answer a payment that came while it was closed
     * (PaymentWindow). Null: every other order. No default and no backfill; the code before this never reads them.
     */
    public function up(): void
    {
        if (!Schema::hasColumn('orders', 'payment_due_at')) {
            $this->step(fn () => Schema::table('orders', function (Blueprint $table) {
                $table->timestamp('payment_due_at')->nullable();
                $table->timestamp('store_decides_from')->nullable();
            }));
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('orders', 'payment_due_at')) {
            $this->step(fn () => Schema::table('orders', fn (Blueprint $table) => $table->dropColumn(['payment_due_at', 'store_decides_from'])));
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
