<?php

namespace App\Domain\Courier\Sync;

use App\Domain\Courier\Confirmation\HandoverCode;
use App\Domain\Courier\Contracts\CourierCashBook;
use App\Domain\Courier\Contracts\DeliveryConfirmation;
use App\Domain\Courier\Deliveries\DeliveryAdoption;
use App\Domain\Courier\Deliveries\DeliveryFoods;
use App\Domain\Courier\Deliveries\DeliveryMoves;
use App\Domain\Courier\Deliveries\DeliveryOp;
use App\Domain\Courier\Deliveries\DeliveryPresenter;
use App\Domain\Courier\Deliveries\DeliveryWriter;
use App\Domain\Courier\Deliveries\SyncIssues;
use App\Domain\Courier\Enums\ConfirmResult;
use App\Domain\Courier\Enums\CourierIssueReason;
use App\Domain\Courier\Enums\CourierOpType;
use App\Domain\Courier\Enums\CourierSyncRejectReason;
use App\Domain\Courier\Enums\CourierSyncStatus;
use App\Domain\Courier\Enums\DeliveryEventSource;
use App\Domain\Courier\Enums\DeliveryEventType;
use App\Domain\Courier\Enums\DeliveryState;
use App\Domain\Courier\Enums\FailReason;
use App\Domain\Courier\Models\CourierOp;
use App\Domain\Courier\Models\CourierSettings;
use App\Domain\Courier\Models\Delivery;
use App\Domain\Courier\Models\SyncOp;
use App\Domain\Pos\Sync\TransientDatabaseError;
use App\Enums\OrderStatus;
use App\Models\Device;
use App\Models\Order;
use App\Models\User;
use App\Services\Order\OrderStatusService;
use App\Services\Order\OrderTransitionException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use PDOException;
use RuntimeException;
use Throwable;

/**
 * Phase 7, K1-S1 (docs/PHASE7_PLAN.md 7.2 "sync qoidalari", Z5, Z7, Z8): applies the queue of a courier's phone. Ops run
 * in (delivery, seq) order, each in a transaction of its own: it claims its courier_ops row first (a concurrent repeat
 * waits there and reads the stored answer), then takes the order's lock. The results come back in the order sent.
 *
 * Nothing here moves money or an order's status but OrderStatusService::transition: an op that comes after the order
 * was cancelled (or refunded) changes neither, it opens an issue for the staff.
 */
class CourierSync
{
    /** The refusals only an online op gets: the same op sent as an offline one is decided anew (decidesAgain()) */
    private const ONLINE_ONLY = [
        CourierSyncRejectReason::CONFIRMATION_REQUIRED, CourierSyncRejectReason::CODE_INVALID,
        CourierSyncRejectReason::CODE_LOCKED, CourierSyncRejectReason::CASH_LIMIT,
    ];

    public function __construct(
        private readonly OrderStatusService $orders,
        private readonly DeliveryMoves $moves,
        private readonly HandoverCode $code,
        private readonly DeliveryConfirmation $confirmation,
        private readonly DeliveryAdoption $adoption,
        private readonly SyncIssues $issues,
        private readonly DeliveryPresenter $presenter,
        private readonly DeliveryFoods $foods,
    ) {}

