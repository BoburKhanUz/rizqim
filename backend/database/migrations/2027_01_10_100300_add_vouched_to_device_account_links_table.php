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
     * Review of C0-S2 (m4): device_account_links.vouched — the account was opened on this install, or its holder
     * approved this very sign-in in Telegram (KnownDevices::remember), so keshbek does not wait there a day
     * (KeshbekHold). False for every link there is: those wait the day they waited before.
     *
     * A constant default is metadata only: ACCESS EXCLUSIVE for an instant on a small table, under a short
     * lock_timeout, tried again for up to a minute.
     */
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            if (!Schema::hasColumn('device_account_links', 'vouched')) {
                Schema::table('device_account_links', fn (Blueprint $table) => $table->boolean('vouched')->default(false));
            }

            return;
        }

        $this->locked(fn () => DB::statement('ALTER TABLE device_account_links ADD COLUMN IF NOT EXISTS vouched boolean NOT NULL DEFAULT false'));
    }

    /**
     * The column stays: the running code writes it with every sign-in of the customer app, which would fail without it
     * until the code is replaced too. Code of before does not know it (it has a default), and up() finds it.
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
