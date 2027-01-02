<?php

namespace App\Services\Order;

use App\Domain\Delivery\SelfDelivery;
use App\Domain\Fleet\FleetAssignments;
use App\Domain\Fleet\FleetDelivery;
use App\Enums\CancelReason;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\RefundRoute;
use App\Enums\UserRole;
use App\Events\Broadcast\OrderAssignedBroadcast;
use App\Events\Broadcast\OrderStatusChangedBroadcast;
use App\Events\OrderCancelled;
use App\Events\OrderStatusUpdated;
use App\Models\Order;
use App\Models\OrderAssignment;
use App\Models\OrderStatusHistory;
use App\Models\ProductVariant;
use App\Models\User;
use App\Services\Auth\StaffReview;
use App\Services\Finance\LedgerService;
use App\Services\Finance\SettlementRecoveryService;
use App\Services\Payment\RefundPlan;
use App\Support\Money;
use App\Support\Quantity;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;

class OrderStatusService
{
    public function __construct(
        protected LedgerService $ledger,
        protected SettlementRecoveryService $settlements
    ) {}

    /**
     * The single place an order's status changes, under a row lock on the order. Options:
     *  - courier_id: courier to (re)assign when the order goes to a courier (validated like assign-courier);
     *  - from: statuses the caller's action was offered in (e.g. a Telegram button); the order must still be in one;
     *  - expect: Phase 8 (H1): the OrderStatus the person saw when they decided (`expect_status` of the staff status
     *    route). The order has another one: 409 `stale` with the status it has, before anything else is looked at. A
     *    request for the status the order already has stays the no-op below, whatever was expected;
     *  - expect_money: Phase 8 (H1 review M2), with a cancellation: what the person was told goes back (`refund` and
     *    `paid_amount` of the cancel preview): array{refund?: RefundRoute|null, amount?: Money|null}. Another way back
     *    or another sum by now: 409 `stale` with the new preview, nothing changed; what is left out is not compared;
     *  - notes: status history note;
     *  - refunded_by_provider: a refund the payment provider already made (nothing is flagged for a manual refund);
     *  - two_person_check: owner decision 4 — what two-person check a refund of a DELIVERED order paid online into
     *    the store's own provider account (StoreOwnRefund::isStoreOwned; not cash) went through (`refund_request:<id>`, `store_refund_review`). Without it a person cannot
     *    refund such an order (422 `two_person_check`): RIZQIM's commission on it goes back only after one member
     *    asked and another confirmed. The system (null actor) refunds such an order only for a refund the provider
     *    confirmed (refunded_by_provider), after a refund RIZQIM itself had asked for;
     *  - cancel_reason (CancelReason|string), required for canceled/rejected: staff pick any but payment_timeout,
     *    which is the system's (null actor) own, and no_show only for a pickup order already accepted
     *    (CancelReason::appliesTo); cancel_note: optional free text (max 500);
     *  - kitchen_recall: KitchenService::recall takes a ready order (not yet with a courier or handed over) back to
     *    preparing (P2-30); P2-33: that move and the next `ready` are quiet (result->quiet, OrderStatusUpdated::quiet):
     *    no customer alert, and callers send no staff alert (OrderAlertService::statusChanged);
     *  - customer: the actor cancels their own order (POST /orders/{uuid}/cancel): refused with 422 unless it is still
     *    new and unpaid, or paid and undecided (or already cancelled by them: a retried cancel is the no-op), and only
     *    for customer_request.
     *  - staff_request: the status was asked for by a person through a general order endpoint (the staff and the
     *    older status endpoints, assign-courier, the courier's complete, a Telegram button). Such a request moves a
     *    POS order (pos_hall, pos_takeaway) only through the kitchen (accepted, preparing, ready): anything else
     *    would end it or take it off the till's open orders unpaid, and is a 422 `pos_order`. A POS order ends
     *    through /pos/orders/{uuid}/close or /cancel (OrderCloser, PosOrderService), which do not set this.
     * Phase 7 (K0, docs/PHASE7_PLAN.md 5.2), options no request field maps to (only a service caller passes them):
     *  - courier_release: the waiting courier is taken off the order (releaseCourier(): use that); $to is ignored and
     *    read under the lock: the status the order had before `courier_assigned`, or `ready` when the kitchen finished
     *    every line meanwhile (releaseTarget). Quiet but for that "ready", the kitchen lines untouched;
     *  - reassign_on_the_way: with courier_id and $to = the order's own on_the_way (or the older delivery): the order
     *    stays on its way and goes to that courier (move 13). Quiet towards the customer and the staff alerts; the
     *    new courier still gets their card. Without the option such a request is refused as before;
     *  - cancel_reason delivery_failed_*: only for a delivery order on its way in a store with the `courier_app` flag;
     *    the stock is not restored (CancelReason::restocks) and the cancellation records what was wasted.
     * Delivery stage 1 (docs/PHASE8_COURIERS_PLAN.md 4.2): self_delivery (App\Domain\Delivery\SelfDelivery::asks): the actor
     *    sends an order without a courier on its way and carries it themself: they become its courier, nobody is picked. Given
     *    to somebody else meanwhile: 409 `stale`, naming them, whatever the request's status.
     * In a store with the `courier_app` flag every real move is shown to the bound DeliveryTracker (guard() before
     * anything is written, record() after); with the flag off, or nothing bound (wave K0), it is not even read.
     * guard() may also keep a cancellation of any reason from restoring the stock (DeliveryMove::withholdRestock).
     * A move that changes neither the status nor the courier is the no-op and reaches no tracker: see locked().
     * Requesting the current status is a no-op (changed = false), so retries never repeat side effects.
     * A null actor is the system and skips the permission checks.
     *
     * @throws OrderTransitionException
     */
    public function transition(Order $order, OrderStatus $to, ?User $actor, array $options = []): OrderTransitionResult
    {
        // Phase 7: the store's courier app flag is read here, not under the lock
        $this->courierAppOn($order);

        return DB::transaction(function () use ($order, $to, $actor, $options) {
            $order = Order::whereKey($order->getKey())->lockForUpdate()->firstOrFail();
            $from = $order->status;
            $previousCourierId = $order->courier_id !== null ? (int) $order->courier_id : null;
            $courierId = isset($options['courier_id']) ? (int) $options['courier_id'] : null;

            // Phase 7 (K0): a release names no target: it is the status before `courier_assigned`, read under the lock.
            // An order that is not waiting for a courier any more (released already, or moved on) is the no-op below
            $release = !empty($options['courier_release']);
            $finishedMeanwhile = false;
            if ($release) {
                // Its own right (OrderPolicy::releaseCourier), checked before the order's state is told (409)
                if ($actor && $order->status->isWithCourier() && Gate::forUser($actor)->denies('releaseCourier', $order)) {
                    throw OrderTransitionException::forbidden();
                }
                $courierId = null;
                [$to, $finishedMeanwhile] = $this->releaseTarget($order);
            }

            // Checked under the lock, so a store accepting (or a payment landing) a moment earlier wins with a 422. A
            // retry of this customer's own successful cancel (a lost response) falls through to the no-op below
            if (!empty($options['customer'])) {
                if (!$order->isCancellableByCustomer() && !$this->cancelledByCustomer($order, $actor)) {
                    throw OrderTransitionException::notCancellableByCustomer();
                }
                // Before OrderPolicy, which lets the customer cancel for customer_request only (a 403 otherwise)
                if ($this->requestedReason($options) !== CancelReason::CUSTOMER_REQUEST) {
                    throw OrderTransitionException::reasonNotAllowed();
                }
            }

            if ($from === $to && ($courierId === null || $courierId === (int) $order->courier_id)) {
                if ($actor && Gate::forUser($actor)->denies('view', $order)) {
                    throw OrderTransitionException::forbidden();
                }

                return new OrderTransitionResult($order, $from, false);
            }

            // Delivery stage 1: they meant to carry it themself, and it has a courier by now: that courier's pick-up is not theirs to mark
            if (!empty($options[SelfDelivery::OPTION]) && $order->status->isWithCourier() && $order->courier_id !== null && (int) $order->courier_id !== (int) $actor?->id) {
                throw OrderTransitionException::hasCourier($from, $order->order_type, (string) User::query()->whereKey($order->courier_id)->value('name'));
            }

            // Phase 8 (H1): decided on a screen that is out of date
            if (isset($options['expect']) && $options['expect'] !== $from) {
                throw OrderTransitionException::movedOn($from, $order->order_type);
            }

            // Review U-B1: read under the lock, after the no-op (a repeated request for the status a closed order has)
            if (!empty($options['staff_request']) && $order->channel->isPos()
                && !in_array($to, [OrderStatus::ACCEPTED, OrderStatus::PREPARING, OrderStatus::READY], true)) {
                throw OrderTransitionException::posOrder();
            }

            // Stage 2 of docs/PHASE8_COURIERS_PLAN.md: a RIZQIM courier leaves with an order that gets them in this very move
            // (FleetAssignments::leaving): the policy knows an order's courier by the order, which does not name them yet. That they
            // have accepted it is asked below (accepter())
            $leaves = $actor !== null && $to === OrderStatus::ON_THE_WAY && $actor->is($options[FleetAssignments::COURIER] ?? null);
            // A release is no move of the state machine: its right was checked above
            if ($actor && !$release && !$leaves && Gate::forUser($actor)->denies('changeStatus', [$order, $to, $this->requestedReason($options)])) {
                throw OrderTransitionException::forbidden();
            }

            if (isset($options['from']) && !in_array($from, $options['from'], true)) {
                throw OrderTransitionException::stale($from, $to, $order->order_type);
            }

            // Same status with another courier: only a waiting assignment can be handed to someone else.
            // P2-30: ready -> preparing is not a move of the state machine: only the kitchen's recall of a line
            // (KitchenService::recall, option kitchen_recall) takes an order that became ready back to the kitchen
            // Phase 7 (K0): an order already on its way goes to another courier only when the caller says so
            // (`reassign_on_the_way`: the dispatcher's hand-over); the endpoints of today never do
            $reassign = $from === $to;
            $recall = !empty($options['kitchen_recall']) && $from === OrderStatus::READY && $to === OrderStatus::PREPARING;
            $handover = $reassign && !empty($options['reassign_on_the_way']) && in_array($to, [OrderStatus::ON_THE_WAY, OrderStatus::DELIVERY], true);
            if (($reassign && $to !== OrderStatus::COURIER_ASSIGNED && !$handover) || (!$reassign && !$recall && !$release && !$from->canTransitionTo($to, $order->type))) {
                throw OrderTransitionException::illegal($from, $to, $order->order_type);
            }

            // The test order before a restaurant's opening is taken back by the server: delivered, it would be a sale
            if ($to === OrderStatus::DELIVERED && \App\Domain\Agents\Opening\TestOrder::is($order)) {
                throw OrderTransitionException::illegal($from, $to, $order->order_type);
            }

            // Not paid yet: not the store's work, whoever asks and from whatever app. The payment itself passes: it marked
            // the order paid before it asks (MarkOrderAsPaid)
            if ($to === OrderStatus::ACCEPTED && \App\Services\Admin\Orders\OrderSla::awaitsPayment($order)) {
                throw OrderTransitionException::awaitingPayment();
            }

            // Owner decision 4: RIZQIM's commission on a delivered order paid into the store's own provider account goes
            // back only after a two-person check (a refund request asked by one member and approved by another, or a
            // held cabinet refund proposed and confirmed: StoreRefundReviewDecision). Cash orders are not concerned
            if ($to === OrderStatus::REFUNDED && $from === OrderStatus::DELIVERED && \App\Services\Payment\StoreOwnRefund::isStoreOwned($order)
                && !($actor === null && !empty($options['refunded_by_provider']))
                && !$this->twoPersonCheckHolds($order, $actor, $options['two_person_check'] ?? null)) {
                throw new OrderTransitionException(
                    "Restoran o'z hisobiga olgan buyurtmani bitta xodim qaytara olmaydi: komissiya faqat ikki xodim tekshiruvidan keyin qaytadi. "
                    . "Boshqaruv markazida pulni qaytarish so'rovini yarating — uni boshqa xodim tasdiqlaydi.",
                    422,
                    'two_person_check',
                );
            }

            $cancellation = $to->isCancellation() ? $this->cancellation($order, $from, $actor, $options) : [];

            // Phase 8 (H1 review M2): the person agreed to other money than is on the order now. The payment callbacks
            // take the order's lock too, so nothing lands between this and the refund below. After every refusal of the
            // move itself: who may not cancel hears nothing of the money
            $shown = array_filter($options['expect_money'] ?? [], fn ($value) => $value !== null);
            if ($cancellation && $shown !== [] && !$this->moneyIs($order, $shown)) {
                throw OrderTransitionException::moneyMoved($from, $order->order_type, app(\App\Domain\Partner\Orders\CancelPreview::class)->of($order, $to));
            }

            // P2-33: the kitchen correcting itself is not news: a line recalled from a ready order (ready -> preparing),
            // and the order becoming ready again after that (it has been ready before: only a recall leaves `ready`
            // for the kitchen). The customer and the couriers already heard "ready" once; staff screens still get
            // the real-time events
            // Phase 7 (K0): so is a release: the customer never heard of the courier, the kitchen has nothing new.
            // Not when the kitchen finished the order while the courier waited (assigned from `preparing`, now
            // `ready`): nobody heard "ready" yet (P2-33 kept the status), so this move is that news, told once as if
            // the kitchen had finished without a courier (unless the order was ready before: the check after it).
            // So is a hand-over on the way: the customer heard "on its way" already (K1 tells who the courier is now)
            $quiet = $recall || ($release && !$finishedMeanwhile) || $handover || ($to === OrderStatus::READY
                && OrderStatusHistory::where('order_id', $order->id)->where('status', OrderStatus::READY->value)->exists());

            $self = !empty($options[SelfDelivery::OPTION]) && !$release && $actor !== null && $courierId === null && $order->courier_id === null && $to->isOnTheWay();
            $courier = match (true) {
                $release => null,
                // Stage 2 of docs/PHASE8_COURIERS_PLAN.md: RIZQIM's courier who has accepted this very order. Never asked for by a request
                isset($options[FleetAssignments::COURIER]) => FleetAssignments::accepter($order, $options[FleetAssignments::COURIER]) ?? throw OrderTransitionException::invalidCourier(),
                $self => SelfDelivery::carrier($actor, (int) $order->store_id) ?? throw OrderTransitionException::forbidden(),
                default => $this->resolveCourier($order, $to, $actor, $courierId),
            };

            // Phase 7 (K0): the delivery side of the move (a store with the `courier_app` flag and a bound tracker,
            // else null). guard() may refuse before anything is written
            $deliveries = $this->deliveryTracker($order);
            $move = $deliveries !== null
                ? new \App\Domain\Courier\Contracts\DeliveryMove($order, $from, $to, $actor, $previousCourierId, $courier, $release, $options, $courier !== null && $courierId === null && !$self && !isset($options[FleetAssignments::COURIER]))
                : null;
            if ($move !== null) {
                $deliveries->guard($move);
            }

            $order->update(array_filter([
                'status' => $to->value,
                'courier_id' => $courier?->id,
            ]) + $cancellation + ($release ? ['courier_id' => null] : []) + ($self ? ['self_by' => $courier->id] : [])
                + ($to === OrderStatus::DELIVERED ? app(\App\Domain\Pos\Shifts\SelfDeliveryCash::class)->brought($order) : []));

            if ($courier) {
                $this->recordAssignment($order, $courier, $actor);
            } elseif ($release) {
                $this->closeAssignment($order);
            }

            // P2-11: a ready order is ready in the kitchen too, whoever marked it (kitchen display, panel, Telegram).
            // P2-33: so is an order that left the kitchen (on its way, handed over): its lines are closed, so the board's
            // items_ready stays right and no ticket keeps waiting for food that is gone
            // P6-13: a counter order paid first is closed while the kitchen still cooks its queue number: its lines stay
            $tracker = app()->bound(\App\Domain\Pos\Contracts\PickupTracker::class) ? app(\App\Domain\Pos\Contracts\PickupTracker::class) : null;
            $keepsKitchen = $to === OrderStatus::DELIVERED && $tracker !== null && $tracker->keepsKitchen($order);
            // Phase 7 (K0): a release back to `ready` is no "ready" of the kitchen: its lines stay as they are (a
            // release to `ready` because the kitchen finished meanwhile has no line left to mark)
            if (!$keepsKitchen && !$release && in_array($to, [OrderStatus::READY, OrderStatus::ON_THE_WAY, OrderStatus::DELIVERY, OrderStatus::DELIVERED], true)) {
                // P3-12: a POS line sent to the kitchen too; a POS line never sent (held) and a voided one stay as they are
                // P6-31: a combo's part lines with it
                \App\Models\OrderItem::withComboParts()->where('order_id', $order->id)->whereIn('kitchen_status', \App\Enums\KitchenItemStatus::cookingValues())
                    ->where(fn ($query) => $query->whereNotNull('sent_at')->orWhereNull('fire_mode'))
                    ->update(['kitchen_status' => \App\Enums\KitchenItemStatus::READY->value, 'ready_at' => now()]);
            }

            $notes = array_filter([$options['notes'] ?? null, $courier ? "Kuryer: {$courier->name}" : null]);
            if ($release) {
                $released = $previousCourierId !== null ? User::whereKey($previousCourierId)->value('name') : null;
                $notes[] = "Kuryer bo'shatildi" . ($released !== null ? ": {$released}" : '');
                if ($finishedMeanwhile) {
                    $notes[] = "Oshxona barcha taomlarni tayyorlab bo'lgan";
                }
            }
            if ($cancellation) {
                $notes[] = 'Sabab: ' . CancelReason::from($cancellation['cancel_reason'])->label()
                    . ($cancellation['cancel_note'] !== null ? " ({$cancellation['cancel_note']})" : '');
            }
            $manualRefund = false;

            // Phase 7 (K0): a delivery that failed at the door gives nothing back to the stock: the food is waste. By
            // its reason, or because the tracker said so in guard() (the order's delivery had failed already and it
            // is cancelled later with any reason, by any path)
            $wasted = $cancellation && (!CancelReason::from($cancellation['cancel_reason'])->restocks() || !($move?->restocks() ?? true))
                ? $this->wastedItems($order)
                : null;

            if ($to->isCancellation()) {
                if ($wasted === null) {
                    $this->restoreStock($order);
                } else {
                    $notes[] = "Tayyorlangan taom bekor bo'ldi (qoldiqqa qaytarilmadi)" . ($wasted !== [] ? ': ' . implode(', ', array_map(
                        fn (array $line) => "{$line['product_name']} × {$line['quantity']}",
                        $wasted,
                    )) : '');
                }
                $this->refundKeshbek($order);

                if ($providerNote = $this->refundThroughProvider($order, $to)) {
                    $notes[] = $providerNote;
                }
                if ($refundNote = $this->flagManualRefund($order, $to)) {
                    $notes[] = $refundNote;
                    $manualRefund = true;
                }
                // Review L: money a till took for it goes back at the till, and no till takes more
                $atTill = RefundPlan::locked($order)->till;
                if ($atTill !== null) {
                    $notes[] = \App\Domain\Pos\Billing\TillMoney::GIVEN_BACK_BY . ' Summa: ' . number_format($atTill->toFloat(), 0, '.', ' ') . " so'm.";
                }
                \App\Domain\Pos\Billing\OnlineTillPayment::cancelled($order, $actor);
            }

            if ($to === OrderStatus::REFUNDED) {
                // The food was delivered, so no stock comes back; the store's ledger first, then the customer's keshbek
                if ($ledgerNote = $this->reverseDelivery($order, $actor, !empty($options['courier_fault']))) {
                    $notes[] = $ledgerNote;
                }
                $this->refundKeshbek($order);

                if (empty($options['refunded_by_provider']) && ($providerNote = $this->refundThroughProvider($order, $to))) {
                    $notes[] = $providerNote;
                }
                if (empty($options['refunded_by_provider']) && ($refundNote = $this->flagManualRefund($order, $to))) {
                    $notes[] = $refundNote;
                    $manualRefund = true;
                }
            }

            OrderStatusHistory::create([
                'order_id' => $order->id,
                'user_id' => $actor?->id,
                'from_status' => $from->value,
                'status' => $to->value,
                'notes' => $notes ? implode(' | ', $notes) : null,
            ]);

            $this->audit($order, $from, $to, $actor, $cancellation, $courier, $options, [
                // Phase 7 (K0): a release names the courier taken off; a failed delivery the food that was wasted
                'released_courier_id' => $release ? $previousCourierId : null,
                'no_restock' => $wasted !== null ? true : null,
                'wasted_items' => $wasted,
            ]);

            // P6-13: the pickup queue (an online pickup order's number and state, a cancelled number leaving the board)
            $tracker?->statusChanged($order, $from, $to);

            // L review 2 #1: a kitchen on paper gets an online order's ticket however it was accepted (the till, the panel,
            // the partner app, Telegram, by itself), and the void of one cancelled while it cooks. One for later waits
            // for its kitchen time (ScheduledPickup::fire); a POS order's lines are asked for where they are sent
            if (!$order->channel->isPos()) {
                $this->kitchenPaper($order, $from, $to);
            }

            // Phase 7 (K0): the delivery row and the courier's money follow the move, in its transaction
            if ($move !== null) {
                $deliveries->record($move);
            }
            if ($to->isCancellation()) {
                app(\App\Domain\Fleet\FleetEarnings::class)->canceled($order);
            }
            // Stage 2 of docs/PHASE8_COURIERS_PLAN.md: an accepted order of a store that chose RIZQIM: a courier is looked for from here on
            if ($to === OrderStatus::ACCEPTED) {
                app(\App\Domain\Fleet\Chain\DeliveryChain::class)->begin($order);
            }

            if ($to === OrderStatus::DELIVERED) {
                // In a savepoint: a failed booking (a deadlock too, review H1) is rolled back to it, marked on the order,
                // alerted and retried, never fails the delivery. Only if the marker cannot be written either (the
                // transaction is aborted) does book() throw: the delivery then rolls back whole, no event is sent
                $this->settlements->book($order, $actor?->id);
            }

            // Both events dispatch after commit (ShouldDispatchAfterCommit)
            // Phase 7 (K0): a hand-over on the way is not quiet for the listener: the customer part alone is left out
            // (customerQuiet), so the new courier gets the "on its way" card with its own `complete` button
            // Phase 7 (K1-S2): with the courier app the customer hears of a courier when it is certain, not of every offer
            // (App\Domain\Courier\Notify\CustomerCourier)
            $customerQuiet = $handover || ($move !== null && $to === OrderStatus::COURIER_ASSIGNED);
            event($to->isCancellation() ? new OrderCancelled($order) : new OrderStatusUpdated($order, $quiet && !$handover, $customerQuiet));
            // Real-time hints for the Mini App (Reverb; queued, after commit, ids and status only)
            event(new OrderStatusChangedBroadcast($order, $previousCourierId));
            if ($courier) {
                event(new OrderAssignedBroadcast($order));
            }

            return new OrderTransitionResult($order, $from, true, $courier, $manualRefund, $quiet, $release ? $previousCourierId : null);
        });
    }

