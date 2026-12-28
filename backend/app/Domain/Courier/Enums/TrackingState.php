<?php

namespace App\Domain\Courier\Enums;

/**
 * Phase 7, K3 (docs/PHASE7_PLAN.md 7.3): `state` of GET /orders/{uuid}/tracking, what the customer is told about their courier.
 * `position` is there for DELIVERING and ARRIVED only.
 */
enum TrackingState: string
{
    /** Nothing to follow: no delivery of the courier app (its flag off, a pickup order, a courier who is not tracked) */
    case UNAVAILABLE = 'unavailable';
    /** Nobody has the food on the road: not picked up, being handed to another courier, or failed at the door and the store decides. It may leave (again): go on asking */
    case WAITING = 'waiting';
    /** On the way to this customer next */
    case DELIVERING = 'delivering';
    /** On the way, but to somebody else first: where the courier is would show another customer's address */
    case DELIVERING_OTHER = 'delivering_other';
    /** On the way to this customer, and the phone has said nothing for `courier.gps.tracking.visible_s` */
    case NO_SIGNAL = 'no_signal';
    /** At the door */
    case ARRIVED = 'arrived';
    /** The order is delivered or cancelled: nobody to follow any more. Stop asking */
    case FINISHED = 'finished';
}
