<?php

namespace App\Domain\Courier\Staff;

use App\Domain\Courier\Contracts\CourierCashBook;
use App\Domain\Courier\Contracts\DeliveryDispatcher;
use App\Domain\Courier\Deliveries\CourierDeliveryTracker;
use App\Domain\Courier\Deliveries\DeliveryAdoption;
use App\Domain\Courier\Deliveries\DeliveryHandBack;
use App\Domain\Courier\Deliveries\DeliveryMoves;
use App\Domain\Courier\Deliveries\DeliveryPresenter;
use App\Domain\Courier\Deliveries\DeliveryWriter;
use App\Domain\Courier\Enums\CourierKind;
use App\Domain\Courier\Enums\DeliveryEventSource;
use App\Domain\Courier\Enums\DeliveryEventType;
use App\Domain\Courier\Enums\DeliveryState;
use App\Domain\Courier\Enums\FailureDecision;
use App\Domain\Courier\Enums\ReturnResult;
use App\Domain\Courier\Http\CourierRefusal;
use App\Domain\Courier\Models\Delivery;
use App\Domain\Fleet\FleetAssignments;
use App\Enums\CancelReason;
use App\Enums\OrderStatus;
use App\Enums\Permission;
use App\Models\Order;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Auth\PermissionService;
use App\Services\Order\OrderStatusService;
use App\Services\Order\OrderTransitionException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Phase 7, K1-S2 (docs/PHASE7_PLAN.md 5.2, 7.3): what the store's staff do with a delivery (/dispatch/deliveries and the
 * buttons under a Telegram notice). A move that changes the order goes through OrderStatusService::transition like any
 * other, marked `delivery_source` dispatch; the others are DeliveryMoves'. Every write: the order's lock first, the
 * `version` the page showed checked under it, one audit row.
 */
class StaffDeliveries
{
    public const PAGE = 50;

    public function __construct(
        private readonly OrderStatusService $orders,
        private readonly DeliveryWriter $writer,
        private readonly DeliveryAdoption $adoption,
        private readonly DeliveryMoves $moves,
        private readonly DeliveryHandBack $handBack,
        private readonly PermissionService $permissions,
        private readonly AuditLogger $audit,
        private readonly CourierCashBook $cash,
    ) {}

    /**
     * Newest first. Without a state: everything that is not final, with $held whatever a courier still holds, or with
     * $orderUuid that order's one delivery, final or not (none: the order is not theirs to see, or has no delivery).
     *
     * @return array{deliveries: Collection<int, Delivery>, next_cursor: string|null}
     */
    public function page(User $staff, ?DeliveryState $state, ?int $branchId, bool $held, ?PageCursor $after, ?string $orderUuid = null): array
    {
        $rows = $this->query($staff)
            ->when($branchId !== null, fn (Builder $query) => $query->where('branch_id', $branchId))
            ->when($held, fn (Builder $query) => $query->whereNotNull('cash_held_by'))
            ->when($state !== null, fn (Builder $query) => $query->where('state', $state?->value))
            ->when($orderUuid !== null, fn (Builder $query) => $query->where('order_id', Order::query()->where('store_id', (int) $staff->store_id)->where('uuid', $orderUuid)->select('id')))
            ->when($state === null && !$held && $orderUuid === null, fn (Builder $query) => $query->whereNotIn('state', [DeliveryState::DELIVERED->value, DeliveryState::CANCELED->value]))
            ->when($after !== null, fn (Builder $query) => $query->whereRaw('(created_at, id) < (?, ?)', [$after?->at, $after?->id]))
            ->with(DeliveryPresenter::RELATIONS)
            ->orderByDesc('created_at')->orderByDesc('id')->limit(self::PAGE + 1)->get();
        $page = $rows->take(self::PAGE)->values();
        $last = $page->last();

        return [
            'deliveries' => $page,
            'next_cursor' => $rows->count() > self::PAGE && $last !== null ? PageCursor::write($last->getRawOriginal('created_at'), (int) $last->id) : null,
        ];
    }

