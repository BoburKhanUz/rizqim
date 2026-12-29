<?php

namespace App\Domain\Partner\Alerts;

use App\Domain\Partner\Alerts\Jobs\AlertJob;
use App\Domain\Partner\Alerts\Jobs\RingOrderAlert;
use App\Domain\Partner\Alerts\Jobs\SendAlertStop;
use App\Domain\Partner\Enums\OrderAlertAckVia;
use App\Domain\Partner\Enums\OrderAlertKind;
use App\Domain\Partner\Enums\OrderAlertState;
use App\Domain\Partner\Events\OrderAlertBroadcast;
use App\Domain\Partner\Events\OrderAlertClosed;
use App\Domain\Partner\Events\OrderAlertOpened;
use App\Domain\Partner\Models\OrderAlert;
use App\Domain\Partner\Models\OrderAlertDelivery;
use App\Domain\Realtime\ChangeRevision;
use App\Enums\DeviceApp;
use App\Enums\DeviceType;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Features\Features;
use App\Models\Device;
use App\Models\Order;
use App\Models\OrderStatusHistory;
use App\Models\User;
use App\Services\Admin\Orders\AdminOrderQuery;
use App\Services\Admin\Orders\OrderSla;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Phase 8 (docs/PHASE8_PLAN.md 4.3): the state of an alert: opened, answered, void, expired. Every change happens under
 * the lock of the alert's row; jobs and events leave after the commit. What rings when is AlertEngine's.
 *
 * Placing, paying and accepting an order never wait for the alarm and never fail because of it: opened() and moved()
 * are called from the order's listeners after its own transaction committed; they wait for a lock LISTENER_LOCK_MS at
 * most and swallow every error. What they could not do the next ring does, or alerts:sweep within a minute.
 */
class OrderAlerts
{
    public const LISTENER_LOCK_MS = 250;

    // --- the order's listeners ------------------------------------------------------------------------------------

    /** A checkout committed: a cash or keshbek order waits for the store now; an online one for its payment. */
    public function orderCreated(Order $order): void
    {
        $this->quietly('open', $order, function () use ($order) {
            if ($this->isOnInRequest((int) $order->store_id) && $this->kindFor($order) === OrderAlertKind::ACCEPT) {
                $this->open($order, OrderAlertKind::ACCEPT, self::LISTENER_LOCK_MS);
            }
        });
    }

    /**
     * The order moved: close its alert, or open one for an order its payment accepted.
     *
     * @param  OrderAlertAckVia|\Closure(): OrderAlertAckVia  $via  a closure is asked only when there is an alert to close
     */
    public function orderMoved(Order $order, OrderAlertAckVia|\Closure $via, ?int $historyId = null): void
    {
        // These follow `preparing`, which closed it: not even the flag is read. (One left open closes with its next ring)
        if (in_array($order->status, [OrderStatus::READY, ...OrderStatus::withCourier(), OrderStatus::DELIVERED], true)) {
            return;
        }
        $this->quietly('close', $order, function () use ($order, $via, $historyId) {
            if (!$this->isOnInRequest((int) $order->store_id)) {
                return; // switched off meanwhile: the next ring ends an alert that still rings
            }
            // In a transaction of its own: a read that fails must not spoil one the caller may still have open
            $alertId = DB::transaction(fn () => OrderAlert::query()->where('order_id', $order->id)->value('id'));
            if ($alertId !== null) {
                try {
                    $this->settle((int) $alertId, $via instanceof \Closure ? $via() : $via, self::LISTENER_LOCK_MS);
                } catch (Throwable $e) {
                    // The row is held (a ring in progress) or the database refused: a worker closes it now
                    $this->dispatch(new RingOrderAlert((int) $alertId));

                    throw $e;
                }

                return;
            }
            if ($historyId !== null && $order->status === OrderStatus::ACCEPTED) {
                $fresh = Order::query()->find($order->id);
                if ($fresh !== null && $this->kindFor($fresh) === OrderAlertKind::SEEN) {
                    $this->open($fresh, OrderAlertKind::SEEN, self::LISTENER_LOCK_MS);
                }
            }
        });
    }

    // --- opening --------------------------------------------------------------------------------------------------

