<?php

namespace App\Domain\Fleet;

use App\Domain\Courier\Contracts\CourierNotifier;
use App\Domain\Courier\Deliveries\DeliveryAdoption;
use App\Domain\Courier\Deliveries\DeliveryHandBack;
use App\Domain\Courier\Deliveries\DeliveryOp;
use App\Domain\Courier\Deliveries\DeliveryWriter;
use App\Domain\Courier\Enums\CourierKind;
use App\Domain\Courier\Enums\DeclineReason;
use App\Domain\Courier\Enums\DeliveryEventSource;
use App\Domain\Courier\Enums\DeliveryEventType;
use App\Domain\Courier\Enums\DeliveryState;
use App\Domain\Courier\Events\DeliveryReleased;
use App\Domain\Courier\Events\DeliveryUpdated;
use App\Domain\Courier\Http\CourierRefusal;
use App\Domain\Courier\Models\Delivery;
use App\Domain\Courier\Models\DeliveryDecline;
use App\Domain\Courier\Models\DeliveryEvent;
use App\Domain\Fleet\Chain\DeliveryChain;
use App\Domain\Fleet\Chain\DeliveryProvider;
use App\Domain\Fleet\Enums\FleetAssignmentState;
use App\Domain\Fleet\Enums\FleetOffer;
use App\Domain\Fleet\Events\FleetCourierGone;
use App\Domain\Fleet\Models\FleetAssignment;
use App\Enums\OrderStatus;
use App\Enums\OrderType;
use App\Enums\PaymentStatus;
use App\Enums\UserRole;
use App\Models\Order;
use App\Models\User;
use App\Services\Order\OrderStatusService;
use App\Services\Order\OrderTransitionException;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantRls;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * Which order is with which RIZQIM courier (docs/PHASE8_COURIERS_PLAN.md, 5): the offer, the acceptance, and the ways back to the
 * store before the pickup. From the pickup on the delivery goes the way of every delivery (CourierDeliveryTracker, FleetSync).
 *
 * The order stays as it is while it is only offered: the kitchen works, and the store may take it itself at any moment. It gets its
 * courier with the acceptance or, accepted before the food is ready, when it is (attach()): until then the kitchen and the staff
 * go on as with any order, "Tayyor" included.
 *
 * Every move here: the store of the order bound (runAs), then the order's row, the delivery's, `fleet_assignments` (FleetMirror),
 * the shift, the courier's own row. Whoever locks the order first wins: an acceptance and the end of its offer, two couriers.
 *
 * `fleet_assignments` is read as the login role (TenantRls::asApp): by a courier's id, or by it and the uuid they name.
 */
class FleetAssignments
{
    /** Option of OrderStatusService::transition(), of this class alone: the User who accepted the order and is its courier now */
    public const COURIER = 'fleet_courier';

    /** `orders.delivery_by` of an order placed as one RIZQIM brings */
    public const BY_RIZQIM = 'rizqim';

    /** For the courier at the counter, and for the store */
    public const UNPAID = "Buyurtma to'lovi bekor bo'lgan. Olib ketmang.";

    public function __construct(
        private readonly OrderStatusService $orders,
        private readonly DeliveryWriter $writer,
        private readonly DeliveryAdoption $adoption,
        private readonly FleetCouriers $couriers,
        private readonly FleetShifts $shifts,
        private readonly TenantContext $tenant,
    ) {}

    // --- for whoever looks for a courier

