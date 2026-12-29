<?php

use App\Support\ConcurrentIndex;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // The column is added under a short lock of its own, the index CONCURRENTLY
    public $withinTransaction = false;

    private const LOCK_RETRY_SECONDS = 60;

    private ?float $retryUntil = null;

    private const INDEX = 'order_bills_reopened_index';

    /**
     * Review LR, E1: `reopened_at` of a bill whose money went back after its shift was closed, on an online order still to
     * be handed over: the closed day keeps the sale, and the order is billed and paid again (OrderBill::scopeCurrent). The
     * partial index holds those few bills: every profit report asks whether a bill sells the lines of one again.
     *
     * order_bills is not partitioned. A nullable column without a default is metadata only, under the short lock
     * 2026_12_31_100210 uses; the index is built CONCURRENTLY.
     */
    public function up(): void
    {
        if (!Schema::hasColumn('order_bills', 'reopened_at')) {
            if (DB::getDriverName() !== 'pgsql') {
                Schema::table('order_bills', fn (Blueprint $table) => $table->timestamp('reopened_at')->nullable());
            } else {
                $this->locked(fn () => DB::statement('ALTER TABLE order_bills ADD COLUMN IF NOT EXISTS reopened_at timestamp(0) without time zone'));
            }
        }
        ConcurrentIndex::create(self::INDEX, 'order_bills', ['order_id'], 'reopened_at IS NOT NULL');
    }

    public function down(): void
    {
        ConcurrentIndex::drop(self::INDEX, 'order_bills');
        if (DB::getDriverName() !== 'pgsql') {
            Schema::table('order_bills', fn (Blueprint $table) => $table->dropColumn('reopened_at'));

            return;
        }

        $this->locked(fn () => DB::statement('ALTER TABLE order_bills DROP COLUMN IF EXISTS reopened_at'));
    }

    /**
     * One step under a short lock_timeout, tried again on a lock timeout (55P03) for up to a minute in all, as
     * 2026_11_28_100000_enable_tenant_row_level_security does.
     */
    private function locked(callable $step): void
    {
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
