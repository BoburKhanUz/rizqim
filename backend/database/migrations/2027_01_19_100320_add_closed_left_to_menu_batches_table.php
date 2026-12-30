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
     * menu_batches.closed_left: what "Tugadi" took off the count when it closed the pot (NULL: open, or closed with its
     * count kept), so a pot ended by mistake is reopened with the count it had.
     *
     * A nullable column without a default is metadata only: ACCESS EXCLUSIVE for an instant, waited for at most
     * min(500 ms, deadlock_timeout / 2) and tried again for up to a minute, so a till never waits behind it.
     */
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            if (!Schema::hasColumn('menu_batches', 'closed_left')) {
                Schema::table('menu_batches', fn (Blueprint $table) => $table->decimal('closed_left', 12, 3)->nullable());
            }

            return;
        }

        $this->locked(fn () => DB::statement('ALTER TABLE menu_batches ADD COLUMN IF NOT EXISTS closed_left numeric(12, 3)'));
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            Schema::table('menu_batches', fn (Blueprint $table) => $table->dropColumn('closed_left'));

            return;
        }

        $this->locked(fn () => DB::statement('ALTER TABLE menu_batches DROP COLUMN IF EXISTS closed_left'));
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