    /** Offers the order to the courier for $seconds. Only one paid online, on shift, with no other order in hand. */
    public function offer(Order $order, User $courier, int $seconds): FleetOffer
    {
        if (!Fleet::enabled()) {
            return FleetOffer::ORDER_REFUSED;
        }
        $courierId = (int) $courier->id;

        try {
            return $this->locked($order, function (Order $locked) use ($courierId, $seconds) {
                $delivery = $this->adoption->adopt($locked);
                if (!self::isOffered($locked) || $locked->courier_id !== null || ($delivery !== null && $delivery->state !== DeliveryState::RELEASED)) {
                    return FleetOffer::ORDER_REFUSED;
                }
                $declined = $delivery !== null && DeliveryDecline::query()->where('delivery_id', $delivery->id)->where('courier_id', $courierId)->exists();
                if ($declined || !$this->shifts->takesOffers($courierId) || !$this->couriers->mayWork($courierId) || $this->live($courierId) !== null) {
                    return FleetOffer::COURIER_REFUSED;
                }
                $delivery ??= $this->adoption->make($locked);
                $this->writer->save($delivery, [
                    'branch_id' => $locked->branch_id,
                    'courier_id' => $courierId,
                    'courier_kind' => CourierKind::FLEET,
                    'self' => false,
                    'confirm_mode' => $this->adoption->confirmation($locked),
                    'state' => DeliveryState::OFFERED,
                    'offer_expires_at' => now()->addSeconds(max(1, $seconds)),
                    'offers_count' => (int) $delivery->offers_count + 1,
                    'code_attempts' => 0,
                    'assigned_by' => null,
                    'assigned_at' => now(),
                    'accepted_at' => null,
                    'sequence' => 0,
                ]);
                $this->writer->journal($delivery, DeliveryEventType::OFFERED, DeliveryEventSource::SYSTEM, null);
                event(new DeliveryUpdated($delivery));
                $this->notifier()?->offered($delivery);

                return FleetOffer::OFFERED;
            });
        } catch (FleetCourierBusy) {
            return FleetOffer::COURIER_REFUSED;
        }
    }

    /**
     * Withdraws an offer nobody has accepted. $courierId: only that courier's (an answer that comes late takes nothing from the
     * next one). False: there was none.
     */
    public function release(Order $order, DeliveryEventType $cause = DeliveryEventType::RELEASED, ?int $courierId = null): bool
    {
        return $this->locked($order, fn (Order $locked) => $this->takeBack($locked, [DeliveryState::OFFERED], $cause, $courierId));
    }

    /**
     * The courier who has accepted falls out before the pickup (late, blocked, off shift): the order is the store's again, as it
     * was before. False: nobody had it, or the food has left already.
     */
    public function drop(Order $order, ?int $courierId = null): bool
    {
        return $this->locked($order, fn (Order $locked) => $this->takeBack($locked, [DeliveryState::OFFERED, DeliveryState::ACCEPTED], DeliveryEventType::RELEASED, $courierId));
    }

    /**
     * What the clock does, every minute (`fleet:tick`): the offers that ran out, the orders that became ready meanwhile, and
     * the deliveries whose order ended without them (the store's app was off). An order whose payment was taken back goes back to its
     * store, and so does, once RIZQIM's couriers are switched off, everything that nobody has picked up.
     *
     * @return array{expired: int, attached: int, closed: int, dropped: int}
     */
    public function tick(): array
    {
        $done = ['expired' => 0, 'attached' => 0, 'closed' => 0, 'dropped' => 0];
        if (!Fleet::enabled()) {
            foreach (FleetAssignment::query()->whereIn('state', [FleetAssignmentState::OFFERED->value, FleetAssignmentState::ACCEPTED->value])->orderBy('id')->lazyById(200) as $row) {
                $done['dropped'] += rescue(fn () => $this->dropRow($row), false) ? 1 : 0;
            }
        }
        foreach (FleetAssignment::query()->where('state', FleetAssignmentState::OFFERED->value)->where('expires_at', '<=', now())->orderBy('id')->limit(500)->get() as $row) {
            $done['expired'] += rescue(fn () => $this->expire($row), false) ? 1 : 0;
        }
        foreach (FleetAssignment::query()->live()->where('state', '!=', FleetAssignmentState::OFFERED->value)->orderBy('id')->lazyById(200) as $row) {
            rescue(function () use ($row, &$done) {
                $this->tenant->runAs($row->store_id, function () use ($row, &$done) {
                    $order = $this->orderOf($row);
                    if ($order === null) {
                        return;
                    }
                    if ($row->state === FleetAssignmentState::ACCEPTED && !self::isPaid($order) && $this->locked($order, fn (Order $locked) => $this->freeUnpaid($locked))) {
                        $done['dropped']++;
                    } elseif ($row->state === FleetAssignmentState::ACCEPTED && $order->courier_id === null && self::attaches($order) && Fleet::enabled()) {
                        $done['attached'] += $this->attach($order) ? 1 : 0;
                    } elseif (in_array($order->status, [OrderStatus::DELIVERED, OrderStatus::CANCELED, OrderStatus::REJECTED, OrderStatus::REFUNDED], true) && $row->state !== FleetAssignmentState::RETURNING) {
                        $this->orders->locked($order, fn (Order $locked) => $this->adoption->adopt($locked));
                        $done['closed']++;
                    }
                });
            });
        }

        return $done;
    }

