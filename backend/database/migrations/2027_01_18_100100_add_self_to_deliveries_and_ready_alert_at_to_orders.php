<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Each column under a short lock of its own
    public $withinTransaction = false;

    private const LOCK_RETRY_SECONDS = 60;

    /**
     * Delivery stage 1, 1A (docs/PHASE8_COURIERS_PLAN.md 4): `deliveries.self`: whoever of the store's staff sent the order
     * off carries it themself (no courier's debt, no pay). `orders.ready_alert_at`: when the managers and the owner were
     * told that a ready order waits for somebody to carry it: once per order (ReadyWaitingJob). A constant default and a
     * nullable column rewrite no row; the code before this reads neither.
     */
    public function up(): void
    {
        $this->add('deliveries', 'self', 'boolean NOT NULL DEFAULT false', fn (Blueprint $table) => $table->boolean('self')->default(false));
        $this->add('orders', 'ready_alert_at', 'timestamp(0) without time zone', fn (Blueprint $table) => $table->timestamp('ready_alert_at')->nullable());
    }

    public function down(): void
    {
        foreach (['orders' => 'ready_alert_at', 'deliveries' => 'self'] as $name => $column) {
            if (DB::getDriverName() !== 'pgsql') {
                Schema::table($name, fn (Blueprint $table) => $table->dropColumn($column));
            } else {
                $this->locked(fn () => DB::statement("ALTER TABLE {$name} DROP COLUMN IF EXISTS \"{$column}\""));
            }
        }
    }

    private function add(string $name, string $column, string $type, \Closure $blueprint): void
    {
        if (Schema::hasColumn($name, $column)) {
            return;
        }
        if (DB::getDriverName() !== 'pgsql') {
            Schema::table($name, $blueprint);
        } else {
            $this->locked(fn () => DB::statement("ALTER TABLE {$name} ADD COLUMN IF NOT EXISTS \"{$column}\" {$type}"));
        }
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
