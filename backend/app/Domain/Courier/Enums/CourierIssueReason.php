<?php

namespace App\Domain\Courier\Enums;

/**
 * Phase 7 (5.2, 5.3): why a row of courier_sync_issues was opened (`reason`; its `type` is the op that raised it, a
 * CourierOpType). Each reason allows its own decisions (POST /dispatch/issues/{uuid}/resolve; any other is 422
 * `decision_not_allowed`). K2 adds `over_limit` and `lost_delivered`.
 */
enum CourierIssueReason: string
{
    /** A queued op older than 72 hours: the order is still open */
    case TOO_OLD = 'too_old';
    /** An op of the courier the delivery was taken from (reassigned while offline): the order is still open */
    case NOT_ASSIGNED = 'not_assigned';
    /** An op that arrived after the order was cancelled (it never leaves `canceled`); K2: the cash may be in hand */
    case ORDER_CANCELED = 'order_canceled';
    /** An online order that was never paid was delivered: nothing is booked */
    case UNPAID_ONLINE = 'unpaid_online';
    /** A wrong code, or none, sent offline in code mode: delivered and disputed (Z5) */
    case CODE_MISMATCH = 'code_mismatch';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /**
     * @return list<CourierIssueDecision>
     */
    public function decisions(): array
    {
        return match ($this) {
            self::TOO_OLD, self::NOT_ASSIGNED => [CourierIssueDecision::MARK_DELIVERED, CourierIssueDecision::DISMISS],
            self::ORDER_CANCELED => [CourierIssueDecision::CASH_KEPT, CourierIssueDecision::CASH_RETURNED, CourierIssueDecision::DISMISS],
            self::UNPAID_ONLINE, self::CODE_MISMATCH => [CourierIssueDecision::DISMISS],
        };
    }
}