    private function expire(FleetAssignment $row): bool
    {
        return $this->tenant->runAs($row->store_id, function () use ($row) {
            $order = $this->orderOf($row);

            return $order !== null && $this->expireOffer($order);
        });
    }

    /** The order's offer, if its time is up. False: accepted, declined or offered to somebody else meanwhile, or not yet. */
    public function expireOffer(Order $order): bool
    {
        return $this->locked($order, function (Order $locked) {
            $delivery = $this->adoption->adopt($locked);
            if ($delivery === null || $delivery->courier_kind !== CourierKind::FLEET || $delivery->courier_id === null
                || $delivery->state !== DeliveryState::OFFERED || $delivery->offer_expires_at === null || $delivery->offer_expires_at->isFuture()) {
                return false;
            }
            $courierId = $delivery->courier_id;
            DeliveryDecline::record($delivery, $courierId, DeclineReason::NO_ANSWER);
            $expired = $this->takeBack($locked, [DeliveryState::OFFERED], DeliveryEventType::OFFER_EXPIRED, $courierId);
            $this->shifts->missed($courierId);

            return $expired;
        });
    }

    // --- the courier

    /**
     * Accepted already (or further on): the delivery as it is.
     *
     * @throws CourierRefusal
     */
    public function accept(Delivery $delivery, User $courier): Delivery
    {
        $courierId = (int) $courier->id;

        return $this->locked($this->ownOrder($delivery), function (Order $order) use ($courierId) {
            $delivery = $this->adoption->adopt($order);
            if ($delivery === null || $delivery->courier_kind !== CourierKind::FLEET || $delivery->courier_id !== $courierId || $delivery->state === DeliveryState::CANCELED) {
                throw CourierRefusal::notAssigned();
            }
            if ($delivery->state !== DeliveryState::OFFERED) {
                return $delivery;
            }
            if ($delivery->offer_expires_at === null || $delivery->offer_expires_at->isPast()) {
                throw CourierRefusal::offerExpired();
            }
            if (!self::isOffered($order) || !$this->couriers->mayWork($courierId)) {
                throw CourierRefusal::notAssigned();
            }

            $this->writer->save($delivery, [
                'state' => DeliveryState::ACCEPTED,
                'offer_expires_at' => null,
                'accepted_at' => now(),
                // Until the store says "Tayyor", which it may never do
                'pickup_due_at' => DeliveryChain::lastCall(now()),
                'sequence' => $this->writer->nextSequence($courierId),
            ]);
            $this->writer->journal($delivery, DeliveryEventType::ACCEPTED, DeliveryEventSource::APP, $courierId);
            event(new DeliveryUpdated($delivery));
            if (!$this->attachLocked($order)) {
                app(DeliveryChain::class)->lookAgain($order, (int) ceil(now()->diffInSeconds(DeliveryChain::lastCall(now()))));
                app(DeliveryChain::class)->tellScreens($order);
            }

            return $delivery->refresh();
        });
    }

    /**
     * An offer, or an order accepted and not picked up. Declined already: nothing happens. It is never offered to them again.
     *
     * @throws CourierRefusal
     */
    public function decline(Delivery $delivery, User $courier, DeclineReason $reason, ?string $note): void
    {
        $courierId = (int) $courier->id;
        $this->locked($this->ownOrder($delivery), function (Order $order) use ($courierId, $reason, $note) {
            $delivery = $this->adoption->adopt($order);
            if ($delivery === null || $delivery->courier_kind !== CourierKind::FLEET || $delivery->courier_id !== $courierId) {
                if ($delivery !== null && DeliveryDecline::query()->where('delivery_id', $delivery->id)->where('courier_id', $courierId)->exists()) {
                    return;
                }
                throw CourierRefusal::notAssigned();
            }
            if ($delivery->state->hasLeftStore()) {
                throw CourierRefusal::alreadyPickedUp();
            }
            if (!$delivery->state->isBeforePickup()) {
                throw CourierRefusal::notAssigned();
            }
            DeliveryDecline::record($delivery, $courierId, $reason, $note);
            $this->takeBack($order, [DeliveryState::OFFERED, DeliveryState::ACCEPTED], DeliveryEventType::DECLINED, $courierId);
        });
    }

