<?php

namespace App\Domain\Delivery;

use App\Domain\Fleet\FleetDelivery;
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
 *
 * Where RIZQIM delivers (FleetDelivery) all of that still says which branch cooks, whether the point is served and the
 * minimum order; only the price is RIZQIM's tariff, from that branch to the point, and never free.
 */
class DeliveryQuoter
{
    public function __construct(
        private readonly ZoneResolver $zones,
        private readonly DeliveryPricing $pricing,
        private readonly DistanceTariffs $tariffs,
        private readonly FleetDelivery $fleet,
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
        $fleet = $this->fleet->isOn($store);
        if ($mode === DeliveryPricingMode::SINGLE && !$fleet) {
            // The store's one fee: the clients know it, and price by it on this answer
            throw DeliveryUnavailableException::noZones();
        }
        if (!is_finite($lat) || !is_finite($lng)) {
            // No point at all (requests are checked at the door): never the price of 0 km
            throw DeliveryUnavailableException::outsideZone();
        }
        $at ??= now();
        if ($mode !== DeliveryPricingMode::ZONES) {
            $nearest = $this->nearestInReach($store, $lat, $lng, $at);

            return ($fleet ? $this->byFleet($store, $nearest->branch, $nearest->distanceKm, $at, $subtotal) : null)
                // One fee, and a branch outside RIZQIM's zones: that fee
                ?? ($mode === DeliveryPricingMode::SINGLE ? throw DeliveryUnavailableException::noZones() : $this->byDistance($store, $nearest, $subtotal));
        }

        $zone = $this->zones->resolve($store, $lat, $lng, $branch?->id);
        if ($zone === null) {
            if ($branch !== null && $this->zones->resolve($store, $lat, $lng) !== null) {
                throw DeliveryUnavailableException::branchOutsideZone();
            }
            throw DeliveryUnavailableException::outsideZone();
        }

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

        return ($fleet ? $this->byFleet($store, $branch, $distance, $at, $subtotal, $zone) : null)
            ?? $this->priced($zone, $branch, $distance, $subtotal);
    }

    /**
     * The same zone (or tariff) and branch priced for another subtotal (checkout: the branch is chosen before the cart is
     * priced). No database read, so neither can change between the two.
     */
    public function reprice(DeliveryQuote $quote, Money|string|int|float|null $subtotal): DeliveryQuote
    {
        if ($quote->isByFleet()) {
            return self::withSubtotal($quote, $subtotal);
        }

        return $quote->zone !== null
            ? $this->priced($quote->zone, $quote->branch, $quote->branchDistanceKm, $subtotal)
            : $this->pricedByDistance($quote->tariff instanceof BranchDeliveryTariff ? $quote->tariff : throw new \LogicException('A delivery quote has a zone or a tariff.'), $quote->branch, $quote->branchDistanceKm, $quote->minOrderAmount, $subtotal);
    }

    /**
     * RIZQIM's price from this branch; null when it stands in no open zone. The busy hour is that of the quote.
     */
    private function byFleet(Store $store, Branch $branch, float $distance, CarbonInterface $at, Money|string|int|float|null $subtotal, ?DeliveryZone $zone = null): ?DeliveryQuote
    {
        $tariff = $this->fleet->tariffOf($branch);
        if ($tariff === null) {
            return null;
        }
        $fee = DistanceFee::between($tariff, $distance, $tariff->factorAt($at));

        return self::withSubtotal(new DeliveryQuote(
            zone: $zone,
            branch: $branch,
            branchDistanceKm: $distance,
            deliveryPrice: $fee->fee,
            minOrderAmount: $zone?->minOrderAmount() ?? Money::of($store->min_order_amount),
            freeDeliveryApplies: false,
            meetsMinOrder: null,
            tariff: $tariff,
            distanceFee: $fee,
        ), $subtotal);
    }

    /** RIZQIM's price is the same for every cart: only the minimum order is asked of it. */
    private static function withSubtotal(DeliveryQuote $quote, Money|string|int|float|null $subtotal): DeliveryQuote
    {
        return new DeliveryQuote(
            zone: $quote->zone,
            branch: $quote->branch,
            branchDistanceKm: $quote->branchDistanceKm,
            deliveryPrice: $quote->deliveryPrice,
            minOrderAmount: $quote->minOrderAmount,
            freeDeliveryApplies: false,
            meetsMinOrder: $subtotal === null ? null : Money::of($subtotal)->isGreaterThanOrEqualTo($quote->minOrderAmount),
            tariff: $quote->tariff,
            distanceFee: $quote->distanceFee,
        );
    }

    /**
     * Without zones: the nearest open branch whose radius reaches the point, the lower id of two as near. Whether the
     * radius reaches is asked with the store list's own distance (StoreDirectory::stores), so a store listed for an
     * address is never "too far" for it at checkout, to the last bit of the edge. Nor when all in reach are closed now,
     * by their hours or by hand (a pause).
     *
     * @throws DeliveryUnavailableException
     */
    private function nearestInReach(Store $store, float $lat, float $lng, CarbonInterface $at): NearestBranch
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

        return $open;
    }

    /**
     * By the kilometre: the branch that cooks, priced by its tariff.
     *
     * @throws DeliveryUnavailableException
     */
    private function byDistance(Store $store, NearestBranch $open, Money|string|int|float|null $subtotal): DeliveryQuote
    {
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
