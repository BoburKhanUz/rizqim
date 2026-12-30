<?php

namespace App\Domain\Courier\Deliveries;

use App\Domain\Courier\Contracts\CourierCashBook;
use App\Domain\Courier\Contracts\CourierEarningsBook;
use App\Domain\Courier\Contracts\CourierNotifier;
use App\Domain\Courier\Contracts\DeliveryMove;
use App\Domain\Courier\Contracts\DeliveryTracker;
use App\Domain\Courier\Dispatch\ReadyStep;
use App\Domain\Courier\Enums\CashBooking;
use App\Domain\Courier\Enums\ConfirmationMode;
use App\Domain\Courier\Enums\ConfirmResult;
use App\Domain\Courier\Enums\CourierIssueReason;
use App\Domain\Courier\Enums\CourierKind;
use App\Domain\Courier\Enums\CourierOpType;
use App\Domain\Courier\Enums\DeliveryEventSource;
use App\Domain\Courier\Enums\DeliveryEventType;
use App\Domain\Courier\Enums\DeliveryState;
use App\Domain\Courier\Enums\OfferMode;
use App\Domain\Courier\Events\DeliveryOffered;
use App\Domain\Courier\Events\DeliveryReleased;
use App\Domain\Courier\Events\DeliveryUpdated;
use App\Domain\Courier\Models\CourierSettings;
use App\Domain\Courier\Models\Delivery;
use App\Domain\Courier\Models\DeliveryDecline;
use App\Domain\Courier\Notify\CustomerCourier;
use App\Domain\Courier\Shifts\CourierShifts;
use App\Domain\Delivery\SelfDelivery;
use App\Domain\Fleet\Events\FleetCourierGone;
use App\Domain\Fleet\Fleet;
use App\Domain\Fleet\FleetAssignments;
use App\Domain\Fleet\FleetCouriers;
use App\Enums\OrderStatus;
use App\Enums\OrderType;
use App\Enums\Permission;
use App\Features\Features;
use App\Models\TelegramAction;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Auth\PermissionService;
use App\Services\Order\OrderStatusService;
use App\Services\Order\OrderTransitionException;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

/**
 * Phase 7, K1-S1 (docs/PHASE7_PLAN.md 5.2): the delivery follows its order. Every client changes the order through
 * OrderStatusService::transition, and this writes the `deliveries` row, its journal, the live hints and the notices of
 * that move, in its transaction. Steps a client skipped are filled in, never refused.
 *
 * Options it reads from the move besides those of transition():
 *  - CAUSE (`delivery_cause`, DeliveryEventType): the courier let go of it (DeliveryDispatcher::passOn): what the journal
 *    says of them, and that the next courier was chosen automatically;
 *  - SOURCE (`delivery_source`, DeliveryEventSource): where the move came from, when it is not one of today's routes
 *    (K1-S2 passes DISPATCH);
 *  - BY (`delivery_by`, user id): who caused a move the system makes (K1-S2's passOn: the courier who let go), for the
 *    journal; the move itself has no actor then;
 *  - DeliveryOp::OPTION: the action of the courier app behind the move (K1-S1's sync);
 *  - CODE_OK (`delivery_code_ok`, true): the courier's code was checked under this order's lock (HandoverCode);
 *  - OVERRIDE_LIMIT (`delivery_override_limit`, true): the staff hand the food over above the courier's cash limit
 *    (StaffDeliveries::pickup, which checked their permission; K2);
 *  - SelfDelivery::OPTION (`self_delivery`, true), with the move that gives the order to its actor: they carry it themself
 *    (`deliveries.self`): no shift, no code, no cash account, no pay;
 *  - FoodWord::OPTION: whose food the customer got, as a person decided (StaffIssues, "mark delivered"; K2). With `reassign_on_the_way`:
 *    the order is that courier's again and there is no hand-over to confirm; then the same option with the move to `delivered`.
 */
class CourierDeliveryTracker implements DeliveryTracker
{
    public const CAUSE = 'delivery_cause';

