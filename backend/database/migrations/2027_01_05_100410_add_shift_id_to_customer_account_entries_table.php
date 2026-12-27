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

    private const INDEX = 'customer_account_entries_shift_index';

    private ?float $retryUntil = null;

    /**
     * Wave X (audit au1 F1): customer_account_entries.shift_id — the shift whose drawer took a CASH nasiya repayment
     * (CustomerAccountService::repay locks the terminal's open shift, PosShift::lockForMoney, and refuses the cash
     * without one). ShiftReport counts repayments by it, as it counts gift certificates; rows from before the column
     * (and card / QR repayments, which need no drawer) stay NULL and are counted by terminal and time as before.
     *
     * No foreign key: customer_account_entries is a tenant table and the id is written only from a locked pos_shifts
     * row. A nullable column without a default is metadata only: ACCESS EXCLUSIVE for an instant, under a short
     * lock_timeout, tried again for up to a minute, so a till never waits behind it. The partial index (repayments of a
     * shift) is built CONCURRENTLY.
     */
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            if (!Schema::hasColumn('customer_account_entries', 'shift_id')) {
                Schema::table('customer_account_entries', fn (Blueprint $table) => $table->unsignedBigInteger('shift_id')->nullable());
            }

            return;
        }

        $this->locked(fn () => DB::statement('ALTER TABLE customer_account_entries ADD COLUMN IF NOT EXISTS shift_id bigint'));
        if (\App\Support\ConcurrentIndex::isInvalid(self::INDEX)) {
            DB::statement('DROP INDEX CONCURRENTLY IF EXISTS ' . self::INDEX);
        }
        DB::statement('CREATE INDEX CONCURRENTLY IF NOT EXISTS ' . self::INDEX . ' ON customer_account_entries (shift_id) WHERE shift_id IS NOT NULL');
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            Schema::table('customer_account_entries', fn (Blueprint $table) => $table->dropColumn('shift_id'));

            return;
        }

        DB::statement('DROP INDEX CONCURRENTLY IF EXISTS ' . self::INDEX);
        $this->locked(fn () => DB::statement('ALTER TABLE customer_account_entries DROP COLUMN IF EXISTS shift_id'));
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
