<?php

namespace App\Services\Idempotency;

use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Phase 9, C0-S2: the client was told that nothing was done with this Idempotency-Key (IdempotencyService::attemptOf),
 * so nothing ever is: a request with it, late or still running, is refused. 409, `data.reason` = REASON; the client
 * sends the action again with a new key.
 */
final class AttemptAbandonedException extends ConflictHttpException
{
    public const REASON = 'attempt_abandoned';

    public const MESSAGE = 'Bu urinish yopilgan, buyurtma joylanmadi. Qayta bosing.';

    public function __construct()
    {
        parent::__construct(self::MESSAGE);
    }
}
