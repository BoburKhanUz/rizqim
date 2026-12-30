<?php

namespace App\Domain\Delivery;

use App\Domain\Marketplace\BranchHours;
use App\Domain\Marketplace\GeoGrid;
use App\Domain\Marketplace\ListedBranches;
use App\Models\Branch;
use App\Models\BranchDeliveryTariff;
use App\Models\DeliveryZone;
use App\Models\Store;
use App\Support\Money;
use Carbon\CarbonInterface;

/**
 * Prices a delivery to a point from the store's zones (ZoneResolver) or, by the kilometre, from the tariff of the branch
 * that cooks (DistanceFee); which of them, DeliveryPricing says. GET /delivery/quote and checkout (CreateOrderAction,
 * P1-32) both go through it, so the quote and the order always agree.
 */
class DeliveryQuoter
{
    public function __construct(
        private readonly ZoneResolver $zones,
        private readonly DeliveryPricing $pricing,
        private readonly DistanceTariffs $tariffs,
    ) {}

    /**
     * With $branch (the customer chose one): the best zone that branch may serve, and that branch; refused when the
     * point is covered only by zones of other branches. By the kilometre the nearest open branch cooks whatever the
     * customer chose, as in a store with one fee. $mode: what DeliveryPricing::modeOf said, of a caller that has asked it.
     *
     * @throws DeliveryUnavailableException
     */
    public function quote(Store $store, float $lat, float $lng, Money|string|int|float|null $subtotal = null, ?CarbonInterface $at = null, ?Branch $branch = null, ?DeliveryPricingMode $mode = null): DeliveryQuote
    {
        if ($branch !== null && (int) $branch->store_id !== (int) $store->id) {
            // Another store's branch serves none of this store's zones
            throw DeliveryUnavailableException::branchOutsideZone();
        }

        // Before the zones: the zones of switched off branches catch nobody, and the address would be blamed
        if ($this->zones->isEveryBranchOff($store)) {
            throw DeliveryUnavailableException::storeClosed();
        }

        $mode ??= $this->pricing->modeOf($store);
        if ($mode === DeliveryPricingMode::SINGLE) {
            // The store's one fee: the clients know it, and price by it on this answer
            throw DeliveryUnavailableException::noZones();
        }
        if (!is_finite($lat) || !is_finite($lng)) {
            // No point at all (requests are checked at the door): never the price of 0 km
            throw DeliveryUnavailableException::outsideZone();
        }
        if ($mode === DeliveryPricingMode::DISTANCE) {
            return $this->byDistance($store, $lat, $lng, $subtotal, $at ?? now());
        }

        $zone = $this->zones->resolve($store, $lat, $lng, $branch?->id);
        if ($zone === null) {
            if ($branch !== null && $this->zones->resolve($store, $lat, $lng) !== null) {
                throw DeliveryUnavailableException::branchOutsideZone();
            }
            throw DeliveryUnavailableException::outsideZone();
        }

        $at ??= now();
        if ($branch !== null || $zone->branch_id !== null) {
            // The customer's branch, or the one the zone names: that one or nothing
            $branch ??= Branch::query()->where('store_id', $store->id)->find($zone->branch_id);
            if ($branch === null || !$this->zones->isBranchOpen($branch, $at, $store)) {
                throw DeliveryUnavailableException::branchClosed($branch !== null ? BranchHours::whenClosed($branch, $store, $at) : null);
            }
            $distance = $branch->latitude !== null && $branch->longitude !== null
                ? Geometry::haversineKm($lat, $lng, $branch->latitude, $branch->longitude)
                : 0.0;
        } else {
            $nearest = $this->zones->nearestOpenBranch($store, $lat, $lng, $at);
            if ($nearest === null) {
                throw DeliveryUnavailableException::branchClosed($this->zones->hoursOfClosed($store, $at));
            }
            [$branch, $distance] = [$nearest->branch, $nearest->distanceKm];
        }

        return $this->priced($zone, $branch, $distance, $subtotal);
    }

