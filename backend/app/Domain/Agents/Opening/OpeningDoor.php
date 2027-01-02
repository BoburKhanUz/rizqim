<?php

namespace App\Domain\Agents\Opening;

use App\Domain\Agents\Agents;
use App\Domain\Agents\Enums\AgentPlaceStep;
use App\Domain\Agents\Models\AgentPlace;
use App\Enums\StoreStatus;
use App\Models\Store;

/**
 * What the test order before an opening may do and no other: be placed in a restaurant that is still hidden, for pickup and for
 * cash even where the owner has switched these off (nobody fetches it and nobody pays). An argument of
 * CreateOrderAction::execute(), made by OpeningTest alone (OpeningTestTest holds it): no request, whatever it carries, becomes one.
 * Everything else a checkout asks, a test order is asked too.
 */
final readonly class OpeningDoor
{
    /** @param  AgentPlace  $place  locked by the caller */
    public function __construct(private AgentPlace $place) {}

    /** Of this one restaurant, and only while the office has approved it and nobody has opened or stopped it. */
    public function opens(Store $store): bool
    {
        return Agents::enabled() && $this->place->step() === AgentPlaceStep::APPROVED && $this->place->application?->store_id === (int) $store->id && $store->status === StoreStatus::PENDING;
    }
}