    /**
     * @param  array<int, array<string, mixed>>  $ops  as validated (CourierSyncRequest)
     * @param  Carbon  $sentAt  the phone's clock when the batch left
     * @return list<array<string, mixed>> CourierShapes::SYNC_RESULT, in the order of $ops
     */
    public function apply(User $courier, Device $device, array $ops, Carbon $sentAt): array
    {
        $now = now();
        // One shift for the whole batch: how wrong the phone's clock is (to the microsecond, either way)
        $shiftUs = (int) $sentAt->diffInMicroseconds($now, false);

        $order = array_keys($ops);
        usort($order, fn (int $a, int $b) => [strtolower((string) $ops[$a]['delivery_uuid']), (int) $ops[$a]['seq']] <=> [strtolower((string) $ops[$b]['delivery_uuid']), (int) $ops[$b]['seq']]);

        // A batch answers before nginx and the phone give up on it: what it did not reach comes again. One op always runs
        $deadline = hrtime(true) + (int) config('courier.sync.batch_budget_ms') * 1_000_000;
        $results = [];
        $stopped = [];
        foreach ($order as $index) {
            $op = $ops[$index];
            $uuid = strtolower((string) $op['delivery_uuid']);
            if (isset($stopped[$uuid]) || ($results !== [] && hrtime(true) >= $deadline)) {
                $results[$index] = $this->answer($op, CourierSyncStatus::RETRY);

                continue;
            }
            $at = Carbon::parse((string) $op['occurred_at'])->utc()->addMicroseconds($shiftUs);
            try {
                $results[$index] = $this->one($courier, $device, $op, $at, $now);
            } catch (Throwable $e) {
                // Nothing of the op was stored: the phone sends it again. An error of our own is reported and waits in
                // the phone's queue as well: a 500 would hold up the other deliveries of the batch, a rejection lose the op
                if (!TransientDatabaseError::is($e) && !$this->isBusy($e)) {
                    $this->report($e);
                    if ($this->failures($courier, $op) >= (int) config('courier.sync.max_failures')
                        && ($last = $this->giveUp($courier, $device, $op, $at, $now)) !== null) {
                        $results[$index] = $last;

                        continue;
                    }
                }
                $stopped[$uuid] = true;
                $results[$index] = $this->answer($op, CourierSyncStatus::RETRY);
            }
        }
        ksort($results);

        return array_values($results);
    }

    /**
     * How many times this op has failed with an error of ours. A cache that does not answer counts nothing.
     *
     * @param  array<string, mixed>  $op
     */
    private function failures(User $courier, array $op): int
    {
        return (int) rescue(function () use ($courier, $op) {
            $key = "courier:sync-failures:{$courier->id}:" . strtolower((string) $op['op_id']);
            Cache::add($key, 0, now()->addHours((int) config('courier.sync.max_age_hours')));

            return Cache::increment($key);
        }, 0);
    }

    /**
     * An op that fails every time would hold its delivery's queue for good: it is refused for good, as one that came too
     * late to be applied (`too_old`: the courier is told to call the store), and the staff decide (the same issue). Null:
     * that failed too, the op goes on waiting.
     *
     * @param  array<string, mixed>  $op
     * @return array<string, mixed>|null
     */
    protected function giveUp(User $courier, Device $device, array $op, Carbon $at, Carbon $now): ?array
    {
        try {
            return DB::transaction(function () use ($courier, $device, $op, $at, $now) {
                $restore = $this->shortLockWait();
                $delivery = $this->find($courier, $op);
                $row = $this->claim($courier, $device, $op, $delivery, $at, $now);
                if (!$row->wasRecentlyCreated && !$this->decidesAgain($courier, $op, $row, $delivery)) {
                    return $this->repeated($courier, $op, $row, $delivery);
                }

                $reason = $delivery === null ? CourierSyncRejectReason::NOT_ASSIGNED : $this->orders->locked(
                    Order::query()->whereKey($delivery->order_id)->firstOrFail(),
                    function (Order $order) use ($restore, $delivery, $courier, $op) {
                        $restore();
                        $current = Delivery::query()->whereKey($delivery->id)->firstOrFail();
                        if ($current->courier_id !== (int) $courier->id && !DeliveryWriter::wasTheirs($current, $courier)) {
                            return CourierSyncRejectReason::NOT_ASSIGNED;
                        }
                        if ($current->state !== DeliveryState::DELIVERED) {
                            $this->issue($current, (int) $courier->id, CourierIssueReason::TOO_OLD, CourierOpType::from((string) $op['type']), strtolower((string) $op['op_id']));
                        }

                        return CourierSyncRejectReason::TOO_OLD;
                    },
                );
                $this->registry(fn () => $row->update(['status' => CourierSyncStatus::REJECTED, 'reason' => $reason, 'result_data' => null]));

                return $this->answer($op, CourierSyncStatus::REJECTED, $reason, null, $this->readable($courier, $delivery, $reason));
            });
        } catch (Throwable $e) {
            $this->report($e);

            return null;
        }
    }

    /**
     * The wait for a lock is short until the order is locked (a till holds it for a moment; the phone sends again). What
     * is answered puts the caller's own value back, for whatever runs under the lock.
     *
     * @return \Closure(): void
     */
    private function shortLockWait(): \Closure
    {
        if (DB::getDriverName() !== 'pgsql') {
            return function (): void {};
        }
        // current_setting prints a plain interval: `0`, `7s`, `1500ms`
        $before = (string) preg_replace('/[^0-9a-z]/', '', (string) DB::selectOne("SELECT current_setting('lock_timeout') AS value")->value);
        DB::statement("SET LOCAL lock_timeout = '" . (int) config('courier.sync.lock_timeout_ms') . "ms'");

        return function () use ($before): void {
            DB::statement("SET LOCAL lock_timeout = '{$before}'");
        };
    }

