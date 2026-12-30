<?php

namespace Tests\Feature\Fleet;

use App\Domain\Fleet\Chain\DeliveryChain;
use App\Domain\Fleet\FleetAssignments;
use App\Domain\Fleet\Models\FleetAssignment;
use App\Enums\BranchStatus;
use App\Enums\OrderStatus;
use App\Events\PaymentPaid;
use App\Models\Order;
use App\Models\Payment;
use App\Services\Order\OrderStatusService;
use App\Services\Order\OrderTransitionException;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** DeliveryChain under real concurrency: whoever locks the order first wins, whole, and there is never a second search. */
class FleetSearchConcurrencyTest extends TestCase
{
    use FleetRaces;
    use FleetSearchFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpRaces(fn () => $this->setUpSearch());
    }

    protected function tearDown(): void
    {
        $this->tearDownRaces();
        if (isset($this->zone)) {
            $this->purgeAsOwner('ALTER TABLE fleet_tariffs DISABLE TRIGGER USER');
            DB::table('fleet_tariffs')->where('zone_id', $this->zone->id)->delete();
            $this->purgeAsOwner('ALTER TABLE fleet_tariffs ENABLE TRIGGER USER');
            DB::table('fleet_zones')->where('id', $this->zone->id)->delete();
            $this->withoutAuditLogGuard(fn () => DB::table('audit_logs')->where('action', 'like', 'fleet\_%')->delete());
        }
        parent::tearDown();
    }

    private function look(Order $order): string
    {
        app(DeliveryChain::class)->look((int) $order->store_id, (int) $order->id);

        return 'looked';
    }

    /** The job and `fleet:tick`, or two of either, at the very end of an offer: one next courier, one offer. */
    public function test_two_looks_at_one_order(): void
    {
        [$first, $second, $third] = [$this->onShift(), $this->onShift(), $this->onShift()];
        $order = $this->accepted();
        $this->assertSame($first['user']->id, $this->with($order));
        $this->deliveryOf($order)->forceFill(['offer_expires_at' => now()->subSecond()])->save();
        $this->assertSame(['looked', 'looked'], $this->race(2, fn () => $this->look($order), fn () => $this->lock($order)));
        $this->assertSame([['rizqim', null, 'offered'], 2, ['released', 'offered']], [$this->turn($order), $this->deliveryOf($order)->offers_count, $this->mirrored($this->deliveryOf($order))]);
        $this->assertContains($this->with($order), [$second['user']->id, $third['user']->id]);
    }

    /** Accepted by the store and paid at the same moment: one search. */
    public function test_an_acceptance_and_a_payment(): void
    {
        $this->onShift();
        $this->onShift();
        foreach ([1, 2] as $_) {
            $order = $this->newOrder(false, ['payment_status' => 'pending'], OrderStatus::ACCEPTED);
            $payment = Payment::create(['order_id' => $order->id, 'store_id' => $order->store_id, 'provider' => 'click', 'amount' => '112000.00', 'status' => 'paid', 'paid_at' => now()]);
            $results = $this->race(2, function () use ($payment) {
                // In a transaction: the fork still counts the parent's as open, and "after the commit" would be never
                DB::transaction(fn () => event(new PaymentPaid($payment)));

                return 'paid';
            }, fn () => $this->lock($order));
            $this->assertSame(['paid', 'paid'], $results);
            $this->assertSame([['rizqim', null, 'offered'], 1], [$this->turn($order), (int) $this->deliveryOf($order)->offers_count]);
        }
        $this->assertSame(2, FleetAssignment::query()->live()->count());
    }

    /** The last courier says yes while the search ends. */
    public function test_an_acceptance_and_the_end_of_the_search(): void
    {
        foreach (range(1, 4) as $round) {
            $courier = $this->onShift();
            $order = $this->accepted();
            $delivery = $this->deliveryOf($order);
            $this->assertSame($courier['user']->id, $delivery->courier_id);
            // Both decide by the clock: the offer ends while they wait for the lock, or it does not
            $delivery->forceFill(['offer_expires_at' => now()->addSeconds($round % 2 === 0 ? 0 : 30), 'search_ends_at' => now()])->save();
            $results = $this->race(2, fn (int $i) => $i === 0 ? (string) $this->fleet($courier, 'POST', "deliveries/{$delivery->uuid}/accept")->getStatusCode() : $this->look($order), fn () => $this->lock($order));
            $this->assertSame($round % 2 === 0 ? [['409', 'looked'], ['store', 'nobody', 'released']] : [['200', 'looked'], ['rizqim', null, 'accepted']], [$results, $this->turn($order)], "round {$round}");
            $this->fleet($courier, 'POST', 'shift/end')->assertOk();
        }
    }

    /** Too late by the clock, and at the counter at this very second: they have the food, or the order is the store's. */
    public function test_a_late_courier_and_their_pickup(): void
    {
        $seen = [];
        foreach (range(1, 4) as $round) {
            $courier = $this->onShift();
            $order = $this->accepted();
            $delivery = $this->yes($courier, $order);
            $this->moved($order, OrderStatus::PREPARING, OrderStatus::READY);
            $delivery->refresh()->forceFill(['pickup_due_at' => now()->subSecond()])->save();
            $op = $this->op('picked_up', $delivery);
            $results = $this->race(2, function (int $i) use ($courier, $op, $order, $round) {
                usleep($i === $round % 2 ? 150_000 : 0);

                return $i === 0 ? (string) $this->fleetSync($courier, [$op])->json('data.results.0.status') : $this->look($order);
            }, fn () => $this->lock($order));
            $order->refresh();
            $seen[] = $results[0];
            $this->assertSame($results[0] === 'applied'
                ? [['rizqim', null, 'picked_up'], 'on_the_way', $courier['user']->id, ['carrying']]
                : [['store', 'late', 'released'], 'ready', null, ['released']],
                [$this->turn($order), $order->status->value, $order->courier_id, $this->mirrored($delivery)], json_encode($results) ?: '');
            if ($results[0] === 'applied') {
                $this->assertSame('applied', $this->did($courier, 'arrived', $delivery)['status']);
                $this->assertSame('applied', $this->did($courier, 'delivered', $delivery)['status']);
            }
            $this->fleet($courier, 'POST', 'shift/end')->assertOk();
        }
        $this->assertEqualsCanonicalizing(['applied', 'rejected'], array_values(array_unique($seen)), 'both came first at least once');
    }

    /** The order has fallen to the restaurant: its "Yo'lga chiqdi" and the courier's "Oldim" of before the fall, at one moment. */
    public function test_the_restaurant_goes_while_an_offline_pickup_comes(): void
    {
        $seen = [];
        foreach (range(1, 4) as $round) {
            $courier = $this->onShift();
            $order = $this->accepted();
            $delivery = $this->yes($courier, $order);
            $this->moved($order, OrderStatus::PREPARING, OrderStatus::READY);
            $op = $this->op('picked_up', $delivery, [], null, true);
            sleep(1);
            app(FleetAssignments::class)->drop($order);
            $this->assertSame(['store', 'gone', 'released'], $this->turn($order));
            $results = $this->race(2, function (int $i) use ($courier, $op, $order, $round) {
                usleep($i === $round % 2 ? 150_000 : 0);
                if ($i === 0) {
                    return (string) $this->fleetSync($courier, [$op])->json('data.results.0.status');
                }

                // Gone with somebody else already: 200, and nothing is moved
                return app(OrderStatusService::class)->transition($order, OrderStatus::ON_THE_WAY, $this->owner, ['self_delivery' => true])->changed ? 'gone' : 'unchanged';
            }, fn () => $this->lock($order));
            $order->refresh();
            $seen[] = $results[0];
            $this->assertSame($results[0] === 'applied'
                ? [['applied', 'unchanged'], ['rizqim', null, 'picked_up'], $courier['user']->id, null, ['released', 'carrying']]
                : [['rejected', 'gone'], ['store', 'gone', 'picked_up'], $this->owner->id, $this->owner->id, ['released']],
                [$results, $this->turn($order), $order->courier_id, $order->self_by, $this->mirrored($delivery)], json_encode($results) ?: '');
            if ($results[0] === 'applied') {
                $this->assertSame('applied', $this->did($courier, 'arrived', $delivery)['status']);
                $this->assertSame('applied', $this->did($courier, 'delivered', $delivery)['status']);
            }
            $this->fleet($courier, 'POST', 'shift/end')->assertOk();
        }
        $this->assertEqualsCanonicalizing(['applied', 'rejected'], array_values(array_unique($seen)), 'both came first at least once');
    }

    /** The restaurant presses "Yo'lga chiqdi" while a courier is asked. */
    public function test_the_restaurant_goes_while_a_courier_says_yes(): void
    {
        foreach (range(1, 4) as $round) {
            $courier = $this->onShift();
            $order = $this->moved($this->accepted(), OrderStatus::PREPARING, OrderStatus::READY);
            $delivery = $this->deliveryOf($order);
            $this->assertSame('offered', $delivery->state->value);
            $results = $this->race(2, function (int $i) use ($courier, $delivery, $order, $round) {
                usleep($i === $round % 2 ? 150_000 : 0);
                if ($i === 0) {
                    return (string) $this->fleet($courier, 'POST', "deliveries/{$delivery->uuid}/accept")->getStatusCode();
                }
                try {
                    app(OrderStatusService::class)->transition($order, OrderStatus::ON_THE_WAY, $this->owner, ['self_delivery' => true]);

                    return 'gone';
                } catch (OrderTransitionException $e) {
                    return $e->reason;
                }
            }, fn () => $this->lock($order));
            $order->refresh();
            $this->assertContains([$results, $this->turn($order)[0], $order->courier_id, $this->mirrored($delivery)], [
                [['409', 'gone'], 'store', $this->owner->id, ['released']],
                [['200', 'stale'], 'rizqim', $courier['user']->id, ['accepted']],
            ], json_encode($results) ?: '');
            $this->moved($order, OrderStatus::CANCELED);
            $this->fleet($courier, 'POST', 'shift/end')->assertOk();
        }
    }

    /** Cancelled while the next one is looked for: nobody is sent for it. */
    public function test_a_cancellation_and_the_next_offer(): void
    {
        foreach (range(1, 4) as $round) {
            $first = $this->onShift();
            $second = $this->onShift();
            $order = $this->accepted();
            $results = $this->race(2, function (int $i) use ($order, $first, $round) {
                usleep($i === $round % 2 ? 150_000 : 0);
                if ($i === 0) {
                    app(OrderStatusService::class)->transition($order, OrderStatus::CANCELED, $this->owner, ['cancel_reason' => 'other']);

                    return 'canceled';
                }

                return (string) $this->fleet($first, 'POST', "deliveries/{$this->deliveryOf($order)->uuid}/decline", ['reason' => 'too_far'])->getStatusCode();
            }, fn () => $this->lock($order));
            $this->assertSame('canceled', $results[0]);
            $this->assertSame(['canceled', 'canceled', 0], [$order->refresh()->status->value, $this->turn($order)[2], $this->live()], json_encode($results) ?: '');
            $this->look($order);
            $this->assertSame(0, $this->live());
            foreach ([$first, $second] as $phone) {
                $this->fleet($phone, 'POST', 'shift/end')->assertOk();
            }
        }
    }

    /** A paused branch takes no new orders; the one it has accepted is looked after as ever, and the search is not begun again. */
    public function test_a_pause_of_the_branch_and_the_next_offer(): void
    {
        $first = $this->onShift();
        $second = $this->onShift();
        $order = $this->accepted();
        $ends = $this->deliveryOf($order)->search_ends_at;
        $results = $this->race(2, function (int $i) use ($order, $first) {
            if ($i === 0) {
                $this->branch->fresh()->update(['status' => BranchStatus::TEMPORARILY_CLOSED]);

                return 'paused';
            }

            return (string) $this->fleet($first, 'POST', "deliveries/{$this->deliveryOf($order)->uuid}/decline", ['reason' => 'too_far'])->getStatusCode();
        }, fn () => $this->lock($order));
        $this->assertSame(['paused', '200'], $results);
        $this->assertSame([['rizqim', null, 'offered'], $second['user']->id], [$this->turn($order), $this->with($order)]);
        $this->assertTrue($ends->equalTo($this->deliveryOf($order)->search_ends_at));
    }
}
