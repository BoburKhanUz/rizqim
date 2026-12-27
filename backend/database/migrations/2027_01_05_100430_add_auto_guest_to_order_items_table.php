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
     * Wave X (audit au3 LOW): order_items.auto_guest — the line is the guests' automatic "choy-non" (AutoGuestItem),
     * added when the order opened or guests joined (PosOrderService::autoGuestLines). A change of the guest count adds
     * only what the guests do not have yet (4 -> 2 -> 4 adds nothing): it reads these lines, voided ones too (the
     * guests said no once), not the last change of the count. NULL: any other line, and lines from before the column
     * (for those the old rule, the change of the count, still applies).
     *
     * A nullable column without a default is metadata only: ACCESS EXCLUSIVE for an instant, under a short lock_timeout,
     * tried again for up to a minute, so a till never waits behind it.
     */
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            if (!Schema::hasColumn('order_items', 'auto_guest')) {
                Schema::table('order_items', fn (Blueprint $table) => $table->boolean('auto_guest')->nullable());
            }

            return;
        }

        $this->locked(fn () => DB::statement('ALTER TABLE order_items ADD COLUMN IF NOT EXISTS auto_guest boolean'));
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            Schema::table('order_items', fn (Blueprint $table) => $table->dropColumn('auto_guest'));

            return;
        }

        $this->locked(fn () => DB::statement('ALTER TABLE order_items DROP COLUMN IF EXISTS auto_guest'));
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
