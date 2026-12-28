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
     * Phase 8 (docs/PHASE8_PLAN.md 5.3): that the holder of the number signed in to this account at least once with a
     * code sent to it, as a keyed hash of the account and the number (App\Services\Auth\SmsSessionProof). Until then a
     * number somebody else wrote on the account (`vouched`) makes no phone ring for its store. Sign-ins of before are not
     * known: such an account links at its next one.
     *
     * A nullable column without a default: the catalog changes only, no row is rewritten. `users` is a live table, so
     * the brief ACCESS EXCLUSIVE lock is waited for at most half of deadlock_timeout and tried again.
     */
    public function up(): void
    {
        if (!Schema::hasColumn('users', 'phone_sms_proof')) {
            $this->locked(fn () => Schema::table('users', fn (Blueprint $table) => $table->char('phone_sms_proof', 64)->nullable()));
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('users', 'phone_sms_proof')) {
            $this->locked(fn () => Schema::table('users', fn (Blueprint $table) => $table->dropColumn('phone_sms_proof')));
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
