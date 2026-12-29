<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // The step takes its lock in a short transaction of its own (locked())
    public $withinTransaction = false;

    private const LOCK_RETRY_SECONDS = 60;

    /**
     * staff_departures.changed_to: the role somebody was given when a job of theirs ended and they stayed at the store
     * (NULL: they left it, as every row before this one). Each day of a pay period is paid by the role of that day
     * (App\Domain\Staff\FormerStaff, the owner's decision of 29.12.2026). Changes made before it are not written down.
     *
     * A nullable column without a default: no rewrite, a brief ACCESS EXCLUSIVE lock. Can be run again.
     */
    public function up(): void
    {
        if (!Schema::hasColumn('staff_departures', 'changed_to')) {
            $this->locked(fn () => Schema::table('staff_departures', fn (Blueprint $table) => $table->string('changed_to', 20)->nullable()));
        }
    }

    /** The code before this column takes every row for somebody who left: the changes go with it */
    public function down(): void
    {
        if (Schema::hasColumn('staff_departures', 'changed_to')) {
            $this->locked(function () {
                DB::table('staff_departures')->whereNotNull('changed_to')->delete();
                Schema::table('staff_departures', fn (Blueprint $table) => $table->dropColumn('changed_to'));
            });
        }
    }

    /**
     * $step in a transaction of its own, waiting at most half of deadlock_timeout (at most 500 ms) for its locks; a
     * lock timeout (55P03) is tried again after a pause, for LOCK_RETRY_SECONDS of this step, then it fails the
     * migration.
     */
    private function locked(callable $step): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $step();

            return;
        }

        $deadlock = (int) DB::selectOne("SELECT setting::int AS ms FROM pg_settings WHERE name = 'deadlock_timeout'")->ms;
        $timeout = max(10, min(500, intdiv($deadlock, 2))) . 'ms';
        $retryUntil = null;
        while (true) {
            try {
                DB::transaction(function () use ($step, $timeout) {
                    DB::statement("SET LOCAL lock_timeout = '{$timeout}'");
                    $step();
                });

                return;
            } catch (QueryException $e) {
                $retryUntil ??= microtime(true) + self::LOCK_RETRY_SECONDS;
                if ($e->getCode() !== '55P03' || microtime(true) >= $retryUntil) {
                    throw $e;
                }
                usleep(500_000);
            }
        }
    }
};
