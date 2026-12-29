<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // The columns are added under a short lock of its own
    public $withinTransaction = false;

    private const LOCK_RETRY_SECONDS = 60;

    private ?float $retryUntil = null;

    /**
     * Review L (LH 7): a dish moved to another order (PosOrderService::moveItem).
     *
     * - `moved_from`: the place it came from ("Stol 5", or the order's number), so the kitchen display and the till
     *   say where the dish they already know went.
     * - `split_from_id`: the line a part was taken off (no foreign key: a line is never deleted, and the display only
     *   compares the number), so the part's new id is not shown to the kitchen as a new dish.
     *
     * order_items is neither partitioned nor one of the tenant RLS tables. Two nullable columns without a default are
     * metadata only, under the short lock 2026_12_31_100210 uses.
     */
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            if (!Schema::hasColumn('order_items', 'moved_from')) {
                Schema::table('order_items', function (Blueprint $table) {
                    $table->string('moved_from', 120)->nullable();
                    $table->unsignedBigInteger('split_from_id')->nullable();
                });
            }

            return;
        }

        $this->locked(fn () => DB::statement('ALTER TABLE order_items ADD COLUMN IF NOT EXISTS moved_from varchar(120), ADD COLUMN IF NOT EXISTS split_from_id bigint'));
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            Schema::table('order_items', fn (Blueprint $table) => $table->dropColumn(['moved_from', 'split_from_id']));

            return;
        }

        $this->locked(fn () => DB::statement('ALTER TABLE order_items DROP COLUMN IF EXISTS moved_from, DROP COLUMN IF EXISTS split_from_id'));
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
