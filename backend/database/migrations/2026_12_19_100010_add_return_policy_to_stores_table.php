<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // The column change takes its lock in a short transaction of its own (locked())
    public $withinTransaction = false;

    private const LOCK_RETRY_SECONDS = 60;

    private ?float $retryUntil = null;

    /**
     * Wave Q1 (e-commerce law O'RQ-1173 art. 16, the new 8th paragraph): the seller states how a return and a refund
     * work. stores.return_policy is the store's own text (the owner writes it in the partner panel, up to 2000
     * characters); NULL: the platform's default text is shown (config marketplace.default_return_policy).
     *
     * A nullable column without a default: metadata only. ACCESS EXCLUSIVE on stores for an instant, waited for at
     * most min(500 ms, deadlock_timeout / 2) and tried again for up to a minute, so a till or ledger transaction
     * holding a store row makes the migration wait, never the till.
     */
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            Schema::table('stores', function (Blueprint $table) {
                $table->text('return_policy')->nullable();
            });

            return;
        }

        $this->locked(fn () => DB::statement('ALTER TABLE stores ADD COLUMN IF NOT EXISTS return_policy text'));
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            Schema::table('stores', function (Blueprint $table) {
                $table->dropColumn('return_policy');
            });

            return;
        }

        $this->locked(fn () => DB::statement('ALTER TABLE stores DROP COLUMN IF EXISTS return_policy'));
    }

    /**
     * One step under a short lock_timeout, tried again on a lock timeout (55P03) for up to a minute in all, as
     * 2026_12_12_100000_make_product_variant_stock_nullable does.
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