    public const SOURCE = 'delivery_source';

    public const CODE_OK = 'delivery_code_ok';

    public const BY = 'delivery_by';

    public const OVERRIDE_LIMIT = 'delivery_override_limit';

    public function __construct(
        private readonly DeliveryWriter $writer,
        private readonly DeliveryAdoption $adoption,
        private readonly SyncIssues $issues,
        private readonly DeliveryFoods $foods,
    ) {}

    public function guard(DeliveryMove $move): void
    {
        if ($move->order->order_type !== OrderType::DELIVERY) {
            return;
        }
        $delivery = Delivery::query()->where('order_id', $move->order->id)->first();

        if ($move->cancels()) {
            // Food that has left the store is gone, whatever reason the cancellation gives and wherever it comes from; also food that only
            // a courier's late word tells of (an issue nobody has decided)
            if ($delivery !== null && ($delivery->state->hasLeftStore() || $delivery->food_no > 0 || $this->issues->tellOfFood($delivery))) {
                $move->withholdRestock();
            }

            return;
        }

        if ($delivery?->courier_kind === CourierKind::FLEET) {
            $this->refuseOverFleet($move, $delivery);
        }
        // (a store without the courier app, here for an order RIZQIM was asked for, picks as it always has)
        if ($move->courierAutoPicked && $move->courier !== null && Features::enabledInRequest(Features::COURIER_APP, (int) $move->order->store_id)) {
            $this->refuseUnfit($move->courier, $move, $delivery);
        }
        if ($this->isPickup($move)) {
            $this->refuseUnready($move);
        }
        if ($move->to === OrderStatus::DELIVERED && $delivery?->confirm_mode === ConfirmationMode::CODE) {
            $this->refuseUnconfirmed($move, $delivery);
        }
    }

    public function record(DeliveryMove $move): void
    {
        if ($move->order->order_type !== OrderType::DELIVERY || $move->to === OrderStatus::REFUNDED) {
            return;
        }
        // A row made in this move is gone again if the move is refused
        $made = $this->catchUp($move);

        if ($move->release) {
            $this->release($move);
        } elseif ($move->cancels()) {
            $this->cancel($move);
        } elseif ($move->handsOverOnTheWay()) {
            $this->handOver($move);
        } else {
            if ($move->courier !== null) {
                $made = $this->assign($move, $move->courier) || $made;
            }
            if ($this->isPickup($move)) {
                $this->pickUp($move, $made);
            } elseif ($move->to === OrderStatus::DELIVERED) {
                $this->deliver($move);
            }
        }
        if ($move->to === OrderStatus::READY && !$move->release && $move->order->courier_id === null && Fleet::enabled()) {
            // A RIZQIM courier who accepted before the food was ready: the order gets them now. A move of its own, after this one
            $order = $move->order;
            DB::afterCommit(fn () => rescue(fn () => app(FleetAssignments::class)->attach($order)));
        }
    }

    // --- guard()

    /**
     * transition() picked the least loaded courier of the branch by itself: that choice knows no shift and no decline.
     */
    private function refuseUnfit(User $courier, DeliveryMove $move, ?Delivery $delivery): void
    {
        $declined = $delivery !== null && DeliveryDecline::query()->where('delivery_id', $delivery->id)->where('courier_id', $courier->id)->exists();
        if ($declined || !app(CourierShifts::class)->onShift((int) $courier->id, (int) $move->order->store_id)) {
            throw new OrderTransitionException("Smenada bo'sh kuryer topilmadi: avval kuryerni o'zingiz biriktiring.", 409, 'courier_unavailable');
        }
    }