    /** Whatever they have not picked up goes back to its store: the shift ended, the session, or they were blocked. */
    public function letGo(int $courierId): void
    {
        $rows = TenantRls::asApp(fn () => FleetAssignment::query()->where('courier_id', $courierId)->whereIn('state', [FleetAssignmentState::OFFERED->value, FleetAssignmentState::ACCEPTED->value])->orderBy('id')->get());
        foreach ($rows as $row) {
            // Unanswered: said before it goes on, or they, still on shift, would be the next one asked
            $this->passOn($row, DeliveryEventType::RELEASED, DeclineReason::NO_ANSWER) || $this->dropRow($row);
        }
    }

    private function dropRow(FleetAssignment $row): bool
    {
        return $this->tenant->runAs($row->store_id, function () use ($row) {
            $order = $this->orderOf($row);

            return $order !== null && $this->drop($order, $row->courier_id);
        });
    }

    /**
     * The payment was taken back after the courier had accepted (Payme's CancelTransaction, Paylov): nobody pays for this food, and it is
     * not carried. True: it was so, and the order is its store's again. Under the order's lock, in its store.
     */
    public function freeUnpaid(Order $order): bool
    {
        return !self::isPaid($order) && $this->takeBack($order, [DeliveryState::OFFERED, DeliveryState::ACCEPTED], DeliveryEventType::RELEASED, null);
    }

    /**
     * When the courier had accepted an order that has fallen to its store since, if $op says that they took the food before the fall and
     * the store has not sent it out. Null: it does not, or the food may not be theirs.
     *
     * An op's time is believed as that of any offline op (DeliveryWriter::clamp, `courier.sync.max_age_hours`): a press "before the
     * acceptance" is one at the acceptance, one "in the future" is of now, which is after the fall. Under the order's lock, in its store.
     *
     * @throws FleetCourierBusy they are asked for another order: passOnOffer(), and once more
     */
    public function acceptedBefore(Order $order, Delivery $delivery, int $courierId, DeliveryOp $op): ?Carbon
    {
        $said = $op->saidAt();
        if (!$op->offline || $said->lt($op->receivedAt->copy()->subHours((int) config('courier.sync.max_age_hours')))
            || $delivery->current_provider !== DeliveryProvider::STORE || !($delivery->state === DeliveryState::RELEASED || $delivery->state->isBeforePickup())
            || $order->self_by !== null || !in_array($order->status, [OrderStatus::ACCEPTED, OrderStatus::PREPARING, OrderStatus::READY, OrderStatus::COURIER_ASSIGNED], true)) {
            return null;
        }
        $last = fn (DeliveryEventType ...$types) => DeliveryEvent::query()->where('delivery_id', $delivery->id)->where('courier_id', $courierId)->whereIn('type', $types)->orderByDesc('id')->first();
        $accepted = $last(DeliveryEventType::ACCEPTED);
        // One who declined has said that they do not have it
        $fell = $last(DeliveryEventType::RELEASED, DeliveryEventType::DECLINED);
        if ($accepted === null || $fell === null || $fell->id < $accepted->id || $fell->type !== DeliveryEventType::RELEASED || !$said->lt($fell->received_at)) {
            return null;
        }
        $other = $this->live($courierId);
        if ($other?->state === FleetAssignmentState::OFFERED) {
            throw new FleetCourierBusy();
        }

        return $other === null ? $accepted->occurred_at : null;
    }