    /** The store of what the courier carries: their own (FleetSync: that of the delivery). */
    protected function storeOf(User $courier): int
    {
        return (int) $courier->store_id;
    }

    /**
     * What is asked of the registry of the ops, or written there.
     *
     * @template T
     *
     * @param  \Closure(Builder<covariant SyncOp>): T  $work
     * @return T
     */
    protected function registry(\Closure $work): mixed
    {
        return $work(CourierOp::query());
    }

    /** Something the staff have to decide: a word that came after the order went another way. */
    protected function issue(Delivery $delivery, int $courierId, CourierIssueReason $reason, CourierOpType $type, string $opId): void
    {
        $this->issues->open($delivery, $courierId, $reason, $type, $opId);
    }

    /**
     * @param  array<string, mixed>  $op
     */
    private function find(User $courier, array $op): ?Delivery
    {
        return Delivery::query()->where('store_id', $this->storeOf($courier))->where('uuid', $op['delivery_uuid'])->first();
    }

    /** A database error's text carries the row (the point, the courier's note): only its code is logged. */
    private function report(Throwable $e): void
    {
        report($e instanceof PDOException
            ? new RuntimeException("POST /courier/sync: an op failed with SQLSTATE {$e->getCode()} at " . basename($e->getFile()) . ':' . $e->getLine())
            : $e);
    }

    /**
     * @param  array<string, mixed>  $op
     * @return array<string, mixed>
     */
    protected function one(User $courier, Device $device, array $op, Carbon $at, Carbon $now): array
    {
        return DB::transaction(function () use ($courier, $device, $op, $at, $now) {
            $restore = $this->shortLockWait();
            $delivery = $this->find($courier, $op);
            $row = $this->claim($courier, $device, $op, $delivery, $at, $now);
            $again = !$row->wasRecentlyCreated && $this->decidesAgain($courier, $op, $row, $delivery);
            if (!$row->wasRecentlyCreated && !$again) {
                return $this->repeated($courier, $op, $row, $delivery);
            }

            $outcome = $delivery === null
                ? SyncOutcome::rejected(CourierSyncRejectReason::NOT_ASSIGNED)
                : $this->orders->locked(
                    Order::query()->whereKey($delivery->order_id)->firstOrFail(),
                    function (Order $order) use ($restore, $courier, $op, $at, $now) {
                        $restore();

                        return $this->decide($order, $courier, $op, $at, $now);
                    },
                );
            if ($again || $outcome->status !== CourierSyncStatus::APPLIED) {
                $this->registry(fn () => $row->update(['status' => $outcome->status, 'reason' => $outcome->reason, 'result_data' => $outcome->data]));
            }

            return $this->answer($op, $outcome->status, $outcome->reason, $outcome->data, $this->readable($courier, $delivery, $outcome->reason));
        });
    }

    /**
     * The op's row, made now, or the one it has (`wasRecentlyCreated` tells). A concurrent repeat waits on the unique index
     * until the first one commits.
     *
     * @param  array<string, mixed>  $op
     */
    private function claim(User $courier, Device $device, array $op, ?Delivery $delivery, Carbon $at, Carbon $now): SyncOp
    {
        $stored = $this->stored($courier, $op);
        if ($stored !== null) {
            return $stored;
        }
        try {
            // The savepoint inside: a violation must leave the transaction usable
            return $this->registry(fn (Builder $ops) => DB::transaction(fn () => $ops->create([
                'store_id' => $this->storeOf($courier),
                'op_id' => strtolower((string) $op['op_id']),
                'courier_id' => $courier->id,
                'device_id' => $device->id,
                'seq' => (int) $op['seq'],
                'type' => $op['type'],
                'delivery_id' => $delivery?->id,
                'status' => CourierSyncStatus::APPLIED,
                'occurred_at' => $at,
                'received_at' => $now,
            ])));
        } catch (UniqueConstraintViolationException $e) {
            return $this->stored($courier, $op) ?? throw $e;
        }
    }

