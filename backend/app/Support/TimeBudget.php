<?php

namespace App\Support;

use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use WeakMap;

/**
 * So many seconds for database work that may be left undone. What runs inside run() is cut off when they are used up: the next
 * statement is not started (TimeBudgetSpent), and one that is running inside a transaction is ended by PostgreSQL, whose
 * statement_timeout is never longer than what is left, give or take STEP_MS (a shorter one stays). Only the time inside run()
 * counts, over all calls.
 *
 * The caller catches it and goes on without; a transaction opened inside run() is rolled back on the way out. The timeout of a
 * transaction that was open before is put back.
 *
 * Only SET LOCAL, so nothing outlives the transaction (PgBouncer). The timeout is read once per transaction and remembered: no
 * statement of its own before each query, only when the time has become shorter by STEP_MS than what was set.
 */
final class TimeBudget
{
    /** The timeout is set again when what is left is this much shorter than it */
    private const STEP_MS = 250;

    private static ?self $running = null;

    /**
     * The connections that ask before each statement, with the timeout known to be in force (ms, 0: none) and the transaction
     * level it was read or set at; false: not known. A level that is left may have taken the timeout with it.
     *
     * @var WeakMap<Connection, array{ms: int, level: int}|false>|null
     */
    private static ?WeakMap $inForce = null;

    /** The statements of this class ask nobody */
    private static bool $setting = false;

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
        self::watch($connection);
        self::$inForce[$connection] = false;
        $before = self::limits($connection) ? self::read($connection) : null;
        $outer = self::$running;
        self::$running = $this;
        $this->startedAt = microtime(true);

        try {
            return $work();
        } finally {
            $this->left -= microtime(true) - $this->startedAt;
            self::$running = $outer;
            self::$inForce[$connection] = false;
            if ($before !== null && self::limits($connection)) {
                // An aborted transaction takes nothing any more, and its rollback puts the timeout back too
                rescue(fn () => self::set($connection, $before), report: false);
            }
        }
    }

    private static function watch(Connection $connection): void
    {
        self::$inForce ??= new WeakMap();
        if (isset(self::$inForce[$connection])) {
            return;
        }
        $connection->beforeStartingTransaction(static fn (Connection $on) => self::forgetLeftLevel($on));
        $connection->beforeExecuting(static function (string $query, array $bindings, Connection $on): void {
            if (self::$running === null || self::$setting) {
                return;
            }
            self::$running->allow($on);
            if (stripos($query, 'statement_timeout') !== false) {
                self::$inForce[$on] = false; // the work sets one of its own: read before the next statement
            }
        });
    }

    private function allow(Connection $connection): void
    {
        $left = (int) (1000 * ($this->left - (microtime(true) - $this->startedAt)));
        if ($left <= 0) {
            throw new TimeBudgetSpent();
        }
        if (!self::limits($connection)) {
            return;
        }
        self::forgetLeftLevel($connection);
        $known = self::$inForce[$connection];
        $now = $known === false ? self::read($connection) : $known['ms'];
        // 0 is no limit at all. One just read may be the caller's own: any that is longer than the time left is cut
        if ($now === 0 || $now > $left + ($known === false ? 0 : self::STEP_MS)) {
            self::set($connection, $left);
        }
    }

    /** Whether a timeout can be set: it lasts until the end of a transaction */
    private static function limits(Connection $connection): bool
    {
        return $connection->transactionLevel() > 0 && $connection->getDriverName() === 'pgsql';
    }

    private static function forgetLeftLevel(Connection $connection): void
    {
        $known = self::$inForce[$connection] ?? false;
        if ($known !== false && $known['level'] > $connection->transactionLevel()) {
            self::$inForce[$connection] = false;
        }
    }

    private static function read(Connection $connection): int
    {
        $ms = self::unasked(fn () => (string) $connection->selectOne("select (1000 * extract(epoch from current_setting('statement_timeout')::interval))::bigint as ms")->ms);
        if (preg_match('/^\d{1,10}$/D', $ms) !== 1) {
            throw new \UnexpectedValueException('statement_timeout is no number of milliseconds');
        }
        self::$inForce[$connection] = ['ms' => (int) $ms, 'level' => $connection->transactionLevel()];

        return (int) $ms;
    }

    private static function set(Connection $connection, int $ms): void
    {
        self::unasked(fn () => $connection->statement("SET LOCAL statement_timeout = {$ms}"));
        self::$inForce[$connection] = ['ms' => $ms, 'level' => $connection->transactionLevel()];
    }

    /**
     * @template T
     *
     * @param  \Closure(): T  $statement
     * @return T
     */
    private static function unasked(\Closure $statement): mixed
    {
        $outer = self::$setting;
        self::$setting = true;
        try {
            return $statement();
        } finally {
            self::$setting = $outer;
        }
    }
}
