<?php

namespace App\Domain\Delivery;

use App\Domain\Courier\Dispatch\OrderDispatcher;
use App\Enums\OrderChannel;
use App\Enums\OrderStatus;
use App\Enums\OrderType;
use App\Enums\Permission;
use App\Enums\UserRole;
use App\Features\Features;
use App\Models\Order;
use App\Models\Store;
use App\Models\TelegramAction;
use App\Models\User;
use App\Services\Auth\PermissionService;
use App\Services\Auth\StaffReview;
use App\Services\Order\OrderStatusService;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Str;

/**
 * Delivery stage 1 (docs/PHASE8_COURIERS_PLAN.md 4.2): whoever of the store's staff sends a delivery order without a
 * courier on its way carries it themself. No button, shift or courier account of its own: the order's `courier_id` is
 * theirs, and they press "delivered" too. OrderStatusService makes the move (option `self_delivery`); with the flag off
 * nothing here says yes and everything stays as it was.
 *
 * Who sent it off is kept on the order (`self_by`): nothing about an order on its way asks the flag again. `deliveries.self`,
 * of a store with the courier app, says the same to the couriers' cash and pay.
 */
final class SelfDelivery
{
    /** The option of OrderStatusService::transition: the actor carries the order */
    public const OPTION = 'self_delivery';

    /** TelegramAction::$action of button(); never `take`, which is a courier's pick-up */
    public const BUTTON = 'go';

    /** What the customer of a ready pickup is told where the store delivers nothing (4.4) */
    public const PICKUP_TEXT = "O'zingiz oling yoki taksi yuboring.";

    /** The statuses an order leaves the store in without a courier named before (OrderStatus::allowedTransitions). */
    private const BEFORE = ['preparing', 'ready'];

    private const AWAY = ['on_the_way', 'delivery'];

    public function __construct(private readonly PermissionService $permissions) {}

    public static function on(int $storeId): bool
    {
        return Features::enabledInRequest(Features::SELF_DELIVERY, $storeId);
    }

    /** Whether this person may take the order themself now: a hint for the buttons and the routes, asked again under the lock. */
    public function offers(Order $order, User $user): bool
    {
        return $order->status === OrderStatus::READY && $this->asks($order, $user, OrderStatus::ON_THE_WAY);
    }

    /** Whether a request for $to by $user, which names no courier, means "I carry it". */
    public function asks(Order $order, User $user, OrderStatus $to): bool
    {
        return in_array($to->value, self::AWAY, true)
            && $order->order_type === OrderType::DELIVERY
            && $order->courier_id === null
            && in_array($order->status->value, self::BEFORE, true)
            && self::isOurs($order)
            && self::isStaffOf($user, (int) $order->store_id)
            && self::on((int) $order->store_id)
            && $this->permissions->allows($user, Permission::ORDERS_MANAGE, $order);
    }

    /**
     * $user as they are now: a working member of this store's staff who is no courier (a courier gets orders by
     * assignment). Read again, for they may have been removed or blocked since they signed in.
     */
    public static function carrier(User $user, int $storeId): ?User
    {
        $fresh = User::query()->find($user->id);

        return $fresh !== null && self::isStaffOf($fresh, $storeId) && !$fresh->isBlocked() && !app(StaffReview::class)->isClosed($fresh) ? $fresh : null;
    }

    /** The orders of our own customers: a till's ends at the till, an aggregator's is fetched by the aggregator. */
    private static function isOurs(Order $order): bool
    {
        return in_array($order->channel, [OrderChannel::TELEGRAM, OrderChannel::MOBILE], true);
    }

    private static function isStaffOf(User $user, int $storeId): bool
    {
        return $user->store_id !== null && (int) $user->store_id === $storeId
            && $user->role->isStoreStaff() && $user->role !== UserRole::COURIER;
    }

