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
     * A phone app may repeat a spent refresh token several times while the pair issued for it was never used
     * (TokenService::unclaimedSuccessor): refresh_tokens.grace_uses counts the repeats, grace_used_at (2026_10_23_300100)
     * stays the time of the last one.
     *
     * A NOT NULL column with a constant default is metadata only on PostgreSQL 11+: ACCESS EXCLUSIVE for an instant,
     * under a short lock_timeout, tried again for up to a minute, so no sign-in or refresh waits behind it.
     */
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            if (!Schema::hasColumn('refresh_tokens', 'grace_uses')) {
                Schema::table('refresh_tokens', fn (Blueprint $table) => $table->unsignedSmallInteger('grace_uses')->default(0));
            }

            return;
        }

        $this->locked(fn () => DB::statement('ALTER TABLE refresh_tokens ADD COLUMN IF NOT EXISTS grace_uses smallint NOT NULL DEFAULT 0'));
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            Schema::table('refresh_tokens', fn (Blueprint $table) => $table->dropColumn('grace_uses'));

            return;
        }

        $this->locked(fn () => DB::statement('ALTER TABLE refresh_tokens DROP COLUMN IF EXISTS grace_uses'));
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
