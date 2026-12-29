<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // The one step takes its lock in a short transaction of its own, tried again (below)
    public $withinTransaction = false;

    private const LOCK_RETRY_SECONDS = 60;

    /**
     * Wave L (finding 9): what was counted at the last close of the same drawer when this shift opened, the reason the
     * cashier gave when the opening cash differed from it (App\Domain\Pos\Shifts\OpeningReason) and their note. Null:
     * a shift opened before this, or the first of its drawer. No default and no backfill; the code before this never
     * reads the columns.
     */
    public function up(): void
    {
        if (!Schema::hasColumn('pos_shifts', 'previous_counted_cash')) {
            $this->step(fn () => Schema::table('pos_shifts', function (Blueprint $table) {
                $table->decimal('previous_counted_cash', 12, 2)->nullable();
                $table->string('opening_reason', 16)->nullable();
                $table->string('opening_note', 500)->nullable();
            }));
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('pos_shifts', 'previous_counted_cash')) {
            $this->step(fn () => Schema::table('pos_shifts', fn (Blueprint $table) => $table->dropColumn(['previous_counted_cash', 'opening_reason', 'opening_note'])));
        }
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
