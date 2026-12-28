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
     * Phase 8, wave H2 (docs/PHASE8_PLAN.md 6.8): what an SMS code is for. null: proving a phone or signing in, as every
     * code until now. A store that adds somebody's number for the alarm's SMS asks that person for the code they got:
     * such a code (`partner_sms_phone`) must open nothing else, or the store could sign in as them with it.
     *
     * One nullable column without a default: the catalog changes only, no row is rewritten. Rows live minutes. The brief
     * ACCESS EXCLUSIVE lock is waited for at most half of deadlock_timeout and tried again.
     */
    public function up(): void
    {
        $this->locked(function () {
            if (!Schema::hasColumn('phone_verifications', 'purpose')) {
                Schema::table('phone_verifications', fn (Blueprint $table) => $table->string('purpose', 32)->nullable());
            }
        });
    }

    public function down(): void
    {
        if (!Schema::hasColumn('phone_verifications', 'purpose')) {
            return;
        }
        $this->locked(function () {
            // Without the column such a code would be a sign-in code
            DB::table('phone_verifications')->whereNotNull('purpose')->delete();
            Schema::table('phone_verifications', fn (Blueprint $table) => $table->dropColumn('purpose'));
        });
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
