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
     * Phase 9, C0-S2 (plan 3.3): idempotency_keys.resource_id — what the request with the key created (POST /orders:
     * orders.id), written in the transaction that created it (IdempotencyService::markApplied), so an order whose
     * answer was lost is found by its key (GET /checkout/attempts/{key}). Read from the key's own row: no index and no
     * foreign key (a key lives 24 hours and serves many endpoints).
     *
     * A nullable column without a default is metadata only: ACCESS EXCLUSIVE for an instant, under a short
     * lock_timeout, tried again for up to a minute, so no checkout waits behind it.
     */
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            if (!Schema::hasColumn('idempotency_keys', 'resource_id')) {
                Schema::table('idempotency_keys', fn (Blueprint $table) => $table->unsignedBigInteger('resource_id')->nullable());
            }

            return;
        }

        $this->locked(fn () => DB::statement('ALTER TABLE idempotency_keys ADD COLUMN IF NOT EXISTS resource_id bigint'));
    }

    /**
     * The column stays: the running code writes it in the transaction of every order that has a key, so without it
     * all of those would fail until the code is replaced too. Code of before does not know it (a nullable column no
     * insert has to name), and up() finds it and does nothing.
     */
    public function down(): void {}

    /**
     * One step under a short lock_timeout, tried again on a lock timeout (55P03) for up to a minute in all, as
     * 2026_11_28_100000_enable_tenant_row_level_security does.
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
