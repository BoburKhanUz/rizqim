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
     * Wave X7: area_demand_requests — "tell me when a store opens here". A customer whose pinned address no store
     * delivers to asks to be told; the row keeps who asked, the pin rounded to 0.001 degree (about 100 m; the exact
     * pin is never stored), the geocoder's names of the place and when. `open` until a store's delivery area covers
     * the point (`fulfilled`, the customer is told once on Telegram) or the customer takes it back (`cancelled`).
     * Closed rows are deleted after 90 days by the daily `model:prune` (AreaDemandRequest, MassPrunable).
     *
     * Platform-level: no store_id, not under row-level security (TenantRlsInventoryTest PLATFORM).
     */
    public function up(): void
    {
        if (Schema::hasTable('area_demand_requests')) {
            return;
        }

        $this->locked(function () {
            Schema::create('area_demand_requests', function (Blueprint $table) {
                $table->id();
                // users is a platform table; the request goes with the account
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->decimal('lat', 6, 3);
                $table->decimal('lng', 7, 3);
                $table->string('region', 80)->nullable();
                $table->string('district', 80)->nullable();
                $table->string('status', 16)->default('open');
                $table->timestamp('notified_at')->nullable();
                $table->timestamp('closed_at')->nullable();
                $table->timestamps();

                // The coverage test of a branch (a bounding box of open requests) and the nightly sweep
                $table->index(['status', 'lat', 'lng']);
                // The control centre's demand list: open requests by region and district
                $table->index(['status', 'region', 'district']);
                // The daily prune (closed rows older than 90 days)
                $table->index('closed_at');
            });
            // One open request per customer and point: the endpoint answers the same row again
            DB::statement("CREATE UNIQUE INDEX area_demand_requests_open_unique ON area_demand_requests (user_id, lat, lng) WHERE status = 'open'");
        });
    }

    public function down(): void
    {
        $this->locked(fn () => Schema::dropIfExists('area_demand_requests'));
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
