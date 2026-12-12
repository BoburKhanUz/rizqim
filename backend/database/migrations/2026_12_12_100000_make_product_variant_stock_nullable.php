<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // The column change takes its lock in a short transaction of its own; the data change commits on its own
    public $withinTransaction = false;

    private const LOCK_RETRY_SECONDS = 60;

    private ?float $retryUntil = null;

    /**
     * product_variants.stock NULL means "not tracked": the dish is sold without a count (the stop-list and the kazan
     * close it). Until now a variant created without a stock started at 999, every sale counted it down and nothing
     * could raise it again, so a plain dish stopped being sellable after 999 units.
     *
     * The column loses NOT NULL and its default 0 (a variant created without a stock is untracked). Metadata only:
     * ACCESS EXCLUSIVE for an instant, waited for at most min(500 ms, deadlock_timeout / 2) and tried again for up to
     * a minute (locked()), so a till transaction holding the table makes the migration wait, never the till. The check
     * constraint product_variants_stock_non_negative stays: NULL satisfies it.
     *
     * Every existing row becomes untracked, not only those that still look like the default: a counted-down 999 cannot
     * be told from a number the owner typed, no screen could ever refill either of them, so none is a count somebody
     * keeps (and there are no live stores). An owner who wants a count sets it on the product form afterwards.
     */
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            Schema::table('product_variants', function (Blueprint $table) {
                $table->decimal('stock', 12, 3)->nullable()->default(null)->change();
            });
        } else {
            $this->locked(fn () => DB::statement('ALTER TABLE product_variants ALTER COLUMN stock DROP NOT NULL, ALTER COLUMN stock DROP DEFAULT'));
        }

        // Row locks only, taken in id order as a sale takes them (StockLocks), so the two cannot deadlock. Through the
        // query builder, so the menu documents that show a stock number are refreshed (the stores' revision tokens).
        // Run again, it finds nothing left to change
        $pgsql = DB::getDriverName() === 'pgsql';
        DB::table('product_variants')
            ->whereIn('id', fn ($rows) => $rows->select('id')->from('product_variants')->whereNotNull('stock')->orderBy('id')->lock($pgsql ? 'for no key update' : true))
            ->update(['stock' => null]);
    }

    /**
     * Untracked rows get the old default of a new variant (999: sellable, never 0 "tugadi") before NOT NULL is back.
     */
    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            DB::table('product_variants')->whereNull('stock')->update(['stock' => 999]);
            Schema::table('product_variants', function (Blueprint $table) {
                $table->decimal('stock', 12, 3)->default(0)->change();
            });

            return;
        }

        // The default first, so a variant created between the two statements is not NULL; SET NOT NULL scans the table
        // under its lock, which a rollback may take
        $this->locked(fn () => DB::statement('ALTER TABLE product_variants ALTER COLUMN stock SET DEFAULT 999'));
        DB::table('product_variants')->whereNull('stock')->update(['stock' => 999]);
        $this->locked(fn () => DB::statement('ALTER TABLE product_variants ALTER COLUMN stock SET DEFAULT 0, ALTER COLUMN stock SET NOT NULL'));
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