    /**
     * The same zone (or tariff) and branch priced for another subtotal (checkout: the branch is chosen before the cart is
     * priced). No database read, so neither can change between the two.
     */
    public function reprice(DeliveryQuote $quote, Money|string|int|float|null $subtotal): DeliveryQuote
    {
        return $quote->zone !== null
            ? $this->priced($quote->zone, $quote->branch, $quote->branchDistanceKm, $subtotal)
            : $this->pricedByDistance($quote->tariff ?? throw new \LogicException('A delivery quote has a zone or a tariff.'), $quote->branch, $quote->branchDistanceKm, $quote->minOrderAmount, $subtotal);
    }

    /**
     * By the kilometre: the nearest open branch whose radius reaches the point, the lower id of two as near, priced by its
     * tariff. Whether the radius reaches is asked with the store list's own distance (StoreDirectory::stores), so a store
     * listed for an address is never "too far" for it at checkout, to the last bit of the edge. Nor when all in reach are
     * closed now, by their hours or by hand (a pause).
     *
     * @throws DeliveryUnavailableException
     */
    private function byDistance(Store $store, float $lat, float $lng, Money|string|int|float|null $subtotal, CarbonInterface $at): DeliveryQuote
    {
        $open = $closed = null;
        $paused = false;
        foreach (Branch::query()->where('store_id', $store->id)->orderBy('id')->get() as $branch) {
            if (!ListedBranches::has($branch) || $branch->latitude === null || $branch->longitude === null || $branch->getRawOriginal('radius_km') === null) {
                continue;
            }
            $distance = GeoGrid::distanceKm($lat, $lng, $branch->latitude, $branch->longitude);
            if ($distance > $branch->radius_km) {
                continue;
            }
            if ($this->zones->isBranchOpen($branch, $at, $store)) {
                $open = $open === null || $distance < $open->distanceKm ? new NearestBranch($branch, $distance) : $open;
            } elseif (!BranchHours::works($branch)) {
                $paused = true;
            } else {
                $closed = $closed === null || $distance < $closed->distanceKm ? new NearestBranch($branch, $distance) : $closed;
            }
        }
        if ($open === null) {
            // The hours of one closed by them are told; of a paused one there is nothing to tell
            throw $closed === null && !$paused
                ? DeliveryUnavailableException::outsideZone()
                : DeliveryUnavailableException::branchClosed($closed !== null ? BranchHours::whenClosed($closed->branch, $store, $at) : null);
        }

        // None: the last tariff went (with its branch) since the mode was asked; the store is back at its one fee
        $tariff = DistanceTariffs::for((int) $open->branch->id, $this->tariffs->ofStore((int) $store->id))
            ?? throw DeliveryUnavailableException::noZones();

        // How little may be ordered is no matter of distance: the store's own minimum, as with one fee
        return $this->pricedByDistance($tariff, $open->branch, $open->distanceKm, Money::of($store->min_order_amount), $subtotal);
    }

    private function pricedByDistance(BranchDeliveryTariff $tariff, Branch $branch, float $distance, Money $minOrder, Money|string|int|float|null $subtotal): DeliveryQuote
    {
        $subtotal = $subtotal === null ? null : Money::of($subtotal);
        $free = $subtotal !== null && $tariff->isFreeFor($subtotal);
        $fee = DistanceFee::between($tariff, $distance);

        return new DeliveryQuote(
            zone: null,
            branch: $branch,
            branchDistanceKm: $distance,
            deliveryPrice: $free ? Money::zero() : $fee->fee,
            minOrderAmount: $minOrder,
            freeDeliveryApplies: $free,
            meetsMinOrder: $subtotal === null ? null : $subtotal->isGreaterThanOrEqualTo($minOrder),
            tariff: $tariff,
            distanceFee: $fee,
        );
    }

    private function priced(DeliveryZone $zone, Branch $branch, float $distance, Money|string|int|float|null $subtotal): DeliveryQuote
    {
        $subtotal = $subtotal === null ? null : Money::of($subtotal);
        $free = $subtotal !== null && $zone->isFreeFor($subtotal);

        return new DeliveryQuote(
            zone: $zone,
            branch: $branch,
            branchDistanceKm: $distance,
            deliveryPrice: $free ? Money::zero() : $zone->deliveryPrice(),
            minOrderAmount: $zone->minOrderAmount(),
            freeDeliveryApplies: $free,
            meetsMinOrder: $subtotal === null ? null : $subtotal->isGreaterThanOrEqualTo($zone->minOrderAmount()),
        );
    }
}