    /**
     * The order is the courier's again, accepted when it was (acceptedBefore()), for the pickup that follows in this transaction. A courier
     * of the store's own who has not left with it is let go.
     */
    public function takeAgain(Order $order, int $courierId, Carbon $acceptedAt): Delivery
    {
        $delivery = $this->writer->of($order) ?? throw new \LogicException('An order that fell to its store has a delivery.');
        if ($order->courier_id !== null) {
            app(DeliveryHandBack::class)->release($delivery, DeliveryEventType::RELEASED, null, DeliveryEventSource::SYSTEM);
            $order->refresh();
            $delivery->refresh();
        }
        $delivery->foodIsOut = true;
        $this->writer->save($delivery, [
            'courier_id' => $courierId,
            'courier_kind' => CourierKind::FLEET,
            'self' => false,
            'confirm_mode' => $this->adoption->confirmation($order),
            'state' => DeliveryState::ACCEPTED,
            'current_provider' => DeliveryProvider::RIZQIM,
            'provider_reason' => null,
            'assigned_by' => null,
            'assigned_at' => $acceptedAt,
            'accepted_at' => $acceptedAt,
            'sequence' => $this->writer->nextSequence($courierId),
        ]);

        return $delivery;
    }

    /** They cannot carry the order they are being asked for: it goes on, as if they had said so. */
    public function passOnOffer(User $courier): void
    {
        $row = $this->live((int) $courier->id);
        if ($row !== null) {
            $this->passOn($row, DeliveryEventType::DECLINED, DeclineReason::TOO_MANY_ORDERS);
        }
    }

    /** The unanswered offer of $row goes to somebody else: not to them again. False: it was none, or it is answered. */
    private function passOn(FleetAssignment $row, DeliveryEventType $cause, DeclineReason $why): bool
    {
        return $this->tenant->runAs($row->store_id, function () use ($row, $cause, $why) {
            $order = $this->orderOf($row);

            return $order !== null && $this->locked($order, function (Order $locked) use ($row, $cause, $why) {
                $delivery = $this->adoption->adopt($locked);
                if ($delivery === null || $delivery->state !== DeliveryState::OFFERED || $delivery->courier_kind !== CourierKind::FLEET || $delivery->courier_id !== $row->courier_id) {
                    return false;
                }
                DeliveryDecline::record($delivery, $row->courier_id, $why);

                return $this->takeBack($locked, [DeliveryState::OFFERED], $cause, $row->courier_id);
            });
        });
    }

    // --- the order

    /**
     * The order gets the courier who has accepted it: at once, or when the food is ready (from `courier_assigned` nobody can say
     * "ready" any more). From here on they may be late.
     */
    public function attach(Order $order): bool
    {
        return $this->locked($order, fn (Order $locked) => $this->attachLocked($locked));
    }

    /** attach() of an order whose lock is held, in its store. True: it has them now. */
    public function attachLocked(Order $order): bool
    {
        if (!self::attaches($order) || $order->courier_id !== null || $this->freeUnpaid($order)) {
            return false;
        }
        $delivery = $this->writer->of($order);
        if ($delivery === null || $delivery->courier_kind !== CourierKind::FLEET || $delivery->state !== DeliveryState::ACCEPTED) {
            return false;
        }
        // The system's move: a courier has no right to assign, themself included
        $this->orders->transition($order, OrderStatus::COURIER_ASSIGNED, null, [self::COURIER => User::query()->findOrFail($delivery->courier_id)]);
        $order->refresh();
        $delivery->refresh();
        $due = DeliveryChain::dueAt($delivery->accepted_at);
        $this->writer->save($delivery, ['pickup_due_at' => $due]);
        app(DeliveryChain::class)->lookAgain($order, (int) ceil(now()->diffInSeconds($due)));

        return true;
    }

    /**
     * The option that gives $order its courier in the very move they leave with it, where the food is not ready by the store's word:
     * nobody has pressed "Tayyor", or some store never does. Nothing where the order has a courier.
     *
     * @return array<string, User>
     */
    public static function leaving(Order $order, Delivery $delivery, User $courier): array
    {
        return $order->courier_id === null && $delivery->courier_kind === CourierKind::FLEET && $delivery->state === DeliveryState::ACCEPTED ? [self::COURIER => $courier] : [];
    }

