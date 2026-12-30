<?php

namespace App\Domain\Fleet\Enums;

use App\Domain\Courier\Enums\DeliveryState;
use App\Domain\Courier\Models\Delivery;

/**
 * What a RIZQIM courier has to do with a delivery (fleet_assignments.state): the delivery's own state, said in the few words
 * the platform needs to find it. The delivery itself is the store's row and says the rest.
 */
enum FleetAssignmentState: string
{
    case OFFERED = 'offered';
    case ACCEPTED = 'accepted';
    /** The food is with the courier: taken, at the customer, or failed and not brought back yet */
    case CARRYING = 'carrying';
    /** Cancelled with the food still out: it is to be brought back */
    case RETURNING = 'returning';
    case DELIVERED = 'delivered';
    /** Failed, and the food is back at the store */
    case RETURNED = 'returned';
    case CANCELED = 'canceled';
    /** Taken back before the pickup: declined, run out, released by the store or by RIZQIM */
    case RELEASED = 'released';

    /**
     * The states that keep the courier: one row in them per courier and per delivery (partial unique indexes).
     *
     * @return list<string>
     */
    public static function live(): array
    {
        return [self::OFFERED->value, self::ACCEPTED->value, self::CARRYING->value, self::RETURNING->value];
    }

    /**
     * The food is with the courier.
     *
     * @return list<string>
     */
    public static function food(): array
    {
        return [self::CARRYING->value, self::RETURNING->value];
    }

    public function isLive(): bool
    {
        return in_array($this->value, self::live(), true);
    }

    /** Not picked up yet: it can still be taken back. */
    public function isBeforePickup(): bool
    {
        return $this === self::OFFERED || $this === self::ACCEPTED;
    }

    public static function of(Delivery $delivery): self
    {
        return match ($delivery->state) {
            DeliveryState::OFFERED => self::OFFERED,
            DeliveryState::ACCEPTED => self::ACCEPTED,
            DeliveryState::PICKED_UP, DeliveryState::AT_CUSTOMER => self::CARRYING,
            DeliveryState::FAILED => $delivery->returned_at === null ? self::CARRYING : self::RETURNED,
            DeliveryState::DELIVERED => self::DELIVERED,
            DeliveryState::CANCELED => $delivery->return_pending ? self::RETURNING : self::CANCELED,
            DeliveryState::RELEASED => self::RELEASED,
        };
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
