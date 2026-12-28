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
     * Phase 8 (docs/PHASE8_PLAN.md 5.3): which number the SMS code that opened this phone's session was sent to, as a
     * keyed hash of the session and the number (App\Services\Auth\SmsSessionProof), and when. Sessions opened before
     * have none: they ring for no other store until the next sign-in.
     *
     * Two nullable columns without a default: the catalog changes only, no row is rewritten. `devices` is a live table,
     * so the brief ACCESS EXCLUSIVE lock is waited for at most half of deadlock_timeout and tried again.
     */
    public function up(): void
    {
        $this->locked(fn () => Schema::table('devices', function (Blueprint $table) {
            if (!Schema::hasColumn('devices', 'sms_proof')) {
                $table->char('sms_proof', 64)->nullable();
            }
            if (!Schema::hasColumn('devices', 'sms_proof_at')) {
                $table->timestamp('sms_proof_at')->nullable();
            }
        }));
    }

    public function down(): void
    {
        $columns = array_values(array_filter(['sms_proof', 'sms_proof_at'], fn (string $column) => Schema::hasColumn('devices', $column)));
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
