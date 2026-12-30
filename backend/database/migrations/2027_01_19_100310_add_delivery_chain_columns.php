<?php

use App\Support\ConcurrentIndex;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    // Each step under a short lock of its own; the check is validated and the indexes are built without blocking a write
    public $withinTransaction = false;

    private const LOCK_RETRY_SECONDS = 60;

    private const COLUMNS = ['current_provider' => 'varchar(16)', 'provider_reason' => 'varchar(16)', 'search_ends_at' => 'timestamp(0)', 'pickup_due_at' => 'timestamp(0)'];

    /**
     * Who is to bring the order of a store that chose RIZQIM (App\Domain\Fleet\Chain\DeliveryChain):
     *
     * - current_provider: whose turn it is, `rizqim`, then `store`. Null: nobody was looked for (every other order).
     * - provider_reason: why the turn went to the store.
     * - search_ends_at: until when a courier is looked for.
     * - pickup_due_at: when a courier who has accepted is too late.
     *
     * No default and no backfill; the code before this never reads them. The two partial indexes are what `fleet:tick` asks.
     */
    public function up(): void
    {
        $this->locked(function () {
            foreach (self::COLUMNS as $column => $type) {
                DB::statement("ALTER TABLE deliveries ADD COLUMN IF NOT EXISTS {$column} {$type}");
            }
            DB::statement('ALTER TABLE deliveries DROP CONSTRAINT IF EXISTS deliveries_provider_reason_check');
            DB::statement('ALTER TABLE deliveries ADD CONSTRAINT deliveries_provider_reason_check CHECK (provider_reason IS NULL OR current_provider IS NOT NULL) NOT VALID');
        });
        $this->locked(fn () => DB::statement('ALTER TABLE deliveries VALIDATE CONSTRAINT deliveries_provider_reason_check'));
        ConcurrentIndex::create('deliveries_searching_index', 'deliveries', ['id'], "current_provider = 'rizqim' AND state = 'released'");
        ConcurrentIndex::create('deliveries_pickup_due_index', 'deliveries', ['pickup_due_at'], 'pickup_due_at IS NOT NULL');
    }

    public function down(): void
    {
        $this->locked(function () {
            foreach (array_keys(self::COLUMNS) as $column) {
                DB::statement("ALTER TABLE deliveries DROP COLUMN IF EXISTS {$column}");
            }
        });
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
