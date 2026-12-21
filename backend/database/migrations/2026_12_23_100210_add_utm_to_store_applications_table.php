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
     * Wave P, step 5 (docs/ANALYTICS_PLAN.md 4.2): the website's application form sends the visit's utm_source,
     * utm_medium and utm_campaign (a campaign code is at most 32 characters), so the application funnel can be read by
     * campaign. Plain nullable columns without a default (metadata only; a small table). ACCESS EXCLUSIVE on
     * store_applications for an instant, waited for at most min(500 ms, deadlock_timeout / 2) and tried again for up
     * to a minute. Can be run again.
     */
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            Schema::table('store_applications', function (Blueprint $table) {
                $table->string('utm_source', 32)->nullable();
                $table->string('utm_medium', 32)->nullable();
                $table->string('utm_campaign', 32)->nullable();
            });

            return;
        }

        $this->locked(fn () => DB::statement(
            'ALTER TABLE store_applications ADD COLUMN IF NOT EXISTS utm_source varchar(32), ADD COLUMN IF NOT EXISTS utm_medium varchar(32), ADD COLUMN IF NOT EXISTS utm_campaign varchar(32)'
        ));
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            Schema::table('store_applications', function (Blueprint $table) {
                $table->dropColumn(['utm_source', 'utm_medium', 'utm_campaign']);
            });

            return;
        }

        $this->locked(fn () => DB::statement(
            'ALTER TABLE store_applications DROP COLUMN IF EXISTS utm_source, DROP COLUMN IF EXISTS utm_medium, DROP COLUMN IF EXISTS utm_campaign'
        ));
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
