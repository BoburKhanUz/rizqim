<?php

use App\Support\ConcurrentIndex;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    // Each step under a short lock of its own; the index is built without blocking a write
    public $withinTransaction = false;

    private const LOCK_RETRY_SECONDS = 60;

    /**
     * - fleet_couriers.zone_id: the zone the person works in. Null: nobody has said, and they are offered nothing.
     * - fleet_shifts.missed_offers: how many offers in a row ran out unanswered; the next word of the phone starts it over.
     *
     * Tables of the platform (TenantRls::PLATFORM_ONLY). No backfill; the code before this never reads them.
     */
    public function up(): void
    {
        $this->locked(function () {
            DB::statement('ALTER TABLE fleet_couriers ADD COLUMN IF NOT EXISTS zone_id bigint');
            DB::statement('ALTER TABLE fleet_couriers DROP CONSTRAINT IF EXISTS fleet_couriers_zone_id_foreign');
            DB::statement('ALTER TABLE fleet_couriers ADD CONSTRAINT fleet_couriers_zone_id_foreign FOREIGN KEY (zone_id) REFERENCES fleet_zones (id)');
        });
        $this->locked(fn () => DB::statement('ALTER TABLE fleet_shifts ADD COLUMN IF NOT EXISTS missed_offers smallint NOT NULL DEFAULT 0'));
        ConcurrentIndex::create('fleet_couriers_zone_id_index', 'fleet_couriers', ['zone_id']);
    }

    public function down(): void
    {
        $this->locked(fn () => DB::statement('ALTER TABLE fleet_shifts DROP COLUMN IF EXISTS missed_offers'));
        $this->locked(fn () => DB::statement('ALTER TABLE fleet_couriers DROP COLUMN IF EXISTS zone_id'));
    }

    /** One step under a short lock_timeout, tried again on a lock timeout (55P03) for up to a minute, as 2027_01_17_100100. */
    private function locked(callable $step): void
    {
        $until = microtime(true) + self::LOCK_RETRY_SECONDS;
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
                if ($e->getCode() !== '55P03' || microtime(true) >= $until) {
                    throw $e;
                }
                usleep(500_000);
            }
        }
    }
};
