<?php

namespace App\Domain\Delivery;

use App\Domain\Fleet\FleetDelivery;
use App\Features\Features;
use App\Models\BranchDeliveryTariff;
use App\Models\DeliveryZone;
use App\Models\Store;
use App\Support\Money;

/**
 * The one place that decides how a store's deliveries are priced. Checkout and its preview, GET /delivery/quote, the
 * public zone list, the store cards and the "a store opened near you" messages all ask here: two askers with rules of
 * their own would price one address by zones and by the kilometre at once.
 */
final class DeliveryPricing
{
    public function __construct(
        private readonly ZoneResolver $zones,
        private readonly DistanceTariffs $tariffs,
        private readonly FleetDelivery $fleet,
    ) {}

    /**
     * What is in force. Without a choice of the owner (the column is empty), without the flag, or with a choice that has
     * nothing to price by (kilometres without a tariff, zones without an active zone): the rule as it always was, zones when
     * the store has an active one, else the one fee.
     */
    public function modeOf(Store|int $store): DeliveryPricingMode
    {
        $storeId = $store instanceof Store ? (int) $store->id : $store;
        $chosen = $this->chosenBy($store);

        if ($chosen !== null && $chosen !== DeliveryPricingMode::ZONES && Features::enabledFor(Features::DELIVERY_BY_DISTANCE, $storeId)) {
            if ($chosen === DeliveryPricingMode::SINGLE || $this->tariffs->any($storeId)) {
                return $chosen;
            }
        }

        return $this->zones->hasZones($storeId) ? DeliveryPricingMode::ZONES : DeliveryPricingMode::SINGLE;
    }

    /**
     * Of stores that have an active zone: those that price by them (modeOf() says ZONES), with one read for all.
     *
     * @param  list<int>  $storeIds
     * @return list<int>
     */
    public function byZonesAmong(array $storeIds): array
    {
        $others = Store::query()->whereKey($storeIds)->whereIn('delivery_pricing_mode', [DeliveryPricingMode::SINGLE->value, DeliveryPricingMode::DISTANCE->value])
            ->where(fn ($query) => $query->where('delivery_pricing_mode', DeliveryPricingMode::SINGLE->value)
                ->orWhereIn('id', BranchDeliveryTariff::query()->select('store_id')))
            ->pluck('id')->map(fn ($id) => (int) $id)->values()->all();
        $others = $others === [] ? [] : Features::enabledAmong(Features::DELIVERY_BY_DISTANCE, $others);

        return array_values(array_diff($storeIds, $others));
    }

    /** What the owner chose, whether or not it is in force; null: never chose. */
    public function chosenBy(Store|int $store): ?DeliveryPricingMode
    {
        // A store read with a few columns only has to be asked for this one
        $value = $store instanceof Store && array_key_exists('delivery_pricing_mode', $store->getAttributes())
            ? $store->getAttributes()['delivery_pricing_mode']
            : Store::query()->whereKey($store instanceof Store ? $store->id : $store)->toBase()->value('delivery_pricing_mode');

        return is_string($value) ? DeliveryPricingMode::tryFrom($value) : null;
    }

    /**
     * The lowest fee of each store that prices by the kilometre, for its card ("8 000 so'mdan"); RIZQIM's where RIZQIM
     * delivers. A list without such a store asks the database nothing.
     *
     * @param  iterable<Store>  $stores  read with `delivery_pricing_mode` and `delivery_by`
     * @return array<int, Money> by store id
     */
    public function fromPrices(iterable $stores): array
    {
        $ids = [];
        foreach ($stores as $store) {
            if (($store->getAttributes()['delivery_pricing_mode'] ?? null) === DeliveryPricingMode::DISTANCE->value) {
                $ids[] = (int) $store->id;
            }
        }
        $ids = $ids === [] ? [] : Features::enabledAmong(Features::DELIVERY_BY_DISTANCE, $ids);

        return $this->fleet->fromPrices($stores) + ($ids === [] ? [] : $this->tariffs->lowestFees($ids));
    }

    /**
     * What the stores that chose kilometres, and have numbers for them, charge once the flag is off: their one fee; null
     * where the prices of the zones apply. For the warning on the flag's switch.
     *
     * @param  list<int>  $storeIds
     * @return array<int, Money|null> by store id, of those stores alone
     */
    public function feesWithoutFlag(array $storeIds): array
    {
        if ($storeIds === []) {
            return [];
        }
        $stores = Store::query()->whereKey($storeIds)->where('delivery_pricing_mode', DeliveryPricingMode::DISTANCE->value)
            ->whereIn('id', BranchDeliveryTariff::query()->select('store_id'))->get(['id', 'payment_settings']);
        if ($stores->isEmpty()) {
            return [];
        }
        $zoned = DeliveryZone::query()->whereIn('store_id', $stores->modelKeys())->where('active', true)->distinct()->pluck('store_id')->all();

        $fees = [];
        foreach ($stores as $store) {
            $fee = $store->payment_settings['delivery_fee'] ?? 0;
            // What is no number costs nothing at checkout either (CreateOrderAction)
            $fees[(int) $store->id] = in_array((int) $store->id, $zoned, true) ? null : Money::of(is_numeric($fee) ? $fee : 0);
        }

        return $fees;
    }

    /**
     * A store's card with that fee: `delivery_fee_from`, and `delivery_fee` says the same, so that an app that knows only
     * the latter does not show the flat fee, which is not in force. Any other store's card is returned as it is.
     *
     * @param  array<string, mixed>  $card  a store's toArray()
     * @return array<string, mixed>
     */
    public static function withFrom(array $card, ?Money $from): array
    {
        if ($from === null) {
            return $card;
        }

        $card['delivery_fee'] = $from->toFloat();
        $card['delivery_fee_from'] = $from->toString();

        return $card;
    }
}