    /**
     * Whether the person the order is with sent it off themself (`orders.self_by`, written with that move). What was sent off
     * so stays so when the store's flag is switched off on the way; given to somebody else it is that person's as any order.
     */
    public static function isCarried(Order $order): bool
    {
        return $order->self_by !== null && $order->courier_id !== null && (int) $order->self_by === (int) $order->courier_id;
    }

    /** isCarried() by this person. */
    public static function carries(Order $order, ?User $person): bool
    {
        return $person !== null && self::isCarried($order) && (int) $order->courier_id === (int) $person->id;
    }

    /** Orders a courier had, in a statement on `orders`: what staff carried themselves is in no figure of the couriers. */
    public static function whereByCourier(Builder $orders): Builder
    {
        return $orders->where(fn (Builder $by) => $by->whereNull('orders.self_by')->orWhereColumn('orders.self_by', '!=', 'orders.courier_id'));
    }

    /** Whether $staff is out with an order they sent off themself (Delivery::unfinishedWith). */
    public static function isOutWith(User $staff): bool
    {
        return Order::query()->where('store_id', $staff->store_id)->where('courier_id', $staff->id)->whereIn('status', self::AWAY)
            ->whereColumn('self_by', 'courier_id')->exists();
    }

    /** The number the customer calls about it: the branch's, else the store's, never a person's own. */
    public static function phone(Order $order): ?string
    {
        foreach ([$order->branch?->phone, $order->store?->phone] as $phone) {
            if (filled($phone)) {
                return (string) $phone;
            }
        }

        return null;
    }

    /** What the second of two who pressed hears; null: the order is not on its way, or it is theirs. */
    public static function takenText(Order $order, User $viewer): ?string
    {
        if ($order->order_type !== OrderType::DELIVERY || !$order->status->isOnTheWay() || $order->courier_id === null
            || (int) $order->courier_id === (int) $viewer->id || (!self::isCarried($order) && !self::on((int) $order->store_id))) {
            return null;
        }
        $name = User::query()->whereKey($order->courier_id)->value('name');

        return $name !== null ? "Buyurtmani {$name} olib ketdi." : null;
    }

    /** Whether the staff carry such an order where no courier can: the owner is then not picked for it (OrderStatusService). */
    public static function isStaffs(Order $order): bool
    {
        return $order->order_type === OrderType::DELIVERY && self::isOurs($order) && self::on((int) $order->store_id);
    }

    /**
     * Whether the store's own staff are to carry this order off: no courier, and none the system could give it to now (on
     * shift in a store with the courier app, any working one elsewhere).
     */
    public static function isForStaff(Order $order): bool
    {
        if (!in_array($order->status->value, self::BEFORE, true) || $order->courier_id !== null || !self::isStaffs($order)) {
            return false;
        }
        $free = Features::enabledInRequest(Features::COURIER_APP, (int) $order->store_id)
            ? app(OrderDispatcher::class)->choose($order)
            : app(OrderStatusService::class)->leastLoadedCourier($order);

        return $free?->role !== UserRole::COURIER;
    }

    /** The bot's "Yo'lga chiqdi" under a message about a ready order: whoever presses it carries the order. @return array{text: string, callback_data: string} */
    public static function button(Order $order): array
    {
        $token = Str::random(32);
        TelegramAction::create(['order_id' => $order->id, 'action' => self::BUTTON, 'token' => $token, 'expires_at' => now()->addHours(24)]);

        return ['text' => "🚚 Yo'lga chiqdi", 'callback_data' => $token];
    }

    /** An order taken at the counter of a store that delivers nothing (`delivery_by` none). */
    public static function pickupOnly(Order $order): bool
    {
        return $order->order_type === OrderType::PICKUP && $order->store !== null && self::on((int) $order->store_id) && self::deliveryBy($order->store) === 'none';
    }

    /** `delivery_by` of the store's settings, from the one switch that is stored (`delivery_enabled`). */
    public static function deliveryBy(Store $store): string
    {
        return (bool) (($store->payment_settings ?? [])['delivery_enabled'] ?? true) ? 'store' : 'none';
    }
}
