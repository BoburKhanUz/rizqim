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
     * Wave P, step 5 (docs/ANALYTICS_PLAN.md 4.2, A.3): the rizqim.uz page-visit counter, one row per day and distinct
     * (path, utm_source, utm_medium, utm_campaign, referrer_host, lang); `visits` is bumped by an upsert
     * (App\Domain\Landing\LandingVisits). Nothing personal: no cookie, identifier, address or User-Agent is stored.
     * `date` is the Asia/Tashkent day; an absent dimension is '' (never NULL), so the composite primary key is the
     * upsert's conflict target. Platform-level (no store_id), read only by the RIZQIM team. A new, empty table: created
     * in a transaction under a short lock_timeout and tried again for up to a minute. Can be run again.
     */
    public function up(): void
    {
        if (Schema::hasTable('landing_daily_visits')) {
            return;
        }

        $this->locked(fn () => Schema::create('landing_daily_visits', function (Blueprint $table) {
            $table->date('date');
            $table->string('path', 32);
            $table->string('utm_source', 32)->default('');
            $table->string('utm_medium', 32)->default('');
            $table->string('utm_campaign', 32)->default('');
            $table->string('referrer_host', 64)->default('');
            $table->string('lang', 2)->default('');
            $table->integer('visits')->default(0);

            $table->primary(['date', 'path', 'utm_source', 'utm_medium', 'utm_campaign', 'referrer_host', 'lang'], 'landing_daily_visits_pkey');
            // The campaign report; the retention prune (a `date` range) is served by the primary key, whose first column is `date` ("landing visits of a campaign in a period")
            $table->index(['utm_campaign', 'date'], 'landing_daily_visits_campaign_idx');
        }));
    }

    public function down(): void
    {
        $this->locked(fn () => Schema::dropIfExists('landing_daily_visits'));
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
