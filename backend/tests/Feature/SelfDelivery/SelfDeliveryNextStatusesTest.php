<?php

namespace Tests\Feature\SelfDelivery;

use App\Features\Features;
use Laravel\Pennant\Feature;
use Tests\Feature\Partner\NextStatusesTest;

/** The same matrix in a store with `self_delivery`: the buttons offered and what the status route takes stay one thing. */
class SelfDeliveryNextStatusesTest extends NextStatusesTest
{
    protected function setUp(): void
    {
        parent::setUp();
        Feature::for($this->store)->activate(Features::SELF_DELIVERY);
    }
}
