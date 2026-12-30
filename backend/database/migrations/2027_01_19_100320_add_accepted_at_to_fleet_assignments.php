<?php

use App\Domain\Fleet\Models\FleetAssignment;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    // The step under a short lock of its own
    public $withinTransaction = false;

    private const LOCK_RETRY_SECONDS = 60;

    /**
     * fleet_assignments.accepted_at: when the courier accepted the order; null, an offer they never took. Who has waited longest is told by
     * the last order they had accepted, one that was taken from them included. A table of the platform (TenantRls::PLATFORM_ONLY).
     * Backfill: every row whose state says that it was accepted, a cancelled one where its delivery says so (few: RIZQIM's couriers are not switched on yet).
     */
    public function up(): void
    {
        $this->locked(fn () => DB::statement('ALTER TABLE fleet_assignments ADD COLUMN IF NOT EXISTS accepted_at timestamp(0) without time zone'));
        FleetAssignment::query()->whereNull('accepted_at')->whereNotIn('state', ['offered', 'released'])
            ->where(fn (Builder $answered) => $answered->where('state', '!=', 'canceled')
                ->orWhereExists(DB::table('deliveries')->selectRaw('1')->whereColumn('deliveries.uuid', 'fleet_assignments.delivery_uuid')->whereNotNull('deliveries.accepted_at')))
            ->update(['accepted_at' => DB::raw('created_at')]);
    }

    public function down(): void
    {
        $this->locked(fn () => DB::statement('ALTER TABLE fleet_assignments DROP COLUMN IF EXISTS accepted_at'));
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
