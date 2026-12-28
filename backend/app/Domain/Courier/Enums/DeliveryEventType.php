<?php

namespace App\Domain\Courier\Enums;

/**
 * Phase 7: the vocabulary of delivery_events.type, the journal of a delivery (5.2). The numbers are the moves of the
 * table in 5.2. The column carries no CHECK: a later wave adds its own types here.
 */
enum DeliveryEventType: string
{
    /** 1: offered to a courier (also the next courier after a decline or an expiry) */
    case OFFERED = 'offered';
    /** 2: assigned without an offer (assign mode, or a courier off shift) */
    case ASSIGNED = 'assigned';
    /** 3 */
    case ACCEPTED = 'accepted';
    /** 4: the courier declined (delivery_declines holds the reason) */
    case DECLINED = 'declined';
    /** 4: the offer ran out (ExpireDeliveryOffers) */
    case OFFER_EXPIRED = 'offer_expired';
    /** 4: taken off the courier with nobody next (staff, shift end, three declines) */
    case RELEASED = 'released';
    /** 5, and 13 confirmed by the new courier (`payload.handover: true`); `payload.filled: true` for a skipped step */
    case PICKED_UP = 'picked_up';
    /** 6; after the end of the delivery it is only journalled (`payload.late: true`) */
    case ARRIVED = 'arrived';
    /** 7 */
    case DELIVERED = 'delivered';
    /** A wrong confirmation code, online (`payload.attempts_left`) */
    case CODE_REJECTED = 'code_rejected';
    /** 8 */
    case FAILED = 'failed';
    /** 9: staff sent the courier again (resolve-failure, retry) */
    case RETRIED = 'retried';
    /** 10 and 12: the courier says the food is back at the store */
    case RETURNED = 'returned';
    /** 12 and 5.4: staff took the food back (`payload.result`: received | lost) */
    case RETURN_CONFIRMED = 'return_confirmed';
    /** 11 */
    case CANCELED = 'canceled';
    /** 13: handed to another courier (`payload.from`, `payload.to`: user ids; `payload.on_the_way`) */
    case REASSIGNED = 'reassigned';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
