<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    // The ALTER runs under a short lock of its own
    public $withinTransaction = false;

    private const LOCK_RETRY_SECONDS = 60;

    /**
     * Stage 2 of docs/PHASE8_COURIERS_PLAN.md: `rizqim` on an order placed as one RIZQIM brings. Null: every other, and never
     * offered to a RIZQIM courier (App\Domain\Fleet\FleetAssignments::isOffered).
     *
     * The money wave (2027_01_19_100200) adds the same column the same way, and writes it at checkout: whichever runs first adds
     * it. No default and no backfill, so the catalog alone changes; the lock is waited for briefly and tried again.
     */
    public function up(): void
    {
        $deadlock = (int) DB::selectOne("SELECT setting::int AS ms FROM pg_settings WHERE name = 'deadlock_timeout'")->ms;
        $timeout = max(10, min(500, intdiv($deadlock, 2))) . 'ms';
        $until = microtime(true) + self::LOCK_RETRY_SECONDS;
        while (true) {
            try {
                DB::transaction(function () use ($timeout) {
                    DB::statement("SET LOCAL lock_timeout = '{$timeout}'");
                    DB::statement('ALTER TABLE orders ADD COLUMN IF NOT EXISTS delivery_by varchar(8)');
                });

                return;
            } catch (QueryException $e) {
                if ($e->getCode() !== '55P03' || microtime(true) >= $until) {
                    throw $e;
                }
                usleep(500_000);
            }
        }
    }

    /** The column stays: the money wave's own migration may have made it, and takes it away. */
    public function down(): void {}
};