    /**
     * A RIZQIM courier who has accepted is on their way to the store, or has the food: the store neither gives the order to
     * somebody else nor takes it from them (docs/PHASE8_COURIERS_PLAN.md 5.1); it goes back by itself when they fall out. An offer
     * that nobody has accepted holds nobody up: it is withdrawn. So is an order whose food is back at the store: the staff have
     * received it, or, in a store without the courier app, where nobody can say so, its courier has brought it. RIZQIM's team
     * may release one that was not picked up.
     */
    private function refuseOverFleet(DeliveryMove $move, Delivery $delivery): void
    {
        $taken = $move->courier !== null && (int) $move->courier->id !== $delivery->courier_id;
        $byStore = $move->release && $move->actor?->store_id !== null;
        $back = $delivery->state === DeliveryState::FAILED && $delivery->returned_at !== null
            && ($delivery->cash_held_by === null || !Features::enabledInRequest(Features::COURIER_APP, (int) $move->order->store_id));
        if (($taken || $byStore) && $delivery->state !== DeliveryState::OFFERED && !$back) {
            throw $delivery->state === DeliveryState::FAILED && $delivery->returned_at !== null ? FleetAssignments::notBackYet() : FleetAssignments::isRizqims();
        }
        // Nor does the food leave with them, whoever says so, when its payment was taken back meanwhile; food that has left is brought
        $op = DeliveryOp::in($move->options);
        if ($this->isPickup($move) && !$taken && $delivery->state->isBeforePickup() && $op?->offline !== true && $op?->filled !== true) {
            FleetAssignments::refuseUnpaid($move->order);
        }
    }

    /**
     * `pickup_requires_ready`: the food does not leave before the kitchen has finished it. Not asked of a pickup that a
     * `delivered` fills in: that food is with the customer; nor in a store where nobody ever says "ready" (ReadyStep).
     */
    private function refuseUnready(DeliveryMove $move): void
    {
        if (DeliveryOp::in($move->options)?->filled || !CourierSettings::forStore((int) $move->order->store_id)->pickup_requires_ready) {
            return;
        }
        if ($move->from !== OrderStatus::READY && app(OrderStatusService::class)->kitchenStillWorks($move->order)
            && app(ReadyStep::class)->inUse($move->order)) {
            throw new OrderTransitionException("Buyurtma hali tayyor emas: oshxona tugatgach olib keting.", 409, 'not_ready');
        }
    }

    /**
     * Code mode (Z4): the courier needs the customer's code; whoever dispatches couriers and is not the courier may hand
     * over without it (`override`, audited).
     */
    private function refuseUnconfirmed(DeliveryMove $move, Delivery $delivery): void
    {
        if (DeliveryOp::in($move->options)?->confirmResult !== null || !empty($move->options[self::CODE_OK]) || $this->overrides($move)) {
            return;
        }

        throw new OrderTransitionException("Kodni ilova yoki Mini App'da kiriting.", 409, 'confirmation_required');
    }

    private function overrides(DeliveryMove $move): bool
    {
        return $move->actor === null
            || ((int) $move->order->courier_id !== (int) $move->actor->id
                && app(PermissionService::class)->allows($move->actor, Permission::ORDERS_ASSIGN_COURIER, $move->order));
    }

    // --- record()

