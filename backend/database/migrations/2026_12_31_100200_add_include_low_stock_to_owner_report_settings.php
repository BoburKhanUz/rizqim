<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // The one step takes its lock in a short transaction of its own (locked())
    public $withinTransaction = false;

    private const LOCK_RETRY_SECONDS = 60;

    private ?float $retryUntil = null;

    /**
     * Wave A3 (nazorat, design 2.3 and 3.7): the nightly Telegram report may be followed by a stock message (the
     * ingredients at or below their threshold, the counts waiting for approval, the day's write-offs).
     * `include_low_stock`: ON unless the owner switches it off; the message names no money, so it goes to the
     * report's own chats. A store without thresholds, counts or write-offs gets no message either way.
     *
     * A boolean with a constant default is metadata only (no rewrite of owner_report_settings, one row per store);
     * the lock is waited for at most min(500 ms, deadlock_timeout / 2). No till table is touched. Can be run again.
     */
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            if (!Schema::hasColumn('owner_report_settings', 'include_low_stock')) {
                Schema::table('owner_report_settings', fn (Blueprint $table) => $table->boolean('include_low_stock')->default(true));
            }

            return;
        }

        $this->locked(fn () => DB::statement('ALTER TABLE owner_report_settings ADD COLUMN IF NOT EXISTS include_low_stock boolean NOT NULL DEFAULT true'));
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            Schema::table('owner_report_settings', fn (Blueprint $table) => $table->dropColumn('include_low_stock'));

            return;
        }

        $this->locked(fn () => DB::statement('ALTER TABLE owner_report_settings DROP COLUMN IF EXISTS include_low_stock'));
    }

    /**
     * $step in a transaction of its own, waiting at most half of deadlock_timeout (at most 500 ms) for its locks; a
     * lock timeout (55P03) is tried again after a pause, for LOCK_RETRY_SECONDS in all, then it fails the migration.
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
