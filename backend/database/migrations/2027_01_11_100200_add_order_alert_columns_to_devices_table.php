<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // The one step takes its lock in a short transaction of its own
    public $withinTransaction = false;

    private const LOCK_RETRY_SECONDS = 60;

    /**
     * Phase 8, wave H0 (docs/PHASE8_PLAN.md 4.5): is this phone ready to ring? `alert_ready_at`: its owner heard the
     * test alarm with the screen locked and said so; `alert_blocked_at`: the app found the notifications or the alarm's
     * channel switched off. Only for warnings and for the pace of the escalation, never a filter of who is rung.
     *
     * Two nullable columns without a default: the catalog changes only, no row is rewritten. `devices` is a live table,
     * so the brief ACCESS EXCLUSIVE lock is waited for at most half of deadlock_timeout and tried again.
     */
    public function up(): void
    {
        $this->locked(fn () => Schema::table('devices', function (Blueprint $table) {
            foreach (['alert_ready_at', 'alert_blocked_at'] as $column) {
                if (!Schema::hasColumn('devices', $column)) {
                    $table->timestamp($column)->nullable();
                }
            }
        }));
    }

    public function down(): void
    {
        $columns = array_values(array_filter(['alert_ready_at', 'alert_blocked_at'], fn (string $column) => Schema::hasColumn('devices', $column)));
        if ($columns !== []) {
            $this->locked(fn () => Schema::table('devices', fn (Blueprint $table) => $table->dropColumn($columns)));
        }
    }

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