    /**
     * Moves 1, 2 and 13 before the pickup: the order is this courier's, offered or at once.
     *
     * @return bool whether its delivery was made here
     */
    private function assign(DeliveryMove $move, User $courier): bool
    {
        $order = $move->order;
        $settings = CourierSettings::forStore((int) $order->store_id);
        $delivery = $this->writer->of($order);
        if ($delivery?->courier_kind === CourierKind::FLEET && $delivery->courier_id === (int) $courier->id && !$delivery->state->hasLeftStore()) {
            // Accepted already (FleetAssignments::accept): the order gets its courier now, and the customer hears of them
            app(CustomerCourier::class)->certain($delivery, attached: true);
            event(new DeliveryUpdated($delivery));

            return false;
        }
        $former = $delivery->courier_id ?? $move->previousCourierId;
        $former = $former === (int) $courier->id ? null : $former;
        $delivery ??= $this->adoption->make($order);

        $cause = $this->cause($move);
        $byHand = $move->actor !== null && !$move->courierAutoPicked && $cause === null;
        $self = !empty($move->options[SelfDelivery::OPTION]) && !$move->courierAutoPicked && (int) $courier->id === (int) $move->actor?->id;
        // An order that leaves in the same move was taken, not offered
        $offer = $move->to === OrderStatus::COURIER_ASSIGNED && $settings->offer_mode === OfferMode::OFFER
            && app(CourierShifts::class)->onShift((int) $courier->id, (int) $order->store_id);

        $this->writer->save($delivery, [
            'branch_id' => $order->branch_id,
            'courier_id' => $courier->id,
            'courier_kind' => CourierKind::OWN,
            'self' => $self,
            'state' => $offer ? DeliveryState::OFFERED : DeliveryState::ACCEPTED,
            'offer_expires_at' => $offer ? now()->addSeconds($settings->offer_timeout_s) : null,
            // Chosen by hand it starts over; the dispatcher's own offers are counted (config courier.offers.max_per_order)
            'offers_count' => ($byHand ? 0 : (int) $delivery->offers_count) + ($offer ? 1 : 0),
            // New tries at the customer's code come from the staff only: an order that goes round by itself brings none
            'code_attempts' => $byHand ? 0 : (int) $delivery->code_attempts,
            'assigned_by' => $byHand ? $move->actor->id : null,
            'assigned_at' => now(),
            'accepted_at' => $offer ? null : now(),
            'sequence' => $offer ? 0 : $this->writer->nextSequence((int) $courier->id),
            // They have no app to type the customer's code in
        ] + ($self ? ['confirm_mode' => ConfirmationMode::NONE] : []));

        if ($former !== null) {
            $type = $cause ?? DeliveryEventType::REASSIGNED;
            $this->writer->journal($delivery, $type, $this->source($move), $this->by($move), null, $cause === null
                ? ['from' => $former, 'to' => (int) $courier->id, 'on_the_way' => false] : [], $former);
            event(new DeliveryReleased($delivery, $former));
            $this->tell(fn (CourierNotifier $notifier, User $from) => $notifier->released($delivery, $from), $former);
            app(CourierShifts::class)->settleLater($former, (int) $order->store_id);
        }
        // An offer is not certain yet, and an order that leaves in the same move is told as "on its way"
        if (!$offer && $move->to === OrderStatus::COURIER_ASSIGNED) {
            app(CustomerCourier::class)->certain($delivery);
        }
        // A passed-on order: the courier who let go caused it, the next one was the system's choice
        $this->writer->journal($delivery, $offer ? DeliveryEventType::OFFERED : DeliveryEventType::ASSIGNED, $cause === null ? $this->source($move) : DeliveryEventSource::SYSTEM, $move->actor?->id);
        event(new DeliveryUpdated($delivery));
        if ($offer) {
            event(new DeliveryOffered($delivery, (string) $order->uuid));
            $this->notifier()?->offered($delivery);
            // The shift may be ending right now, unseen by this transaction (K1-S2): looked at again once both are written
            $courierId = (int) $courier->id;
            DB::afterCommit(fn () => rescue(fn () => app(CourierShifts::class)->passOnIfGone($courierId, (int) $order->store_id)));
        } elseif ($move->to === OrderStatus::COURIER_ASSIGNED) {
            $this->notifier()?->assigned($delivery);
        }

        return $delivery->wasRecentlyCreated;
    }

