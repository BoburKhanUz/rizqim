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
     * Wave U-1: customer_accounts.last_reminded_at — when the debtor was last sent a debt reminder on Telegram
     * (App\Domain\Pos\Accounts\DebtReminderService). NULL: never. The cooldown between two reminders is claimed on
     * this column with one conditional UPDATE, so two presses send one message.
     *
     * A nullable column without a default is metadata only: ACCESS EXCLUSIVE for an instant, waited for at most
     * min(500 ms, deadlock_timeout / 2) and tried again for up to a minute (as 2026_12_27_100000), so a till taking a
     * nasiya payment never waits behind it. customer_accounts is a tenant RLS table: the existing policy covers the
     * new column, nothing else changes.
     */
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            Schema::table('customer_accounts', fn (Blueprint $table) => $table->timestamp('last_reminded_at')->nullable());

            return;
        }

        $this->locked(fn () => DB::statement('ALTER TABLE customer_accounts ADD COLUMN IF NOT EXISTS last_reminded_at timestamp(0) without time zone'));
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            Schema::table('customer_accounts', fn (Blueprint $table) => $table->dropColumn('last_reminded_at'));

            return;
        }

        $this->locked(fn () => DB::statement('ALTER TABLE customer_accounts DROP COLUMN IF EXISTS last_reminded_at'));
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
