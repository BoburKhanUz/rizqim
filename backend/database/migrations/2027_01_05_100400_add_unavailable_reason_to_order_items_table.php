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
     * Wave X (audit au3 H3): order_items.unavailable_reason — why a booking's pre-ordered line could not take its
     * stock or qozon portion when the guests arrived ("Keldi"): the line is still added, held, with nothing taken
     * (PosLineBuilder::addHeld), and the reason is shown to the staff. Sending the line checks it again and clears the
     * column once the portion is taken. NULL: an ordinary line.
     *
     * A nullable column without a default is metadata only: ACCESS EXCLUSIVE for an instant, under a short lock_timeout,
     * tried again for up to a minute, so a till never waits behind it.
     */
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            if (!Schema::hasColumn('order_items', 'unavailable_reason')) {
                Schema::table('order_items', fn (Blueprint $table) => $table->text('unavailable_reason')->nullable());
            }

            return;
        }

        $this->locked(fn () => DB::statement('ALTER TABLE order_items ADD COLUMN IF NOT EXISTS unavailable_reason text'));
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            Schema::table('order_items', fn (Blueprint $table) => $table->dropColumn('unavailable_reason'));

            return;
        }

        $this->locked(fn () => DB::statement('ALTER TABLE order_items DROP COLUMN IF EXISTS unavailable_reason'));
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