    /**
     * @param  array<string, mixed>  $op
     */
    protected function stored(User $courier, array $op): ?SyncOp
    {
        return $this->registry(fn (Builder $ops) => $ops->where('store_id', $this->storeOf($courier))->where('op_id', $op['op_id'])->first());
    }

    /**
     * The op was refused for what only an online op is asked (the code, the cash limit), the courier never heard it and
     * went on: the phone sends the same op as an offline one, and the food is with the customer (Z5). Decided anew, once:
     * an offline op is never refused for these. The row is locked: a second repeat waits, and reads the new answer.
     *
     * @param  array<string, mixed>  $op
     */
    private function decidesAgain(User $courier, array $op, SyncOp $row, ?Delivery $delivery): bool
    {
        if (!$op['offline'] || !in_array($row->reason, self::ONLINE_ONLY, true) || $row->courier_id !== (int) $courier->id || !$this->isSame($op, $row, $delivery)) {
            return false;
        }
        $fresh = $this->registry(fn (Builder $ops) => $ops->whereKey($row->getKey())->lockForUpdate()->firstOrFail());
        $row->setRawAttributes($fresh->getAttributes(), true);

        return in_array($row->reason, self::ONLINE_ONLY, true);
    }

    /**
     * @param  array<string, mixed>  $op
     */
    private function isSame(array $op, SyncOp $row, ?Delivery $delivery): bool
    {
        return $row->type->value === $op['type'] && $row->delivery_id === $delivery?->id;
    }

    /**
     * @param  array<string, mixed>  $op
     * @return array<string, mixed>
     */
    private function repeated(User $courier, array $op, SyncOp $row, ?Delivery $delivery): array
    {
        if ($row->courier_id !== (int) $courier->id) {
            // Another courier's op: their stored answer is never shown
            return $this->answer($op, CourierSyncStatus::REJECTED, CourierSyncRejectReason::NOT_ASSIGNED);
        }
        if (!$this->isSame($op, $row, $delivery)) {
            // The op_id of another action: neither its answer nor the new action
            return $this->answer($op, CourierSyncStatus::REJECTED, CourierSyncRejectReason::INVALID_STATE, null, $this->readable($courier, $delivery, CourierSyncRejectReason::INVALID_STATE));
        }
        $delivery = $this->readable($courier, $delivery, $row->reason);

        return $row->status === CourierSyncStatus::REJECTED
            ? $this->answer($op, CourierSyncStatus::REJECTED, $row->reason, $row->result_data, $delivery)
            : $this->answer($op, CourierSyncStatus::DUPLICATE, null, null, $delivery);
    }

