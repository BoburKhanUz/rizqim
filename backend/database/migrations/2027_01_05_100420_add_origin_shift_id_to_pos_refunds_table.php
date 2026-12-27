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
     * Wave X (audit au1 F3): pos_refunds.origin_shift_id — the shift a refund's payment was taken (and its refund
     * asked) in, when the refund itself was recorded after that shift's Z: a QR refund the provider answered late
     * (RefundService::settleQr, the minute job). Such a refund joins the till's open shift (shift_id) so the frozen Z
     * stays right and the next X/Z shows it; with no shift open it waits (shift_id NULL, origin_shift_id set: "late")
     * and the till's next shift takes it as it opens (ShiftService::open). NULL: an ordinary refund, of its own shift.
     *
     * No foreign key: pos_refunds is a tenant table and the id comes from a locked pos_shifts row. A nullable column
     * without a default is metadata only: ACCESS EXCLUSIVE for an instant, under a short lock_timeout, tried again for
     * up to a minute, so a till never waits behind it. Late refunds are rare: no index.
     */
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            if (!Schema::hasColumn('pos_refunds', 'origin_shift_id')) {
                Schema::table('pos_refunds', fn (Blueprint $table) => $table->unsignedBigInteger('origin_shift_id')->nullable());
            }

            return;
        }

        $this->locked(fn () => DB::statement('ALTER TABLE pos_refunds ADD COLUMN IF NOT EXISTS origin_shift_id bigint'));
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            Schema::table('pos_refunds', fn (Blueprint $table) => $table->dropColumn('origin_shift_id'));

            return;
        }

        $this->locked(fn () => DB::statement('ALTER TABLE pos_refunds DROP COLUMN IF EXISTS origin_shift_id'));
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