    private function kitchenPaper(Order $order, OrderStatus $from, OrderStatus $to): void
    {
        $tickets = app(\App\Domain\Pos\Kitchen\Tickets\KitchenTicketRequests::class);
        if ($from === OrderStatus::NEW && in_array($to, [OrderStatus::ACCEPTED, OrderStatus::PREPARING], true)) {
            if ($order->getAttribute('pickup_at') === null || $order->getAttribute('kitchen_fired_at') !== null) {
                $tickets->sent($order, $order->items()->pluck('id')->map(fn ($id) => (int) $id)->all(), null, false);
            }
        } elseif ($to->isCancellation() && in_array($from, [OrderStatus::ACCEPTED, OrderStatus::PREPARING, OrderStatus::READY, OrderStatus::COURIER_ASSIGNED], true)) {
            $tickets->voided($order, $order->items()->get()->mapWithKeys(fn (\App\Models\OrderItem $item) => [(int) $item->id => $item->kitchen_status])->all(), null, false, 'Buyurtma bekor qilindi');
        }
    }

    /**
     * Whether a cancellation would give back what the person was shown: the part they named, compared with the decision
     * this very cancellation carries out (RefundPlan).
     *
     * @param  array{refund?: RefundRoute, amount?: Money}  $expected
     */
    private function moneyIs(Order $order, array $expected): bool
    {
        $plan = RefundPlan::locked($order);

        return (!isset($expected['refund']) || $expected['refund'] === $plan->heaviest())
            && (!isset($expected['amount']) || $expected['amount']->equals($plan->total()));
    }

