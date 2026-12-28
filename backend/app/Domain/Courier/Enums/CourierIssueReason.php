<?php

namespace App\Domain\Courier\Enums;

/**
 * Phase 7 (5.2, 5.3): why a row of courier_sync_issues was opened (`reason`; its `type` is the op that raised it, a
 * CourierOpType). Each reason allows its own decisions (POST /dispatch/issues/{uuid}/resolve; any other is 422
 * `decision_not_allowed`). The last three are K2's (the courier's cash): the book opens them itself, with no op behind
 * them (`type` is then the step they are about: picked_up for `over_limit`, delivered for `cash_unsettled`).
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
    /** K2: food left the store (offline, or in a step nobody told us of) with the courier above their cash limit */
    case OVER_LIMIT = 'over_limit';
    /**
     * K2: the order ended, or was taken from the courier who had the food, while the courier app was off: a person says what became of
     * it. `cash_kept` only where the order ended so (StaffIssues::decisions)
     */
    case CASH_UNSETTLED = 'cash_unsettled';
    /** K2: the food was written off as lost, and the courier's `delivered` came after it */
    case LOST_THEN_DELIVERED = 'lost_then_delivered';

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
            self::UNPAID_ONLINE, self::CODE_MISMATCH, self::OVER_LIMIT => [CourierIssueDecision::DISMISS],
            self::CASH_UNSETTLED => [CourierIssueDecision::CASH_KEPT, CourierIssueDecision::CASH_SETTLED],
            self::LOST_THEN_DELIVERED => [CourierIssueDecision::DISMISS, CourierIssueDecision::CASH_KEPT],
        };
    }
}
