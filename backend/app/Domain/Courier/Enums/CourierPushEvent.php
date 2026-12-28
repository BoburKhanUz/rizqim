<?php

namespace App\Domain\Courier\Enums;

/**
 * Phase 7 (7.4): `data.event` of a push to the courier app (`data.type` is always TYPE). The notification text names
 * the order code and the branch only, never the customer. K3: location_lost.
 */
enum CourierPushEvent: string
{
    public const TYPE = 'courier_tasks';

    /** The Android channel with the ringtone (a new sound is a new channel id) */
    public const OFFERS_CHANNEL = 'courier_offers_v1';

    public const ORDERS_CHANNEL = 'orders';

    /** `delivery_uuid`, `order_uuid`, `expires_at`; sent again at half time while the offer is open */
    case OFFER = 'offer';
    /** `delivery_uuid`, `order_uuid` */
    case ASSIGNED = 'assigned';
    /** `delivery_uuid` */
    case RELEASED = 'released';
    case CANCELED = 'canceled';
    case REASSIGNED = 'reassigned';
    /** The order was cancelled while the food is with the courier */
    case RETURN_FOOD = 'return_food';
    case SHIFT_ENDED = 'shift_ended';
    case SESSION_REVOKED = 'session_revoked';
    /** K2: the store counted the courier's cash. `amount` what was counted, `balance` what they owe after it (decimal strings) */
    case CASH_RECEIVED = 'cash_received';
    /** K2: the store gave the courier cash back. The same keys */
    case CASH_PAID_OUT = 'cash_paid_out';
    /** K3: the phone went silent during a shift. No key: a tap opens the app, which starts the tracking again */
    case LOCATION_LOST = 'location_lost';

    public function channel(): string
    {
        return match ($this) {
            self::OFFER, self::ASSIGNED => self::OFFERS_CHANNEL,
            default => self::ORDERS_CHANNEL,
        };
    }

    /** Seconds FCM keeps the push for a phone that is offline; null: what is left of the offer. */
    public function ttl(): ?int
    {
        return match ($this) {
            self::OFFER => null,
            self::ASSIGNED, self::RELEASED, self::CANCELED, self::REASSIGNED, self::RETURN_FOOD => 600,
            self::SHIFT_ENDED, self::SESSION_REVOKED, self::LOCATION_LOST => 300,
            self::CASH_RECEIVED, self::CASH_PAID_OUT => 3600,
        };
    }

    /**
     * The keys of `data` besides `type` and `event`.
     *
     * @return list<string>
     */
    public function keys(): array
    {
        return match ($this) {
            self::OFFER => ['delivery_uuid', 'order_uuid', 'expires_at'],
            self::ASSIGNED => ['delivery_uuid', 'order_uuid'],
            self::RELEASED, self::CANCELED, self::REASSIGNED, self::RETURN_FOOD => ['delivery_uuid'],
            self::SHIFT_ENDED, self::SESSION_REVOKED, self::LOCATION_LOST => [],
            self::CASH_RECEIVED, self::CASH_PAID_OUT => ['amount', 'balance'],
        };
    }
}