    /**
     * Phase 7 (K0; docs/PHASE7_PLAN.md 5.2, move 4): takes the waiting courier off the order. It goes back to the
     * status it had before `courier_assigned` (from its history; `ready` when the history does not say; corrected by
     * the kitchen lines: releaseTarget), without a courier and without a current assignment. Quiet (result->quiet): the customer is not told, callers send no staff
     * alert, and the kitchen lines are not touched (a plain move to `ready` would make every line ready). The released
     * courier hears it over their channel (OrderStatusChangedBroadcast) and is result->releasedCourierId.
     *
     * One release is not quiet: the order was assigned while it cooked and the kitchen finished its last line while
     * the courier waited (P2-33 keeps `courier_assigned` then, so nobody heard "ready"). It goes to `ready`, not back
     * to `preparing` (no bump is left to move it on), and that is the "ready" news, once: the customer hears it from
     * the OrderStatusUpdated listener, and the caller, seeing result->quiet false, sends the staff alert of a ready
     * order (OrderAlertService::statusChanged($result->order, 'ready')) as every other caller of transition() does.
     * An order that had been ready before (recalled, then assigned) stays quiet.
     *
     * Who: OrderPolicy::releaseCourier (orders.assign_courier, or the staff member who holds the order); a null actor
     * is the system (an offer that expired, a shift that ended). An order on its way is refused with 409
     * `already_picked_up`; an order that waits for no courier (released already, or finished) is the no-op.
     *
     * @param  array<string, mixed>  $options  `notes`, `from` (as transition()); `delivery_cause` and `delivery_source` for
     *                                         the DeliveryTracker (K1: CourierDeliveryTracker), who let go and where from
     *
     * @throws OrderTransitionException
     */
    public function releaseCourier(Order $order, ?User $actor, array $options = []): OrderTransitionResult
    {
        // The target is read under the lock (releaseTarget); READY only fills the parameter
        return $this->transition($order, OrderStatus::READY, $actor, ['courier_release' => true] + array_intersect_key($options, array_flip(['notes', 'from', 'delivery_cause', 'delivery_source'])));
    }

