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
     * Wave A3 (nazorat, supervisor's decision): stock_sweep_cursors.created_at — the moment the cooked-void pass
     * first walked the store: A3's go-live for it. Neither the walk nor the nightly repair posts a cooked void from
     * before that moment (CookedVoids). A row made before this column: NULL (its updated_at stands in).
     *
     * A nullable column without a default is metadata only; the table is A3's own (one row per store, written by
     * the sweep alone). The lock is waited for at most min(500 ms, deadlock_timeout / 2) and tried again.
     */
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            if (!Schema::hasColumn('stock_sweep_cursors', 'created_at')) {
                Schema::table('stock_sweep_cursors', fn (Blueprint $table) => $table->timestamp('created_at')->nullable());
            }

            return;
        }

        $this->locked(fn () => DB::statement('ALTER TABLE stock_sweep_cursors ADD COLUMN IF NOT EXISTS created_at timestamp(0) without time zone'));
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            Schema::table('stock_sweep_cursors', fn (Blueprint $table) => $table->dropColumn('created_at'));

            return;
        }

        $this->locked(fn () => DB::statement('ALTER TABLE stock_sweep_cursors DROP COLUMN IF EXISTS created_at'));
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