    /**
     * Moves 1, 2 and 13: to another courier, as an offer or at once; on the way it is a hand-over. To the courier who has it nothing
     * happens, but where the food is off their hands (lost, or back in the store) and the order still open: they are sent for the next one (K2).
     *
     * @throws CourierRefusal
     */
    public function reassign(User $staff, string $uuid, int $courierId, ?int $version): Delivery
    {
        return $this->move($staff, $uuid, $version, function (Order $order, Delivery $delivery) use ($staff, $courierId) {
            $this->refuseFinal($delivery);
            $away = $delivery->state->hasLeftStore();
            $again = $delivery->courier_id === $courierId;
            if ($again && (!$away || $delivery->handover_pending || $delivery->cash_held_by !== null)) {
                return;
            }
            if (!app(DeliveryDispatcher::class)->candidates($order, $staff)->contains('id', $courierId)) {
                throw $this->unavailable();
            }
            $former = $delivery->courier_id;
            if ($again) {
                $this->moves->giveAgain($delivery, $staff);
                $this->record('delivery.reassigned', $order, $delivery, $staff, ['on_the_way' => true], ['courier_id' => $former], ['courier_id' => $courierId]);

                return;
            }
            $this->orders->transition($order, $away ? $order->status : OrderStatus::COURIER_ASSIGNED, $staff, [
                'courier_id' => $courierId,
                'reassign_on_the_way' => $away,
                CourierDeliveryTracker::SOURCE => DeliveryEventSource::DISPATCH,
            ]);
            $this->record('delivery.reassigned', $order, $delivery, $staff, ['on_the_way' => $away], ['courier_id' => $former], ['courier_id' => $courierId]);
        });
    }

    /**
     * Move 5, for the courier who has it. $overrideLimit (K2): above their cash limit too; needs courier_cash.manage.
     *
     * @throws CourierRefusal
     */
    public function pickup(User $staff, string $uuid, ?int $version, bool $overrideLimit = false): Delivery
    {
        $overrideLimit = $overrideLimit && $this->cash->active();

        return $this->move($staff, $uuid, $version, function (Order $order, Delivery $delivery) use ($staff, $overrideLimit) {
            if ($overrideLimit) {
                $this->refuseWithoutCashRight($staff, $order);
            }
            if (!$delivery->state->isBeforePickup()) {
                throw $this->invalidState();
            }
            $this->orders->transition($order, OrderStatus::ON_THE_WAY, $staff, [
                CourierDeliveryTracker::SOURCE => DeliveryEventSource::DISPATCH,
                CourierDeliveryTracker::OVERRIDE_LIMIT => $overrideLimit,
            ]);
            $this->record('delivery.picked_up', $order, $delivery, $staff);
        });
    }

    /**
     * Move 4 by the staff: off its courier, and nobody else is asked. Released already: the same answer.
     *
     * @throws CourierRefusal
     */
    public function release(User $staff, string $uuid, ?int $version): Delivery
    {
        return $this->move($staff, $uuid, $version, function (Order $order, Delivery $delivery) use ($staff) {
            $this->refuseFinal($delivery);
            if ($delivery->state === DeliveryState::RELEASED) {
                return;
            }
            if ($delivery->state->hasLeftStore()) {
                throw OrderTransitionException::alreadyPickedUp();
            }
            if ($delivery->courier_kind === CourierKind::FLEET) {
                throw FleetAssignments::isRizqims();
            }
            $former = $delivery->courier_id;
            $this->handBack->release($delivery, DeliveryEventType::RELEASED, $staff, DeliveryEventSource::DISPATCH);
            $this->record('delivery.released', $order, $delivery, $staff, [], ['courier_id' => $former], ['courier_id' => null]);
        });
    }