    /**
     * Phase 7 (K0; docs/PHASE7_PLAN.md 5.2 "Qoidalar"): runs $callback with the order's row locked, in a transaction:
     * for the moves of a delivery that change neither the order's status nor its courier (accepted, arrived at the
     * store or at the door, failed, returned, tried again). transition() answers those as its no-op and shows them to
     * no tracker, so their owner (K1) takes the same lock here first: the order row, then the courier's cash account,
     * the shift last (5.4), as a move of transition() does. The callback gets the fresh, locked order and may call
     * transition() for it (the lock is held already); what it returns is returned.
     *
     * @template T
     *
     * @param  \Closure(Order): T  $callback
     * @return T
     */
    public function locked(Order $order, \Closure $callback): mixed
    {
        return DB::transaction(fn () => $callback(Order::whereKey($order->getKey())->lockForUpdate()->firstOrFail()));
    }

    /**
     * Where a release takes the locked order: from `courier_assigned`, the status it was assigned in (the latest move
     * into courier_assigned from another status; a reassignment is courier_assigned -> courier_assigned). Any other
     * status but "on its way" is returned as it is: the caller's no-op.
     *
     * The kitchen lines correct it, as they would have moved the order had no courier waited: assigned from
     * `preparing` with no line left to cook (the last one was bumped meanwhile, no assembly on the expo station is
     * awaited): `ready`, with true: the kitchen finished meanwhile (as `preparing` no bump would be left to move it
     * on). Assigned from `ready` with a line recalled to the cook meanwhile: `preparing` (P2-30; as `ready` that line
     * could not be bumped), and its last bump makes the order ready again, quietly.
     *
     * @return array{0: OrderStatus, 1: bool}
     */
    protected function releaseTarget(Order $order): array
    {
        if (in_array($order->status, [OrderStatus::ON_THE_WAY, OrderStatus::DELIVERY], true)) {
            throw OrderTransitionException::alreadyPickedUp();
        }
        if ($order->status !== OrderStatus::COURIER_ASSIGNED) {
            return [$order->status, false];
        }

        $before = OrderStatusHistory::where('order_id', $order->id)
            ->where('status', OrderStatus::COURIER_ASSIGNED->value)
            ->where('from_status', '!=', OrderStatus::COURIER_ASSIGNED->value)
            ->orderByDesc('id')
            ->value('from_status');
        $before = $before instanceof OrderStatus ? $before : OrderStatus::tryFrom((string) $before);

        // Only the statuses an order is assigned from (OrderStatus::allowedTransitions)
        $before = $before === OrderStatus::PREPARING ? OrderStatus::PREPARING : OrderStatus::READY;

        // The kitchen kept working on the lines while the courier waited (P2-33: with no status move). An order
        // without lines is what its history says
        if (!$order->items()->exists()) {
            return [$before, false];
        }
        return $this->kitchenStillWorks($order)
            ? [OrderStatus::PREPARING, false]
            : [OrderStatus::READY, $before === OrderStatus::PREPARING];
    }

