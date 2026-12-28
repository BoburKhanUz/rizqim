<?php

namespace App\Domain\Courier\Enums;

/**
 * Phase 7 (docs/PHASE7_PLAN.md 5.2): the state of a `deliveries` row. orders.status keeps its own vocabulary; the
 * table of 5.2 maps one to the other. `delivered` and `canceled` are final; a `released` row is reused by the next
 * assignment of its order. (`at_store` is reserved for 7B and is not a state of 7A.)
 */
enum DeliveryState: string
{
    case OFFERED = 'offered';
    case ACCEPTED = 'accepted';
    case PICKED_UP = 'picked_up';
    case AT_CUSTOMER = 'at_customer';
    case FAILED = 'failed';
    case DELIVERED = 'delivered';
    case CANCELED = 'canceled';
    case RELEASED = 'released';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /** `delivered` and `canceled`: the delivery never moves again (a `return_pending` flag may still clear). */
    public function isFinal(): bool
    {
        return $this === self::DELIVERED || $this === self::CANCELED;
    }

    /** Before the pickup: the courier can still decline, be released or be replaced without a hand-over. */
    public function isBeforePickup(): bool
    {
        return $this === self::OFFERED || $this === self::ACCEPTED;
    }

    /** The food left the store with the courier: picked up, at the door, or failed (5.2 move 13: a hand-over on the way). */
    public function hasLeftStore(): bool
    {
        return $this === self::PICKED_UP || $this === self::AT_CUSTOMER || $this === self::FAILED;
    }

    /**
     * "On the way" (5.2), the one definition that keeps a shift from ending: picked up, at the customer, or failed
     * and not brought back yet. A cancelled delivery never keeps a shift open.
     */
    public function isOnTheWay(bool $returned): bool
    {
        return $this === self::PICKED_UP || $this === self::AT_CUSTOMER || ($this === self::FAILED && !$returned);
    }

    /**
     * The states of GET /courier/deliveries?scope=active: everything that is not final and not released. A cancelled
     * delivery whose food is still out (`return_pending`) is active as well: Delivery::scopeActive adds it.
     *
     * @return list<self>
     */
    public static function active(): array
    {
        return [self::OFFERED, self::ACCEPTED, self::PICKED_UP, self::AT_CUSTOMER, self::FAILED];
    }
}
