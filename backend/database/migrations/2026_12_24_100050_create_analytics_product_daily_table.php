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

    /** As TenantRls::POLICY when this migration was written (a migration does not follow later changes of the code) */
    private const POLICY = "store_id = nullif(current_setting('app.store_id', true), '')::bigint";

    private ?float $retryUntil = null;

    /**
     * T4 step 16 (docs/ANALYTICS_PLAN.md row 16; T4 design 3): analytics_product_daily — menu conversion. One row
     * per store's local day and product: sessions that viewed it, sessions that added it to the cart, and the
     * quantity ordered. Counted from analytics_events by the reports queue (a product must belong to the store).
     *
     * PRIMARY KEY (date, store_id, product_id), no surrogate id (the rows are replaced wholesale and nothing refers
     * to one); (store_id, date) for a store's days of a period.
     *
     * No personal data is stored (counts). store_id NOT NULL, under the policy `tenant` (TenantRls::TABLES). Owners
     * are shown only days of weeks with enough distinct customers (analytics_funnel_daily, min_group).
     *
     * A new, empty table with no foreign key (the rows are replaced wholesale by the job): no lock is taken on any
     * existing table; nothing is added to orders, users, payments or the ledgers. The create still runs with the
     * usual short lock wait and retry. Can be run again (a table that exists is left alone).
     */
    public function up(): void
    {
        if (Schema::hasTable('analytics_product_daily')) {
            return;
        }

        $this->locked(function () {
            Schema::create('analytics_product_daily', function (Blueprint $table) {
                $table->date('date');
                $table->unsignedBigInteger('store_id');
                $table->unsignedBigInteger('product_id');
                $table->integer('view_sessions')->default(0);
                $table->integer('add_to_cart_sessions')->default(0);
                $table->decimal('ordered_quantity', 12, 3)->default(0);
                $table->timestamp('computed_at');

                $table->primary(['date', 'store_id', 'product_id']);
                // A store's days of a period (the primary key leads with `date`: the job's delete of one day)
                $table->index(['store_id', 'date']);
            });

            if (DB::getDriverName() === 'pgsql') {
                DB::statement('CREATE POLICY tenant ON analytics_product_daily USING (' . self::POLICY . ')');
                DB::statement('ALTER TABLE analytics_product_daily ENABLE ROW LEVEL SECURITY');
            }
        });
    }

    public function down(): void
    {
        $this->locked(fn () => Schema::dropIfExists('analytics_product_daily'));
    }

    /**
     * $step in a transaction of its own, waiting at most half of deadlock_timeout (at most 500 ms) for its locks; a
     * lock timeout (55P03) is tried again after a pause, for LOCK_RETRY_SECONDS in all, then it fails the migration.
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
