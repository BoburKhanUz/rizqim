<?php

namespace App\Domain\Courier\Dispatch;

use App\Domain\Courier\Contracts\CourierNotifier;
use App\Domain\Courier\Contracts\DeliveryDispatcher;
use App\Domain\Courier\Deliveries\CourierDeliveryTracker;
use App\Domain\Courier\Deliveries\DeliveryHandBack;
use App\Domain\Courier\Deliveries\DeliveryAdoption;
use App\Domain\Courier\Enums\DeliveryEventType;
use App\Domain\Courier\Http\Middleware\EnsureCourierAccess;
use App\Domain\Courier\Models\CourierSettings;
use App\Domain\Courier\Models\CourierShift;
use App\Domain\Courier\Models\Delivery;
use App\Domain\Courier\Models\DeliveryDecline;
use App\Domain\Courier\Tracking\CourierSignals;
use App\Enums\OrderStatus;
use App\Enums\UserRole;
use App\Models\Order;
use App\Models\User;
use App\Services\Auth\PermissionService;
use App\Services\Order\OrderStatusService;
use App\Services\Order\OrderTransitionException;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Collection;

/**
 * Phase 7, K1-S2 (docs/PHASE7_PLAN.md 5.2, moves 1, 2, 4): the DeliveryDispatcher of the courier app.
 *
 * The system itself only ever picks somebody who is ON SHIFT (choose(), next()): an order sent to a courier at home
 * would lie there unseen. With nobody on shift the order is the store's again and the staff are told; they may still
 * give it to anybody of candidates(), where those off shift come last.
 */
class OrderDispatcher implements DeliveryDispatcher
{
    public function __construct(
        private readonly OrderStatusService $orders,
        private readonly DeliveryAdoption $adoption,
        private readonly PermissionService $permissions,
        private readonly CourierSignals $signals,
    ) {}

    public function candidates(Order $order, ?User $assigner = null, array $except = []): Collection
    {
        $storeId = (int) $order->store_id;
        $inHand = array_map(fn (OrderStatus $status) => $status->value, OrderStatus::withCourier());
        // The orders in hand, not the deliveries: an order from before the app counts too, and each delivery has one
        $load = fn (QueryBuilder $query) => $query->selectRaw('count(*)')->from('orders')->whereNull('orders.deleted_at')->where('orders.store_id', $storeId)
            ->whereColumn('orders.courier_id', 'users.id')->whereIn('orders.status', $inHand)->where('orders.id', '!=', $order->id);
        $onShift = CourierShift::query()->selectRaw('count(*)')->whereColumn('courier_shifts.courier_id', 'users.id')
            ->where('courier_shifts.store_id', $storeId)->open()->where('courier_shifts.needs_reassign', false);
        $deliveryId = Delivery::query()->where('order_id', $order->id)->value('id');

        return $this->orders->assignableStaff($storeId, $assigner)
            ->when($except !== [], fn ($query) => $query->whereNotIn('users.id', $except))
            ->when($deliveryId !== null, fn ($query) => $query->whereNotIn('users.id', DeliveryDecline::query()->select('courier_id')->where('delivery_id', $deliveryId)))
            ->select('users.*')->selectSub($load, 'orders_in_hand')->selectSub($onShift, 'on_shift')
            ->where($load, '<', CourierSettings::forStore($storeId)->max_active)
            ->orderByDesc('on_shift')
            // Somebody of another branch comes after everybody of this one, however busy (review, minor 7)
            ->orderByRaw('CASE WHEN users.branch_id = ? OR users.branch_id IS NULL THEN 0 ELSE 1 END', [$order->branch_id])
            ->orderBy('orders_in_hand')
            ->orderByRaw('CASE WHEN users.branch_id IS NULL THEN 1 ELSE 0 END')
            ->orderBy('users.id')
            ->get();
    }

    /** Whom the system gives a new order nobody chose a courier for (OrderStatusService::resolveCourier). */
    public function choose(Order $order): ?User
    {
        return $this->onShift($order)->first();
    }

    public function next(Delivery $delivery): ?User
    {
        return $this->nexts($delivery)->first();
    }

    public function passOn(Delivery $delivery, DeliveryEventType $cause, ?User $actor = null): Delivery
    {
        $order = Order::query()->whereKey($delivery->order_id)->firstOrFail();

        return $this->orders->locked($order, function (Order $locked) use ($delivery, $cause, $actor) {
            // As the order says, not the row: it may be somebody else's since the app was off
            $current = $this->adoption->adopt($locked);
            if ($current === null || !$current->state->isBeforePickup() || $current->courier_id !== $delivery->courier_id) {
                return $current ?? $delivery;
            }
            // Chosen by hand: the staff decide again
            foreach ($current->assigned_by === null ? $this->nexts($current) : [] as $courier) {
                try {
                    // The system's move, whoever let go: a courier may not give an order to another one
                    $this->orders->transition($locked, OrderStatus::COURIER_ASSIGNED, null, [
                        'courier_id' => (int) $courier->id,
                        CourierDeliveryTracker::CAUSE => $cause,
                        CourierDeliveryTracker::BY => $actor !== null ? (int) $actor->id : null,
                    ]);

                    return $current->refresh();
                } catch (OrderTransitionException) {
                    // Not to this one (blocked or gone a moment ago): the one after
                }
            }

            app(DeliveryHandBack::class)->release($current, $cause, $actor);
            $current->refresh();
            if (app()->bound(CourierNotifier::class)) {
                app(CourierNotifier::class)->offersExhausted($current);
            }

            return $current;
        });
    }

    /**
     * @return Collection<int, User>
     */
    private function nexts(Delivery $delivery): Collection
    {
        if ($delivery->offers_count >= (int) config('courier.offers.max_per_order')) {
            return new Collection();
        }
        $order = Order::query()->whereKey($delivery->order_id)->firstOrFail();

        return $this->onShift($order, $delivery->courier_id !== null ? [$delivery->courier_id] : []);
    }

    /**
     * Whom the system itself may give the order: on shift, and allowed to deliver for its branch by the rules of today.
     * K3: whose phone is out of contact comes last, and is not left out: they may be the only one.
     *
     * @param  list<int>  $except
     * @return Collection<int, User>
     */
    private function onShift(Order $order, array $except = []): Collection
    {
        $couriers = $this->candidates($order, null, $except)
            ->filter(fn (User $courier) => (int) $courier->getAttribute('on_shift') > 0 && $this->mayDeliver($courier, $order))->values();
        $offline = $couriers->count() > 1 ? $this->signals->offline((int) $order->store_id, array_values($couriers->map(fn (User $courier) => (int) $courier->id)->all())) : [];
        if ($offline === []) {
            return $couriers;
        }
        [$last, $first] = $couriers->partition(fn (User $courier) => isset($offline[(int) $courier->id]));

        return $first->concat($last)->values();
    }

    /**
     * A courier carries any order of the store they are given (OrderPolicy), one of another branch as well. Whoever stands in
     * for one works with the orders of their own branch only: a manager of another branch could not even see this one.
     */
    private function mayDeliver(User $courier, Order $order): bool
    {
        if ($courier->role === UserRole::COURIER) {
            return EnsureCourierAccess::allows($this->permissions, $courier);
        }
        foreach (EnsureCourierAccess::PERMISSIONS as $permission) {
            if ($this->permissions->allows($courier, $permission, $order)) {
                return true;
            }
        }

        return false;
    }
}
