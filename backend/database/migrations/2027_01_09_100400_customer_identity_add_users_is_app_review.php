<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // The column is added under a short lock of its own
    public $withinTransaction = false;

    private const LOCK_RETRY_SECONDS = 60;

    private ?float $retryUntil = null;

    /**
     * Phase 9, C0-S1 (plan 3.1 "Play tekshiruvchilari uchun kirish", 5): users.is_app_review marks the one account the
     * store reviewers sign in to with the configured phone and code (App\Domain\CustomerApp\Identity\ReviewAccount).
     * It is never a sign-in candidate of a real phone holder and is hidden from every API answer.
     *
     * A NOT NULL column with a constant default is metadata only on PostgreSQL 11+: ACCESS EXCLUSIVE on users for an
     * instant, under a short lock_timeout, tried again for up to a minute.
     */
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            if (!Schema::hasColumn('users', 'is_app_review')) {
                Schema::table('users', fn (Blueprint $table) => $table->boolean('is_app_review')->default(false));
            }

            return;
        }

        $this->locked(fn () => DB::statement('ALTER TABLE users ADD COLUMN IF NOT EXISTS is_app_review boolean NOT NULL DEFAULT false'));
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            Schema::table('users', fn (Blueprint $table) => $table->dropColumn('is_app_review'));

            return;
        }

        $this->locked(fn () => DB::statement('ALTER TABLE users DROP COLUMN IF EXISTS is_app_review'));
    }

    /**
     * One step under a short lock_timeout, tried again on a lock timeout (55P03) for up to a minute in all.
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
