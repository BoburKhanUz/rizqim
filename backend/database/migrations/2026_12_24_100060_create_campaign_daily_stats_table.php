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
     * T4 step 17 (docs/ANALYTICS_PLAN.md row 17, A.3; T4 design 0 C4, 3): campaign_daily_stats — a campaign's day
     * (Tashkent): visits (app_open with the campaign), sign-ups, verified phones, first orders, delivered orders,
     * GMV and RIZQIM's commission of that day. For the chart, the list and the export; a campaign's 30-day totals
     * come from user_attributions x platform_customer_stats.
     *
     * No personal data (counts and sums). Not under row-level security (no store_id): an owner's campaign report
     * reads it only through `campaigns.store_id = the tenant`, visits and sign-ups only.
     *
     * A new, empty table with no foreign key (the rows are replaced wholesale by the job): no lock is taken on any
     * existing table; nothing is added to orders, users, payments or the ledgers. The create still runs with the
     * usual short lock wait and retry. Can be run again (a table that exists is left alone).
     */
    public function up(): void
    {
        if (Schema::hasTable('campaign_daily_stats')) {
            return;
        }

        $this->locked(function () {
            Schema::create('campaign_daily_stats', function (Blueprint $table) {
                $table->id();
                $table->date('date');
                $table->integer('campaign_id');
                $table->integer('visits')->default(0);
                $table->integer('signups')->default(0);
                $table->integer('phone_verified')->default(0);
                $table->integer('first_orders')->default(0);
                $table->integer('orders')->default(0);
                $table->decimal('gmv', 16, 2)->default(0);
                $table->decimal('commission', 16, 2)->default(0);
                $table->timestamp('computed_at');

                $table->unique(['date', 'campaign_id']);
                $table->index(['campaign_id', 'date']);
            });
        });
    }

    public function down(): void
    {
        $this->locked(fn () => Schema::dropIfExists('campaign_daily_stats'));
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
