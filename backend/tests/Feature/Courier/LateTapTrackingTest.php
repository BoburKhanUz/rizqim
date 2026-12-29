<?php

namespace Tests\Feature\Courier;

use App\Domain\Courier\Enums\DeliveryState;
use App\Domain\Courier\Models\Delivery;
use App\Domain\Courier\Tracking\OrderTracking;
use App\Domain\Delivery\Geometry;
use App\Enums\OrderStatus;
use App\Enums\UserRole;
use App\Models\Branch;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Courier\Cash\FoodFixtures;
use Tests\TestCase;

/**
 * Phase 7, K3 (docs/PHASE7_PLAN.md "Boshqa mijozning eshigi hech qachon ko'rinmaydi"): the taps do not say what is in the bag. "Picked up",
 * "delivered" and the rest come late, early, out of order or hours later from a phone without a connection, and an order goes from
 * one courier to another in between: the customer whose order is on the way never sees the courier at the neighbour's door. And on an
 * ordinary day the map goes on showing them.
 */
class LateTapTrackingTest extends TestCase
{
    use FoodFixtures;
    use RefreshDatabase;
    use TrackingFixtures;

    private const DOOR = [41.299511, 69.240112];

    private const ROAD = [41.32, 69.27];

    private const MINE = [41.35, 69.30];

    private User $neighbour;

    protected function setUp(): void
    {
        parent::setUp();
        $this->freezeSecond();
        $this->setUpCash('100000000', ['decline_enabled' => true]);
        $this->gps();
        config(['courier.gps.tracking.rate_per_minute' => 100000, 'courier.rate_limit_per_minute' => 100000]);
        $this->phone = $this->onShift(User::factory()->create(['role' => UserRole::COURIER, 'store_id' => $this->store->id, 'branch_id' => $this->branch->id]));
        $this->theirs = $this->onShift(User::factory()->create(['role' => UserRole::COURIER, 'store_id' => $this->store->id, 'branch_id' => $this->branch->id]));
        $this->neighbour = User::factory()->create(['role' => UserRole::CUSTOMER]);
    }

    /** The neighbour's order, given to the first courier. @param array{float, float}|null $pin */
    private function neighbours(?array $pin = self::DOOR, array $more = []): Delivery
    {
        return $this->order($this->neighbour, $pin, $more);
    }

    /** @param array{float, float}|null $pin */
    private function order(User $of, ?array $pin, array $more = []): Delivery
    {
        return $this->assigned($this->phone['user'], $more + ['user_id' => $of->id, 'payment_method' => 'cash',
            'shipping_address' => ['address' => 'Amir Temur 1'] + ($pin !== null ? ['latitude' => $pin[0], 'longitude' => $pin[1]] : [])]);
    }

    private function mine(): Delivery
    {
        return $this->order($this->customer, self::MINE);
    }

    private function taps(string $what, Delivery $of): void
    {
        $this->travel(5)->seconds();
        $this->assertSame('applied', $this->act($this->phone, $what, $of, $what === 'failed' ? ['reason' => 'absent'] : [])['status'], $what);
    }

    /** @param array{float, float} $at @return array{string, bool} the state, and whether the place is shown */
    private function seenAt(array $at, Delivery $by): array
    {
        // No faster than a car: a leap is not believed
        $this->travel(5)->minutes();
        $this->assertSame(1, $this->locate($this->ingest($this->phone['user']), [$this->at(...$at)])->assertOk()->json('data.accepted'));
        $this->app['auth']->forgetGuards();
        $order = $by->order->refresh();
        $seen = $this->flushHeaders()->actingAs($order->user, 'sanctum')->getJson("/api/v1/orders/{$order->uuid}/tracking")->assertOk()->json('data');

        return [$seen['state'], $seen['position'] !== null];
    }

    /** Hidden at the neighbour's door and 250 m from it, and shown on the road: the rule hides a door, not the day. */
    private function assertOnlyTheDoorIsHidden(Delivery $mine, string $why): void
    {
        $this->assertSame(['delivering', false], $this->seenAt(self::DOOR, $mine), $why);
        $this->assertSame(['delivering', false], $this->seenAt([self::DOOR[0] + 0.00225, self::DOOR[1]], $mine), "{$why}: 250 m");
        $this->assertSame(['delivering', true], $this->seenAt(self::ROAD, $mine), "{$why}: on the road");
    }

    /** Both are taken from the store, "picked up" is tapped for the neighbour's only; for mine at the neighbour's door, once theirs is delivered. */
    public function test_picked_up_tapped_at_the_door_of_the_order_before(): void
    {
        $theirs = $this->neighbours();
        $mine = $this->bring($this->phone, $this->mine(), 'accepted');
        $this->bring($this->phone, $theirs, 'picked_up');
        $this->travel(15)->minutes();
        $this->taps('arrived', $theirs);
        $this->taps('delivered', $theirs);
        $this->taps('picked_up', $mine);
        $this->assertOnlyTheDoorIsHidden($mine, 'delivered before the tap');
    }

