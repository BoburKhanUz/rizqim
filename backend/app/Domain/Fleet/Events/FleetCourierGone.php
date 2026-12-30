<?php

namespace App\Domain\Fleet\Events;

use App\Domain\Courier\Enums\DeliveryEventType;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

/**
 * An order is without its RIZQIM courier again, before the pickup: they declined, let the offer run out, or fell out ($accepted).
 * For whoever looks for the next one (or gives it to the store). Not sent when the store took the order itself. Ids only.
 */
class FleetCourierGone implements ShouldDispatchAfterCommit
{
    public function __construct(
        public readonly int $storeId,
        public readonly int $orderId,
        public readonly string $deliveryUuid,
        public readonly int $courierId,
        public readonly DeliveryEventType $cause,
        public readonly bool $accepted,
    ) {}
}
