<?php

namespace App\Domain\Courier\Enums;

/**
 * Phase 7 (7.2): the answer to one op of POST /courier/sync. courier_ops.status holds the first three; a `retry`
 * is never stored.
 */
enum CourierSyncStatus: string
{
    case APPLIED = 'applied';
    /** Already done (by this op_id or by another client): reads as done */
    case DUPLICATE = 'duplicate';
    /** Final for this op_id */
    case REJECTED = 'rejected';
    /** A passing failure (a lock wait): send the same op_id again */
    case RETRY = 'retry';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