    /**
     * What the order, as it is now, asks of the store: a decision, "seen", or nothing (4.3). Marketplace orders only.
     */
    public function kindFor(Order $order): ?OrderAlertKind
    {
        if (!AdminOrderQuery::isMarketplace($order)) {
            return null;
        }
        if ($order->status === OrderStatus::NEW) {
            // An online order that is paid and still new waits for the store too: from its opening, when it was paid while
            // the store was closed (AskStoreAtOpeningJob), else at once
            return OrderSla::awaitsStore($order) && !$order->store_decides_from?->isFuture() ? OrderAlertKind::ACCEPT : null;
        }
        $online = in_array((string) $order->payment_method, OrderSla::onlineMethods(), true);
        if ($order->status !== OrderStatus::ACCEPTED || $order->payment_status !== PaymentStatus::PAID || !$online) {
            return null;
        }
        // A person accepted it before it was paid: they have seen it, whenever the money comes
        $accepted = OrderStatusHistory::query()->where('order_id', $order->id)->where('status', OrderStatus::ACCEPTED->value)->orderBy('id')->first(['id', 'user_id']);

        return $accepted !== null && $accepted->user_id === null ? OrderAlertKind::SEEN : null;
    }

    /**
     * One row per order, whoever opens first (the unique key decides between two listeners, or a listener and the
     * sweep); null when it was there already or the order needs none any more. The first ring's job leaves after the
     * commit: lost with the queue, the sweep finds the row.
     */
    public function open(Order $order, OrderAlertKind $kind, ?int $lockMs = null): ?OrderAlert
    {
        return $this->locked($lockMs, function () use ($order, $kind) {
            $now = now()->startOfSecond();
            $delay = $kind === OrderAlertKind::ACCEPT && $this->tillIsUp($order, $now) ? max(0, (int) config('partner.alerts.pos_first_delay_s')) : 0;
            $first = $now->copy()->addSeconds($delay);

            // The insert waits for whoever holds the order (its key), so the status read after it is the final word: a
            // store that accepts from now on finds this row
            $alert = OrderAlert::query()->createOrFirst(['order_id' => $order->id], [
                'store_id' => $order->store_id,
                'branch_id' => $order->branch_id,
                'kind' => $kind,
                'state' => OrderAlertState::RINGING,
                'started_at' => $now,
                'phone_ring_at' => $first,
                'ring_until' => $now->copy()->addSeconds(max($delay + 1, (int) config('partner.alerts.expire_after_s'))),
                'next_ring_at' => $first,
            ]);
            if (!$alert->wasRecentlyCreated) {
                return null;
            }
            $fresh = Order::query()->find($order->id);
            if ($fresh === null || $this->kindFor($fresh) !== $kind) {
                $alert->delete();

                return null;
            }
            $this->listChanged($alert);
            $this->afterCommit([(new RingOrderAlert((int) $alert->id))->delay($first)], new OrderAlertOpened($alert, (string) $order->uuid));

            return $alert;
        });
    }

    /**
     * The flag was switched off and on again: an order that still waits, whose alert ended only because of that, rings
     * on to the end of its ten minutes. (An alert that is void for any other reason belongs to an order that moved.)
     *
     * Under a new id: a phone that was told to stop remembers it and drops every later ring of that alert. What was
     * sent already moves along, so the SMS caps, the numbers of the rings and a muted phone stay as they were.
     */
    public function reopen(Order $order): ?OrderAlert
    {
        return DB::transaction(function () use ($order) {
            $old = OrderAlert::query()->where('order_id', $order->id)->lockForUpdate()->first();
            $now = now()->startOfSecond();
            $fresh = Order::query()->find($order->id);
            if ($old === null || $old->state !== OrderAlertState::VOID || $now->greaterThanOrEqualTo($old->ring_until)
                || $fresh === null || $this->kindFor($fresh) !== $old->kind) {
                return null;
            }
            $sent = OrderAlertDelivery::query()->where('alert_id', $old->id)->orderBy('id')->toBase()->get();
            OrderAlertDelivery::query()->where('alert_id', $old->id)->delete();
            $old->delete();

            $alert = $old->replicate();
            $alert->forceFill(['state' => OrderAlertState::RINGING, 'closed_at' => null, 'next_ring_at' => $now, 'version' => $old->version + 1])->save();
            foreach ($sent->chunk(200) as $rows) {
                OrderAlertDelivery::query()->insert($rows->map(fn (object $row) => ['alert_id' => $alert->id] + (array) $row)->values()->all());
            }
            $this->listChanged($alert);
            $this->afterCommit([new RingOrderAlert((int) $alert->id)], new OrderAlertOpened($alert, (string) $fresh->uuid));

            return $alert;
        });
    }

