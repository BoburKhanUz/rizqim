<?php

namespace App\Domain\Courier\Enums;

/**
 * Phase 7 (K1-S2): what a remembered Telegram message of an order is (telegram_order_messages.kind).
 */
enum TelegramOrderMessageKind: string
{
    /** The card a courier got with the customer's name, phone and address: edited when the order ends */
    case COURIER_CARD = 'courier_card';
    /** K2 (K2-S5), to whoever manages the couriers' cash: a courier must pay before they take the order */
    case CASH_DUE = 'cash_due';
    /** The order is off the courier, and the store owes them what they paid for it */
    case CASH_OWED = 'cash_owed';
    /** The issues of the couriers' cash (CourierIssueReason) */
    case OVER_LIMIT = 'over_limit';
    case CASH_UNSETTLED = 'cash_unsettled';
    case LOST_DELIVERED = 'lost_delivered';

    /** The notice of an issue about cash; null: the issue is not about cash (StaffNotices tells it). */
    public static function ofIssue(CourierIssueReason $reason): ?self
    {
        return match ($reason) {
            CourierIssueReason::OVER_LIMIT => self::OVER_LIMIT,
            CourierIssueReason::CASH_UNSETTLED => self::CASH_UNSETTLED,
            CourierIssueReason::LOST_THEN_DELIVERED => self::LOST_DELIVERED,
            default => null,
        };
    }

    /** The reason of the issue this notice is about; null: it is about none. */
    public function issue(): ?CourierIssueReason
    {
        return match ($this) {
            self::OVER_LIMIT => CourierIssueReason::OVER_LIMIT,
            self::CASH_UNSETTLED => CourierIssueReason::CASH_UNSETTLED,
            self::LOST_DELIVERED => CourierIssueReason::LOST_THEN_DELIVERED,
            default => null,
        };
    }

    /**
     * Every notice about the couriers' cash.
     *
     * @return list<string>
     */
    public static function cash(): array
    {
        return array_values(array_diff(self::values(), [self::COURIER_CARD->value]));
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
