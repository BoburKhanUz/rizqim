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
     * order_items.batch_taken: what of batch_quantity the line really took from its kazan's count (menu_batches.quantity_left).
     * NULL: all of it. Less: a staff line sold past the count of an open kazan ("Kassa sotaversin", docs/MENU.md §4); a void
     * or a cancel gives back this, while the yield counts the whole batch_quantity.
     *
     * A nullable column without a default is metadata only: ACCESS EXCLUSIVE for an instant, waited for at most
     * min(500 ms, deadlock_timeout / 2) and tried again for up to a minute, so a till never waits behind it.
     */
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            if (!Schema::hasColumn('order_items', 'batch_taken')) {
                Schema::table('order_items', fn (Blueprint $table) => $table->decimal('batch_taken', 12, 3)->nullable());
            }

            return;
        }

        $this->locked(fn () => DB::statement('ALTER TABLE order_items ADD COLUMN IF NOT EXISTS batch_taken numeric(12, 3)'));
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            Schema::table('order_items', fn (Blueprint $table) => $table->dropColumn('batch_taken'));

            return;
        }

        $this->locked(fn () => DB::statement('ALTER TABLE order_items DROP COLUMN IF EXISTS batch_taken'));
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
