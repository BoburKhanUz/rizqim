<?php

namespace App\Domain\Courier\Enums;

/**
 * Phase 7 (K1-S2): what a remembered Telegram message of an order is (telegram_order_messages.kind).
 */
enum TelegramOrderMessageKind: string
{
    /** The card a courier got with the customer's name, phone and address: edited when the order ends */
    case COURIER_CARD = 'courier_card';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
