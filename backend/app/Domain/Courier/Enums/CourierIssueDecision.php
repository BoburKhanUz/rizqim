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
    /** The same, and the money went back to the customer (K2: the courier holds nothing of the order any more, no entry) */
    case CASH_RETURNED = 'cash_returned';
    /** K2: the courier settled with the store outside the system: they hold nothing of the order any more, no entry */
    case CASH_SETTLED = 'cash_settled';

    /** Says what became of a courier's cash: once the cash is kept (CourierCashBook::active) it needs courier_cash.manage. */
    public function isAboutCash(): bool
    {
        return in_array($this, [self::CASH_KEPT, self::CASH_RETURNED, self::CASH_SETTLED], true);
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