    /** Move 4 with nobody next: the row waits for the next assignment of its order. */
    private function release(DeliveryMove $move): void
    {
        // A button "olaman" sent for this assignment would send the order off with whoever the system picks. Where staff carry
        // orders themselves it only runs out: a press draws the card again, with the buttons the order has now
        $buttons = TelegramAction::query()->where('order_id', $move->order->id)->where('action', 'take')->whereNull('used_at');
        SelfDelivery::on((int) $move->order->store_id) ? $buttons->where('expires_at', '>', now())->update(['expires_at' => now()->subSecond()]) : $buttons->delete();

        $delivery = $this->writer->of($move->order);
        if ($delivery === null || $delivery->state->isFinal() || $delivery->state === DeliveryState::RELEASED) {
            return;
        }
        $former = $delivery->courier_id;
        $fleet = $delivery->courier_kind === CourierKind::FLEET;
        $this->writer->save($delivery, [
            'state' => DeliveryState::RELEASED,
            'courier_id' => null,
            'courier_kind' => CourierKind::OWN,
            'offer_expires_at' => null,
            'assigned_by' => null,
            'assigned_at' => null,
            'accepted_at' => null,
            'sequence' => 0,
        ]);
        $this->writer->journal($delivery, $this->cause($move) ?? DeliveryEventType::RELEASED, $this->source($move), $move->actor?->id, null, [], $former);
        event(new DeliveryUpdated($delivery));
        if ($former !== null) {
            event(new DeliveryReleased($delivery, $former));
            $this->tell(fn (CourierNotifier $notifier, User $from) => $notifier->released($delivery, $from), $former);
            app(CourierShifts::class)->settleLater($former, (int) $delivery->store_id);
        }
        if ($fleet && $former !== null) {
            event(new FleetCourierGone((int) $delivery->store_id, (int) $delivery->order_id, (string) $delivery->uuid, $former, $this->cause($move) ?? DeliveryEventType::RELEASED, accepted: true));
        }
    }

    /** Move 5. From an offer it is the accept as well. */
    private function pickUp(DeliveryMove $move, bool $made): void
    {
        $delivery = $this->writer->of($move->order);
        if ($delivery === null || !$delivery->state->isBeforePickup()) {
            return;
        }
        $op = DeliveryOp::in($move->options);
        $at = $op !== null ? $op->occurredAt : now();
        $offered = $delivery->state === DeliveryState::OFFERED;
        $courierId = (int) $delivery->courier_id;
        $this->refuseOverLimit($move, $delivery, $courierId, $op, $made);

        $this->writer->save($delivery, [
            'state' => DeliveryState::PICKED_UP,
            'offer_expires_at' => null,
            // Taken with the food in the same move, or never accepted: the pickup is the accept
            'accepted_at' => $offered || ($move->courier !== null && $delivery->courier_kind !== CourierKind::FLEET) ? $at : $delivery->accepted_at,
            'picked_up_at' => $at,
        ] + ($offered ? ['sequence' => $this->writer->nextSequence($courierId)] : []) + $this->writer->goodsWith($move->order, $delivery, $courierId));
        $this->writer->journal($delivery, DeliveryEventType::PICKED_UP, $this->source($move), $move->actor?->id, $op);
        event(new DeliveryUpdated($delivery));
        if ($delivery->courier_kind === CourierKind::FLEET) {
            // Meets a block on the courier's own row: it sees the pickup, or the pickup comes after it and is refused. Not one that
            // happened without a connection: the food has left, whoever was blocked since (Fleet::mayFinish)
            if ($op?->offline !== true && $courierId === (int) $move->actor?->id && !app(FleetCouriers::class)->mayWork($courierId)) {
                throw new OrderTransitionException('Bu buyurtma endi sizga biriktirilmagan.', 409, 'not_assigned');
            }

            return;
        }
        // Meets an end of the shift on the shift's row (CourierShifts::end)
        app(CourierShifts::class)->lockOpen($courierId, (int) $delivery->store_id);
    }

    /**
     * K2: the courier's cash limit, under the lock of their account. Refused here, the whole move is rolled back: an order whose
     * courier the system chose in this very move has none again (`assign_first`), so that somebody can be named and pay in.
     * A delivery that this move made ($made) goes with it: `delivery_uuid` is null then, and the client goes on by the order and `courier_id`.
     *
     * @throws OrderTransitionException
     */
    private function refuseOverLimit(DeliveryMove $move, Delivery $delivery, int $courierId, ?DeliveryOp $op, bool $made): void
    {
        try {
            app(CourierCashBook::class)->beforePickup($move->order, $delivery, $courierId, $op, !empty($move->options[self::OVERRIDE_LIMIT]));
        } catch (OrderTransitionException $e) {
            throw $e->reason !== CourierCashBook::CASH_LIMIT ? $e : new OrderTransitionException($e->getMessage(), $e->status, $e->reason, $e->data + [
                'assign_first' => $move->courierAutoPicked,
                'delivery_uuid' => $made ? null : $delivery->uuid,
                'courier_id' => $courierId,
            ]);
        }
    }

