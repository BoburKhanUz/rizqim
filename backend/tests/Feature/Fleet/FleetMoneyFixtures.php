<?php

namespace Tests\Feature\Fleet;

use App\Domain\Fleet\FleetZones;
use App\Domain\Fleet\Models\FleetTariff;
use App\Domain\Fleet\Models\FleetZone;
use App\Features\Features;
use App\Models\Store;
use Laravel\Pennant\Feature;

/** RIZQIM's couriers: the switch, a zone with prices and a store that chose them. The numbers are the test's own. */
trait FleetMoneyFixtures
{
    protected function fleet(bool $on = true): void
    {
        config(['fleet.enabled' => $on]);
    }

    protected function zone(float $lat = 41.311081, float $lng = 69.240562, int $radius = 2000): FleetZone
    {
        return app(FleetZones::class)->save(['name' => 'Markaz', 'center_lat' => $lat, 'center_lng' => $lng, 'radius_m' => $radius]);
    }

    protected function fleetTariff(FleetZone $zone, array $numbers = []): FleetTariff
    {
        return app(FleetZones::class)->saveTariff($zone, $numbers + ['base_fee' => 12000, 'included_km' => 2, 'per_km_fee' => 2000, 'max_fee' => 30000]);
    }

    /** The store's branches are in an open zone with a tariff, and its owner chose RIZQIM. */
    protected function byRizqim(array $numbers = [], ?Store $store = null): FleetZone
    {
        $this->fleet();
        Feature::for($store ?? $this->store)->activate(Features::SELF_DELIVERY);
        $zone = $this->zone();
        $this->fleetTariff($zone, $numbers);
        ($store ?? $this->store)->forceFill(['delivery_by' => 'rizqim'])->save();

        return app(FleetZones::class)->setOpen($zone, true);
    }
}
