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
     * T4 step 16 (docs/ANALYTICS_PLAN.md row 16, 4.1; T4 design 0 C7, 3): analytics_funnel_daily — the Mini App
     * funnel, counted from analytics_events by the reports queue. Sessions that reached each step (store view, add
     * to cart, checkout, order placed, confirmed, delivered), distinct `users`, and delivered orders that had no
     * session.
     *
     * - `grain`: 1 = a day, 2 = an ISO week (`date` is its Monday).
     * - Platform rows: `store_id` 0, grain day, one per `platform` (0 = all) and `campaign_id` (0 = none, -1 = all:
     *   a row of its own written by the job, as for a store; readers never sum rows to get "all").
     * - Store rows: `store_id` > 0, `platform` 0, `campaign_id` -1 (= all), at day and week grain. Owners are shown
     *   week rows only, and only with `users` >= config('analytics.min_group').
     * - No personal data is stored (counts). store_id NOT NULL, under the policy `tenant` (TenantRls::TABLES): the
     *   platform rows have store_id 0, which no tenant matches, so a tenant transaction never sees them.
     * - PRIMARY KEY (grain, date, store_id, platform, campaign_id), no surrogate id (the rows are replaced wholesale
     *   and nothing refers to one); (store_id, grain, date) for a store's weeks.
     *
     * A new, empty table with no foreign key (the rows are replaced wholesale by the job): no lock is taken on any
     * existing table; nothing is added to orders, users, payments or the ledgers. The create still runs with the
     * usual short lock wait and retry. Can be run again (a table that exists is left alone).
     */
    public function up(): void
    {
        if (Schema::hasTable('analytics_funnel_daily')) {
            return;
        }

        $this->locked(function () {
            Schema::create('analytics_funnel_daily', function (Blueprint $table) {
                $table->date('date');
                $table->smallInteger('grain');
                $table->unsignedBigInteger('store_id');
                $table->smallInteger('platform')->default(0);
                $table->integer('campaign_id')->default(0);
                $table->integer('sessions')->default(0);
                $table->integer('users')->default(0);
                $table->integer('store_view_sessions')->default(0);
                $table->integer('add_to_cart_sessions')->default(0);
                $table->integer('checkout_sessions')->default(0);
                $table->integer('order_sessions')->default(0);
                $table->integer('confirmed_sessions')->default(0);
                $table->integer('delivered_sessions')->default(0);
                $table->integer('orders_without_session')->default(0);
                $table->timestamp('computed_at');

                $table->primary(['grain', 'date', 'store_id', 'platform', 'campaign_id']);
                $table->index(['store_id', 'grain', 'date']);
            });

            if (DB::getDriverName() === 'pgsql') {
                DB::statement('CREATE POLICY tenant ON analytics_funnel_daily USING (' . self::POLICY . ')');
                DB::statement('ALTER TABLE analytics_funnel_daily ENABLE ROW LEVEL SECURITY');
            }
        });
    }

    public function down(): void
    {
        $this->locked(fn () => Schema::dropIfExists('analytics_funnel_daily'));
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
