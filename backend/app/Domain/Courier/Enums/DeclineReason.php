<?php

namespace App\Domain\Courier\Enums;

/**
 * Phase 7: why a courier declined an offer (delivery_declines.reason). choices() are the ones the courier picks from
 * (`settings.decline_reasons` of GET /courier/me, the body of POST /courier/deliveries/{uuid}/decline); the app holds
 * their texts (uz/ru/en). NO_ANSWER is the system's: the offer ran out unanswered (ExpireDeliveryOffers writes it),
 * so that the dispatcher does not offer the order to the same silent courier again.
 */
enum DeclineReason: string
{
    case TOO_FAR = 'too_far';
    case TOO_MANY_ORDERS = 'too_many_orders';
    case VEHICLE_PROBLEM = 'vehicle_problem';
    case PERSONAL = 'personal';
    case OTHER = 'other';
    case NO_ANSWER = 'no_answer';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /**
     * What a courier may answer: every reason but the system's own.
     *
     * @return list<self>
     */
    public static function choices(): array
    {
        return [self::TOO_FAR, self::TOO_MANY_ORDERS, self::VEHICLE_PROBLEM, self::PERSONAL, self::OTHER];
    }
}
