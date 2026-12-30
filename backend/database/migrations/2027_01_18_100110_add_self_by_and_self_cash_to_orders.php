<?php

use App\Support\ConcurrentIndex;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Each column under a short lock of its own, the index CONCURRENTLY
    public $withinTransaction = false;

    private const LOCK_RETRY_SECONDS = 60;

    private const COLUMNS = ['self_by' => 'bigint', 'self_cash' => 'numeric(12,2)', 'self_cash_shift_id' => 'bigint'];

    /** Self deliveries that brought cash: the ones no Z has yet, and a shift's own (SelfDeliveryCash) */
    private const INDEX = 'orders_self_cash_index';

    /**
     * Delivery stage 1, 1A after its review (docs/PHASE8_COURIERS_PLAN.md 4.2). `orders.self_by`: who sent the order off and
     * carries it themself, whatever the store's flag says later (SelfDelivery). `self_cash`: the cash they were given at the
     * door, which a refund later does not change; `self_cash_shift_id`: the shift whose Z it stands in. Nullable columns
     * rewrite no row, and nothing before this names them. No foreign keys: `self_by` is a person the order's history names by
     * a key already, and a shift with a Z is never deleted; a key would lock `users` and `pos_shifts` here for nothing.
     */
    public function up(): void
    {
        $this->add('orders', 'self_by', self::COLUMNS['self_by'], fn (Blueprint $table) => $table->unsignedBigInteger('self_by')->nullable());
        $this->add('orders', 'self_cash', self::COLUMNS['self_cash'], fn (Blueprint $table) => $table->decimal('self_cash', 12, 2)->nullable());
        $this->add('orders', 'self_cash_shift_id', self::COLUMNS['self_cash_shift_id'], fn (Blueprint $table) => $table->unsignedBigInteger('self_cash_shift_id')->nullable());
        ConcurrentIndex::create(self::INDEX, 'orders', ['branch_id', 'self_cash_shift_id'], 'self_cash IS NOT NULL');
    }

    public function down(): void
    {
        ConcurrentIndex::drop(self::INDEX, 'orders');
        foreach (array_reverse(array_keys(self::COLUMNS)) as $column) {
            if (DB::getDriverName() !== 'pgsql') {
                Schema::table('orders', fn (Blueprint $table) => $table->dropColumn($column));
            } else {
                $this->locked(fn () => DB::statement("ALTER TABLE orders DROP COLUMN IF EXISTS \"{$column}\""));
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