    /**
     * As KitchenService decides "ready" on the last bump: a line is still to cook, or an assembly is awaited. Read under
     * the order's lock (a release; Phase 7 K1: a pickup in a store with `pickup_requires_ready`).
     */
    public function kitchenStillWorks(Order $order): bool
    {
        return $order->items()->whereIn('kitchen_status', \App\Enums\KitchenItemStatus::cookingValues())->exists()
            || (app()->bound(\App\Domain\Pos\Contracts\AssemblyTracker::class)
                && app(\App\Domain\Pos\Contracts\AssemblyTracker::class)->awaitsAssembly($order));
    }

    /**
     * The bound DeliveryTracker when the order's store has the `courier_app` flag or a RIZQIM courier has the order, else null.
     */
    protected function deliveryTracker(Order $order): ?\App\Domain\Courier\Contracts\DeliveryTracker
    {
        // A store without the courier app may have its orders brought by RIZQIM: such an order's delivery follows it all the same,
        // to its end, whatever is switched off meanwhile. Of any other order nothing is asked
        return $this->courierAppOn($order) || FleetAssignments::tracks($order) ? app(\App\Domain\Courier\Contracts\DeliveryTracker::class) : null;
    }

    /**
     * Phase 8: whether the delivery's rules (DeliveryTracker::guard) would refuse this person's request for $to now, a
     * courier the request names left aside. Asks, writes nothing and locks nothing: for what a client offers
     * (NextStatuses), never in place of the guard of the move itself. False in a store without the courier app.
     */
    public function deliveryRefuses(Order $order, OrderStatus $to, User $actor): bool
    {
        $deliveries = $this->deliveryTracker($order);
        if ($deliveries === null) {
            return false;
        }
        $courierId = $order->courier_id !== null ? (int) $order->courier_id : null;
        try {
            $deliveries->guard(new \App\Domain\Courier\Contracts\DeliveryMove($order, $order->status, $to, $actor, $courierId, null, false, ['staff_request' => true]));
        } catch (OrderTransitionException) {
            return true;
        }

        return false;
    }

    /**
     * The `courier_app` flag of the order's store: read (never written) once per store and request, and only when a
     * DeliveryTracker is bound.
     */
    private function courierAppOn(Order $order): bool
    {
        return app()->bound(\App\Domain\Courier\Contracts\DeliveryTracker::class)
            && \App\Features\Features::enabledInRequest(\App\Features\Features::COURIER_APP, (int) $order->store_id);
    }

    /**
     * What a cancellation that restores no stock threw away: the order's lines that are not voided (a voided line was
     * given back or written off at the till already), for the history note and the audit record.
     *
     * @return list<array{product_variant_id: int|null, product_name: string, quantity: int|float}>
     */
    protected function wastedItems(Order $order): array
    {
        return $order->items()->where('kitchen_status', '!=', \App\Enums\KitchenItemStatus::VOID->value)
            ->orderBy('id')
            ->get(['id', 'product_variant_id', 'product_name', 'quantity'])
            ->map(fn (\App\Models\OrderItem $item) => [
                'product_variant_id' => $item->product_variant_id !== null ? (int) $item->product_variant_id : null,
                'product_name' => (string) $item->product_name,
                'quantity' => $item->quantity,
            ])
            ->values()
            ->all();
    }

    /**
     * The audit log (P1-12): every cancellation/rejection with its reason, every refund, and status changes made by
     * staff. A customer's or the system's other moves (payment landing, courier app) are in the status history only.
     *
     * @param  array{cancel_reason?: string, cancel_note?: ?string, cancelled_by?: ?int}  $cancellation
     * @param  array<string, mixed>  $extra  more of the record's context (null values are left out)
     */
    protected function audit(Order $order, OrderStatus $from, OrderStatus $to, ?User $actor, array $cancellation, ?User $courier, array $options, array $extra = []): void
    {
        $byStaff = ($actor?->role?->isStoreStaff() ?? false) || $actor?->role === UserRole::SUPER_ADMIN;

        $action = match (true) {
            $to === OrderStatus::CANCELED => 'order.cancelled',
            $to === OrderStatus::REJECTED => 'order.rejected',
            $to === OrderStatus::REFUNDED => 'order.refunded',
            $byStaff => 'order.status_changed',
            default => null,
        };

        if ($action === null) {
            return;
        }

        app(\App\Services\Audit\AuditLogger::class)->record(
            $action,
            $order,
            ['status' => $from->value],
            array_filter(['status' => $to->value, 'courier_id' => $courier?->id], fn ($value) => $value !== null),
            array_filter([
                'short_code' => $order->short_code,
                'reason' => $cancellation['cancel_reason'] ?? null,
                ...$extra,
                'note' => $cancellation['cancel_note'] ?? ($to === OrderStatus::REFUNDED ? ($options['notes'] ?? null) : null),
                'refunded_by_provider' => $to === OrderStatus::REFUNDED ? !empty($options['refunded_by_provider']) : null,
                // Owner decision 4: the two-person check a store-owned delivered order's refund went through
                'two_person_check' => $to === OrderStatus::REFUNDED ? ($options['two_person_check'] ?? null) : null,
                // RIZQIM bears this refund, not the store
                'courier_fault' => $to === OrderStatus::REFUNDED && !empty($options['courier_fault']) ? true : null,
                'total_price' => in_array($to, [OrderStatus::CANCELED, OrderStatus::REJECTED, OrderStatus::REFUNDED], true) ? $order->total_price : null,
                'payment_method' => $order->payment_method,
            ], fn ($value) => $value !== null),
            ['actor' => $actor],
        );
    }

    /**
     * Owner decision 4: whether the two-person check a refund of a delivered store-owned order names really took place,
     * read under the order's lock: `refund_request:<id>` — a pending request for this order asked by someone other than
     * $actor (RefundRequestService::approve refunds before it marks the request approved); `store_refund_review` — a
     * pending cabinet refund of this order proposed by someone other than $actor (StoreRefundReviewDecision). Anything
     * else, or the asker/proposer acting alone, is no check.
     */
    protected function twoPersonCheckHolds(Order $order, ?User $actor, mixed $check): bool
    {
        if ($actor === null || !is_string($check)) {
            return false;
        }

        if (preg_match('/^refund_request:(\d+)$/', $check, $match) === 1) {
            $request = \App\Models\OrderRefundRequest::query()->whereKey((int) $match[1])->where('order_id', $order->id)
                ->where('status', \App\Models\OrderRefundRequest::PENDING)
                ->first(['id', 'requested_by']);
            // Review finding 7: an asker whose account was deleted (requested_by NULL) is no "different person"
            if ($request !== null && $request->requested_by === null) {
                throw self::requesterMissing();
            }

            return $request !== null && (int) $request->requested_by !== (int) $actor->id;
        }

        if ($check === 'store_refund_review') {
            return \App\Models\Payment::query()->where('order_id', $order->id)->get(['id', 'payload'])
                ->contains(function (\App\Models\Payment $payment) use ($actor) {
                    $review = \App\Services\Payment\StoreRefundReview::of($payment);

                    return ($review['status'] ?? null) === \App\Services\Payment\StoreRefundReview::PENDING
                        && is_numeric($review['proposed_by'] ?? null) && (int) $review['proposed_by'] !== (int) $actor->id;
                });
        }

        return false;
    }