    /** The User of the COURIER option, once the order's own delivery says that they have accepted it. Under the order's lock. */
    public static function accepter(Order $order, mixed $courier): ?User
    {
        return $courier instanceof User && $courier->role === UserRole::FLEET_COURIER
            && Delivery::query()->where('order_id', $order->id)->where('courier_kind', CourierKind::FLEET->value)->where('courier_id', $courier->id)
                ->where('state', DeliveryState::ACCEPTED->value)->exists() ? $courier : null;
    }

    /**
     * Whether RIZQIM's couriers have been asked for the order: its delivery is followed in a store without the courier app too, also
     * once the store carries it after all. An order nobody of RIZQIM was asked for has no row there, and goes as ever.
     */
    public static function tracks(Order $order): bool
    {
        return FleetDelivery::isOf($order) && Delivery::query()->where('order_id', $order->id)->exists();
    }

    /**
     * What RIZQIM's couriers may be given at all: a delivery that was placed as one RIZQIM brings (`orders.delivery_by`: never one of
     * a store that carries itself, or delivers nothing), accepted by the store and paid online. Never cash, whatever became of the
     * payment since: the courier has no account with the store to put it on.
     */
    public static function isOffered(Order $order): bool
    {
        return $order->order_type === OrderType::DELIVERY && !$order->channel->isPos()
            && in_array($order->status, [OrderStatus::ACCEPTED, OrderStatus::PREPARING, OrderStatus::READY], true)
            && self::isPaid($order)
            && $order->self_by === null && $order->getAttribute('delivery_by') === self::BY_RIZQIM;
    }

    private static function isPaid(Order $order): bool
    {
        return $order->payment_method !== 'cash' && $order->payment_status === PaymentStatus::PAID;
    }

    /** Paid online once, and the money is gone again: nobody is asked to bring it. */
    public static function isUnpaid(Order $order): bool
    {
        return !self::isPaid($order);
    }

    /**
     * Whoever takes the food for a RIZQIM courier now: not when its payment was taken back.
     *
     * @throws OrderTransitionException
     */
    public static function refuseUnpaid(Order $order): void
    {
        if (!self::isPaid($order)) {
            throw new OrderTransitionException(self::UNPAID, 409, 'payment_canceled');
        }
    }

    /** The refusal of a store that would give the order to its own courier while it has not said that the food is back. */
    public static function notBackYet(): OrderTransitionException
    {
        return new OrderTransitionException("Avval ovqat qaytganini tasdiqlang.", 409, 'return_not_confirmed');
    }

    /** What the courier hears whose "Oldim" comes after the order went back (late, or taken from them) */
    public const NOT_YOURS = "Bu buyurtma endi sizda emas. Ovqatni olmang.";

    /** The same of an "Oldim" pressed without a connection: they have left with the food */
    public const NOT_YOURS_TAKEN = "Bu buyurtma endi sizda emas. Ovqat qo'lingizda bo'lsa, restoranga qo'ng'iroq qiling.";

    /** The refusal of a store that would give the order to somebody else (CourierDeliveryTracker). */
    public static function isRizqims(): OrderTransitionException
    {
        return new OrderTransitionException("Buyurtmani RIZQIM kuryeri olib ketadi.", 409, 'fleet_courier');
    }

    // --- whose it is

    /** The store of a delivery that is, or was, this courier's (FleetAssignment::scopeReachable); null: it never was, or there is none (404 either way). */
    public function storeOf(int $courierId, string $deliveryUuid): ?int
    {
        return $this->storesOf($courierId, [$deliveryUuid])[strtolower($deliveryUuid)] ?? null;
    }

    /**
     * @param  list<string>  $deliveryUuids
     * @return array<string, int> uuid => store, of those that are, or were, this courier's
     */
    public function storesOf(int $courierId, array $deliveryUuids): array
    {
        return TenantRls::asApp(fn () => FleetAssignment::query()->reachable()->where('courier_id', $courierId)->whereIn('delivery_uuid', array_map(strtolower(...), $deliveryUuids))
            ->pluck('store_id', 'delivery_uuid')->all());
    }

