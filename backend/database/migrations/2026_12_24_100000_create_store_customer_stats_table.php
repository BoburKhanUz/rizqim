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
     * T4 step 13 (docs/ANALYTICS_PLAN.md rows 13-14; T4 design 3): store_customer_stats — one row per store and
     * customer with at least one delivered order there: the first, second and last delivered order (UTC), how many
     * were delivered and for how much, how many were canceled, the channel and branch of the first one. Rebuilt from
     * `orders` by the reports queue (nightly for the customers who ordered lately, in full on Sunday); the owner's
     * customer report reads it (new / returning, the "Doimiy mijozlar" list).
     *
     * - Personal data: `user_id` with that store's own order totals only. No name, phone or address; nothing of
     *   another store. A summary of orders, kept as long as the orders (AnalyticsErasure::KEPT says why).
     * - store_id NOT NULL, under the policy `tenant` (TenantRls::TABLES): inside a tenant transaction only the
     *   store's own rows are visible. The writers are queue and console (the login role).
     * - Indexes: the primary key (store_id, user_id); (store_id, first_order_at) for "new customers of a period";
     *   (store_id, delivered_orders DESC, revenue DESC) for the top list.
     *
     * A new, empty table with no foreign key (the rows are replaced wholesale by the job): no lock is taken on any
     * existing table; nothing is added to orders, users, payments or the ledgers. The create still runs with the
     * usual short lock wait and retry. Can be run again (a table that exists is left alone).
     */
    public function up(): void
    {
        if (Schema::hasTable('store_customer_stats')) {
            return;
        }

        $this->locked(function () {
            Schema::create('store_customer_stats', function (Blueprint $table) {
                $table->unsignedBigInteger('store_id');
                $table->unsignedBigInteger('user_id');
                $table->timestamp('first_order_at');
                $table->timestamp('second_order_at')->nullable();
                $table->timestamp('last_order_at');
                $table->integer('delivered_orders')->default(0);
                $table->decimal('revenue', 16, 2)->default(0);
                $table->integer('canceled_orders')->default(0);
                $table->string('first_channel', 16);
                $table->unsignedBigInteger('first_branch_id')->nullable();
                $table->timestamp('computed_at');

                $table->primary(['store_id', 'user_id']);
                $table->index(['store_id', 'first_order_at']);
            });

            if (DB::getDriverName() === 'pgsql') {
                DB::statement('CREATE INDEX store_customer_stats_store_id_top_index ON store_customer_stats (store_id, delivered_orders DESC, revenue DESC)');
                DB::statement('CREATE POLICY tenant ON store_customer_stats USING (' . self::POLICY . ')');
                DB::statement('ALTER TABLE store_customer_stats ENABLE ROW LEVEL SECURITY');
            }
        });
    }

    public function down(): void
    {
        $this->locked(fn () => Schema::dropIfExists('store_customer_stats'));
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