    /** Move 7. The steps nobody told us of are filled in. */
    private function deliver(DeliveryMove $move): void
    {
        $delivery = $this->writer->of($move->order);
        if ($delivery === null || $delivery->state->isFinal() || $delivery->courier_id === null) {
            return;
        }
        $order = $move->order;
        $op = DeliveryOp::in($move->options);
        $at = $op !== null ? $op->occurredAt : now();
        // Which food the customer got: the one its courier holds on paper, or what is known of one they do not
        $decided = FoodWord::in($move->options);
        $word = $decided ?? ($delivery->cash_held_by === $delivery->courier_id ? new FoodWord(DeliveryFoods::last($delivery))
            : $this->foods->toldBy($delivery, (int) $delivery->courier_id, $op !== null ? $op->saidAt() : now()));
        $holder = $delivery->cash_held_by !== $delivery->courier_id ? $delivery->cash_held_by : null;
        if ($delivery->handover_pending && !$word->writtenOff) {
            $this->writer->journal($delivery, DeliveryEventType::PICKED_UP, $this->source($move), $move->actor?->id, $op?->filled(), ['handover' => true, 'filled' => true], null, $word->food);
        }

        $confirm = match (true) {
            $delivery->confirm_mode === ConfirmationMode::NONE => ConfirmResult::NONE,
            $op?->confirmResult !== null => $op->confirmResult,
            !empty($move->options[self::CODE_OK]) => ConfirmResult::CODE_OK,
            default => ConfirmResult::OVERRIDE,
        };
        $unpaid = DeliveryWriter::unpaidOnline($order);
        $cash = app(CourierCashBook::class);
        if ($delivery->cash_held_by !== $delivery->courier_id && !$word->writtenOff) {
            // They have the food although nobody said so: a pickup, or a confirmed hand-over, that was skipped. Not where it was written
            // off as theirs: its worth is on their account already
            $cash->beforePickup($order, $delivery, $delivery->courier_id, $op?->filled() ?? DeliveryOp::unseen(), false);
        }

        $this->writer->save($delivery, [
            'state' => DeliveryState::DELIVERED,
            'offer_expires_at' => null,
            'handover_pending' => false,
            'picked_up_at' => $delivery->picked_up_at ?? $at,
            'completed_at' => $at,
            'ended_at' => $at,
            'confirm_result' => $confirm,
            'disputed' => $confirm === ConfirmResult::CODE_MISMATCH,
            'unpaid_online' => $unpaid,
            'cash_to_collect' => DeliveryWriter::cashToCollect($order)->toString(),
        ] + $this->foods->handedOver($delivery, $word) + ($op !== null ? DeliveryWriter::donePoint($order, $op) : []));
        // Before the cash: what cannot be booked is marked on this line (CashOfDelivery::DUE)
        $this->writer->journal($delivery, DeliveryEventType::DELIVERED, $this->source($move), $move->actor?->id, $op, ['confirm_result' => $confirm->value]
            // Lost, and here after all: said to the staff (CashOfDelivery::book). They who say that it was delivered are asked only where it
            // may have been another food
            + ($word->writtenOff && ($decided === null || $decided->unsure) ? [DeliveryFoods::FOUND => $word->opId ?? $op->opId ?? true] : []), null, $word->food);
        $cash->delivered($order, $delivery, $move->actor, $word->writtenOff);

        if ($confirm === ConfirmResult::OVERRIDE) {
            app(AuditLogger::class)->record('delivery.confirmed_without_code', $order, [], ['confirm_result' => $confirm->value], [
                'short_code' => $order->short_code,
                'delivery_uuid' => $delivery->uuid,
                'courier_id' => $delivery->courier_id,
                'code_attempts' => $delivery->code_attempts,
            ], ['actor' => $move->actor]);
        }
        if ($confirm === ConfirmResult::CODE_MISMATCH) {
            $this->issues->open($delivery, (int) $delivery->courier_id, CourierIssueReason::CODE_MISMATCH, CourierOpType::DELIVERED, $op?->opId);
        }
        if ($unpaid) {
            $this->issues->open($delivery, (int) $delivery->courier_id, CourierIssueReason::UNPAID_ONLINE, CourierOpType::DELIVERED, $op?->opId);
        }
        event(new DeliveryUpdated($delivery));
        if ($holder !== null) {
            event(new DeliveryReleased($delivery, $holder));
        }

        $shifts = app(CourierShifts::class);
        $shift = $shifts->lockOpen($delivery->courier_id, (int) $delivery->store_id);
        $earning = app(CourierEarningsBook::class)->delivered($order, $delivery);
        if ($earning !== null) {
            $delivery->update(['earning_amount' => $earning]);
        }
        if ($shift !== null) {
            $booked = in_array($delivery->cash_booking, [CashBooking::DUE, CashBooking::BOOKED], true);
            $shift->increment('deliveries_count', 1, ($booked ? ['cash_collected' => Money::of($shift->cash_collected)->plus($delivery->cash_to_collect)->toString()] : [])
                + ($earning !== null ? ['earnings' => Money::of($shift->earnings)->plus($earning)->toString()] : []));
        }
        $shifts->settle((int) $delivery->courier_id, (int) $delivery->store_id);
    }

