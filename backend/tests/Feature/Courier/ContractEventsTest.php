<?php

namespace Tests\Feature\Courier;

use App\Domain\Courier\Contracts\CodeCheck;
use App\Domain\Courier\Contracts\CourierNotifier;
use App\Domain\Courier\Contracts\DeliveryConfirmation;
use App\Domain\Courier\Contracts\DeliveryDispatcher;
use App\Domain\Courier\Contracts\DeliveryTracker;
use App\Domain\Courier\Enums\CourierPushEvent;
use App\Domain\Courier\Enums\DeliveryState;
use App\Domain\Courier\Enums\CourierShiftEndReason;
use App\Domain\Courier\Enums\CourierSyncRejectReason;
use App\Domain\Courier\Events\CourierBroadcast;
use App\Domain\Courier\Events\CourierCashChanged;
use App\Domain\Courier\Events\CourierShiftChanged;
use App\Domain\Courier\Events\DeliveryOffered;
use App\Domain\Courier\Events\DeliveryReleased;
use App\Domain\Courier\Events\DeliveryUpdated;
use App\Domain\Courier\Models\CourierShift;
use App\Domain\Courier\Models\Delivery;
use App\Events\Broadcast\OrderBroadcast;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Broadcasting\ShouldRescue;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Support\Carbon;
use Tests\Support\CourierContract;
use Tests\TestCase;

/**
 * Phase 7, K1-S0 (docs/PHASE7_PLAN.md 7.4): the live events and the push data of wave K1 are the fixtures' (ids and
 * state only, nothing of the customer), on the channels the plan names; and the three contracts K1-S1 and K1-S2
 * implement exist with the methods their callers are written against, unbound until then.
 */
class ContractEventsTest extends TestCase
{
    private const DELIVERY = '0198c0de-1111-7000-8000-000000000001';

    private const ORDER = '5f0c7a52-8d1b-4a53-9a55-1c2f6f1a0001';

    public function test_the_events_carry_the_payload_of_their_fixture_on_its_channels(): void
    {
        $delivery = (new Delivery)->forceFill([
            'uuid' => self::DELIVERY, 'store_id' => 7, 'branch_id' => 12, 'courier_id' => 41, 'state' => DeliveryState::PICKED_UP, 'version' => 3,
            'offer_expires_at' => Carbon::parse('2027-01-15T09:03:00Z'),
        ]);
        $shift = (new CourierShift)->forceFill(['store_id' => 7, 'branch_id' => 12, 'courier_id' => 41, 'started_at' => now(), 'ended_at' => now(), 'end_reason' => CourierShiftEndReason::MANUAL]);
        $released = (clone $delivery)->forceFill(['state' => DeliveryState::RELEASED, 'version' => 4, 'courier_id' => null]);

        $events = [
            'event.delivery_offered' => new DeliveryOffered($delivery, self::ORDER),
            'event.delivery_updated' => new DeliveryUpdated($delivery),
            // To the courier it was taken from, although the row no longer names them
            'event.delivery_released' => new DeliveryReleased($released, 41),
            'event.courier_shift_changed' => new CourierShiftChanged($shift),
            // K2: to the courier and the tills of every branch
            'event.courier_cash_changed' => new CourierCashChanged(7, 41, [12, 13]),
        ];

        $names = array_values(array_filter(CourierContract::names(), fn (string $name) => str_starts_with($name, 'event.')));
        $this->assertSame(array_keys($events), array_values(array_intersect(array_keys($events), $names)));
        $this->assertCount(count($events), $names, 'An event fixture without its class (or the other way round)');

        foreach ($events as $name => $event) {
            $fixture = CourierContract::fixture($name);
            $this->assertSame($fixture['event'], $event->broadcastAs(), $name);
            $this->assertSame($fixture['data'], $event->broadcastWith(), $name);
            $this->assertSame($fixture['channels'], array_map(fn (PrivateChannel $channel) => $channel->name, $event->broadcastOn()), $name);

            // A hint like every other of this API: queued on `broadcasts`, after commit, once, never failing the request
            $this->assertInstanceOf(CourierBroadcast::class, $event);
            $this->assertInstanceOf(ShouldBroadcast::class, $event);
            $this->assertInstanceOf(ShouldDispatchAfterCommit::class, $event);
            $this->assertInstanceOf(ShouldRescue::class, $event);
            $this->assertSame(OrderBroadcast::QUEUE, $event->broadcastQueue());
            $this->assertSame(1, $event->tries);
            // Tills hear of a courier only through courier.cash_changed (K2)
            $tills = array_filter($fixture['channels'], fn (string $channel) => str_contains($channel, 'pos-branch'));
            $this->assertSame($name === 'event.courier_cash_changed', $tills !== [], $name);
        }

        // A released delivery without a branch: the store's channel alone beside the courier's
        $storeWide = new DeliveryUpdated((clone $delivery)->forceFill(['branch_id' => null, 'courier_id' => null]));
        $this->assertSame(['private-store.7'], array_map(fn (PrivateChannel $channel) => $channel->name, $storeWide->broadcastOn()));
    }

