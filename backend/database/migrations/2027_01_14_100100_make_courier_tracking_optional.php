<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    // The one step takes its lock in a short transaction of its own, tried again (below)
    public $withinTransaction = false;

    private const LOCK_RETRY_SECONDS = 60;

    /**
     * Phase 7, K3-F (docs/PHASE7_PLAN.md, "K3-S0 da aniqlangan"): a courier who does not allow the location can work unless the
     * owner decides otherwise. No screen has offered `tracking_required` before this change, so a row with `true` has it from
     * the old default: those go to false too. No courier app is in use yet and the table has a row per store at most.
     */
    public function up(): void
    {
        $this->step(function () {
            $this->columnDefault('false');
            DB::table('courier_settings')->where('tracking_required', true)->update(['tracking_required' => false]);
        });
    }

    /** The old default only. Which rows had `true` before up() is not known, and `false` may be an owner's choice by now: they stay. */
    public function down(): void
    {
        $this->step(fn () => $this->columnDefault('true'));
    }

    private function columnDefault(string $value): void
    {
        DB::statement("ALTER TABLE courier_settings ALTER COLUMN tracking_required SET DEFAULT {$value}");
    }

    /** As locked() of 2027_01_10_100100: waits at most half of deadlock_timeout for its lock, and tries again for a minute. */
    private function step(callable $step): void
    {
        $deadlock = (int) DB::selectOne("SELECT setting::int AS ms FROM pg_settings WHERE name = 'deadlock_timeout'")->ms;
        $timeout = max(10, min(500, intdiv($deadlock, 2))) . 'ms';
        $retryUntil = microtime(true) + self::LOCK_RETRY_SECONDS;
        while (true) {
            try {
                DB::transaction(function () use ($step, $timeout) {
                    DB::statement("SET LOCAL lock_timeout = '{$timeout}'");
                    $step();
                });

                return;
            } catch (QueryException $e) {
                if ($e->getCode() !== '55P03' || microtime(true) >= $retryUntil) {
                    throw $e;
                }
                usleep(500_000);
            }
        }
    }
};