    /**
     * The stores this courier has carried for since $from, or does now (Courier\Tracking\OrderTracking).
     *
     * @return list<int>
     */
    public function storesSince(int $courierId, Carbon $from): array
    {
        return TenantRls::asApp(fn () => array_values(FleetAssignment::query()->where('courier_id', $courierId)
            ->where(fn (Builder $since) => $since->live()->orWhere('ended_at', '>=', $from))->distinct()->pluck('store_id')->all()));
    }

    /** What keeps them busy: one at most. */
    public function live(int $courierId): ?FleetAssignment
    {
        return TenantRls::asApp(fn () => FleetAssignment::query()->where('courier_id', $courierId)->live()->first());
    }

    /**
     * The food that is with them, for the refusal of an end of the shift.
     *
     * @return list<array{uuid: string, order_code: string, state: string}>
     */
    public function carried(int $courierId): array
    {
        $row = $this->live($courierId);
        if ($row === null || $row->state->isBeforePickup()) {
            return [];
        }
        $delivery = $this->tenant->runAs($row->store_id, fn () => Delivery::query()->with('order:id,short_code')->where('uuid', $row->delivery_uuid)->first());

        return $delivery === null ? [] : [['uuid' => (string) $delivery->uuid, 'order_code' => (string) $delivery->order?->short_code, 'state' => $delivery->state->value]];
    }

    // ---

    /**
     * Inside the order's lock.
     *
     * @param  list<DeliveryState>  $from
     */
    private function takeBack(Order $order, array $from, DeliveryEventType $cause, ?int $courierId): bool
    {
        $delivery = $this->adoption->adopt($order);
        if ($delivery === null || $delivery->courier_kind !== CourierKind::FLEET || !in_array($delivery->state, $from, true)
            || ($courierId !== null && $delivery->courier_id !== $courierId)) {
            return false;
        }
        $former = (int) $delivery->courier_id;
        $accepted = $delivery->state === DeliveryState::ACCEPTED;
        if ($order->courier_id !== null) {
            // Back to the status it had, and "ready" said to the store if the kitchen finished meanwhile
            // (CourierDeliveryTracker::release() writes the delivery and says FleetCourierGone)
            app(DeliveryHandBack::class)->release($delivery, $cause, null, DeliveryEventSource::SYSTEM);
        } else {
            $this->writer->save($delivery, [
                'state' => DeliveryState::RELEASED,
                'courier_id' => null,
                'courier_kind' => CourierKind::OWN,
                'offer_expires_at' => null,
                'assigned_at' => null,
                'accepted_at' => null,
                'sequence' => 0,
            ]);
            $this->writer->journal($delivery, $cause, $cause === DeliveryEventType::DECLINED ? DeliveryEventSource::APP : DeliveryEventSource::SYSTEM, null, null, [], $former);
            event(new DeliveryUpdated($delivery));
            event(new DeliveryReleased($delivery, $former));
            $person = User::query()->find($former);
            if ($person !== null && $cause !== DeliveryEventType::DECLINED) {
                $this->notifier()?->released($delivery, $person);
            }
            event(new FleetCourierGone((int) $order->store_id, (int) $order->id, (string) $delivery->uuid, $former, $cause, $accepted));
        }

        return true;
    }

    private static function attaches(Order $order): bool
    {
        return $order->status === OrderStatus::READY;
    }

    /**
     * @template T
     *
     * @param  \Closure(Order): T  $work
     * @return T
     */
    private function locked(Order $order, \Closure $work): mixed
    {
        // The store first: a transaction keeps the store it was opened with
        return $this->tenant->runAs((int) $order->store_id, fn () => $this->orders->locked($order, $work));
    }

    /** The order of a delivery the caller has found as its courier's own (FleetDeliveries::answered). */
    private function ownOrder(Delivery $delivery): Order
    {
        return $this->tenant->runAs((int) $delivery->store_id, fn () => Order::query()->whereKey($delivery->order_id)->firstOrFail());
    }

    private function orderOf(FleetAssignment $row): ?Order
    {
        $orderId = Delivery::query()->where('uuid', $row->delivery_uuid)->value('order_id');

        return $orderId !== null ? Order::query()->find($orderId) : null;
    }

    private function notifier(): ?CourierNotifier
    {
        return app()->bound(CourierNotifier::class) ? app(CourierNotifier::class) : null;
    }
}
