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
     * Wave A1 (tannarx kartasi, owner's decision 3): the nightly Telegram report may carry a profit message
     * (recorded profit, food cost %, recipe coverage %). `include_profit`: off unless the owner switches it on; when
     * on, the message goes to the owners' private chats only, never to the store's group.
     *
     * A boolean with a constant default is metadata only (no rewrite of owner_report_settings, one row per store);
     * the lock is waited for at most min(500 ms, deadlock_timeout / 2). No till table is touched. Can be run again.
     */
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            if (!Schema::hasColumn('owner_report_settings', 'include_profit')) {
                Schema::table('owner_report_settings', fn (Blueprint $table) => $table->boolean('include_profit')->default(false));
            }

            return;
        }

        $this->locked(fn () => DB::statement('ALTER TABLE owner_report_settings ADD COLUMN IF NOT EXISTS include_profit boolean NOT NULL DEFAULT false'));
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            Schema::table('owner_report_settings', fn (Blueprint $table) => $table->dropColumn('include_profit'));

            return;
        }

        $this->locked(fn () => DB::statement('ALTER TABLE owner_report_settings DROP COLUMN IF EXISTS include_profit'));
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
