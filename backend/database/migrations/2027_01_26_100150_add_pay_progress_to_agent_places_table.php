<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Every step takes its locks in a short transaction of its own (locked())
    public $withinTransaction = false;

    private const LOCK_RETRY_SECONDS = 60;

    /**
     * How many customers of a place count for its opening so far, and when that was worked out (App\Domain\Agents\Pay\AgentPayRun): an
     * agent's request reads no store's orders, so what their app says about it has to be here. Null: not counted yet.
     *
     * Two columns without a default, the table is not rewritten: a brief ACCESS EXCLUSIVE lock, waited for at most half of
     * deadlock_timeout and tried again. Can be run again.
     */
    public function up(): void
    {
        if (!Schema::hasColumn('agent_places', 'pay_counted')) {
            $this->locked(fn () => Schema::table('agent_places', function (Blueprint $table) {
                $table->smallInteger('pay_counted')->nullable();
                $table->timestamp('pay_counted_at')->nullable();
            }));
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('agent_places', 'pay_counted')) {
            $this->locked(fn () => Schema::table('agent_places', fn (Blueprint $table) => $table->dropColumn(['pay_counted', 'pay_counted_at'])));
        }
    }

    /** As locked() of 2027_01_19_100100. */
    private function locked(callable $step): void
    {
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
