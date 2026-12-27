<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // The table is created in a short transaction of its own (locked())
    public $withinTransaction = false;

    private const LOCK_RETRY_SECONDS = 60;

    private ?float $retryUntil = null;

    /**
     * Phase 9, C0-S1 (plan 3.1, H9): phone_proof_handovers: "account user_id lost the proof of its phone to the new
     * account taken_by_user_id" ("not mine", "I cannot reach Telegram"). For 30 days the account that lost it takes
     * it back by proving the phone by SMS from its own session; customer-app:prune deletes older rows. No phone is
     * kept: it is the phone both rows still carry.
     *
     * A new, empty table; its foreign keys take a brief lock on users only (SHARE ROW EXCLUSIVE: it waits for every
     * open transaction that wrote a users row, and every later write of users queues behind it). C0-I1: so it is
     * taken under a short lock_timeout and tried again, as 100410 does: migrations run at the container's start on
     * the live database, and a long transaction must cost a retry, not a stall of every sign-in.
     */
    public function up(): void
    {
        if (Schema::hasTable('phone_proof_handovers')) {
            return;
        }

        $this->locked(function () {
            Schema::create('phone_proof_handovers', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->foreignId('taken_by_user_id')->constrained('users')->cascadeOnDelete();
                $table->timestamp('created_at');
                $table->timestamp('returned_at')->nullable();
                $table->index(['user_id', 'created_at']);
                $table->index('taken_by_user_id');
            });
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('phone_proof_handovers');
    }

    /**
     * One step under a short lock_timeout, tried again on a lock timeout (55P03) for up to a minute in all.
     */
    private function locked(callable $step): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $step();

            return;
        }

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