    /**
     * Review finding 7: a refund request whose asker's account was deleted cannot be the first person of a two-person
     * check; the admin makes a new request (and another member approves it).
     */
    public static function requesterMissing(): OrderTransitionException
    {
        return new OrderTransitionException(
            "Bu so'rovni yaratgan xodimning akkaunti o'chirilgan: ikki kishilik tekshiruv bajarilmaydi. "
            . "So'rovni rad eting va yangi qaytarish so'rovini yarating — uni boshqa xodim tasdiqlaydi.",
            422,
            'requester_missing',
        );
    }

    /**
     * The one way to refund a delivered order (super_admin; a null actor is the system, e.g. a refund Payme made).
     * Calling it again is a no-op. Owner decision 4: an order paid into the store's own account needs $twoPersonCheck
     * (the refund request or store refund review it went through) when a person refunds it.
     *
     * @throws OrderTransitionException
     */
    public function refund(Order $order, ?User $actor, string $reason, bool $refundedByProvider = false, ?string $twoPersonCheck = null, bool $courierFault = false): OrderTransitionResult
    {
        if (trim($reason) === '') {
            throw new OrderTransitionException("Qaytarish sababini kiriting.", 422, 'reason');
        }

        return $this->transition($order, OrderStatus::REFUNDED, $actor, array_filter([
            'notes' => trim($reason),
            'refunded_by_provider' => $refundedByProvider,
            // Owner decision 4: required for a delivered order paid into the store's own account (see transition)
            'two_person_check' => $twoPersonCheck,
            // The RIZQIM courier who brought it is to blame: RIZQIM bears it, not the store
            'courier_fault' => $courierFault ?: null,
        ], fn ($value) => $value !== null));
    }

    /**
     * Staff an order of this store may be handed to: couriers, managers and owners (who stand in for couriers);
     * an assigner tied to a branch (a branch manager) only picks from their branch, store-wide staff or the owner. Invited couriers and managers
     * count only once they joined; owners can always act from the admin panel.
     *
     * @return Builder<User>
     */
    public function assignableStaff(int $storeId, ?User $assigner): Builder
    {
        // P2-33: the branch the assigner acts in (their own, or a PIN session's terminal branch)
        $acting = $assigner !== null ? app(\App\Services\Auth\PermissionService::class)->actingBranchId($assigner) : null;

        return User::query()
            ->where('store_id', $storeId)
            ->whereIn('role', [UserRole::COURIER->value, UserRole::MANAGER->value, UserRole::OWNER->value])
            // P4-31: a blocked account cannot take or work an order
            ->whereNull('blocked_at')
            // K3: nor can the closed account of the store reviewers: nobody can sign in to it
            ->tap(app(StaffReview::class)->withoutClosed(...))
            ->where(function (Builder $query) {
                $query->where('role', UserRole::OWNER->value)
                    ->orWhere(fn (Builder $query) => $this->joined($query));
            })
            // P2-30: anyone tied to a branch who may assign (a manager by default; any role the store grants it to);
            // P2-33: and a PIN session on a branch terminal (the terminal's branch)
            ->when($acting !== null, function (Builder $query) use ($acting) {
                $query->where(function (Builder $query) use ($acting) {
                    $query->where('branch_id', $acting)
                        ->orWhereNull('branch_id')
                        ->orWhere('role', UserRole::OWNER->value);
                });
            });
    }

    /**
     * The store's courier with the fewest orders in hand, preferring the order's branch, then store-wide couriers,
     * then other branches; ties go to the lowest id. The owner stands in when the store has no courier.
     */
    public function leastLoadedCourier(Order $order): ?User
    {
        $inHand = array_map(fn (OrderStatus $status) => $status->value, OrderStatus::withCourier());

        $courier = User::query()
            ->where('store_id', $order->store_id)
            ->where('role', UserRole::COURIER->value)
            ->whereNull('blocked_at')
            ->tap(app(StaffReview::class)->withoutClosed(...))
            ->where(fn (Builder $query) => $this->joined($query))
            ->addSelect(['active_orders' => Order::query()
                ->selectRaw('count(*)')
                ->whereColumn('orders.courier_id', 'users.id')
                ->whereIn('orders.status', $inHand)])
            ->orderByRaw('CASE WHEN users.branch_id = ? THEN 0 WHEN users.branch_id IS NULL THEN 1 ELSE 2 END', [$order->branch_id])
            ->orderBy('active_orders')
            ->orderBy('users.id')
            ->first();

        return $courier ?? User::where('store_id', $order->store_id)
            ->where('role', UserRole::OWNER->value)
            ->whereNull('blocked_at')
            ->orderBy('id')
            ->first();
    }

    /**
     * Staff who can see and move the order: they claimed their Telegram invite (no pending token, a real Telegram
     * account rather than a 'temp_…' placeholder), or they signed in to a Rizqim app (P1-36: an app-only courier,
     * the restaurant's own or the Rizqim fleet, has a live personal device and no Telegram). An unclaimed invite with
     * neither could never see the order. How they hear about it is NotificationRouter's business (Telegram when they
     * have it, otherwise push).
     */
    protected function joined(Builder $query): Builder
    {
        return $query->where(fn (Builder $query) => $query
            ->where(fn (Builder $query) => $query->whereNull('telegram_invite_token')
                ->whereNotNull('telegram_id')
                ->where('telegram_id', 'not like', 'temp\\_%'))
            ->orWhereExists(fn ($devices) => $devices->selectRaw('1')->from('devices')
                ->whereColumn('devices.user_id', 'users.id')
                ->whereNull('devices.revoked_at')));
    }

    /**
     * The cancel_reason option as a CancelReason, null when missing or unknown.
     */
    protected function requestedReason(array $options): ?CancelReason
    {
        $reason = $options['cancel_reason'] ?? null;

        return $reason instanceof CancelReason ? $reason : CancelReason::tryFrom((string) $reason);
    }

    /**
     * Whether the order is already cancelled by this customer themselves (customer_request, cancelled_by them).
     */
    protected function cancelledByCustomer(Order $order, ?User $actor): bool
    {
        return $actor !== null
            && $order->status === OrderStatus::CANCELED
            && $order->cancel_reason === CancelReason::CUSTOMER_REQUEST
            && (int) $order->cancelled_by === (int) $actor->id;
    }

    /**
     * The cancel_reason/cancel_note/cancelled_by columns of a cancellation, after checking the reason may be given.
     *
     * @return array{cancel_reason: string, cancel_note: ?string, cancelled_by: ?int}
     */
    protected function cancellation(Order $order, OrderStatus $from, ?User $actor, array $options): array
    {
        $reason = $this->requestedReason($options);

        if (!$reason) {
            throw OrderTransitionException::reasonRequired();
        }

        $allowed = match (true) {
            !empty($options['customer']) => $reason === CancelReason::CUSTOMER_REQUEST,
            $actor !== null => $reason !== CancelReason::PAYMENT_TIMEOUT,
            default => true,
        };
        if (!$allowed) {
            throw OrderTransitionException::reasonNotAllowed();
        }
        // Phase 7 (K0): a delivery that failed at the door: a delivery order on its way (appliesTo), and only in a store
        // with the courier app (with the flag off no reason, list or stock rule differs from before), or of an order RIZQIM brings
        if ($reason->isDeliveryFailure()
            && (!$reason->appliesTo($order->order_type, $from)
                || (!\App\Features\Features::enabledInRequest(\App\Features\Features::COURIER_APP, (int) $order->store_id) && !FleetDelivery::isOf($order)))) {
            throw OrderTransitionException::reasonNotAllowed();
        }
        if (!$reason->appliesTo($order->order_type, $from)) {
            throw OrderTransitionException::noShowNotApplicable();
        }

        $note = trim((string) ($options['cancel_note'] ?? ''));

        return [
            'cancel_reason' => $reason->value,
            'cancel_note' => $note === '' ? null : mb_substr($note, 0, 500),
            'cancelled_by' => $actor?->id,
        ];
    }