    /**
     * 4.6: a till of the branch that was seen in the last minutes hears the order first. A till paired before the
     * column existed has no `app`: it is a cashier's.
     */
    private function tillIsUp(Order $order, CarbonInterface $now): bool
    {
        return $order->branch_id !== null && Device::query()->active()
            ->where('store_id', $order->store_id)
            ->where('branch_id', $order->branch_id)
            ->where('type', DeviceType::POS->value)
            ->where(fn ($query) => $query->whereNull('app')->orWhere('app', DeviceApp::CASHIER->value))
            ->where('last_seen_at', '>=', $now->copy()->subSeconds((int) config('partner.alerts.pos_seen_within_s')))
            ->exists();
    }

    // --- closing --------------------------------------------------------------------------------------------------

    /** Closes the alert when the order's history says it is over. Whether it did. */
    public function settle(int $alertId, OrderAlertAckVia $via = OrderAlertAckVia::UNKNOWN, ?int $lockMs = null): bool
    {
        return $this->locked($lockMs, function () use ($alertId, $via) {
            $alert = OrderAlert::query()->whereKey($alertId)->lockForUpdate()->first();
            if ($alert === null) {
                return false;
            }
            $order = Order::query()->find($alert->order_id);
            $outcome = OrderOutcome::of($alert, $order, $via);

            return $outcome !== null && $this->apply($alert, $outcome, $order);
        });
    }

    /**
     * "Ko'rdim" (kind seen). Null: the alert waits for a decision nobody has made, only the order's own move answers it.
     * Already answered, or void: the row as it is.
     */
    public function see(int $alertId, User $user, OrderAlertAckVia $via): ?OrderAlert
    {
        return DB::transaction(function () use ($alertId, $user, $via) {
            $alert = OrderAlert::query()->whereKey($alertId)->lockForUpdate()->firstOrFail();
            $order = Order::query()->find($alert->order_id);
            // The order moved and its listener has not closed the alert yet (or could not): the move is the answer
            $outcome = OrderOutcome::of($alert, $order);
            if ($outcome === null && $alert->kind === OrderAlertKind::ACCEPT && $alert->state !== OrderAlertState::VOID) {
                return null;
            }
            $this->apply($alert, $outcome ?? OrderOutcome::seenBy($user, $via), $order);

            return $alert;
        });
    }

    /**
     * Under the row's lock: an open alert closes; an expired one takes a late answer and stays expired; anything else
     * is final. Whether anything changed.
     */
    public function apply(OrderAlert $alert, OrderOutcome $outcome, ?Order $order): bool
    {
        $answered = $outcome->state === OrderAlertState::ACKED;
        $late = $alert->state === OrderAlertState::EXPIRED && $alert->acked_at === null && $answered;
        if (!$alert->state->isOpen() && !$late) {
            return false;
        }
        if ($answered) {
            $alert->fill([
                // The history row may be of another server's clock: never before the start (the table's check)
                'acked_at' => $this->notBefore($alert, $outcome->at ?? now()),
                'acked_by' => $outcome->userId,
                'ack_via' => $outcome->via,
                'ack_reason' => $outcome->reason,
            ]);
        }
        if ($late) {
            $alert->fill(['version' => $alert->version + 1])->save();

            return true;
        }
        $this->close($alert, $outcome->state, $order);

        return true;
    }

    /** Under the row's lock: out of `ringing`; every phone that rang is told to go quiet. */
    public function close(OrderAlert $alert, OrderAlertState $state, ?Order $order): void
    {
        $alert->fill(['state' => $state, 'next_ring_at' => null, 'closed_at' => $this->notBefore($alert, now()), 'version' => $alert->version + 1])->save();
        $this->listChanged($alert);

        $phones = OrderAlertDelivery::query()->where('alert_id', $alert->id)->rings()->sent()->distinct()->pluck('device_id');
        $this->afterCommit(
            $phones->map(fn ($deviceId) => new SendAlertStop((int) $alert->id, (int) $deviceId))->values()->all(),
            $order !== null ? new OrderAlertClosed($alert, (string) $order->uuid) : null,
        );
    }

