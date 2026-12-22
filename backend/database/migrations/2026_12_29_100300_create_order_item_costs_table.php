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
     * Wave A1 (tannarx kartasi, design 3.2): order_item_costs — what a sold line cost, written once, after the sale,
     * by the sweeper of the `reports` queue (App\Domain\Pos\Costing\Sweep\CostSweeper). One row per sold line
     * (PRIMARY KEY order_item_id, no surrogate id); a combo's part lines have no row of their own, the combo line
     * carries their sum. A row is never recomputed: a recipe or a price changed after the sale leaves it alone.
     *
     * - `sold_at`: the instant the line was costed at (the recipe version and the prices in force then).
     * - `status`: costed | partial (an ingredient had no price: the figures are the priced part only, never a
     *   dish's cost) | no_recipe (nothing written for the dish at that instant: unit_cost and cost_total are null).
     * - `cost_source`: recipe_price (A2 adds ledger_average, filling the same row from stock movements).
     *
     * A money journal with a NOT NULL store_id: under the policy `tenant` (TenantRls::TABLES). Written only by the
     * queue and the console (the login role, the store named in the code), read by the owner's profit report.
     *
     * NO foreign key at all (as analytics_product_daily): a cost row can never block, lock or slow a write or a
     * delete on orders, order_items, the menu or the recipes. A new, empty table: no lock is taken on any existing
     * table and no index is added to orders, order_items, order_bills or payments. Can be run again.
     */
    public function up(): void
    {
        if (Schema::hasTable('order_item_costs')) {
            return;
        }

        $this->locked(function () {
            Schema::create('order_item_costs', function (Blueprint $table) {
                $table->unsignedBigInteger('order_item_id')->primary();
                $table->unsignedBigInteger('order_id');
                $table->unsignedBigInteger('store_id');
                $table->unsignedBigInteger('branch_id')->nullable();
                $table->unsignedBigInteger('product_variant_id')->nullable();
                $table->date('business_date')->nullable();
                $table->timestamp('sold_at');
                $table->decimal('quantity', 12, 3);
                $table->decimal('unit_cost', 14, 4)->nullable();
                $table->decimal('modifiers_cost', 12, 2)->default(0);
                $table->decimal('cost_total', 12, 2)->nullable();
                $table->unsignedBigInteger('recipe_id')->nullable();
                $table->string('status', 16);
                $table->string('cost_source', 16)->default('recipe_price');
                $table->timestamp('computed_at');

                $table->index(['store_id', 'business_date']);
                $table->index(['store_id', 'sold_at']);
            });

            if (DB::getDriverName() === 'pgsql') {
                DB::statement("ALTER TABLE order_item_costs ADD CONSTRAINT order_item_costs_status_check CHECK (status IN ('costed', 'partial', 'no_recipe'))");
                DB::statement('ALTER TABLE order_item_costs ADD CONSTRAINT order_item_costs_cost_total_check CHECK (cost_total IS NULL OR cost_total >= 0)');
                DB::statement('CREATE POLICY tenant ON order_item_costs USING (' . self::POLICY . ')');
                DB::statement('ALTER TABLE order_item_costs ENABLE ROW LEVEL SECURITY');
            }
        });
    }

    public function down(): void
    {
        $this->locked(fn () => Schema::dropIfExists('order_item_costs'));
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