    /**
     * Moves 9 and 11: the courier goes again, or the order is cancelled. Each decision needs its own permission.
     *
     * @throws CourierRefusal
     */
    public function resolveFailure(User $staff, string $uuid, FailureDecision $decision, ?CancelReason $reason, ?int $version): Delivery
    {
        return $this->move($staff, $uuid, $version, function (Order $order, Delivery $delivery) use ($staff, $decision, $reason) {
            if ($delivery->state !== DeliveryState::FAILED) {
                throw new CourierRefusal("Yetkazish «yetkazib bo'lmadi» holatida emas.", 409, 'not_failed');
            }
            $why = $delivery->fail_reason;
            if ($decision === FailureDecision::RETRY) {
                if ($delivery->returned_at !== null) {
                    throw new CourierRefusal("Ovqat restoranga qaytarilgan: buyurtmani bekor qiling yoki yangisini oching.", 409, 'already_returned');
                }
                $this->moves->retry($delivery, $staff);
            } else {
                $this->orders->transition($order, OrderStatus::CANCELED, $staff, [
                    'cancel_reason' => $reason ?? $why?->cancelReason() ?? CancelReason::DELIVERY_FAILED_ABSENT,
                    CourierDeliveryTracker::SOURCE => DeliveryEventSource::DISPATCH,
                ]);
            }
            $this->record('delivery.failure_resolved', $order, $delivery, $staff, ['decision' => $decision->value, 'fail_reason' => $why?->value]);
        }, $decision === FailureDecision::CANCEL ? Permission::ORDERS_CANCEL : Permission::ORDERS_ASSIGN_COURIER);
    }

    /**
     * Move 7 without the customer's code: delivered, and the reason is kept.
     *
     * @throws CourierRefusal
     */
    public function overrideConfirm(User $staff, string $uuid, string $reason, ?int $version): Delivery
    {
        return $this->move($staff, $uuid, $version, function (Order $order, Delivery $delivery) use ($staff, $reason) {
            $this->refuseFinal($delivery);
            if (!$delivery->state->hasLeftStore()) {
                throw $this->invalidState();
            }
            $this->orders->transition($order, OrderStatus::DELIVERED, $staff, [CourierDeliveryTracker::SOURCE => DeliveryEventSource::DISPATCH]);
            $this->record('delivery.override_confirmed', $order, $delivery, $staff, ['reason' => $reason]);
        });
    }

    /**
     * Move 12: the food of a failed or cancelled delivery, or another food than the one that was delivered (K2), is in the store, or (`lost`, K2) never will be: the courier owes its
     * worth. Needs courier_cash.manage; refused while no courier's cash is kept, and when nobody holds the food on paper
     * (it was let go of already): there is nobody to charge here, that is a charge by hand (POST /dispatch/cash/{courier_id}/charge).
     *
     * @throws CourierRefusal
     */
    public function returned(User $staff, string $uuid, ReturnResult $result, ?string $note, ?int $version): Delivery
    {
        return $this->move($staff, $uuid, $version, function (Order $order, Delivery $delivery) use ($staff, $result, $note) {
            if ($result === ReturnResult::LOST) {
                if (!$this->cash->active()) {
                    throw new CourierRefusal("Bu qaror hozircha mavjud emas.", 422, 'decision_not_allowed');
                }
                $this->refuseWithoutCashRight($staff, $order);
            }
            $out = $delivery->return_pending || $delivery->cash_held_by !== null || $delivery->isOnTheWay();
            if (!$out || !in_array($delivery->state, [DeliveryState::FAILED, DeliveryState::CANCELED, DeliveryState::DELIVERED], true)) {
                throw new CourierRefusal("Qaytariladigan ovqat yo'q.", 409, 'invalid_state');
            }
            if ($result === ReturnResult::LOST) {
                if ($delivery->cash_held_by === null) {
                    throw new CourierRefusal("Ovqat hozir hech kimning qo'lida emas.", 409, 'invalid_state');
                }
                $this->cash->lost($delivery, $staff, $note);
            }
            // The note may name the customer: into the delivery's journal, which an account erasure reaches, not the audit
            $this->moves->confirmReturn($delivery, $staff, $note, $result);
            $this->record('delivery.returned', $order, $delivery, $staff, ['result' => $result->value]);
        });
    }

