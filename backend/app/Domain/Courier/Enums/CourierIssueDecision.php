<?php

namespace App\Domain\Courier\Enums;

/**
 * Phase 7 (5.2, 7.3): what staff decide about a sync issue (POST /dispatch/issues/{uuid}/resolve).
 */
enum CourierIssueDecision: string
{
    /** The order is still open: deliver it (an ordinary transition) */
    case MARK_DELIVERED = 'mark_delivered';
    case DISMISS = 'dismiss';
    /** A cancelled order was delivered and paid in cash: the store keeps the money */
    case CASH_KEPT = 'cash_kept';
    /** The same, and the money went back to the customer (K2: an adjustment) */
    case CASH_RETURNED = 'cash_returned';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
