<?php

namespace App\Domain\Marketplace;

use App\Domain\Delivery\DeliveryPricing;
use App\Models\Order;
use App\Models\Store;
use App\Models\User;
use App\Support\Money;

/**
 * What a cached store card gets at read time: "open now" (its own, `opens_at` and its branches') from its schedule, the customer's own cash rule, and
 * `accepting_orders` (additive: open now, not order-locked, reachable).
 */
final class StoreCards
{
    public function __construct(private readonly StoreReachability $reachability) {}

    /**
     * Whether the customer may not pay cash (Order::cashPickupBanApplies, the rule checkout enforces): read once.
     */
    public static function cashBanned(?User $user): bool
    {
        return $user !== null && Order::cashPickupBanApplies($user->id);
    }

    /**
     * @param  array<string, mixed>  $card  a store's toArray()
     * @param  array{flag: bool, hours: array{0: string, 1: string}|null, tz: string, branches: array<int, array{0: string, 1: string}|null>|null}  $schedule
     * @return array<string, mixed>
     */
    public function present(array $card, array $schedule, ?int $offlineMinutes, bool $cashBanned, bool $acceptingField = true): array
    {
        $open = StoreSchedule::isOpen($schedule);
        $card['is_open'] = $open;
        $card['opens_at'] = StoreSchedule::opensAt($schedule);
        $card['branches'] = self::withOpen($card['branches'] ?? [], $schedule, 'id');

        if ($cashBanned) {
            $card['payment_settings'] = self::withoutCash($card['payment_settings'] ?? []);
        }

        if ($acceptingField) {
            $card['accepting_orders'] = $this->acceptingOrders($card, $open, $offlineMinutes);
        }

        return $card;
    }

    /**
     * Phase 8 (H2-F): each branch of a customer's answer with `is_open`, whether it would take an order now.
     *
     * @param  array<array-key, array<string, mixed>>  $branches
     * @param  array{flag: bool, hours: array{0: string, 1: string}|null, tz: string, branches: array<int, array{0: string, 1: string}|null>|null}  $schedule
     * @param  string  $key  where a row has the branch's id
     * @return list<array<string, mixed>>
     */
    public static function withOpen(array $branches, array $schedule, string $key): array
    {
        return array_values(array_map(fn (array $branch) => $branch + ['is_open' => StoreSchedule::isBranchOpen($schedule, (int) $branch[$key])], $branches));
    }

    /**
     * What present() adds, for a store the controllers read from the tables (WorkingBranches::mark; the read model is off).
     *
     * @param  Money|null  $deliveryFrom  the store's of DeliveryPricing::fromPrices, asked once for all the stores of a list
     * @return array<string, mixed>
     */
    public static function ofStore(Store $store, ?Money $deliveryFrom): array
    {
        $schedule = StoreSchedule::of($store);
        $card = DeliveryPricing::withFrom($store->toArray(), $deliveryFrom);
        $card['opens_at'] = StoreSchedule::opensAt($schedule);
        $card['branches'] = self::withOpen($card['branches'] ?? [], $schedule, 'id');

        return $card;
    }

    /**
     * `accepting_orders` of a cached store card: open now, not order-locked, reachable (read per request, never cached
     * in a document). The store list, a store's menu and the feed's product cards all use this one rule.
     *
     * @param  array<string, mixed>  $card  a store's toArray() (the directory's or the menu's cached card)
     */
    public function acceptingOrders(array $card, bool $open, ?int $offlineMinutes): bool
    {
        return $open
            && !($card['is_order_locked'] ?? false)
            && $this->reachability->isReachableCached((int) $card['id'], $offlineMinutes);
    }

    /**
     * The old controllers' cash override, unchanged: cash shown switched off.
     *
     * @param  mixed  $settings
     * @return array<string, mixed>
     */
    public static function withoutCash(mixed $settings): array
    {
        $settings = is_array($settings) ? $settings : [];
        if (isset($settings['cash'])) {
            if (is_array($settings['cash'])) {
                $settings['cash']['enabled'] = false;
            } else {
                $settings['cash'] = false;
            }
        } else {
            $settings['cash'] = false;
        }

        return $settings;
    }
}