    /**
     * A refusal of the order's own rules as /dispatch answers it.
     */
    public static function refusal(OrderTransitionException $e): CourierRefusal
    {
        return match (true) {
            $e->status === 403 => CourierRefusal::forbidden(),
            $e->reason === 'courier' => self::unavailable(),
            // The order is not where its delivery says, or it moved on meanwhile
            in_array($e->reason, ['illegal', 'stale', 'pos_order'], true) => new CourierRefusal($e->getMessage(), 409, 'invalid_state'),
            default => new CourierRefusal($e->getMessage(), $e->status, $e->reason, $e->data),
        };
    }

    public static function unavailable(): CourierRefusal
    {
        return new CourierRefusal("Bu kuryerga biriktirib bo'lmaydi.", 422, 'courier_unavailable');
    }

    /**
     * $work inside the order's lock, with the delivery as its order says; then the delivery as it was left.
     *
     * @param  \Closure(Order, Delivery): void  $work
     *
     * @throws CourierRefusal
     */
    private function move(User $staff, string $uuid, ?int $version, \Closure $work, Permission $permission = Permission::ORDERS_ASSIGN_COURIER): Delivery
    {
        $found = $this->query($staff)->where('uuid', $uuid)->first() ?? throw CourierRefusal::notFound();
        $order = Order::query()->whereKey($found->order_id)->firstOrFail();
        if (!$this->permissions->allows($staff, $permission, $order)) {
            throw CourierRefusal::forbidden();
        }

        try {
            return $this->orders->locked($order, function (Order $order) use ($version, $work) {
                $seen = $this->writer->of($order) ?? throw CourierRefusal::notFound();
                if ($version !== null && $version !== $seen->version) {
                    throw new CourierRefusal("Yetkazish o'zgargan. Sahifani yangilab, qayta urinib ko'ring.", 409, 'version_conflict',
                        ['version' => $seen->version, 'state' => $seen->state->value]);
                }
                $delivery = $this->adoption->adopt($order) ?? $seen;
                $work($order, $delivery);

                return $delivery->refresh();
            });
        } catch (OrderTransitionException $e) {
            throw self::refusal($e);
        }
    }

    /**
     * The deliveries of the caller's store and branch.
     *
     * @return Builder<Delivery>
     */
    private function query(User $staff): Builder
    {
        $branch = $this->permissions->actingBranchId($staff);

        return Delivery::query()->where('store_id', (int) $staff->store_id)
            ->when($branch !== null, fn (Builder $query) => $query->where('branch_id', $branch));
    }

    private function refuseWithoutCashRight(User $staff, Order $order): void
    {
        if (!$this->permissions->allows($staff, Permission::COURIER_CASH_MANAGE, $order)) {
            throw CourierRefusal::forbidden();
        }
    }

    private function refuseFinal(Delivery $delivery): void
    {
        if ($delivery->state->isFinal()) {
            throw new CourierRefusal('Yetkazish yakunlangan.', 409, 'final_state');
        }
    }

    private function invalidState(): CourierRefusal
    {
        return new CourierRefusal("Yetkazishning hozirgi holatida bunday qilib bo'lmaydi.", 409, 'invalid_state');
    }

    /**
     * @param  array<string, mixed>  $meta
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     */
    private function record(string $action, Order $order, Delivery $delivery, User $staff, array $meta = [], array $before = [], array $after = []): void
    {
        $this->audit->record($action, $order, $before, $after, array_filter([
            'short_code' => $order->short_code,
            'delivery_uuid' => $delivery->uuid,
            ...$meta,
        ], fn ($value) => $value !== null), ['actor' => $staff]);
    }
}