    /** Move 11: by any path. With the food out, the courier who holds it is asked to bring it back. */
    private function cancel(DeliveryMove $move): void
    {
        $delivery = $this->writer->of($move->order);
        if ($delivery === null || $delivery->state->isFinal()) {
            return;
        }
        $staffs = $this->adoption->isWithSender($move->order, $delivery);
        $this->writer->save($delivery, [
            'state' => DeliveryState::CANCELED,
            // Whoever holds it: a courier who never took over what another one lost has nothing to bring. Nor has the store's
            // own staff who carried it themself, the courier it was given to not having confirmed yet
            'return_pending' => !$staffs && $delivery->isOnTheWay() && $delivery->cash_held_by !== null,
            'handover_pending' => false,
            'offer_expires_at' => null,
            'ended_at' => now(),
        ] + ($staffs ? ['cash_held_by' => null, 'cash_held_amount' => null] : []));
        $this->writer->journal($delivery, DeliveryEventType::CANCELED, $this->source($move), $move->actor?->id);
        event(new DeliveryUpdated($delivery));
        $holder = $delivery->cash_held_by;
        if ($holder !== null && $holder !== $delivery->courier_id) {
            event(new DeliveryReleased($delivery, $holder));
        }
        if ($delivery->courier_id !== null) {
            $this->notifier()?->canceled($delivery);
            app(CourierShifts::class)->settle($delivery->courier_id, (int) $delivery->store_id);
        }
    }