    protected function resolveCourier(Order $order, OrderStatus $to, ?User $actor, ?int $courierId): ?User
    {
        if ($courierId !== null) {
            if (!$to->isWithCourier()) {
                throw OrderTransitionException::courierNotApplicable();
            }

            if ($actor && Gate::forUser($actor)->denies('assignCourier', $order)) {
                throw OrderTransitionException::forbidden();
            }

            return $this->assignableStaff((int) $order->store_id, $actor)->whereKey($courierId)->first()
                ?? throw OrderTransitionException::invalidCourier();
        }

        if (!$to->isWithCourier() || $order->courier_id) {
            return null;
        }

        // Phase 7 (K1-S2): in a store with the courier app the system gives an order only to somebody on shift who has
        // not declined it and has a hand free; with nobody, the staff choose
        if ($this->courierAppOn($order) && app()->bound(\App\Domain\Courier\Contracts\DeliveryDispatcher::class)) {
            return app(\App\Domain\Courier\Dispatch\OrderDispatcher::class)->choose($order)
                ?? throw new OrderTransitionException("Smenada bo'sh kuryer topilmadi: avval kuryerni o'zingiz biriktiring.", 409, 'courier_unavailable');
        }

        $picked = $this->leastLoadedCourier($order) ?? throw OrderTransitionException::noCourier();
        // Delivery stage 1: where whoever sends the order off carries it, the owner is nobody's stand-in
        if ($picked->role !== UserRole::COURIER && SelfDelivery::isStaffs($order)) {
            throw OrderTransitionException::noCourier();
        }

        return $picked;
    }

    protected function recordAssignment(Order $order, User $courier, ?User $actor): void
    {
        $this->closeAssignment($order);

        if (!$order->branch_id) {
            return; // assigned_branch_id is required
        }

        OrderAssignment::create([
            'order_id' => $order->id,
            'courier_id' => $courier->id,
            'assigned_by' => $actor->id ?? $courier->id,
            'assigned_branch_id' => $order->branch_id,
            'is_current' => true,
            'assigned_at' => now(),
        ]);
    }

    /**
     * The order's current assignment row is over (another courier takes it, or the courier is released).
     */
    protected function closeAssignment(Order $order): void
    {
        OrderAssignment::where('order_id', $order->id)
            ->where('is_current', true)
            ->update(['is_current' => false, 'unassigned_at' => now()]);
    }

    protected function restoreStock(Order $order): void
    {
        // P3-12: a voided POS line already gave its portion back, or was cooked and thrown away (PosOrderService::void)
        $items = $order->items()->where('kitchen_status', '!=', \App\Enums\KitchenItemStatus::VOID->value)
            ->get(['product_variant_id', 'quantity', 'batch_id', 'batch_quantity', 'batch_taken', 'stock_taken']);

        // What each line took from its variant's stock when it was sold (stock_taken; null: none, the variant was not
        // under stock control then), not its quantity. Decimal quantities (P1-21: 0.5 kg) are added exactly
        $quantities = [];
        foreach ($items->whereNotNull('product_variant_id')->whereNotNull('stock_taken') as $item) {
            $variantId = (int) $item->product_variant_id;
            $quantities[$variantId] = ($quantities[$variantId] ?? Quantity::zero())->plus($item->stock_taken);
        }
        ksort($quantities);

        // Variant id order, as CreateOrderAction locks them, so a cancel and a checkout cannot deadlock. A variant taken
        // out of stock control meanwhile (NULL) stays uncounted
        foreach ($quantities as $variantId => $quantity) {
            if ($quantity->isPositive()) {
                ProductVariant::withTrashed()->whereKey($variantId)->whereNotNull('stock')->increment('stock', $quantity->toString()); // @phpstan-ignore argument.type
            }
        }

        // Then the batches the lines were taken from (batch id order, as checkout locks them)
        $batches = [];
        foreach ($items->whereNotNull('batch_id') as $item) {
            $batchId = (int) $item->batch_id;
            $batches[$batchId] = ($batches[$batchId] ?? Quantity::zero())->plus($item->takenFromBatch());
        }
        if ($batches !== []) {
            app(\App\Services\Catalog\BatchService::class)->restore($batches);
        }
    }

    /**
     * Gives the keshbek still on the order back to the customer's balance: each paid keshbek payment minus what
     * approved refund requests already returned from it (the Boshqaruv markazi's partial refunds, as
     * RefundRequestService::balanceOf counts them), nothing when nothing is left. An old order without any keshbek
     * payment row (no request can have refunded any of it) gives back its total, with the record its debit never had
     * (refundUnrecordedKeshbek). Review L4: only without any row, whatever its status: an order whose keshbek row
     * exists but is no longer paid (given back already, refunded or cancelled) gets nothing back again.
     * What goes back which way is RefundPlan's decision (here, in refundThroughProvider and flagManualRefund).
     */
    protected function refundKeshbek(Order $order): void
    {
        if (!RefundPlan::returnsToBalance($order)) {
            return;
        }

        $plan = RefundPlan::locked($order);
        if ($plan->unrecorded !== null) {
            $this->refundUnrecordedKeshbek($order, $plan->unrecorded);
        }
        foreach ($plan->balance as ['payment' => $payment, 'left' => $left, 'returned' => $before]) {
            $this->creditBalance($order, $left);

            $payment->update([
                'status' => PaymentStatus::REFUNDED,
                'cancelled_at' => now(),
                'payload' => array_merge($payment->payload ?? [], array_filter([
                    'refunded_to_balance' => $left->toFloat(),
                    'refunded_to_balance_by_requests' => $before->isPositive() ? $before->toFloat() : null,
                    'refunded_at' => now()->toIso8601String(),
                ], fn ($value) => $value !== null)),
            ]);
        }

        if ($plan->stranded?->isNotEmpty()) {
            // Cannot happen today (RefundPlan); should it, a person has to look: a refund request gives this money back. The
            // flag moves nothing; it keeps the payment in the admin panel's list of money owed (RefundsOwedSource) until then
            foreach ($plan->stranded as $payment) {
                $payment->update(['payload' => array_merge(\Illuminate\Support\Arr::except($payment->payload ?? [], [\App\Services\Payment\StoreOwnRefund::SETTLED]), [
                    'manual_refund_required' => true,
                    'manual_refund_reason' => 'other_money_on_keshbek_order',
                    'manual_refund_flagged_at' => now()->toIso8601String(),
                ])]);
            }
            Log::critical("Keshbek order {$order->uuid} has other paid money: only the keshbek went back, refund the rest by a refund request", [
                'order_id' => $order->id,
                'payment_ids' => $plan->stranded->map(fn (\App\Models\Payment $payment) => (int) $payment->id)->all(),
                'amount' => Money::sum(...$plan->stranded->pluck('amount')->all())->toString(),
            ]);
        }

        $order->update(['payment_status' => PaymentStatus::REFUNDED->value]);
    }