    /**
     * What the op does to the delivery of the locked order. Every early return is a reason of the table of 7.2.
     *
     * @param  array<string, mixed>  $raw
     */
    private function decide(Order $order, User $courier, array $raw, Carbon $at, Carbon $now): SyncOutcome
    {
        $delivery = $this->adoption->adopt($order);
        if ($delivery === null) {
            return SyncOutcome::rejected(CourierSyncRejectReason::NOT_ASSIGNED);
        }
        $type = CourierOpType::from((string) $raw['type']);
        $opId = strtolower((string) $raw['op_id']);
        $payload = is_array($raw['payload'] ?? null) ? $raw['payload'] : [];
        $op = new DeliveryOp($opId, DeliveryWriter::clamp($at, $delivery->assigned_at, $now), $now, (bool) $raw['offline'], $payload, pressedAt: $at->gt($now) ? $now : $at);

        $canceled = $delivery->state === DeliveryState::CANCELED;
        // Theirs is another food than the one that was delivered (K2): it is brought back as that of a cancelled order
        if ($type === CourierOpType::RETURNED && ($canceled || $delivery->isLeftWith((int) $courier->id))) {
            return $this->returnedCanceled($delivery, $courier, $op, $at, $now);
        }

        if ($delivery->courier_id !== (int) $courier->id) {
            // Taken from them while they were offline: the staff hear of it as long as there is something to decide
            // K2: also once it is delivered, where they took food or handed it over (or were at the door with some that they never said
            // they took): that is food, or cash, on nobody's account
            $open = $delivery->state !== DeliveryState::DELIVERED || (app(CourierCashBook::class)->active() && match ($type) {
                CourierOpType::PICKED_UP, CourierOpType::DELIVERED => true,
                CourierOpType::ARRIVED, CourierOpType::FAILED => !$this->foods->saidTheyTook($delivery, (int) $courier->id, $op->saidAt()),
                CourierOpType::RETURNED => false,
            });
            if ($type === CourierOpType::PICKED_UP && ($taken = $this->takenBefore($order, $delivery, $courier, $op)) !== null) {
                return $taken;
            }
            if ($open && DeliveryWriter::wasTheirs($delivery, $courier)) {
                $this->issue($delivery, (int) $courier->id, $canceled ? CourierIssueReason::ORDER_CANCELED : CourierIssueReason::NOT_ASSIGNED, $type, $opId);
            }

            return SyncOutcome::rejected(CourierSyncRejectReason::NOT_ASSIGNED);
        }

        if ($canceled) {
            if ($type === CourierOpType::PICKED_UP) {
                $this->moves->tookCancelledFood($order, $delivery, $courier, $op);
            }
            $this->issue($delivery, (int) $courier->id, CourierIssueReason::ORDER_CANCELED, $type, $opId);

            return SyncOutcome::rejected(CourierSyncRejectReason::ORDER_CANCELED);
        }

        if ($this->isDone($type, $delivery)) {
            if ($type === CourierOpType::DELIVERED && $order->status === OrderStatus::REFUNDED) {
                // Delivered by another client and refunded since: the courier may have the cash of an order nobody paid
                $this->issue($delivery, (int) $courier->id, CourierIssueReason::ORDER_CANCELED, $type, $opId);
            }
            if ($type === CourierOpType::ARRIVED && $delivery->state === DeliveryState::DELIVERED) {
                $this->moves->arriveLate($delivery, $courier, $op);
            }

            return SyncOutcome::duplicate();
        }
        if ($delivery->state === DeliveryState::DELIVERED) {
            return SyncOutcome::rejected(CourierSyncRejectReason::INVALID_STATE);
        }

        if ($at->lt($now->copy()->subHours((int) config('courier.sync.max_age_hours')))) {
            $this->issue($delivery, (int) $courier->id, CourierIssueReason::TOO_OLD, $type, $opId);

            return SyncOutcome::rejected(CourierSyncRejectReason::TOO_OLD);
        }

        try {
            return match ($type) {
                CourierOpType::PICKED_UP => $this->pickedUp($order, $delivery, $courier, $op),
                CourierOpType::ARRIVED => $this->arrived($order, $delivery, $courier, $op),
                CourierOpType::DELIVERED => $this->delivered($order, $delivery, $courier, $op),
                CourierOpType::FAILED => $this->failed($order, $delivery, $courier, $op, $at),
                CourierOpType::RETURNED => $this->returned($delivery, $courier, $op, $at),
            };
        } catch (OrderTransitionException $e) {
            if ($this->isBusy($e)) {
                throw $e;
            }
            // The order refused (not_ready; K2: cash_limit): nothing was written, the refusal is the op's answer
            $reason = CourierSyncRejectReason::tryFrom($e->reason);

            return $reason !== null && in_array($type, $reason->ops(), true)
                ? SyncOutcome::rejected($reason, isset($e->data['due']) ? ['due' => (string) $e->data['due']] : null)
                : SyncOutcome::rejected(CourierSyncRejectReason::INVALID_STATE);
        }
    }

    /** K2: a money action of the store holds the courier's account: nothing is decided, the phone sends the op again (`retry`). */
    protected function isBusy(Throwable $e): bool
    {
        return $e instanceof OrderTransitionException && $e->reason === CourierCashBook::BUSY;
    }

    /** Done already, by this phone or by another client: the op reads as done. */
    private function isDone(CourierOpType $type, Delivery $delivery): bool
    {
        $state = $delivery->state;

        return match ($type) {
            CourierOpType::PICKED_UP => !$state->isBeforePickup() && !$delivery->handover_pending,
            CourierOpType::ARRIVED => in_array($state, [DeliveryState::AT_CUSTOMER, DeliveryState::FAILED, DeliveryState::DELIVERED], true),
            CourierOpType::DELIVERED => $state === DeliveryState::DELIVERED,
            CourierOpType::FAILED => $state === DeliveryState::FAILED,
            CourierOpType::RETURNED => $state === DeliveryState::FAILED && $delivery->returned_at !== null,
        };
    }

