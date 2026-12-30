<?php

namespace App\Domain\Partner\Orders;

use App\Domain\Delivery\SelfDelivery;
use App\Enums\CancelReason;
use App\Enums\OrderStatus;
use App\Enums\Permission;
use App\Models\Order;
use App\Models\User;
use App\Services\Admin\Orders\OrderSla;
use App\Services\Order\OrderStatusService;
use App\Services\Order\StaffOrderScope;
use Illuminate\Support\Facades\Gate;

/**
 * Phase 8, H1 (docs/PHASE8_PLAN.md 5.6, 6.2): the statuses this person may set for this order now, so that the app draws
 * a button for each and works out no rule of its own: with POST /staff/orders/{uuid}/status, `courier_assigned` with
 * POST /orders/{uuid}/assign-courier. From the state machine (OrderStatus::allowedTransitions), narrowed by what the
 * write asks: the route's own list, the till's orders, a courier's pick-up, OrderPolicy. NextStatusesTest asks the
 * routes themselves for every status and holds the two together. Another courier for an order that waits for one is no
 * next status: assign-courier takes it as long as the order is `courier_assigned`.
 *
 * A hint, not a right: the write checks everything again under the order's lock. In a store with the courier app too, the
 * delivery's own rules are asked as the write asks them (OrderStatusService::deliveryRefuses): food that may not leave
 * the kitchen yet, the customer's code asked of whoever carries the order.
 */
final class NextStatuses
{
    /** What the two routes set. */
    private const ROUTES = [
        OrderStatus::ACCEPTED, OrderStatus::PREPARING, OrderStatus::READY, OrderStatus::COURIER_ASSIGNED, OrderStatus::ON_THE_WAY,
        OrderStatus::DELIVERED, OrderStatus::CANCELED, OrderStatus::REJECTED,
    ];

    public function __construct(private readonly StaffOrderScope $scope, private readonly OrderStatusService $statuses, private readonly SelfDelivery $self) {}

    /**
     * @return list<string> in the order the statuses are declared
     */
    public function of(Order $order, User $user): array
    {
        $possible = $order->status->allowedTransitions($order->type);

        return array_values(array_map(
            fn (OrderStatus $to) => $to->value,
            array_filter(OrderStatus::cases(), fn (OrderStatus $to) => in_array($to, $possible, true) && in_array($to, self::ROUTES, true) && $this->may($order, $user, $to)),
        ));
    }

    private function may(Order $order, User $user, OrderStatus $to): bool
    {
        if ($order->channel->isPos() && !in_array($to, [OrderStatus::ACCEPTED, OrderStatus::PREPARING, OrderStatus::READY], true)) {
            return false;
        }
        if ($to === OrderStatus::ACCEPTED && OrderSla::awaitsPayment($order)) {
            return false;
        }
        // Delivery stage 1: a ready order without a courier may be carried by whoever sends it off (SelfDelivery)
        if ($to === OrderStatus::ON_THE_WAY && !$this->self->offers($order, $user)
            && ($order->courier_id === null || !$this->scope->allows($user, Permission::ORDERS_ASSIGN_COURIER, $order))) {
            return false;
        }
        if ($to === OrderStatus::COURIER_ASSIGNED && (!$this->scope->allows($user, Permission::ORDERS_ASSIGN_COURIER, $order) || Gate::forUser($user)->denies('assignCourier', $order))) {
            return false;
        }
        if (!$to->isCancellation()) {
            return Gate::forUser($user)->allows('changeStatus', [$order, $to, null]) && !$this->statuses->deliveryRefuses($order, $to, $user);
        }

        // The right to cancel may depend on the reason (one's own order: only as its customer)
        foreach (array_keys(CancelReason::staffOptionsFor($order->order_type, $order->status)) as $reason) {
            if (Gate::forUser($user)->allows('changeStatus', [$order, $to, CancelReason::from($reason)])) {
                return true;
            }
        }

        return false;
    }
}
