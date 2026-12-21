<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // The columns are added under a short lock of their own
    public $withinTransaction = false;

    private const LOCK_RETRY_SECONDS = 60;

    private ?float $retryUntil = null;

    /**
     * Wave T1: order_items.mxik_code, package_code and vat_rate, the dish's fiscal fields as they were when the line
     * was sold (the same names and types as on products, 2026_10_25_100000). The accountant's workbook
     * (AccountingExport) reads them, so a code the owner changes later no longer rewrites what was sold before.
     *
     * Existing lines stay NULL (no backfill: what their dish's code was at the time is not known); a line with no
     * mxik_code is read with its dish's current code, as before. The fiscal receipt does not read these columns.
     *
     * order_items is neither partitioned nor one of the tenant RLS tables (it has no store_id; TenantRls). Nullable
     * columns without a default are metadata only: ACCESS EXCLUSIVE for an instant, waited for at most
     * min(500 ms, deadlock_timeout / 2) and tried again for up to a minute, so a till never waits behind it.
     */
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            Schema::table('order_items', function (Blueprint $table) {
                $table->string('mxik_code', 17)->nullable();
                $table->string('package_code', 20)->nullable();
                $table->decimal('vat_rate', 5, 2)->nullable();
            });

            return;
        }

        $this->locked(fn () => DB::statement(
            'ALTER TABLE order_items ADD COLUMN IF NOT EXISTS mxik_code varchar(17), '
            . 'ADD COLUMN IF NOT EXISTS package_code varchar(20), ADD COLUMN IF NOT EXISTS vat_rate numeric(5, 2)'
        ));
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            Schema::table('order_items', fn (Blueprint $table) => $table->dropColumn(['mxik_code', 'package_code', 'vat_rate']));

            return;
        }

        $this->locked(fn () => DB::statement(
            'ALTER TABLE order_items DROP COLUMN IF EXISTS mxik_code, DROP COLUMN IF EXISTS package_code, DROP COLUMN IF EXISTS vat_rate'
        ));
    }

    /**
     * One step under a short lock_timeout, tried again on a lock timeout (55P03) for up to a minute in all, as
     * 2026_12_13_100000_add_stock_taken_to_order_items_table does.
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
