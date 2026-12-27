<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // The columns are added under a short lock of their own
    public $withinTransaction = false;

    private const LOCK_RETRY_SECONDS = 60;

    private ?float $retryUntil = null;

    /**
     * Phase 9, C0-S3 (account deletion, plan 3.1 and 5):
     *
     * - users.deletion_requested_at — the customer asked for the account to be deleted and the wait runs
     *   (App\Domain\Account\Deletion\AccountDeletion): writes are refused (RefuseWhilePendingDeletion), signing in
     *   and reading work. NULL again when the request is taken back, and once it was carried out;
     * - users.erased_at — the account was erased (AccountEraser): the row stays for the orders, reviews and money
     *   rows that name it and holds nothing of the person any more. No sign-in finds it.
     *
     * Both are read from the caller's own row, already loaded: no index. Nullable columns without a default are
     * metadata only: ACCESS EXCLUSIVE on users for an instant, under a short lock_timeout, tried again for up to a
     * minute, so no sign-in or checkout waits behind it.
     */
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            Schema::table('users', function (Blueprint $table) {
                if (!Schema::hasColumn('users', 'deletion_requested_at')) {
                    $table->timestamp('deletion_requested_at')->nullable();
                }
                if (!Schema::hasColumn('users', 'erased_at')) {
                    $table->timestamp('erased_at')->nullable();
                }
            });

            return;
        }

        $this->locked(fn () => DB::statement('ALTER TABLE users ADD COLUMN IF NOT EXISTS deletion_requested_at timestamp(0) without time zone, ADD COLUMN IF NOT EXISTS erased_at timestamp(0) without time zone'));
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['deletion_requested_at', 'erased_at']));

            return;
        }

        $this->locked(fn () => DB::statement('ALTER TABLE users DROP COLUMN IF EXISTS deletion_requested_at, DROP COLUMN IF EXISTS erased_at'));
    }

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