    public function test_nothing_of_the_customer_is_in_an_event_or_a_push(): void
    {
        $allowed = ['delivery_uuid', 'order_uuid', 'expires_at', 'state', 'version', 'courier_id', 'type', 'event',
            // K2: the courier's own money, in the push to their own phone
            'amount', 'balance'];
        foreach (CourierContract::names() as $name) {
            if (!str_starts_with($name, 'event.') && !str_starts_with($name, 'push.')) {
                continue;
            }
            $this->assertSame([], array_values(array_diff(array_keys(CourierContract::fixture($name)['data']), $allowed)), $name);
        }
    }

    public function test_every_push_event_has_its_fixture_with_its_channel_ttl_and_keys(): void
    {
        $names = array_values(array_filter(CourierContract::names(), fn (string $name) => str_starts_with($name, 'push.')));
        $this->assertSame(array_map(fn (CourierPushEvent $event) => "push.{$event->value}", $this->sorted(CourierPushEvent::cases())), $names);

        foreach (CourierPushEvent::cases() as $event) {
            $fixture = CourierContract::fixture("push.{$event->value}");
            $this->assertSame(CourierPushEvent::TYPE, $fixture['data']['type']);
            $this->assertSame($event->value, $fixture['data']['event']);
            $this->assertSame($event->channel(), $fixture['channel_id'], $event->value);
            $this->assertSame(array_merge(['type', 'event'], $event->keys()), array_keys($fixture['data']), $event->value);
            // FCM data values are strings
            foreach ($fixture['data'] as $value) {
                $this->assertIsString($value);
            }
            if ($event->ttl() !== null) {
                $this->assertSame($event->ttl(), $fixture['ttl_s'], $event->value);
            }
        }
        // The offer's push lives as long as the offer; the ringing channel is the offers' own
        $this->assertNull(CourierPushEvent::OFFER->ttl());
        $this->assertSame('courier_offers_v1', CourierPushEvent::OFFER->channel());
        $this->assertSame('courier_offers_v1', CourierPushEvent::ASSIGNED->channel());
        $this->assertSame('orders', CourierPushEvent::RETURN_FOOD->channel());
    }

    public function test_the_contracts_exist_and_nothing_is_bound_to_them_yet(): void
    {
        $methods = [
            DeliveryDispatcher::class => ['candidates', 'next', 'passOn'],
            DeliveryConfirmation::class => ['mode', 'modeFor', 'codeFor', 'verify'],
            CourierNotifier::class => [
                'offered', 'assigned', 'released', 'canceled', 'reassigned', 'shiftEnded', 'sessionRevoked', 'locationLost', 'courierSilent', 'deliveryFailed', 'syncIssue',
                'needsReassign', 'shiftOverHours', 'offersExhausted',
            ],
        ];
        foreach ($methods as $contract => $expected) {
            $this->assertTrue(interface_exists($contract));
            $this->assertSame($expected, array_map(fn (\ReflectionMethod $m) => $m->getName(), (new \ReflectionClass($contract))->getMethods()), $contract);
        }
        // A notifier tells; it never answers and never fails a move
        foreach ((new \ReflectionClass(CourierNotifier::class))->getMethods() as $method) {
            $this->assertSame('void', (string) $method->getReturnType(), $method->getName());
        }

        $check = CodeCheck::invalid(4);
        $this->assertFalse($check->ok());
        $this->assertSame(CourierSyncRejectReason::CODE_INVALID, $check->reason);
        $this->assertSame(4, $check->attemptsLeft);
        $this->assertTrue(CodeCheck::passed()->ok());
        $this->assertSame(CourierSyncRejectReason::CONFIRMATION_REQUIRED, CodeCheck::required()->reason);
        $this->assertSame(CourierSyncRejectReason::CODE_LOCKED, CodeCheck::locked()->reason);
    }

    /**
     * With the flag off nothing of today changes: OrderStatusService::transition never calls the tracker
     * (tests/Feature/Courier/HooksDeliveryTrackerTest and CourierFlagOffTest prove the call is skipped).
     */
    public function test_the_contracts_are_bound_by_the_row_that_builds_them(): void
    {
        $this->assertInstanceOf(\App\Domain\Courier\Deliveries\CourierDeliveryTracker::class, $this->app->make(DeliveryTracker::class));
        $this->assertInstanceOf(\App\Domain\Courier\Confirmation\HmacDeliveryConfirmation::class, $this->app->make(DeliveryConfirmation::class));
        $this->assertInstanceOf(\App\Domain\Courier\Dispatch\OrderDispatcher::class, $this->app->make(DeliveryDispatcher::class));
        $this->assertInstanceOf(\App\Domain\Courier\Notify\CourierNotices::class, $this->app->make(CourierNotifier::class));
    }

    /**
     * @param  list<CourierPushEvent>  $events
     * @return list<CourierPushEvent>
     */
    private function sorted(array $events): array
    {
        usort($events, fn (CourierPushEvent $a, CourierPushEvent $b) => strcmp($a->value, $b->value));

        return $events;
    }
}