    public function test_an_order_whose_pickup_was_not_tapped_yet(): void
    {
        $mine = $this->mine();
        $theirs = $this->neighbours();
        $this->bring($this->phone, $mine, 'picked_up');
        $this->travel(15)->minutes();
        // Not even accepted: its food may be in the bag all the same
        $this->assertSame(DeliveryState::OFFERED, $theirs->refresh()->state);
        $this->assertOnlyTheDoorIsHidden($mine, 'offered');
        // The offer has run out meanwhile; the next one is accepted
        $theirs->forceFill(['state' => 'accepted', 'accepted_at' => now()])->save();
        $this->assertOnlyTheDoorIsHidden($mine, 'accepted');
    }

    /** Tapped late, after the neighbour's food had failed at the door and even come back. */
    public function test_an_order_that_failed_before_the_tap(): void
    {
        $theirs = $this->bring($this->phone, $this->neighbours(), 'picked_up');
        $mine = $this->bring($this->phone, $this->mine(), 'accepted');
        $this->taps('arrived', $theirs);
        $this->travel(601)->seconds();
        $this->taps('failed', $theirs);
        $this->taps('picked_up', $mine);
        $this->assertOnlyTheDoorIsHidden($mine, 'failed');
        $this->dispatch($this->manager, 'POST', "deliveries/{$theirs->uuid}/returned", ['result' => 'received'])->assertOk();
        $this->assertNotNull($theirs->refresh()->returned_at);
        $this->assertOnlyTheDoorIsHidden($mine, 'returned');
    }

    /** What the store takes away from the courier may be in the bag yet, and its door behind them. */
    public function test_an_order_taken_away_before_the_tap(): void
    {
        foreach (['reassign', 'release', 'cancel', 'offer expired'] as $how) {
            $theirs = $this->neighbours();
            if ($how !== 'offer expired') {
                $this->bring($this->phone, $theirs, $how === 'release' ? 'accepted' : 'picked_up');
            }
            $mine = $this->bring($this->phone, $this->mine(), 'accepted');
            $this->travel(5)->seconds();
            match ($how) {
                'reassign' => $this->dispatch($this->manager, 'POST', "deliveries/{$theirs->uuid}/reassign", ['courier_id' => $this->theirs['user']->id])->assertOk(),
                'release' => $this->dispatch($this->manager, 'POST', "deliveries/{$theirs->uuid}/release")->assertOk(),
                'cancel' => $this->setStatus($theirs->order->refresh(), $this->manager, OrderStatus::CANCELED->value)->assertOk(),
                default => $this->nobodyAnswered($theirs),
            };
            $this->taps('picked_up', $mine);
            $this->assertOnlyTheDoorIsHidden($mine, $how);
            $this->taps('delivered', $mine);
        }
    }

    private function nobodyAnswered(Delivery $offer): void
    {
        $this->travel(10)->minutes();
        $this->artisan('courier:offers-expire')->assertSuccessful();
        $this->assertContains('offer_expired', $this->events($offer));
    }

    public function test_an_order_of_another_branch_is_a_door_too(): void
    {
        $other = Branch::create(['store_id' => $this->store->id, 'name' => 'Ikkinchi', 'address' => 'Yunusobod', 'latitude' => 41.36, 'longitude' => 69.28]);
        $theirs = $this->neighbours();
        $theirs->forceFill(['branch_id' => $other->id])->save();
        $mine = $this->bring($this->phone, $this->mine(), 'picked_up');
        $this->assertOnlyTheDoorIsHidden($mine, 'another branch');
    }

    /** The whole day of the neighbour's order came from the queue of the phone, hours later. */
    public function test_taps_sent_hours_later(): void
    {
        $theirs = $this->neighbours();
        $mine = $this->bring($this->phone, $this->mine(), 'accepted');
        $at = now();
        $queue = [];
        foreach (['accepted' => 0, 'picked_up' => 5, 'arrived' => 20, 'delivered' => 25] as $what => $minutes) {
            if ($what !== 'accepted') {
                $queue[] = $this->op($what, $theirs, [], $at->copy()->addMinutes($minutes), true);
            }
        }
        $this->bring($this->phone, $theirs, 'accepted');
        $this->travel(26)->minutes();
        $this->taps('picked_up', $mine);
        $this->assertOnlyTheDoorIsHidden($mine, 'the queue is on the phone');
        $this->travel(2)->hours();
        $this->sync($this->phone, $queue)->assertOk();
        $this->assertSame(DeliveryState::DELIVERED, $theirs->refresh()->state);
        $this->assertOnlyTheDoorIsHidden($mine, 'the queue was sent');
    }

