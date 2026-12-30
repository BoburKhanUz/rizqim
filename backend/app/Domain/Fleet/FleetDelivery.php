<?php

namespace App\Domain\Fleet;

use App\Domain\Delivery\SelfDelivery;
use App\Domain\Fleet\Models\FleetTariff;
use App\Domain\Marketplace\ListedBranches;
use App\Enums\OrderType;
use App\Features\Features;
use App\Models\Branch;
use App\Models\Order;
use App\Models\Store;
use App\Support\Money;

/**
 * "Kim yetkazadi: RIZQIM" (docs/PHASE8_COURIERS_PLAN.md 4.4, 8.1). The owner's choice is `stores.delivery_by`; it is in force
 * only with the server switch, where the store has that setting at all (`self_delivery`) and around a branch inside an open
 * zone with a tariff. Otherwise the store carries its orders itself, at its own price, and its choice waits.
 *
 * What an order was placed under is `orders.delivery_by`, written at checkout and read by everything after it: neither the
 * switch nor the store is asked again, so an order on its way ends as it began.
 */
final class FleetDelivery
{
    public const RIZQIM = 'rizqim';

    public function __construct(private readonly FleetZones $zones) {}

    public static function enabled(): bool
    {
        return (bool) config('fleet.enabled');
    }

    /** Whether the order was placed, and priced, as one RIZQIM delivers. Read from its row when it was loaded without the column. */
    public static function isOf(Order $order): bool
    {
        $values = $order->getAttributes();
        if (!array_key_exists('delivery_by', $values) && $order->exists && $order->order_type === OrderType::DELIVERY) {
            $order->setRawAttributes($values + ['delivery_by' => Order::query()->withTrashed()->whereKey($order->getKey())->toBase()->value('delivery_by')]);
        }

        return ($order->getAttributes()['delivery_by'] ?? null) === self::RIZQIM;
    }

    /** Whether the owner may choose RIZQIM: some branch of theirs that is in business is where RIZQIM's couriers are. */
    public function isOfferedTo(Store $store): bool
    {
        if (!self::enabled() || !SelfDelivery::on((int) $store->id)) {
            return false;
        }
        $open = $this->zones->open();
        if ($open === []) {
            return false;
        }

        return Branch::query()->where('store_id', $store->id)->orderBy('id')->get()->contains(function (Branch $branch) use ($open) {
            foreach ($open as ['zone' => $zone]) {
                if ($branch->latitude !== null && $branch->longitude !== null && ListedBranches::has($branch)
                    && $zone->covers((float) $branch->latitude, (float) $branch->longitude)) {
                    return true;
                }
            }

            return false;
        });
    }

    /** `delivery_by` as it is in force: `rizqim`, `store` or `none`. */
    public function deliveryBy(Store $store): string
    {
        $own = SelfDelivery::deliveryBy($store);

        return $own !== 'none' && self::isChosenBy($store) && $this->isOfferedTo($store) ? self::RIZQIM : $own;
    }

    /** Whether the deliveries of the store may be priced by RIZQIM's tariff: asks the database nothing unless the owner chose it. */
    public function isOn(Store $store): bool
    {
        return self::enabled() && self::isChosenBy($store) && SelfDelivery::on((int) $store->id);
    }

    /** RIZQIM's tariff for what this branch sends out; null: the store's own prices, and the store carries. */
    public function tariffOf(Branch $branch): ?FleetTariff
    {
        return $branch->latitude === null || $branch->longitude === null ? null
            : $this->zones->tariffAt((float) $branch->latitude, (float) $branch->longitude);
    }

    /**
     * The lowest fee of the stores RIZQIM delivers for, for their cards ("8 000 so'mdan"): the smallest base among their
     * branches inside the zones. A list without a store that chose RIZQIM asks the database nothing.
     *
     * @param  iterable<Store>  $stores  read with `delivery_by`
     * @return array<int, Money> by store id
     */
    public function fromPrices(iterable $stores): array
    {
        $ids = [];
        foreach (self::enabled() ? $stores : [] as $store) {
            if (($store->getAttributes()['delivery_by'] ?? null) === self::RIZQIM) {
                $ids[] = (int) $store->id;
            }
        }
        $ids = $ids === [] ? [] : Features::enabledAmong(Features::SELF_DELIVERY, $ids);
        $open = $ids === [] ? [] : $this->zones->open();
        if ($open === []) {
            return [];
        }

        $fees = [];
        foreach (ListedBranches::only(Branch::query()->whereIn('store_id', $ids))->whereNotNull('latitude')->whereNotNull('longitude')->get(['id', 'store_id', 'latitude', 'longitude']) as $branch) {
            foreach ($open as ['zone' => $zone, 'tariff' => $tariff]) {
                if ($zone->covers((float) $branch->latitude, (float) $branch->longitude)) {
                    $storeId = (int) $branch->store_id;
                    $fees[$storeId] = Money::min($fees[$storeId] ?? $tariff->base_fee, $tariff->base_fee);
                    break;
                }
            }
        }

        return $fees;
    }

    private static function isChosenBy(Store $store): bool
    {
        // A store read with a few columns only has to be asked for this one
        $value = array_key_exists('delivery_by', $store->getAttributes())
            ? $store->getAttributes()['delivery_by']
            : Store::query()->whereKey($store->id)->toBase()->value('delivery_by');

        return $value === self::RIZQIM;
    }
}
