<?php

namespace App\Domain\Fleet\Chain;

use App\Domain\Courier\Deliveries\DeliveryAdoption;
use App\Domain\Courier\Deliveries\DeliveryWriter;
use App\Domain\Courier\Enums\CourierKind;
use App\Domain\Courier\Enums\DeliveryState;
use App\Domain\Courier\Events\DeliveryUpdated;
use App\Domain\Courier\Models\Delivery;
use App\Domain\Fleet\Events\FleetCourierGone;
use App\Domain\Fleet\Fleet;
use App\Domain\Fleet\FleetAssignments;
use App\Events\Broadcast\OrderStatusChangedBroadcast;
use App\Jobs\LookAtDeliveryChain;
use App\Models\Order;
use App\Services\Order\OrderStatusService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Who brings an order of a store that chose RIZQIM (docs/PHASE8_COURIERS_PLAN.md 5): the providers in turn, the store last.
 *
 * One order, one search. It begins with the acceptance of a paid order, or with the payment of an accepted one, in that very
 * transaction, and only ever moves on: what has passed to the store never comes back (`deliveries.current_provider`, under the
 * order's lock), but for food that a courier had taken before it did, and could not say so (FleetAssignments::takeAgain). The row is the
 * truth; a delayed job looks at it at the right second (LookAtDeliveryChain), and `fleet:tick`
 * every minute, should a job be lost.
 */
class DeliveryChain
{
    /** @var list<class-string<DeliveryProvider>> in the order they are asked; the last one refuses nothing */
    private const PROVIDERS = [RizqimCouriers::class, StoreItself::class];

    public function __construct(
        private readonly OrderStatusService $orders,
        private readonly DeliveryWriter $writer,
        private readonly DeliveryAdoption $adoption,
        private readonly TenantContext $tenant,
    ) {}

    /**
     * The order is accepted and paid: inside the transaction of whichever came last, the order's lock held. Of any other order, and
     * with RIZQIM's couriers switched off, nothing is asked. A failure of ours never undoes the acceptance.
     */
    public function begin(Order $order): void
    {
        if (!Fleet::enabled() || !FleetAssignments::isOffered($order) || $order->courier_id !== null) {
            return;
        }
        rescue(fn () => DB::transaction(function () use ($order) {
            $delivery = $this->adoption->adopt($order) ?? $this->adoption->make($order);
            if ($delivery->current_provider !== null || ($delivery->exists && $delivery->state !== DeliveryState::RELEASED)) {
                return;
            }
            $this->turn($order, $delivery, null);
        }));
    }

    /** Nobody was found: the next one's turn, for good. False: somebody has the order, or it is over. */
    public function pass(Order $order, ChainReason $reason): bool
    {
        return $this->inStore($order, fn () => $this->orders->locked($order, function (Order $locked) use ($reason) {
            $delivery = $this->adoption->adopt($locked);
            if ($delivery === null || $delivery->current_provider === null || $delivery->current_provider === DeliveryProvider::STORE || $delivery->state !== DeliveryState::RELEASED) {
                return false;
            }
            $this->turn($locked, $delivery, $reason);

            return true;
        }));
    }

    /** What is due of this order now: an offer that ran out, the next courier, a courier who is too late. */
    public function look(int $storeId, int $orderId): void
    {
        $this->tenant->runAs($storeId, function () use ($orderId) {
            $order = Order::query()->find($orderId);
            $delivery = $order !== null ? Delivery::query()->where('order_id', $orderId)->first() : null;
            if ($order === null || $delivery === null || $delivery->current_provider === DeliveryProvider::STORE) {
                return;
            }
            if ($delivery->state === DeliveryState::OFFERED) {
                // The next one is asked by gone()
                app(FleetAssignments::class)->expireOffer($order);
            } elseif ($delivery->state === DeliveryState::RELEASED && $delivery->current_provider !== null) {
                $this->named($delivery->current_provider)->request($order);
            } elseif ($delivery->state === DeliveryState::ACCEPTED && $delivery->pickup_due_at?->isFuture() === false) {
                $this->late($order);
            }
        });
    }

    /** One of RIZQIM's fell out before the pickup (after the commit of that): the next one, or, once they had accepted, the store. */
    public function gone(FleetCourierGone $event): void
    {
        $this->tenant->runAs($event->storeId, function () use ($event) {
            $order = Order::query()->find($event->orderId);
            $provider = $order !== null ? Delivery::query()->where('order_id', $order->id)->value('current_provider') : null;
            if ($order === null || $provider === null) {
                return;
            }
            // Of an order the store took itself meanwhile there is no turn to give
            if ($event->accepted || $provider !== DeliveryProvider::STORE) {
                $this->named((string) $provider)->request($order);
            }
            if ($event->accepted) {
                $this->tellScreens($order);
            }
        });
    }

    /**
     * What a lost job leaves behind (`fleet:tick`).
     *
     * @return array{searched: int, late: int}
     */
    public function tick(): array
    {
        $done = ['searched' => 0, 'late' => 0];
        foreach (['searched' => self::searching(), 'late' => Delivery::query()->where('pickup_due_at', '<=', now())->where('state', DeliveryState::ACCEPTED->value)] as $what => $rows) {
            foreach ($rows->orderBy('id')->limit(500)->get(['id', 'store_id', 'order_id']) as $row) {
                $done[$what] += rescue(function () use ($row) {
                    $this->look((int) $row->store_id, (int) $row->order_id);

                    return 1;
                }, 0);
            }
        }

        return $done;
    }

    /** @return \Illuminate\Database\Eloquent\Builder<Delivery> somebody is looked for, and nobody is asked at this moment */
    public static function searching(): \Illuminate\Database\Eloquent\Builder
    {
        return Delivery::query()->where('current_provider', DeliveryProvider::RIZQIM)->where('state', DeliveryState::RELEASED->value);
    }

    /** The job that looks at the order in $seconds. One that cannot be queued is `fleet:tick`'s. */
    public function lookAgain(Order $order, int $seconds): void
    {
        $job = (new LookAtDeliveryChain((int) $order->store_id, (int) $order->id))->delay(now()->addSeconds($seconds + 1));
        // Not `fn () => dispatch($job)`: what it returns is sent when it is let go of, which would be outside the rescue
        DB::afterCommit(fn () => rescue(function () use ($job) {
            dispatch($job);
        }));
    }

    /**
     * When a courier who accepted at $acceptedAt is late for food that is ready now: `late_min` after the later of now and the
     * `arrive_min` they have to come in.
     */
    public static function dueAt(?Carbon $acceptedAt): Carbon
    {
        return now()->max(($acceptedAt ?? now())->copy()->addMinutes((int) config('fleet.search.arrive_min')))->addMinutes((int) config('fleet.search.late_min'));
    }

    /** When a courier who accepted at $acceptedAt is late whatever the kitchen says: some stores never say "Tayyor". */
    public static function lastCall(Carbon $acceptedAt): Carbon
    {
        return $acceptedAt->copy()->addMinutes((int) config('fleet.search.last_min'));
    }

    /**
     * Before any write of a delivery the chain has begun with (DeliveryWriter::save), so that the turn moves with it, in its
     * transaction: the store has given the order to somebody of its own, or a courier who had accepted has fallen out.
     */
    public static function follow(Delivery $delivery): void
    {
        $late = $delivery->pickup_due_at?->isFuture() === false;
        if ($delivery->state !== DeliveryState::ACCEPTED) {
            $delivery->pickup_due_at = null;
        }
        if ($delivery->current_provider === null || $delivery->current_provider === DeliveryProvider::STORE) {
            return;
        }
        if ($delivery->courier_kind === CourierKind::OWN && $delivery->courier_id !== null) {
            $delivery->fill(['current_provider' => DeliveryProvider::STORE, 'provider_reason' => null, 'search_ends_at' => null]);
        } elseif ($delivery->state === DeliveryState::RELEASED && $delivery->exists && !in_array($delivery->getOriginal('state'), [DeliveryState::OFFERED, DeliveryState::RELEASED], true)) {
            // Food that has come back from the customer is with the staff, who know of it
            $reason = $delivery->getOriginal('state') !== DeliveryState::ACCEPTED ? ChainReason::OWN : ($late ? ChainReason::LATE : ChainReason::GONE);
            $delivery->fill(['current_provider' => DeliveryProvider::STORE, 'provider_reason' => $reason, 'search_ends_at' => null]);
        }
    }

    /** Whoever comes after the one whose turn it is, and will have it. Under the order's lock; they are asked after the commit. */
    private function turn(Order $order, Delivery $delivery, ?ChainReason $reason): void
    {
        $passed = $delivery->current_provider !== null;
        foreach (self::PROVIDERS as $class) {
            $provider = app($class);
            if ($passed) {
                $passed = $provider->name() !== $delivery->current_provider;

                continue;
            }
            $refused = $provider->refuses($order);
            if ($refused !== null) {
                $reason ??= $refused;

                continue;
            }
            $seconds = $provider->seconds();
            $this->writer->save($delivery, [
                'state' => DeliveryState::RELEASED,
                'current_provider' => $provider->name(),
                'provider_reason' => $seconds === null ? $reason : null,
                'search_ends_at' => $seconds === null ? null : now()->addSeconds($seconds),
            ]);
            event(new DeliveryUpdated($delivery));
            $this->tellScreens($order);
            DB::afterCommit(fn () => rescue(fn () => $this->inStore($order, fn () => $provider->request($order->fresh() ?? $order))));

            return;
        }
    }

    private function late(Order $order): void
    {
        $delivery = Delivery::query()->where('order_id', $order->id)->firstOrFail();
        if ($delivery->accepted_at !== null && self::lastCall($delivery->accepted_at)->isFuture() && $this->orders->kitchenStillWorks($order)) {
            // Called back to the kitchen since: there is nothing to come for yet
            $this->orders->locked($order, function (Order $locked) {
                $delivery = $this->adoption->adopt($locked);
                if ($delivery?->state === DeliveryState::ACCEPTED && $delivery->pickup_due_at !== null) {
                    $due = self::dueAt($delivery->accepted_at)->min(self::lastCall($delivery->accepted_at ?? now()));
                    $this->writer->save($delivery, ['pickup_due_at' => $due]);
                    $this->lookAgain($locked, (int) ceil(now()->diffInSeconds($due)));
                }
            });

            return;
        }
        $this->named((string) $delivery->current_provider)->cancel($order);
    }

    private function named(string $name): DeliveryProvider
    {
        foreach (self::PROVIDERS as $class) {
            $provider = app($class);
            if ($provider->name() === $name) {
                return $provider;
            }
        }

        // A row of a provider that is gone from the list: the store never leaves it
        return app(StoreItself::class);
    }

    /** The order's status is what it was, and who brings it is not: the screens that show it read it again. */
    public function tellScreens(Order $order): void
    {
        event(new OrderStatusChangedBroadcast($order));
    }

    /**
     * @template T
     *
     * @param  \Closure(): T  $work
     * @return T
     */
    private function inStore(Order $order, \Closure $work): mixed
    {
        return $this->tenant->runAs((int) $order->store_id, $work);
    }
}
