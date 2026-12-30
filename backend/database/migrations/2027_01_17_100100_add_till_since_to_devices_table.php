<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // The column is added under a short lock of its own, the few rows filled after it
    public $withinTransaction = false;

    private const LOCK_RETRY_SECONDS = 60;

    /**
     * `till_since`: when a terminal first did a till's work (App\Services\Finance\TillWork). A terminal of the waiter app
     * is free until then (docs/BILLING.md). Terminals that had a shift before get their first one's opening time.
     */
    public function up(): void
    {
        if (!Schema::hasColumn('devices', 'till_since')) {
            if (DB::getDriverName() !== 'pgsql') {
                Schema::table('devices', fn (Blueprint $table) => $table->timestamp('till_since')->nullable());
            } else {
                $this->locked(fn () => DB::statement('ALTER TABLE devices ADD COLUMN IF NOT EXISTS till_since timestamp(0) without time zone'));
            }
        }

        DB::table('pos_shifts')->whereNotNull('device_id')->groupBy('device_id')->orderBy('device_id')
            ->selectRaw('device_id, min(opened_at) as first_at')
            ->get()
            ->each(fn (object $row) => DB::table('devices')->where('id', $row->device_id)->whereNull('till_since')->update(['till_since' => $row->first_at]));
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            Schema::table('devices', fn (Blueprint $table) => $table->dropColumn('till_since'));

            return;
        }

        $this->locked(fn () => DB::statement('ALTER TABLE devices DROP COLUMN IF EXISTS till_since'));
    }

    /**
     * One step under a short lock_timeout, tried again on a lock timeout (55P03) for up to a minute, as
     * 2027_01_15_198100 does.
     */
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
