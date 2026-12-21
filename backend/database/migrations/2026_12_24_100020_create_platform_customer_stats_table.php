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

    private ?float $retryUntil = null;

    /**
     * T4 step 13 (docs/ANALYTICS_PLAN.md rows 13, 15, 17, A.1; T4 design 0 C4-C5, 3): platform_customer_stats — one
     * row per customer with at least one delivered order anywhere on RIZQIM: sign-up moment, first / second / last
     * delivered order, the store and channel of the first one, delivered orders, GMV and RIZQIM's commission (all
     * time and in the first 30 days after sign-up), how many stores, and a copy of the customer's first-touch
     * campaign (`campaign_id`, from user_attributions) and whether a friend invited them (`referred`).
     * `acquisition` (App\Domain\Analytics\Acquisition: 0 organic, 1 referral, 2 campaign, 3 store link) and
     * `attributed_store_id` (the store whose link brought them) are the same kind of copy of the first touch, so the
     * admin reports read this table alone.
     *
     * - Personal data: `user_id` with platform order totals. Read by the RIZQIM team's screens as counts only (no
     *   endpoint returns a row). Not under row-level security: no store_id, never read by a tenant request.
     * - Erasure (AnalyticsErasure): the copy of the deleted attribution is reset at once — `campaign_id` and
     *   `attributed_store_id` NULL, `acquisition` 0 (organic); the order totals stay as long as the orders.
     * - Indexes: the primary key; (first_order_at) for the monthly counts; a partial (campaign_id, signed_up_at)
     *   for a campaign's customers of a period.
     *
     * A new, empty table with no foreign key (the rows are replaced wholesale by the job): no lock is taken on any
     * existing table; nothing is added to orders, users, payments or the ledgers. The create still runs with the
     * usual short lock wait and retry. Can be run again (a table that exists is left alone).
     */
    public function up(): void
    {
        if (Schema::hasTable('platform_customer_stats')) {
            return;
        }

        $this->locked(function () {
            Schema::create('platform_customer_stats', function (Blueprint $table) {
                $table->unsignedBigInteger('user_id')->primary();
                $table->timestamp('signed_up_at');
                $table->timestamp('first_order_at');
                $table->timestamp('second_order_at')->nullable();
                $table->timestamp('last_order_at');
                $table->unsignedBigInteger('first_store_id');
                $table->string('first_channel', 16);
                $table->integer('delivered_orders')->default(0);
                $table->decimal('gmv', 16, 2)->default(0);
                $table->decimal('gmv_30d', 16, 2)->default(0);
                $table->decimal('commission', 16, 2)->default(0);
                $table->decimal('commission_30d', 16, 2)->default(0);
                $table->smallInteger('stores_count')->default(0);
                $table->integer('campaign_id')->nullable();
                $table->boolean('referred')->default(false);
                // App\Domain\Analytics\Acquisition (0 organic, 1 referral, 2 campaign, 3 store link)
                $table->smallInteger('acquisition')->default(0);
                $table->unsignedBigInteger('attributed_store_id')->nullable();
                $table->timestamp('computed_at');

                $table->index('first_order_at');
            });

            if (DB::getDriverName() === 'pgsql') {
                DB::statement('CREATE INDEX platform_customer_stats_campaign_id_signed_up_at_index ON platform_customer_stats (campaign_id, signed_up_at) WHERE campaign_id IS NOT NULL');
            }
        });
    }

    public function down(): void
    {
        $this->locked(fn () => Schema::dropIfExists('platform_customer_stats'));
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
