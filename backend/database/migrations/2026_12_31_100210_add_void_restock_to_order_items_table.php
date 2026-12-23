<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // The column is added under a short lock of its own
    public $withinTransaction = false;

    private const LOCK_RETRY_SECONDS = 60;

    private ?float $retryUntil = null;

    /**
     * Wave A3 (nazorat, supervisor's decision): order_items.void_restock — whether the void of a line gave its stock
     * and qozon portion back (true: "it was not cooked"; false: it stays taken). Written in the very UPDATE that
     * voids the line (PosOrderService, ComboKitchen), with the value the audit row `pos.item_voided` calls
     * `restocked`. Read only by the cooked-void pass of the stock sweep (CookedVoids): a sent line voided with
     * restock is not waste.
     *
     * No backfill: a line voided before the column existed stays NULL ("not known": the sweep keeps its old rule).
     *
     * order_items is neither partitioned nor one of the tenant RLS tables (it has no store_id; TenantRls). A nullable
     * column without a default is metadata only: ACCESS EXCLUSIVE for an instant, waited for at most
     * min(500 ms, deadlock_timeout / 2) and tried again for up to a minute, so a till never waits behind it.
     */
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            if (!Schema::hasColumn('order_items', 'void_restock')) {
                Schema::table('order_items', fn (Blueprint $table) => $table->boolean('void_restock')->nullable());
            }

            return;
        }

        $this->locked(fn () => DB::statement('ALTER TABLE order_items ADD COLUMN IF NOT EXISTS void_restock boolean'));
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            Schema::table('order_items', fn (Blueprint $table) => $table->dropColumn('void_restock'));

            return;
        }

        $this->locked(fn () => DB::statement('ALTER TABLE order_items DROP COLUMN IF EXISTS void_restock'));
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
