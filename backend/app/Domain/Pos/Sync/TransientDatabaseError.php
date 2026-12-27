<?php

namespace App\Domain\Pos\Sync;

use Illuminate\Database\DetectsConcurrencyErrors;
use Illuminate\Database\DetectsLostConnections;
use Illuminate\Database\QueryException;
use PDOException;
use Throwable;

/**
 * Review P3-35: whether a failure is the database's for the moment (a deadlock, a serialization failure, a lock that
 * timed out, a lost connection) — the offline operation stays in the till's queue and comes again — rather than the
 * operation's own content, which would fail the same way every time.
 */
final class TransientDatabaseError
{
    use DetectsConcurrencyErrors;
    use DetectsLostConnections;

    /** SQLSTATE classes and codes that pass: connection exceptions, lock not available, query cancelled, admin shutdown */
    private const STATES = ['08', '40', '55P03', '57014', '57P01', '57P02', '57P03', 'HYT00'];

    /** The unique index of orders.short_code (every store's orders). */
    public const SHORT_CODE_INDEX = 'orders_short_code_unique';

    public static function is(Throwable $e): bool
    {
        return (new self())->check($e);
    }

    private function check(Throwable $e): bool
    {
        if (!$e instanceof QueryException && !$e instanceof PDOException) {
            return false;
        }
        if ($this->causedByLostConnection($e) || $this->causedByConcurrencyError($e)) {
            return true;
        }
        // Wave X (au1 F2): two orders drew the same short code at the same moment (Order::drawShortCode checks the
        // code is free, the unique index decides): the next attempt draws another, so the operation comes again
        // instead of being rejected for good with the sale it opens
        if (self::shortCodeCollision($e)) {
            return true;
        }

        $state = (string) ($e->errorInfo[0] ?? $e->getCode());
        foreach (self::STATES as $prefix) {
            if (str_starts_with($state, $prefix)) {
                return true;
            }
        }

        return false;
    }

    /** A unique violation (23505) of the orders' short_code index, and of nothing else. */
    public static function shortCodeCollision(Throwable $e): bool
    {
        $state = $e instanceof QueryException || $e instanceof PDOException ? (string) ($e->errorInfo[0] ?? $e->getCode()) : '';

        return $state === '23505' && str_contains($e->getMessage(), self::SHORT_CODE_INDEX);
    }
}
