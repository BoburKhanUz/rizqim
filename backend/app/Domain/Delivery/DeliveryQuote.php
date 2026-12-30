<?php

namespace App\Domain\Delivery;

use App\Models\Branch;
use App\Models\BranchDeliveryTariff;
use App\Models\DeliveryZone;
use App\Support\Money;

/**
 * What delivering to a point costs: the zone (or, by the kilometre, the tariff and what it came to), the branch that would
 * cook it, and the money rules that apply.
 */
final class DeliveryQuote
{
    public function __construct(
        /** Null when the delivery is priced by the kilometre: then $tariff and $distanceFee are set */
        public readonly ?DeliveryZone $zone,
        public readonly Branch $branch,
        public readonly float $branchDistanceKm,
        /** What the customer pays for delivery after the free-delivery rule (zero when it applies) */
        public readonly Money $deliveryPrice,
        public readonly Money $minOrderAmount,
        public readonly bool $freeDeliveryApplies,
        /** Null when no subtotal was given */
        public readonly ?bool $meetsMinOrder,
        public readonly ?BranchDeliveryTariff $tariff = null,
        public readonly ?DistanceFee $distanceFee = null,
    ) {}

    /**
     * The API shape (GET /delivery/quote). Money is a string with two decimals.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $zone = $this->zone;

        return [
            'zone' => $zone === null ? null : [
                'id' => $zone->id,
                'name' => $zone->name,
                'delivery_price' => $zone->deliveryPrice()->toString(),
                'min_order_amount' => $zone->minOrderAmount()->toString(),
                'free_delivery_from' => $zone->freeDeliveryFrom()?->toString(),
                'eta_minutes' => $zone->eta_minutes,
            ],
            'branch' => [
                'id' => $this->branch->id,
                'name' => $this->branch->name,
                'distance_km' => round($this->branchDistanceKm, 2),
            ],
            'delivery_price' => $this->deliveryPrice->toString(),
            'min_order_amount' => $this->minOrderAmount->toString(),
            'free_delivery_applies' => $this->freeDeliveryApplies,
            'meets_min_order' => $this->meetsMinOrder,
            'eta' => $zone?->eta_minutes === null ? null : ['minutes' => $zone->eta_minutes],
        ] + ($this->distanceFee === null ? [] : [
            // By the kilometre: the km the price was counted from (branch.distance_km is the straight line)
            'pricing' => DeliveryPricingMode::DISTANCE->value,
            'distance_km' => (float) $this->distanceFee->km,
        ]);
    }

    /**
     * What `orders.delivery_fee_breakdown` keeps of a delivery priced by the kilometre: every number the fee was counted
     * from, so that it can be explained when the tariff has changed. Null for a zone (it has columns of its own).
     *
     * @return array<string, mixed>|null
     */
    public function breakdown(): ?array
    {
        if ($this->tariff === null || $this->distanceFee === null) {
            return null;
        }

        return [
            'pricing' => DeliveryPricingMode::DISTANCE->value,
            'tariff_id' => (int) $this->tariff->id,
            // Another branch's when the one that cooks has none of its own (DistanceTariffs)
            'tariff_branch_id' => (int) $this->tariff->branch_id,
            'tariff_version' => $this->tariff->version,
            'straight_km' => $this->distanceFee->straightKm,
            'detour_factor' => $this->distanceFee->detourFactor,
            'km' => $this->distanceFee->km,
            'base_fee' => $this->tariff->base_fee,
            'included_km' => $this->tariff->included_km,
            'per_km_fee' => $this->tariff->per_km_fee,
            'max_fee' => $this->tariff->max_fee,
            'busy_factor' => $this->distanceFee->busyFactor,
            'before_rounding' => $this->distanceFee->beforeRounding,
            'fee' => $this->distanceFee->fee->toString(),
            'free_delivery_from' => $this->tariff->free_delivery_from,
            'free' => $this->freeDeliveryApplies,
        ];
    }
}