    protected function pickedUp(Order $order, Delivery $delivery, User $courier, DeliveryOp $op): SyncOutcome
    {
        if ($delivery->handover_pending) {
            $this->moves->takeOver($order, $delivery, $courier, $op);
        } else {
            $this->orders->transition($order, OrderStatus::ON_THE_WAY, $courier, [DeliveryOp::OPTION => $op] + $this->leaving($order, $delivery, $courier));
        }

        return SyncOutcome::applied();
    }

    /** A pickup of an order that is not theirs any more, said before it was taken from them (FleetSync). Null: refused, as ever. */
    protected function takenBefore(Order $order, Delivery $delivery, User $courier, DeliveryOp $op): ?SyncOutcome
    {
        return null;
    }

    /**
     * More options for the move the food leaves the store with (FleetSync).
     *
     * @return array<string, mixed>
     */
    protected function leaving(Order $order, Delivery $delivery, User $courier): array
    {
        return [];
    }

    private function arrived(Order $order, Delivery $delivery, User $courier, DeliveryOp $op): SyncOutcome
    {
        if ($delivery->state !== DeliveryState::PICKED_UP) {
            return SyncOutcome::rejected(CourierSyncRejectReason::INVALID_STATE);
        }
        $this->confirmHandover($order, $delivery, $courier, $op);
        $this->moves->arrive($order, $delivery, $courier, $op);

        return SyncOutcome::applied();
    }