    /**
     * Move 13 on the way: the order goes on with another courier. The food, and `cash_held_by` with it, stays with the
     * former one until the new one confirms with a `picked_up`.
     */
    private function handOver(DeliveryMove $move): void
    {
        $order = $move->order;
        $courier = $move->courier;
        $former = $move->previousCourierId;
        if ($courier === null || $former === null) {
            return;
        }
        $delivery = $this->writer->of($order);
        if ($delivery === null || $delivery->state->isFinal()) {
            return;
        }
        $decided = FoodWord::in($move->options);
        $back = $decided !== null || $delivery->handoverFromId() === (int) $courier->id;

        // Back with whoever had sent it off themself: theirs as before. With the food gone to a courier meanwhile it is an
        // assignment like any other
        $self = $back && (int) $order->self_by === (int) $courier->id;
        if (!$self && (int) $order->self_by === (int) $courier->id) {
            $order->update(['self_by' => null]);
        }

        $this->writer->save($delivery, [
            // Given back to the one who still holds the food, or who has handed it over already: nothing is left to hand over
            'handover_pending' => !$back,
        ] + ($self ? ['self' => true, 'confirm_mode' => ConfirmationMode::NONE] : []) + ($delivery->self ? ['confirm_mode' => $this->adoption->confirmation($order)] : []) + $this->writer->given((int) $courier->id, $move->actor?->id));
        app(CustomerCourier::class)->certain($delivery);
        $this->writer->journal($delivery, DeliveryEventType::REASSIGNED, $this->source($move), $move->actor?->id, null, ['from' => $former, 'to' => (int) $courier->id, 'on_the_way' => true], $former);
        $this->writer->journal($delivery, DeliveryEventType::ASSIGNED, $this->source($move), $move->actor?->id);
        event(new DeliveryUpdated($delivery));
        event(new DeliveryReleased($delivery, $former));
        // Decided: it is delivered in the next move, nobody has to give or take anything
        $this->tell(fn (CourierNotifier $notifier, User $from) => $decided !== null ? $notifier->released($delivery, $from) : $notifier->reassigned($delivery, $from), $former);
        if ($decided === null) {
            $this->notifier()?->assigned($delivery);
        }

        // Both shifts, the lower courier id first (two hand-overs that cross never wait for each other)
        $shifts = app(CourierShifts::class);
        foreach ([min($former, (int) $courier->id), max($former, (int) $courier->id)] as $courierId) {
            $shifts->lockOpen($courierId, (int) $delivery->store_id);
        }
        $shifts->settle($former, (int) $delivery->store_id);
    }

    // --- helpers

    /**
     * Risk X15: whatever the store's orders did while the app was off, the move starts from a delivery that says what its
     * order said just before it: the same courier (never the one the row was left with), the same step.
     */
    private function catchUp(DeliveryMove $move): bool
    {
        if ($move->release && !Delivery::query()->where('order_id', $move->order->id)->exists()) {
            // An order the app never had is with nobody again: nothing to track
            return false;
        }

        $delivery = $this->adoption->adopt((clone $move->order)->forceFill(['status' => $move->from, 'courier_id' => $move->previousCourierId]));

        return $delivery !== null && $delivery->wasRecentlyCreated;
    }

    private function isPickup(DeliveryMove $move): bool
    {
        return in_array($move->to, [OrderStatus::ON_THE_WAY, OrderStatus::DELIVERY], true) && $move->from !== $move->to;
    }

    private function cause(DeliveryMove $move): ?DeliveryEventType
    {
        $cause = $move->options[self::CAUSE] ?? null;

        return $cause instanceof DeliveryEventType ? $cause : null;
    }

    private function by(DeliveryMove $move): ?int
    {
        return $move->actor !== null ? (int) $move->actor->id : ($move->options[self::BY] ?? null);
    }

    private function source(DeliveryMove $move): DeliveryEventSource
    {
        $source = $move->options[self::SOURCE] ?? null;

        return match (true) {
            $source instanceof DeliveryEventSource => $source,
            DeliveryOp::in($move->options) !== null || $this->cause($move) === DeliveryEventType::DECLINED => DeliveryEventSource::APP,
            $move->actor === null => DeliveryEventSource::SYSTEM,
            default => DeliveryEventSource::LEGACY,
        };
    }

    private function notifier(): ?CourierNotifier
    {
        return app()->bound(CourierNotifier::class) ? app(CourierNotifier::class) : null;
    }

    /**
     * @param  \Closure(CourierNotifier, User): void  $tell
     */
    private function tell(\Closure $tell, int $courierId): void
    {
        $notifier = $this->notifier();
        $courier = $notifier !== null ? User::query()->find($courierId) : null;
        if ($notifier !== null && $courier !== null) {
            $tell($notifier, $courier);
        }
    }
}
