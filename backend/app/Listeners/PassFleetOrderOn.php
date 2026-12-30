<?php

namespace App\Listeners;

use App\Domain\Fleet\Chain\DeliveryChain;
use App\Domain\Fleet\Events\FleetCourierGone;

/** An order that lost its RIZQIM courier before the pickup goes to the next one, or to its store. What fails here `fleet:tick` does. */
class PassFleetOrderOn
{
    public function __construct(private readonly DeliveryChain $chain) {}

    public function handle(FleetCourierGone $event): void
    {
        rescue(fn () => $this->chain->gone($event));
    }
}
