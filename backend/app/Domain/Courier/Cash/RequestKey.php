<?php

namespace App\Domain\Courier\Cash;

/**
 * Phase 7, K2-S3: the one rule by which an action's key becomes `courier_cash_handovers.request_key` (64 characters, unique in
 * a store): the Idempotency-Key of the till and the Mini App, the id of a Telegram button. The same key anywhere is the same money.
 */
final class RequestKey
{
    public const LENGTH = 64;

    public static function of(string $key): string
    {
        return strlen($key) > self::LENGTH ? hash('sha256', $key) : $key;
    }
}
