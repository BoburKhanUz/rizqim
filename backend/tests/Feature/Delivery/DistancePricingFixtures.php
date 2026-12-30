<?php

namespace Tests\Feature\Delivery;

use App\Domain\Delivery\DeliveryPricingMode;
use App\Features\Features;
use App\Models\Branch;
use App\Models\BranchDeliveryTariff;
use App\Models\Store;
use Laravel\Pennant\Feature;

trait DistancePricingFixtures
{
    protected function distanceFlag(bool $on = true, ?Store $store = null): void
    {
        $on ? Feature::for($store ?? $this->store)->activate(Features::DELIVERY_BY_DISTANCE) : Feature::for($store ?? $this->store)->deactivate(Features::DELIVERY_BY_DISTANCE);
    }

    protected function choose(?DeliveryPricingMode $mode, ?Store $store = null): void
    {
        ($store ?? $this->store)->forceFill(['delivery_pricing_mode' => $mode?->value])->save();
    }

    protected function tariff(?Branch $branch = null, array $numbers = []): BranchDeliveryTariff
    {
        $branch ??= $this->branch;

        return BranchDeliveryTariff::create($numbers + [
            'store_id' => $branch->store_id, 'branch_id' => $branch->id,
            'version' => 1 + (int) BranchDeliveryTariff::query()->where('branch_id', $branch->id)->max('version'),
            'base_fee' => 8000, 'included_km' => 2, 'per_km_fee' => 1500, 'max_fee' => 30000,
        ]);
    }

    /** The store prices by the kilometre: flag, choice, and the numbers of the main branch. */
    protected function byDistance(array $numbers = []): BranchDeliveryTariff
    {
        $this->distanceFlag();
        $this->choose(DeliveryPricingMode::DISTANCE);

        return $this->tariff(null, $numbers);
    }
}