    /** "Delivered" on the road, without a pin and without a place: where the door is nobody knows, so nothing is shown until they have left it. */
    public function test_an_order_without_a_pin_said_to_be_delivered_too_early(): void
    {
        $theirs = $this->bring($this->phone, $this->neighbours(null), 'picked_up');
        $this->taps('delivered', $theirs);
        $mine = $this->bring($this->phone, $this->mine(), 'picked_up');
        $this->assertSame(['delivering', false], $this->seenAt(self::DOOR, $mine));
        $this->travel(19)->minutes();
        $this->assertSame(['delivering', false], $this->seenAt(self::ROAD, $mine));
        $this->assertSame(['delivering', true], $this->seenAt(self::ROAD, $mine), 'half an hour later');
    }

    /** What the courier said no to was never in their bag. */
    public function test_an_order_that_was_declined_is_no_door(): void
    {
        $theirs = $this->neighbours();
        $this->api($this->phone, 'POST', "deliveries/{$theirs->uuid}/decline", ['reason' => 'too_far'])->assertOk();
        $mine = $this->bring($this->phone, $this->mine(), 'picked_up');
        $this->assertSame(['delivering', true], $this->seenAt(self::DOOR, $mine));
    }

    /** At the store and at one's own door the courier is shown, whatever else they carry. */
    public function test_the_store_and_ones_own_door(): void
    {
        $theirs = $this->bring($this->phone, $this->neighbours(), 'picked_up');
        $mine = $this->bring($this->phone, $this->mine(), 'picked_up');
        $this->taps('delivered', $theirs);
        $store = [(float) $this->branch->latitude, (float) $this->branch->longitude];
        $this->assertGreaterThan(300, 1000 * Geometry::haversineKm(...$store, ...self::DOOR), 'the neighbour lives further away');
        $this->assertSame(['delivering', true], $this->seenAt($store, $mine));
        $this->assertSame(['delivering', true], $this->seenAt(self::MINE, $mine));
        $this->taps('arrived', $mine);
        $this->assertSame(['arrived', true], $this->seenAt(self::MINE, $mine));
    }

    /**
     * An ordinary day: runs of one, two and three orders, taps in time, one address in eight without a pin; the pages ask all the way.
     * Of the polls of whoever is next, by far the most have a place to show.
     */
    public function test_an_ordinary_day_shows_the_courier(): void
    {
        $store = [(float) $this->branch->latitude, (float) $this->branch->longitude];
        // All drawn at once: the factories draw as well
        mt_srand((int) (getenv('TRACKING_SEED') ?: 7));
        $doors = array_map(fn () => ['at' => [$store[0] + mt_rand(-250, 250) / 10000, $store[1] + mt_rand(-250, 250) / 10000], 'pin' => mt_rand(1, 8) > 1], range(1, 14));
        $polls = ['next' => 0, 'shown' => 0];
        $place = $store;
        $drive = function (array $to, array $bag) use (&$place, &$polls) {
            $steps = max(1, (int) ceil(Geometry::haversineKm(...$place, ...$to) / (20 / 120)));
            $from = $place;
            for ($i = 1; $i <= $steps; $i++) {
                $this->travel(30)->seconds();
                $place = [$from[0] + ($to[0] - $from[0]) * $i / $steps, $from[1] + ($to[1] - $from[1]) * $i / $steps];
                $this->locate($this->ingest($this->phone['user']), [$this->at(...$place)])->assertOk();
                foreach ($bag as $delivery) {
                    $seen = app(OrderTracking::class)->of($delivery->order->refresh())['data'];
                    if (in_array($seen['state'], ['delivering', 'arrived'], true)) {
                        $polls['next']++;
                        $polls['shown'] += $seen['position'] !== null ? 1 : 0;
                    }
                }
            }
        };
        for ($run = 0; $run < 8; $run++) {
            $bag = [];
            foreach (range(1, [1, 2, 1, 3][$run % 4]) as $_) {
                ['at' => $door, 'pin' => $pin] = array_shift($doors);
                $bag[] = [$door, $this->bring($this->phone, $this->order(User::factory()->create(['role' => UserRole::CUSTOMER]), $pin ? $door : null), 'accepted')];
            }
            foreach ($bag as [, $delivery]) {
                $this->taps('picked_up', $delivery);
            }
            while ($bag !== []) {
                $waiting = array_column($bag, 1);
                [$door, $delivery] = array_shift($bag);
                $drive($door, $waiting);
                $this->taps('arrived', $delivery);
                $this->travel(90)->seconds();
                $this->taps('delivered', $delivery);
            }
            $drive($store, []);
            $this->travel(4)->minutes();
        }
        $share = intdiv(100 * $polls['shown'], $polls['next']);
        if (getenv('TRACKING_SHARE') !== false) {
            fwrite(STDERR, "\n{$polls['shown']} of {$polls['next']} polls have a place: {$share}%\n");
        }
        $this->assertGreaterThan(100, $polls['next']);
        $this->assertGreaterThanOrEqual(50, $share);
    }
}
