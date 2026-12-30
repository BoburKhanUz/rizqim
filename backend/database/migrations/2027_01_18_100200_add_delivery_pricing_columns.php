<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Each table is altered under a short lock of its own (locked())
    public $withinTransaction = false;

    private const LOCK_RETRY_SECONDS = 60;

    /**
     * - stores.delivery_pricing_mode: how the store prices its deliveries (App\Domain\Delivery\DeliveryPricing). Null: the
     *   owner chose nothing, and the rule is the one before this column.
     * - orders.delivery_fee_breakdown: what a fee by the kilometre was counted from. Null: every other order.
     *
     * No default and no backfill; the code before this never reads them.
     */
    public function up(): void
    {
        if (!Schema::hasColumn('stores', 'delivery_pricing_mode')) {
            // The CHECK looks at the rows once, under the same lock: a few hundred stores, all of them null
            $this->locked(fn () => DB::statement("ALTER TABLE stores ADD COLUMN delivery_pricing_mode varchar(16) CONSTRAINT stores_delivery_pricing_mode_check CHECK (delivery_pricing_mode IN ('single', 'zones', 'distance'))"));
        }
        if (!Schema::hasColumn('orders', 'delivery_fee_breakdown')) {
            $this->locked(fn () => DB::statement('ALTER TABLE orders ADD COLUMN delivery_fee_breakdown jsonb'));
        }
    }

    public function down(): void
    {
        $this->locked(fn () => DB::statement('ALTER TABLE orders DROP COLUMN IF EXISTS delivery_fee_breakdown'));
        $this->locked(fn () => DB::statement('ALTER TABLE stores DROP COLUMN IF EXISTS delivery_pricing_mode'));
    }

    /** One step under a short lock_timeout, tried again on a lock timeout (55P03) for up to a minute, as 2027_01_17_100100. */
    private function locked(callable $step): void
    {
        $until = microtime(true) + self::LOCK_RETRY_SECONDS;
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
                if ($e->getCode() !== '55P03' || microtime(true) >= $until) {
                    throw $e;
                }
                usleep(500_000);
            }
        }
    }
};
