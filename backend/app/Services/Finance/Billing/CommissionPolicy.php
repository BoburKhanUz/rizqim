<?php

namespace App\Services\Finance\Billing;

use App\Domain\Fleet\FleetDelivery;
use App\Enums\CommissionChannel;
use App\Enums\CourierType;
use App\Enums\OrderChannel;
use App\Models\Order;
use App\Models\Store;
use App\Models\StoreSubscription;
use App\Models\TariffPlan;
use App\Support\Money;

/**
 * P4-21: RIZQIM's commission on an order, by channel (docs/BILLING.md, "Komissiya"; owner decision 24.10.2026):
 * RIZQIM courier 10% (22.11.2026; was 15%), the store's own delivery 10%, pickup 10% (owner decision 22.11.2026; was 5%), the hall / the store's own till 0%, aggregators 0%.
 *
 * The rate of a channel, the first that applies:
 * 1. the store's own rate for that channel (stores.commission_overrides; set by an admin, audited);
 * 2. for an online channel (Mini App / mobile: courier, own delivery, pickup), the legacy rules unchanged: the current
 *    P1-23 plan's commission_percent, else the store's flat commission_rate when it has one (every store created
 *    before Billing v2 has one until `billing:migrate-plans` moves it to the channel rates);
 * 3. config('billing.commission') for the channel.
 *
 * What the rate is taken of is baseOf(): the food, never the delivery fee (owner decision 30.12.2026).
 *
 * CreateOrderAction snapshots the channel, rate and amount on the order; the ledger charges that amount on delivery,
 * so a change (of a rate, or of the base) only reaches new orders.
 */
class CommissionPolicy
{
    /**
     * What RIZQIM's commission on an order is a percent of (docs/BILLING.md, "Komissiya asosi"; owner decision
     * 30.12.2026): everything the customer pays for the order but the delivery fee, whoever delivers it — the food
     * after its discount, the packaging, the hall's charges. A discount larger than the food eats into the fee
     * (CreateOrderAction), so never below zero. The one definition: checkout and everything that works a commission out
     * of an order's sums use it. Orders placed before keep their orders.commission_amount (the fee was inside), which is
     * therefore not always total × rate, nor this base × rate.
     */
    public static function baseOf(Money|string|int $totalPrice, Money|string|int|null $deliveryPrice): Money
    {
        return Money::max(Money::zero(), Money::of($totalPrice)->minus($deliveryPrice ?? 0));
    }

    /**
     * The commission at $rate percent of baseOf(), to the tiyin.
     */
    public static function amountOf(Money|string|int $totalPrice, Money|string|int|null $deliveryPrice, string $rate): Money
    {
        return self::baseOf($totalPrice, $deliveryPrice)->percent($rate);
    }

    /**
     * Whether the delivery fee is inside what the order's commission was taken of: decided by the order's own snapshot
     * (commission_amount, commission_rate), never by its date. True unless the snapshot is exactly baseOf() × its rate:
     * an order placed before 30.12.2026, or one whose snapshot has no rate or fits neither rule. A refund of such an
     * order gives its commission back by its share of everything paid, as it was taken. Without a fee, or when both
     * rules give the same tiyin, the answer changes nothing.
     */
    public static function feeIsInside(Order $order): bool
    {
        $sums = self::sumsOf($order);
        $rate = self::normalize($sums['commission_rate'] ?? null);
        if ($rate === null || ($sums['commission_amount'] ?? null) === null) {
            return true;
        }

        return !self::amountOf((string) $sums['total_price'], (string) ($sums['delivery_price'] ?? '0'), $rate)->equals((string) $sums['commission_amount']);
    }

    /**
     * The delivery fee the customer really paid: a discount larger than the food eats into it, so never above the total.
     */
    public static function feeOf(Order $order): Money
    {
        $sums = self::sumsOf($order);

        return Money::max(Money::zero(), Money::min($sums['delivery_price'] ?? '0', $sums['total_price'] ?? '0'));
    }

    /**
     * The order's own sums; read from its row when the model was loaded without them.
     *
     * @return array<string, mixed>
     */
    private static function sumsOf(Order $order): array
    {
        $columns = ['total_price', 'delivery_price', 'commission_amount', 'commission_rate'];
        $sums = $order->getAttributes();
        if ($order->exists && array_diff($columns, array_keys($sums)) !== []) {
            return (array) \Illuminate\Support\Facades\DB::table($order->getTable())->where('id', $order->getKey())->first($columns);
        }

        return $sums;
    }

