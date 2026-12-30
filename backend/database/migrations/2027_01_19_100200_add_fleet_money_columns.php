<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    // Each step under a short lock of its own; a check is validated without blocking anyone
    public $withinTransaction = false;

    private const LOCK_RETRY_SECONDS = 60;

    /** table => [column => [type, check or null]] */
    private const COLUMNS = [
        'stores' => ['delivery_by' => ['varchar(8)', "delivery_by = 'rizqim'"]],
        'orders' => ['delivery_by' => ['varchar(8)', null]],
        'deliveries' => ['courier_pay' => ['numeric(12,2)', 'courier_pay >= 0'], 'platform_part' => ['numeric(12,2)', null]],
        'order_refund_requests' => ['fault' => ['varchar(16)', "fault = 'courier'"]],
    ];

    /**
     * - stores.delivery_by: `rizqim` when the owner chose RIZQIM's couriers; null: the switch `delivery_enabled` says it all.
     * - orders.delivery_by: `rizqim` on an order placed under that choice and priced by RIZQIM's tariff. Null: every other.
     * - deliveries.courier_pay, platform_part: what the RIZQIM courier earned of the fee and what is left to RIZQIM, frozen
     *   when it is delivered (or fails at the door). Null: not a RIZQIM courier's.
     * - order_refund_requests.fault: `courier` when RIZQIM bears the whole refund.
     *
     * No default and no backfill; the code before this never reads them.
     */
    public function up(): void
    {
        foreach (self::COLUMNS as $table => $columns) {
            foreach ($columns as $column => [$type, $check]) {
                $name = "{$table}_{$column}_check";
                $this->locked(function () use ($table, $column, $type, $check, $name) {
                    DB::statement("ALTER TABLE {$table} ADD COLUMN IF NOT EXISTS {$column} {$type}");
                    if ($check !== null) {
                        DB::statement("ALTER TABLE {$table} DROP CONSTRAINT IF EXISTS {$name}");
                        DB::statement("ALTER TABLE {$table} ADD CONSTRAINT {$name} CHECK ({$check}) NOT VALID");
                    }
                });
                if ($check !== null) {
                    $this->locked(fn () => DB::statement("ALTER TABLE {$table} VALIDATE CONSTRAINT {$name}"));
                }
            }
        }
    }

    public function down(): void
    {
        foreach (array_reverse(self::COLUMNS, true) as $table => $columns) {
            foreach (array_keys($columns) as $column) {
                $this->locked(fn () => DB::statement("ALTER TABLE {$table} DROP COLUMN IF EXISTS {$column}"));
            }
        }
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
