<?php

namespace App\Support;

use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use WeakMap;

/**
 * So many seconds for database work that may be left undone. What runs inside run() is cut off when they are used up: the next
 * statement is not started (TimeBudgetSpent), and one that is running inside a transaction is ended by PostgreSQL, whose
 * statement_timeout is never longer than what is left (a shorter one stays). Only the time inside run() counts, over all calls.
 *
 * The caller catches it and goes on without; a transaction opened inside run() is rolled back on the way out. The timeout of a
 * transaction that was open before is put back.
 */
final class TimeBudget
{
    private static ?self $running = null;

    /** @var WeakMap<Connection, true>|null the connections that ask before each statement */
    private static ?WeakMap $asking = null;

    private float $left;

    private float $startedAt = 0.0;

    public function __construct(float $seconds)
    {
        $this->left = max(0.0, $seconds);
    }

    /**
     * @template T
     *
     * @param  \Closure(): T  $work
     * @return T
     *
     * @throws TimeBudgetSpent
     */
    public function run(\Closure $work): mixed
    {
        if ($this->left <= 0) {
            throw new TimeBudgetSpent();
        }
        $connection = DB::connection();
        self::$asking ??= new WeakMap();
        if (!isset(self::$asking[$connection])) {
            self::$asking[$connection] = true;
            $connection->beforeExecuting(static fn (string $query, array $bindings, Connection $on) => self::$running?->allow($on));
        }
        $open = $connection->transactionLevel() > 0 && $connection->getDriverName() === 'pgsql';
        $timeout = $open ? (string) $connection->selectOne("select current_setting('statement_timeout') as v")->v : '';
        $outer = self::$running;
        self::$running = $this;
        $this->startedAt = microtime(true);

        try {
            return $work();
        } finally {
            $this->left -= microtime(true) - $this->startedAt;
            self::$running = $outer;
            if ($open) {
                rescue(fn () => $connection->selectOne("select set_config('statement_timeout', ?, true)", [$timeout]), report: false);
            }
        }
    }

    private function allow(Connection $connection): void
    {
        $left = (int) (1000 * ($this->left - (microtime(true) - $this->startedAt)));
        if ($left <= 0) {
            throw new TimeBudgetSpent();
        }
        if ($connection->transactionLevel() > 0 && $connection->getDriverName() === 'pgsql') {
            // By the PDO itself: this is asked before every statement of the connection. 0 is no limit at all
            $connection->getPdo()->exec("select set_config('statement_timeout', case when 1000 * extract(epoch from current_setting('statement_timeout')::interval) between 1 and {$left} "
                . "then current_setting('statement_timeout') else '{$left}' end, true)");
        }
    }
}