    private function delivered(Order $order, Delivery $delivery, User $courier, DeliveryOp $op): SyncOutcome
    {
        if (DeliveryWriter::cashToCollect($order)->isPositive() && !filter_var($op->payload['cash_collected'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            return SyncOutcome::rejected(CourierSyncRejectReason::CASH_REQUIRED);
        }

        $code = $op->payload['code'] ?? null;
        $code = is_scalar($code) ? (string) $code : null;
        // An offline mismatch is told by the `delivered` line itself (its confirm_result)
        $check = $op->offline ? $this->confirmation->verify($delivery, $code) : $this->code->check($delivery, $code, DeliveryEventSource::APP, $courier);
        if (!$check->ok() && !$op->offline) {
            $reason = $check->reason ?? CourierSyncRejectReason::CONFIRMATION_REQUIRED;

            return SyncOutcome::rejected($reason, $reason === CourierSyncRejectReason::CODE_INVALID ? ['attempts_left' => (int) $check->attemptsLeft] : null);
        }
        // Offline the food is with the customer already: a wrong code or none is marked for the staff, never refused (Z5)
        $confirmed = $op->confirmed($check->ok() ? ConfirmResult::CODE_OK : ConfirmResult::CODE_MISMATCH);

        if ($delivery->state->isBeforePickup()) {
            $order = $this->orders->transition($order, OrderStatus::ON_THE_WAY, $courier, [DeliveryOp::OPTION => $op->filled()] + $this->leaving($order, $delivery, $courier))->order;
        }
        $this->orders->transition($order, OrderStatus::DELIVERED, $courier, [DeliveryOp::OPTION => $confirmed]);

        return SyncOutcome::applied();
    }

    private function failed(Order $order, Delivery $delivery, User $courier, DeliveryOp $op, Carbon $at): SyncOutcome
    {
        $reason = FailReason::from((string) $op->payload['reason']);
        if ($delivery->state !== DeliveryState::AT_CUSTOMER && ($delivery->state !== DeliveryState::PICKED_UP || $reason->needsWait())) {
            return SyncOutcome::rejected(CourierSyncRejectReason::INVALID_STATE);
        }
        if ($reason->needsWait()) {
            $settings = CourierSettings::forDelivery($delivery);
            if (($wait = $this->waitLeft($delivery, CourierOpType::ARRIVED, $delivery->arrived_at, $op, $at, $settings->fail_wait_s)) > 0) {
                return SyncOutcome::rejected(CourierSyncRejectReason::WAIT_REQUIRED, ['wait_s' => $wait]);
            }
        }
        $this->confirmHandover($order, $delivery, $courier, $op);
        $this->moves->fail($order, $delivery, $courier, $reason, $op);

        return SyncOutcome::applied();
    }

    private function returned(Delivery $delivery, User $courier, DeliveryOp $op, Carbon $at): SyncOutcome
    {
        if ($delivery->state !== DeliveryState::FAILED) {
            return SyncOutcome::rejected(CourierSyncRejectReason::INVALID_STATE);
        }
        $settings = CourierSettings::forDelivery($delivery);
        if (($wait = $this->waitLeft($delivery, CourierOpType::FAILED, $delivery->failed_at, $op, $at, $settings->fail_return_after_s)) > 0) {
            return SyncOutcome::rejected(CourierSyncRejectReason::WAIT_REQUIRED, ['wait_s' => $wait]);
        }
        $this->moves->giveBack($delivery, $courier, $op);

        return SyncOutcome::applied();
    }

    /** Move 12: by whoever holds the food (a hand-over the cancellation cut short leaves it with the former courier). */
    private function returnedCanceled(Delivery $delivery, User $courier, DeliveryOp $op, Carbon $at, Carbon $now): SyncOutcome
    {
        if (($delivery->cash_held_by ?? $delivery->courier_id) !== (int) $courier->id) {
            return SyncOutcome::rejected($delivery->courier_id === (int) $courier->id ? CourierSyncRejectReason::INVALID_STATE : CourierSyncRejectReason::NOT_ASSIGNED);
        }
        if (!$delivery->return_pending && !$delivery->isLeftWith((int) $courier->id)) {
            return $delivery->returned_at !== null ? SyncOutcome::duplicate() : SyncOutcome::rejected(CourierSyncRejectReason::INVALID_STATE);
        }
        if ($at->lt($now->copy()->subHours((int) config('courier.sync.max_age_hours')))) {
            $this->issue($delivery, (int) $courier->id, CourierIssueReason::TOO_OLD, CourierOpType::RETURNED, $op->opId);

            return SyncOutcome::rejected(CourierSyncRejectReason::TOO_OLD);
        }
        $this->moves->giveBack($delivery, $courier, $op);

        return SyncOutcome::applied();
    }

    /** A new courier who goes on without the `picked_up` has the food: the step is filled in. */
    private function confirmHandover(Order $order, Delivery $delivery, User $courier, DeliveryOp $op): void
    {
        if ($delivery->handover_pending) {
            $this->moves->takeOver($order, $delivery, $courier, $op->filled());
        }
    }

    /**
     * Seconds still to wait since the step before ($type). Between the two times of the journal, or between the two
     * presses themselves (courier_ops): a phone whose clock was set right before it sent its queue gives both steps a time
     * the journal clamps to the same moment.
     */
    private function waitLeft(Delivery $delivery, CourierOpType $type, ?Carbon $since, DeliveryOp $op, Carbon $at, int $seconds): int
    {
        if ($since === null) {
            return 0;
        }
        $waited = $since->diffInSeconds($op->occurredAt, false);
        $pressed = $this->registry(fn (Builder $ops) => $ops->where('delivery_id', $delivery->id)->where('courier_id', $delivery->courier_id)
            ->where('type', $type->value)->where('status', CourierSyncStatus::APPLIED->value)->orderByDesc('id')->first());
        if ($pressed !== null) {
            $waited = max($waited, $pressed->occurred_at->diffInSeconds($at, false));
        }

        return max(0, (int) ceil($seconds - $waited));
    }

    /**
     * The delivery for the answer, as it is now, while it is the courier's to read. For `not_assigned` it never is.
     *
     * @return array<string, mixed>|null
     */
    protected function readable(User $courier, ?Delivery $delivery, ?CourierSyncRejectReason $reason): ?array
    {
        if ($delivery === null || $reason === CourierSyncRejectReason::NOT_ASSIGNED) {
            return null;
        }
        $delivery = Delivery::query()->find($delivery->id);
        $holds = $delivery !== null && in_array((int) $courier->id, [$delivery->courier_id, $delivery->cash_held_by], true);

        return $holds ? $this->presenter->forCourier($delivery, $courier) : null;
    }

    /**
     * @param  array<string, mixed>  $op
     * @param  array<string, mixed>|null  $data
     * @param  array<string, mixed>|null  $delivery
     * @return array<string, mixed>
     */
    protected function answer(array $op, CourierSyncStatus $status, ?CourierSyncRejectReason $reason = null, ?array $data = null, ?array $delivery = null): array
    {
        return ['op_id' => (string) $op['op_id'], 'status' => $status->value, 'reason' => $reason?->value, 'data' => $data, 'delivery' => $delivery];
    }
}
