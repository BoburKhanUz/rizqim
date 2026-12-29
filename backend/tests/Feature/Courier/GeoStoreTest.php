<?php

namespace Tests\Feature\Courier;

use App\Domain\Courier\Tracking\GeoStore;
use Tests\Support\ArrayGeo;
use Tests\Support\GeoStoreRules;
use Tests\TestCase;

/** The double the default suite tracks couriers with keeps the rules of the real store (Tests\Redis\CourierGeoRedisTest). */
class GeoStoreTest extends TestCase
{
    use GeoStoreRules;

    private ?ArrayGeo $store = null;

    protected function geo(): GeoStore
    {
        return $this->store ??= new ArrayGeo();
    }
}