    private function notBefore(OrderAlert $alert, CarbonInterface $time): CarbonInterface
    {
        return $time->lessThan($alert->started_at) ? $alert->started_at : $time;
    }

    // --- shared ---------------------------------------------------------------------------------------------------

    /**
     * GET /staff/alerts answers 304 by the revision of the branches it is about, which every write of an alert moves
     * (RevisionMap: order_alerts). An alert without a branch moves all of its store's; a store that has none is told by
     * its own token, else its owner would be answered "nothing new" while an order rings.
     */
    public function listChanged(OrderAlert $alert): void
    {
        if ($alert->branch_id === null) {
            app(ChangeRevision::class)->touchStoreAlone((int) $alert->store_id);
        }
    }

    /** The same list for a change that writes no row of the alert: which phones sound for it (AlertSound). */
    public function soundChanged(OrderAlert $alert): void
    {
        $alert->branch_id !== null ? app(ChangeRevision::class)->touchBranch((int) $alert->branch_id) : app(ChangeRevision::class)->touchStore((int) $alert->store_id);
    }

    /** At this very moment: for the steps of an alert that rings (AlertEngine) and the sweep. */
    public function isOn(int $storeId): bool
    {
        return Features::enabledFor(Features::PARTNER_APP, $storeId);
    }

    /** For the order's listeners: every store pays for this read, so once in a request or a job whoever asks. */
    private function isOnInRequest(int $storeId): bool
    {
        return Features::enabledInRequest(Features::PARTNER_APP, $storeId);
    }

    /**
     * What a change of an alert sends once it is committed: the jobs in their order, then the live hint. The first one
     * the queue refuses is the last one asked: with Redis gone an order pays for one attempt (AlertQueue bounds it),
     * not for one per phone.
     *
     * @param  list<AlertJob>  $jobs
     */
    public function afterCommit(array $jobs, ?OrderAlertBroadcast $hint = null): void
    {
        DB::afterCommit(function () use ($jobs, $hint) {
            foreach ($jobs as $job) {
                if (!$this->dispatch($job)) {
                    return;
                }
            }
            if ($hint !== null) {
                $this->announce($hint);
            }
        });
    }

    /**
     * A job to the alarm's queue: whether it got there. A queue that is down costs this message, not the caller: the
     * sweep repairs.
     */
    public function dispatch(AlertJob $job): bool
    {
        try {
            Bus::dispatch(AlertQueue::bound($job));

            return true;
        } catch (Throwable $e) {
            Log::error('Order alert: a job could not be queued', ['job' => class_basename($job), 'exception' => $e::class]);

            return false;
        }
    }

    private function announce(OrderAlertBroadcast $event): void
    {
        try {
            event($event);
        } catch (Throwable $e) {
            Log::warning('Order alert: a live hint was lost', ['alert_id' => $event->alertId, 'exception' => $e::class]);
        }
    }

    /**
     * $step in a transaction of its own that waits $lockMs at most for a lock (null: as long as it takes). The setting
     * is put back: inside a caller's transaction it would outlive this one.
     *
     * @template T
     *
     * @param  callable(): T  $step
     * @return T
     */
    private function locked(?int $lockMs, callable $step): mixed
    {
        return DB::transaction(function () use ($lockMs, $step) {
            if ($lockMs === null || DB::getDriverName() !== 'pgsql') {
                return $step();
            }
            $before = (string) DB::scalar("SELECT current_setting('lock_timeout')");
            DB::statement("SET LOCAL lock_timeout = '{$lockMs}ms'");
            $result = $step();
            DB::statement('SET LOCAL lock_timeout = ' . DB::getPdo()->quote($before));

            return $result;
        });
    }

    private function quietly(string $what, Order $order, callable $do): void
    {
        try {
            $do();
        } catch (Throwable $e) {
            // No message: a query's text names the row's values
            Log::error("Order alert: could not {$what} it with the order's own event; the next ring or the sweep does", [
                'order_id' => $order->id, 'exception' => $e::class, 'code' => $e->getCode(),
            ]);
        }
    }
}