    /**
     * Which channel an order placed through CreateOrderAction pays: a POS order the store's till rate, an aggregator's
     * its rate, a pickup the pickup rate, a delivery the RIZQIM courier rate when the store's deliveries go to the
     * RIZQIM fleet (stores.delivery_courier), else the own-delivery rate. $byRizqim: the order is placed as one RIZQIM
     * delivers (orders.delivery_by), which keeps its channel when the store carries it in the end.
     */
    public function channelFor(Store $store, OrderChannel $channel, string $orderType, bool $byRizqim = false): CommissionChannel
    {
        return match (true) {
            $channel->isPos() || $orderType === 'dine_in' => CommissionChannel::POS,
            $channel === OrderChannel::AGGREGATOR => CommissionChannel::AGGREGATOR,
            $orderType === 'pickup' => CommissionChannel::PICKUP,
            $byRizqim || $this->courierOf($store) === CourierType::FLEET => CommissionChannel::RIZQIM_COURIER,
            default => CommissionChannel::OWN_DELIVERY,
        };
    }

    /**
     * The channel of an existing order: its snapshot, else worked out from its channel and type.
     */
    public function channelOfOrder(Order $order, Store $store): CommissionChannel
    {
        $snapshot = $order->commission_channel ?? null;
        if (is_string($snapshot) && ($channel = CommissionChannel::tryFrom($snapshot)) !== null) {
            return $channel;
        }

        // An order built in memory may lack both (the columns' defaults are only in the database)
        $channel = $order->getAttribute('channel');
        $type = $order->getAttribute('order_type');
        $orderChannel = $channel instanceof OrderChannel ? $channel : (is_string($channel) ? OrderChannel::tryFrom($channel) : null) ?? OrderChannel::TELEGRAM;
        $type = $type instanceof \BackedEnum ? (string) $type->value : (is_string($type) ? $type : 'delivery');

        return $this->channelFor($store, $orderChannel, $type, FleetDelivery::isOf($order));
    }

    /**
     * @return numeric-string the percent, e.g. "10.00"
     */
    public function rateFor(Store $store, CommissionChannel $channel): string
    {
        $override = $this->overrides($store)[$channel->value] ?? null;
        if ($override !== null) {
            return $override;
        }

        if ($channel->isOnline()) {
            $legacy = $this->legacyPlanRate($store) ?? $this->flatRate($store);
            if ($legacy !== null) {
                return $legacy;
            }
        }

        return $this->defaultRate($channel);
    }

    /**
     * Every channel's rate for the store and where it comes from (override | plan | flat | default), for the owner and
     * admin screens.
     *
     * @return array<string, array{rate: string, source: string, default: string}>
     */
    public function table(Store $store): array
    {
        $overrides = $this->overrides($store);
        $plan = $this->legacyPlanRate($store);
        $flat = $this->flatRate($store);
        $rows = [];

        foreach (CommissionChannel::cases() as $channel) {
            $source = match (true) {
                isset($overrides[$channel->value]) => 'override',
                $channel->isOnline() && $plan !== null => 'plan',
                $channel->isOnline() && $flat !== null => 'flat',
                default => 'default',
            };
            $rows[$channel->value] = [
                'rate' => $this->rateFor($store, $channel),
                'source' => $source,
                'default' => $this->defaultRate($channel),
            ];
        }

        return $rows;
    }

    /**
     * @return numeric-string
     */
    public function defaultRate(CommissionChannel $channel): string
    {
        return self::normalize(config("billing.commission.{$channel->value}", '0')) ?? '0.00';
    }

    /**
     * The store's own rates, valid ones only.
     *
     * @return array<string, numeric-string>
     */
    public function overrides(Store $store): array
    {
        $rates = [];
        foreach ((array) ($store->commission_overrides ?? []) as $channel => $rate) {
            if (CommissionChannel::tryFrom((string) $channel) !== null && ($rate = self::normalize($rate)) !== null) {
                $rates[(string) $channel] = $rate;
            }
        }

        return $rates;
    }

    /**
     * @return numeric-string|null
     */
    public function flatRate(Store $store): ?string
    {
        return self::normalize($store->getAttribute('commission_rate'));
    }

    /**
     * The commission_percent of the store's current plan when it is a P1-23 plan that sets one.
     *
     * @return numeric-string|null
     */
    public function legacyPlanRate(Store $store): ?string
    {
        if (!$store->exists) {
            return null;
        }

        $plan = TariffPlan::query()
            ->whereIn('id', StoreSubscription::query()->current()->where('store_id', $store->id)->select('tariff_plan_id'))
            ->first(['id', 'version', 'commission_percent']);

        return $plan !== null && !$plan->isV2() ? self::normalize($plan->commission_percent) : null;
    }

    public function courierOf(Store $store): CourierType
    {
        $courier = $store->getAttribute('delivery_courier');

        return $courier instanceof CourierType ? $courier : (CourierType::tryFrom((string) $courier) ?? CourierType::OWN);
    }

    /**
     * A percent between 0 and 100 as a two-decimal string; null for anything else.
     *
     * @return numeric-string|null
     */
    public static function normalize(mixed $rate): ?string
    {
        if ($rate === null || $rate === '' || !is_numeric($rate)) {
            return null;
        }

        $value = Money::of((string) $rate);
        if ($value->isNegative() || $value->isGreaterThan(100)) {
            return null;
        }

        return $value->toString();
    }
}
