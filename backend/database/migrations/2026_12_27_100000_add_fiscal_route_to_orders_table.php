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
     * Wave F: orders.fiscal_route — who issues the fiscal receipt of an online-paid marketplace order, decided once at
     * checkout next to payment_owner (App\Domain\Fiscal\Ofd\MarketplaceFiscalRoute): `ofd_marketplace` (RIZQIM sends
     * the receipt straight to the OFD) or `payment_provider` (Payme / Click / Paylov register it, as before). NULL: an
     * order from before the column, or one not placed through the checkout (a till order) — the provider path.
     * Every later decision reads this column, never the switches, so an order never gets a receipt from both sides.
     *
     * A nullable column without a default is metadata only: ACCESS EXCLUSIVE for an instant, waited for at most
     * min(500 ms, deadlock_timeout / 2) and tried again for up to a minute (as 2026_12_21_100200), so a till never
     * waits behind it. orders is a tenant RLS table: the existing policy covers the new column, nothing else changes.
     */
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            Schema::table('orders', fn (Blueprint $table) => $table->string('fiscal_route', 32)->nullable());

            return;
        }

        $this->locked(fn () => DB::statement('ALTER TABLE orders ADD COLUMN IF NOT EXISTS fiscal_route varchar(32)'));
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            Schema::table('orders', fn (Blueprint $table) => $table->dropColumn('fiscal_route'));

            return;
        }

        $this->locked(fn () => DB::statement('ALTER TABLE orders DROP COLUMN IF EXISTS fiscal_route'));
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