    /**
     * Owner decision B: a legacy keshbek order whose debit left no keshbek payment row (the code of the time debited
     * the balance and wrote nothing) gets its total back, and the row it never had, in the same transaction: provider
     * keshbek, the total, refunded, the give-back in the payload as for any cancellation (refunded_to_balance,
     * refunded_at) and `backfilled_without_debit_record` with `debited_at` (the order's placing).
     * KeshbekLiabilityReport counts the row as spent at debited_at and as returned at refunded_at, so the debit and the
     * give-back are both recorded and the reconciliation's difference (−total while the order stood) is 0 again;
     * KeshbekHistory shows both. The payment is written refunded, never paid: nothing else can take it for money still
     * on the order. Callers hold the order's lock (refund: the order is then refunded, so this runs once).
     */
    private function refundUnrecordedKeshbek(Order $order, Money $total): void
    {
        if (!$total->isPositive()) {
            return;
        }
        $this->creditBalance($order, $total);

        \App\Models\Payment::create([
            'order_id' => $order->id,
            'store_id' => $order->store_id,
            'merchant_scope' => \App\Models\Payment::merchantScopeOf($order),
            'provider' => 'keshbek',
            'amount' => $total->toString(),
            'status' => PaymentStatus::REFUNDED,
            'cancelled_at' => now(),
            'payload' => [
                'refunded_to_balance' => $total->toFloat(),
                'refunded_at' => now()->toIso8601String(),
                'backfilled_without_debit_record' => true,
                'debited_at' => ($order->created_at ?? now())->toIso8601String(),
            ],
        ]);
    }

    private function creditBalance(Order $order, Money $amount): void
    {
        if ($amount->isPositive()) {
            // A numeric string keeps the amount exact; Laravel accepts it although the stub says float|int
            User::whereKey($order->user_id)->increment('balance', $amount->toString()); // @phpstan-ignore argument.type
        }
    }

    /**
     * Money already taken by Click/Payme (or collected cash) cannot be returned from here: the payment stays
     * paid and is flagged for a manual refund. Returns the history note, or null when nothing is owed.
     * Wave P: a Paylov payment is given back in full through Paylov's payment/cancel instead (RefundPaylovPayment, after
     * the commit; PaylovPayments::refund flags it for a manual refund only if Paylov refuses it for good).
     */
    protected function flagManualRefund(Order $order, OrderStatus $to): ?string
    {
        $plan = RefundPlan::locked($order);

        return $plan->manual !== null ? $this->flagPaymentsForManualRefund($order, $to, $plan) : null;
    }

    /**
     * Wave P: the full refund of the order's paid Paylov payments through Paylov's payment/cancel, queued for after the
     * commit (RefundPaylovPayment). Returns the history note, or null when there is none.
     */
    protected function refundThroughProvider(Order $order, OrderStatus $to): ?string
    {
        $plan = RefundPlan::locked($order);
        if ($plan->provider->isEmpty()) {
            return null;
        }

        foreach ($plan->provider as $payment) {
            $payload = $payment->payload ?? [];
            $refund = $payload['paylov']['refund'] ?? null;
            if (!is_array($refund) || !in_array($refund['status'] ?? null, [\App\Services\Payment\Paylov\PaylovPayments::REFUND_REQUESTED, \App\Services\Payment\Paylov\PaylovPayments::REFUND_RETRYING], true)) {
                $payload['paylov']['refund'] = [
                    'status' => \App\Services\Payment\Paylov\PaylovPayments::REFUND_REQUESTED,
                    'reason' => "order_{$to->value}",
                    'requested_at' => now()->toIso8601String(),
                ];
                $payment->update(['payload' => $payload]);
            }
            \App\Jobs\RefundPaylovPayment::dispatch((int) $payment->id);
        }

        return "To'lov Paylov orqali mijozga avtomatik qaytarilmoqda: " . number_format($plan->providerAmount()->toFloat(), 0, '.', ' ') . " so'm.";
    }

    /**
     * What approved refund requests already gave back of a delivered order is not owed again: the note names the rest,
     * and null when nothing is left. RefundPlan's amount is the whole of what was paid; a cancellation keeps to it, as
     * its preview does (CancelPreview): a request is refused while the order is active, so no part came before one.
     */
    protected function flagPaymentsForManualRefund(Order $order, OrderStatus $to, RefundPlan $plan): ?string
    {
        $allocated = $to !== OrderStatus::REFUNDED ? [] : \App\Services\Admin\Orders\RefundRequestService::balanceOf($plan->manual ?? [],
            \App\Services\Admin\Orders\RefundRequestService::approvedRequests([(int) $order->id])->get())['allocated'];
        $returned = Money::min($plan->manualAmount, Money::sum(...array_values($allocated)));
        $amount = $plan->manualAmount->minus($returned);
        if ($returned->isPositive() && !$amount->isPositive()) {
            return null;
        }

        foreach ($plan->manual ?? [] as $payment) {
            $payment->update(['payload' => array_merge(\Illuminate\Support\Arr::except($payment->payload ?? [], [\App\Services\Payment\StoreOwnRefund::SETTLED]), [
                'manual_refund_required' => true,
                'manual_refund_reason' => "order_{$to->value}",
                'manual_refund_flagged_at' => now()->toIso8601String(),
            ])]);
        }

        $stores = $plan->byStore;
        $cash = $plan->manual?->contains(fn (\App\Models\Payment $payment) => \App\Services\Payment\StoreOwnRefund::isStoreCash($order, $payment)) ?? false;

        Log::warning("Manual refund required for {$to->value} order {$order->uuid}", [
            'order_id' => $order->id,
            'payment_method' => $order->payment_method,
            'amount' => $amount->toString(),
            'refund_by' => match (true) {
                $stores => \App\Services\Payment\StoreOwnRefund::REFUND_BY,
                $cash => \App\Services\Payment\StoreOwnRefund::REFUND_BY_CASH,
                default => null,
            },
        ]);

        return "To'lov avtomatik qaytarilmadi: " . number_format($amount->toFloat(), 0, '.', ' ')
            . " so'm ({$order->payment_method}) mijozga qo'lda qaytarilishi kerak."
            . ($returned->isPositive() ? ' Avval ' . number_format($returned->toFloat(), 0, '.', ' ') . ' so\'m qaytarilgan.' : '')
            . ($stores ? ' ' . \App\Services\Payment\StoreOwnRefund::LABEL . " (pul restoranning o'z to'lov hisobida, RIZQIM'da emas)." : '')
            . ($cash ? ' ' . \App\Services\Payment\StoreOwnRefund::CASH_LABEL . '.' : '');
    }

    /**
     * Undoes what delivery booked to the store (LedgerService::reverseDeliveredOrder); returns the history note.
     */
    protected function reverseDelivery(Order $order, ?User $actor, bool $courierFault = false): ?string
    {
        $reversed = $this->ledger->reverseDeliveredOrder($order, $actor?->id, $courierFault);
        $uzs = fn (Money $amount) => number_format($amount->toFloat(), 0, '.', ' ') . " so'm";

        $parts = array_filter([
            $reversed['commission']->isPositive() ? "komissiya {$uzs($reversed['commission'])} qaytarildi" : null,
            $reversed['settlement']->isPositive() ? "restoranga o'tkazilgan {$uzs($reversed['settlement'])} qaytarib olindi" : null,
            $reversed['added_to_debt']->isPositive() ? "shundan {$uzs($reversed['added_to_debt'])} hamyonda yo'qligi uchun qarzga yozildi" : null,
        ]);

        return $parts ? 'Moliya: ' . implode(', ', $parts) . '.' : null;
    }
}
