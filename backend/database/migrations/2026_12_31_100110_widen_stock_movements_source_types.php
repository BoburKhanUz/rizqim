<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    // Every step takes its lock in a short transaction of its own (locked())
    public $withinTransaction = false;

    private const LOCK_RETRY_SECONDS = 60;

    private const NAME = 'stock_movements_source_type_check';

    // The two new sources each carry one kind: a count's rows are `adjust`, a write-off's (and its void's) `waste`
    private const WIDE = "source_type IN ('order_item', 'menu_batch', 'receipt', 'count', 'writeoff')"
        . " AND (source_type <> 'count' OR kind = 'adjust') AND (source_type <> 'writeoff' OR kind = 'waste')";

    private const NARROW = "source_type IN ('order_item', 'menu_batch', 'receipt')";

    private ?float $retryUntil = null;

    /**
     * Wave A3 (nazorat, design 2.3): the stock ledger accepts two more sources: `count` (the `adjust` rows of a
     * posted stock count) and `writeoff` (the `waste` rows of a manual write-off). No new kind: `adjust` and `waste`
     * passed the kind CHECK since A2. The same CHECK pairs each new source with its kind (count: `adjust`, writeoff:
     * `waste`), so no other kind can be written under a count's or a write-off's name.
     *
     * The CHECK is swapped without a long lock: the wider one is added NOT VALID (a brief lock, no scan), validated
     * (a scan under a lock that lets reads and writes go on), then the old one is dropped and the new one takes its
     * name. Every existing row passes the wider list. Each step waits for its lock at most half of deadlock_timeout
     * and is tried again; a step already done is skipped, so the migration can be run again after an interruption.
     * PostgreSQL only: the CHECK does not exist on another driver.
     */
    public function up(): void
    {
        // The marker is the pairing: a database that holds the wide list without it is swapped again
        $this->swap(self::WIDE, 'adjust');
    }

    /** Fails while a `count` or `writeoff` row exists: the ledger is append-only, such rows are not removed here. */
    public function down(): void
    {
        $this->swap(self::NARROW, null);
    }

    /**
     * @param  string|null  $marker  a value only the wanted CHECK accepts (null: the wanted one is the narrow list)
     */
    private function swap(string $expression, ?string $marker): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }
        $next = self::NAME . '2';
        $current = $this->definition(self::NAME);
        $done = $current !== null && ($marker === null ? !str_contains($current, "'count'") : str_contains($current, "'{$marker}'"));
        if ($done && $this->definition($next) === null) {
            return;
        }

        if (!$done) {
            // A leftover of an interrupted run may be of either list: made again
            $this->locked(function () use ($next, $expression) {
                DB::statement("ALTER TABLE stock_movements DROP CONSTRAINT IF EXISTS {$next}");
                DB::statement("ALTER TABLE stock_movements ADD CONSTRAINT {$next} CHECK ({$expression}) NOT VALID");
            });
            $this->locked(fn () => DB::statement("ALTER TABLE stock_movements VALIDATE CONSTRAINT {$next}"));
            $this->locked(function () use ($next) {
                DB::statement('ALTER TABLE stock_movements DROP CONSTRAINT IF EXISTS ' . self::NAME);
                DB::statement("ALTER TABLE stock_movements RENAME CONSTRAINT {$next} TO " . self::NAME);
            });

            return;
        }

        // Both exist and the named one is already the wanted one: a leftover of an interrupted run
        $this->locked(fn () => DB::statement("ALTER TABLE stock_movements DROP CONSTRAINT IF EXISTS {$next}"));
    }

    private function definition(string $name): ?string
    {
        $definition = DB::scalar("SELECT pg_get_constraintdef(oid) FROM pg_constraint WHERE conrelid = 'stock_movements'::regclass AND conname = ?", [$name]);

        return $definition === null ? null : (string) $definition;
    }

    /**
     * $step in a transaction of its own, waiting at most half of deadlock_timeout (at most 500 ms) for its lock; a
     * lock timeout (55P03) is tried again after a pause, for LOCK_RETRY_SECONDS in all, then it fails the migration.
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
