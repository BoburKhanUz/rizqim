<?php

namespace Tests\Feature\Courier;

use App\Domain\Courier\Models\Delivery;
use App\Enums\OrderStatus;
use App\Enums\UserRole;
use App\Features\Features;
use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\Support\CourierContract;
use Tests\TestCase;

/**
 * Phase 7, K3-S5 (docs/PHASE7_PLAN.md "Mijoz kuryerni qachon ko'radi"): GET /orders/{uuid}/tracking: every state, and that the
 * courier's place is shown to the customer they are going to, and to nobody before, after or beside.
 */
class OrderTrackingTest extends TestCase
{
    use RefreshDatabase;
    use TrackingFixtures;

    /** @var array{device: \App\Models\Device, token: string, user: User} */
    private array $phone;

    protected function setUp(): void
    {
        parent::setUp();
        $this->freezeSecond();
        $this->setUpCourierApp();
        $this->gps();
        $this->courier->update(['name' => 'Sardor Aliyev', 'phone' => '+998901112233']);
        $this->phone = $this->onShift();
    }

    private function ask(Order $order, ?User $as = null, array $headers = []): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs($as ?? $this->customer, 'sanctum')->getJson("/api/v1/orders/{$order->uuid}/tracking", $headers);
    }

    /** The answer, which must be of the shape of the state's fixture ($withheld: near somebody else's door). @return array<string, mixed> */
    private function see(Delivery|Order $of, string $state, bool $withheld = false): array
    {
        $order = $of instanceof Delivery ? $of->order : $of;
        $answer = $this->ask($order, $order->user)->assertOk();
        $this->assertSame($state, $answer->json('data.state'), (string) $answer->getContent());
        $fixture = CourierContract::response("order.tracking.{$state}" . ($withheld ? '.withheld' : ''));
        $this->assertSame(array_keys($fixture['data']), array_keys($answer->json('data')));
        foreach (['courier', 'position'] as $key) {
            $this->assertSame($fixture['data'][$key] === null, $answer->json("data.{$key}") === null, "{$state}: {$key}");
        }
        $this->assertTrue($answer->json('data.pickup') === null || $answer->json('data.position') !== null, "{$state}: the store without a courier to show beside it");
        foreach (['Aliyev', '99890', 'phone', $this->courier->uuid ?? '-'] as $private) {
            $this->assertStringNotContainsString($private, (string) $answer->getContent());
        }

        return $answer->json('data');
    }

    private function here(float $lat = 41.28433, float $lng = 69.20518, array $more = []): void
    {
        $this->travel(5)->seconds();
        $this->locate($this->ingest(), [$this->at($lat, $lng, 0, $more)])->assertOk();
    }

    public function test_the_way_of_an_order(): void
    {
        $order = $this->deliveryOrder(OrderStatus::PREPARING);
        $this->see($order, 'waiting');
        $delivery = $this->assigned();
        // The place at the restaurant, before the pickup, is nobody's to see: not now and not after it
        $this->here();
        $this->see($delivery, 'waiting');
        $this->bring($this->phone, $delivery, 'accepted');
        $this->see($delivery, 'waiting');
        $this->act($this->phone, 'picked_up', $delivery);
        $this->see($delivery, 'no_signal');

        $this->here();
        $seen = $this->see($delivery, 'delivering');
        $this->assertSame([['first_name' => 'Sardor'], ['lat' => 41.28433, 'lng' => 69.20518, 'age_s' => 0, 'visible_s' => 120], 15], [$seen['courier'], $seen['position'], $seen['next_poll_s']]);
        // 4.19 km straight x 1.3 at 20 km/h = 16.4 minutes
        $this->assertSame(20, $seen['eta_minutes']);
        $this->travel(120)->seconds();
        $this->assertSame(120, $this->see($delivery, 'delivering')['position']['age_s']);
        $this->travel(1)->seconds();
        $this->assertNull($this->see($delivery, 'no_signal')['eta_minutes']);

        $this->act($this->phone, 'arrived', $delivery);
        $this->see($delivery, 'no_signal');
        $this->here(41.311, 69.2405);
        $this->assertNull($this->see($delivery, 'arrived')['eta_minutes']);
        $this->act($this->phone, 'delivered', $delivery);
        $this->assertSame(60, $this->see($delivery->refresh()->load('order'), 'finished')['next_poll_s']);
    }

    /** The second customer never sees the place while the courier goes to the first. */
    public function test_of_two_orders_only_the_next_customer_sees_the_courier(): void
    {
        $neighbour = User::factory()->create(['role' => UserRole::CUSTOMER]);
        $first = $this->bring($this->phone, $this->assigned(), 'picked_up');
        $second = $this->bring($this->phone, $this->assigned(null, ['user_id' => $neighbour->id, 'shipping_address' => ['address' => 'Yunusobod 4', 'latitude' => 41.307, 'longitude' => 69.2406]]), 'picked_up');
        $this->here();
        $this->assertSame(20, $this->see($first, 'delivering')['eta_minutes']);
        $this->assertSame(20, $this->see($second, 'delivering_other')['eta_minutes'], '16.4 + 3 = 19.4');

        // At the second one's door first: then the first one waits
        $this->act($this->phone, 'arrived', $second);
        $this->here();
        $this->see($second, 'arrived');
        $this->see($first, 'delivering_other');
        // At both at once: at the one they came to last
        $this->travel(5)->seconds();
        $this->act($this->phone, 'arrived', $first);
        $this->here();
        $this->see($first, 'arrived');
        $this->see($second, 'no_signal');

        $this->act($this->phone, 'delivered', $first);
        $this->see($second, 'arrived', withheld: true);
        $this->here();
        $this->see($second, 'arrived');
        // The neighbours are strangers to each other
        $this->ask($second->order)->assertStatus(404);
        $this->ask($first->order, $neighbour)->assertStatus(404);
    }

    private const DOOR = [41.299511, 69.240112];

    /** @return array{first: Delivery, second: Delivery, neighbour: User} two orders of two customers on the way, the first one to $door */
    private function trip(array $door = self::DOOR, string $way = 'picked_up'): array
    {
        $neighbour = User::factory()->create(['role' => UserRole::CUSTOMER]);
        $address = $door === [] ? ['address' => 'Amir Temur 1'] : ['address' => 'Amir Temur 1', 'latitude' => $door[0], 'longitude' => $door[1]];

        return [
            'first' => $this->bring($this->phone, $this->assigned(null, ['shipping_address' => $address]), $way),
            'second' => $this->bring($this->phone, $this->assigned(null, ['user_id' => $neighbour->id]), 'picked_up'),
            'neighbour' => $neighbour,
        ];
    }

    private function stillHere(): void
    {
        $this->locate($this->ingest(), [], ['still' => true])->assertOk();
    }

    /** The courier stood at the first door; the order there is over: the next customer learns that they are next, not where that door is. */
    public function test_the_next_customer_is_not_shown_the_door_of_the_one_before(): void
    {
        ['first' => $first, 'second' => $second] = $this->trip();
        $this->travel(300)->seconds();
        $this->act($this->phone, 'arrived', $first);
        $this->here(...self::DOOR);
        $this->see($second, 'delivering_other');
        $this->travel(20)->seconds();
        $this->assertSame('applied', $this->act($this->phone, 'delivered', $first)['status']);
        $this->assertNotNull($this->see($second, 'delivering', withheld: true)['eta_minutes']);
        // Standing there: true anew, and the same door
        $this->travel(60)->seconds();
        $this->stillHere();
        $this->see($second, 'delivering', withheld: true);
        // Down the street, 290 metres, and round the corner, 310
        $this->here(self::DOOR[0] + 0.0026, self::DOOR[1]);
        $this->see($second, 'delivering', withheld: true);
        $this->here(self::DOOR[0] + 0.0028, self::DOOR[1]);
        $this->see($second, 'delivering');
        // Back past it, ten minutes later
        $this->travel(600)->seconds();
        $this->here(...self::DOOR);
        $etag = (string) $this->ask($second->order, $second->order->user)->headers->get('ETag');
        $this->see($second, 'delivering', withheld: true);
        $this->travel(60)->seconds();
        $this->here(self::DOOR[0] + 0.0028, self::DOOR[1]);
        $this->ask($second->order, $second->order->user, ['If-None-Match' => $etag])->assertOk();
    }

    public function test_nor_the_door_of_one_who_was_not_at_home(): void
    {
        ['first' => $first, 'second' => $second] = $this->trip();
        $this->act($this->phone, 'arrived', $first);
        $this->travel(601)->seconds();
        $this->here(...self::DOOR);
        $this->assertSame('applied', $this->act($this->phone, 'failed', $first, ['reason' => 'absent'])['status']);
        $this->see($second, 'delivering', withheld: true);
        // Called off while the food is in the bag: a door all the same
        $first->refresh()->forceFill(['state' => 'canceled', 'ended_at' => now(), 'return_pending' => true])->save();
        $this->here(...self::DOOR);
        $this->see($second, 'delivering', withheld: true);
    }

    /** Orders are handed over in any order: the first of the list never sees the door of a later one, before or after. */
    public function test_a_courier_who_goes_to_a_later_one_first(): void
    {
        ['first' => $later, 'second' => $mine] = $this->trip();
        $later->forceFill(['sequence' => 9])->save();
        $this->here();
        $this->see($mine, 'delivering');
        // At the later one's door; "I am here" is not pressed yet
        $this->travel(300)->seconds();
        $this->here(...self::DOOR);
        $this->see($mine, 'delivering', withheld: true);
        $this->travel(10)->seconds();
        $this->act($this->phone, 'arrived', $later);
        $this->see($mine, 'delivering_other');
        $this->act($this->phone, 'delivered', $later);
        $this->see($mine, 'delivering', withheld: true);
    }

    /** The pin of an address may be wrong or missing: where the courier was before the other order ended is not of this way. */
    public function test_a_door_whose_place_is_not_known(): void
    {
        ['first' => $first, 'second' => $second] = $this->trip([41.35, 69.35]);
        $this->act($this->phone, 'arrived', $first);
        $this->here(...self::DOOR);
        $this->travel(20)->seconds();
        $this->act($this->phone, 'delivered', $first);
        $this->see($second, 'delivering', withheld: true);
        $this->travel(60)->seconds();
        $this->stillHere();
        $this->see($second, 'delivering', withheld: true);
        $this->travel(300)->seconds();
        $this->here();
        $this->see($second, 'delivering');
        // Where the phone said it was handed over counts as the address does
        $first->refresh()->forceFill(['done_lat' => 41.28433, 'done_lng' => 69.20518])->save();
        $this->here();
        $this->see($second, 'delivering', withheld: true);
    }

    public function test_an_order_without_any_place_hides_the_whole_trip(): void
    {
        ['first' => $first, 'second' => $second] = $this->trip([]);
        $first->forceFill(['sequence' => 9])->save();
        $this->here();
        $this->see($second, 'delivering', withheld: true);
        // A trip of before: over before this one was picked up
        $first->forceFill(['state' => 'delivered', 'cash_held_by' => null, 'cash_held_amount' => null, 'completed_at' => $second->picked_up_at?->copy()->subSecond(), 'ended_at' => $second->picked_up_at?->copy()->subSecond()])->save();
        // Nobody knows where its door is, nor whether the courier has left it: a tap may come early, and this one's pickup late
        $this->see($second, 'delivering', withheld: true);
        $this->travel(1801)->seconds();
        $this->here();
        $this->see($second, 'delivering');
    }

    /** At one's own door, which is the other one's as well: the words are true, the point is nobody's. */
    public function test_two_customers_of_one_house_and_two_orders_of_one_customer(): void
    {
        ['first' => $first, 'second' => $second, 'neighbour' => $neighbour] = $this->trip([41.311, 69.2405]);
        $second->forceFill(['sequence' => 0])->save();
        $this->act($this->phone, 'arrived', $second);
        $this->here(41.311, 69.2405);
        $this->see($second, 'arrived', withheld: true);
        $first->order->forceFill(['user_id' => $neighbour->id])->save();
        $this->see($second, 'arrived');
    }

    /** `still` after the pickup says that the courier is at the restaurant yet: true, and a place of before this way. */
    public function test_still_gives_an_old_place_no_new_meaning(): void
    {
        $delivery = $this->bring($this->phone, $this->assigned(), 'accepted');
        $this->here();
        $this->travel(30)->seconds();
        $this->act($this->phone, 'picked_up', $delivery);
        $this->see($delivery, 'no_signal');
        $this->travel(60)->seconds();
        $this->stillHere();
        $this->see($delivery, 'delivering', withheld: true);
        $this->here();
        $this->see($delivery, 'delivering');
    }

    public function test_a_failed_or_cancelled_delivery_shows_nobody(): void
    {
        $delivery = $this->bring($this->phone, $this->assigned(), 'failed');
        $this->here();
        $this->see($delivery, 'waiting');
        $delivery->order->forceFill(['status' => OrderStatus::CANCELED])->save();
        $this->see($delivery, 'finished');
    }

    /** Given to another courier on the way: the old one is gone at once, the new one comes with their own pickup. */
    public function test_a_hand_over_on_the_way(): void
    {
        $delivery = $this->bring($this->phone, $this->assigned(), 'picked_up');
        $this->here();
        $this->see($delivery, 'delivering');
        $other = User::factory()->create(['store_id' => $this->store->id, 'branch_id' => $this->branch->id, 'role' => UserRole::COURIER, 'name' => 'Jasur Tursunov']);
        $phone = $this->onShift($other);
        $this->locate($this->ingest($other), [$this->at(41.29)])->assertOk();
        $this->app['auth']->forgetGuards();
        $this->travel(5)->seconds();
        $this->actingAs($this->manager, 'sanctum')->postJson("/api/v1/dispatch/deliveries/{$delivery->uuid}/reassign", ['courier_id' => $other->id],
            ['Idempotency-Key' => (string) \Illuminate\Support\Str::uuid()])->assertOk();
        $this->see($delivery->refresh()->load('order'), 'waiting');
        if ($delivery->state->value !== 'picked_up' || $delivery->handover_pending) {
            $this->assertSame('applied', $this->act($phone, 'picked_up', $delivery)['status']);
        }
        $this->assertSame('Jasur', $this->see($delivery->refresh()->load('order'), 'no_signal')['courier']['first_name'], 'where they were before is not of this way');
        $this->travel(5)->seconds();
        $this->locate($this->ingest($other), [$this->at(41.2901)])->assertOk();
        $this->assertSame(41.2901, $this->see($delivery, 'delivering')['position']['lat']);
    }

    public function test_what_is_not_followed(): void
    {
        $delivery = $this->bring($this->phone, $this->assigned(), 'picked_up');
        $this->here();
        // A mock place is nobody's to see
        $this->here(41.5, 69.5, ['mock' => true]);
        $this->see($delivery, 'no_signal');
        $this->here();
        $this->see($delivery, 'delivering');
        $this->geo->down = true;
        $this->see($delivery, 'no_signal');
        $this->geo->down = false;
        // The phone was signed out with the food on the way
        app(\App\Domain\Courier\Shifts\CourierSignOut::class)->account($this->courier);
        $this->see($delivery, 'no_signal');

        $this->assertSame(60, $this->see($this->deliveryOrder(OrderStatus::READY, ['order_type' => 'pickup']), 'unavailable')['next_poll_s']);
        $this->see($this->deliveryOrder(OrderStatus::ON_THE_WAY), 'unavailable');
        foreach ([fn () => $this->gps(store: false), fn () => $this->gps(server: false), fn () => [$this->gps(), $this->courierApp(false)]] as $off) {
            $off();
            $this->app->forgetScopedInstances();
            $this->see($delivery, 'unavailable');
        }
        $this->assertSame([Features::COURIER_GPS => false], array_intersect_key(Features::defaults(), [Features::COURIER_GPS => 1]));
    }

    /** The page draws the store beside the courier, and reads no other answer for it. */
    public function test_the_store_the_order_left_from_comes_with_the_courier(): void
    {
        $this->branch->forceFill(['latitude' => 41.2756, 'longitude' => 69.2034])->save();
        $delivery = $this->bring($this->phone, $this->assigned(), 'picked_up');
        $this->assertNull($this->see($delivery, 'no_signal')['pickup']);
        $this->here();
        $this->assertSame(['lat' => 41.2756, 'lng' => 69.2034], $this->see($delivery, 'delivering')['pickup']);
        $this->act($this->phone, 'arrived', $delivery);
        $this->here(41.311, 69.2405);
        $etag = (string) $this->ask($delivery->order)->headers->get('ETag');
        $this->assertSame(['lat' => 41.2756, 'lng' => 69.2034], $this->see($delivery, 'arrived')['pickup']);

        // The store corrects its place: a page that asks with its tag hears of it
        $this->branch->forceFill(['longitude' => 69.2])->save();
        $delivery->load('order');
        $this->ask($delivery->order, headers: ['If-None-Match' => $etag])->assertOk()->assertJsonPath('data.pickup.lng', 69.2);
        $this->branch->forceFill(['latitude' => null, 'longitude' => null])->save();
        $delivery->load('order');
        $this->assertNull($this->see($delivery, 'arrived')['pickup'], 'a branch without a place');
    }

    public function test_an_address_without_a_place_has_no_estimate(): void
    {
        $delivery = $this->bring($this->phone, $this->assigned(null, ['shipping_address' => ['address' => 'Amir Temur 1']]), 'picked_up');
        $this->here();
        $this->assertNull($this->see($delivery, 'delivering')['eta_minutes']);
    }

    public function test_a_304_says_that_nothing_moved_and_pressure_slows_the_page(): void
    {
        $delivery = $this->bring($this->phone, $this->assigned(), 'picked_up');
        $this->here();
        $first = $this->ask($delivery->order)->assertOk();
        $etag = (string) $first->headers->get('ETag');
        $this->assertStringStartsWith('W/"', $etag);
        $control = (string) $first->headers->get('Cache-Control');
        $this->assertStringContainsString('private', $control);
        $this->assertStringContainsString('no-cache', $control);
        $this->travel(15)->seconds();
        $this->geo->press(60, 600);
        // The pressure reaches a page that hears nothing but 304: one answer in full when it comes, and one when it goes
        $slow = $this->ask($delivery->order, headers: ['If-None-Match' => $etag])->assertOk()->assertJsonPath('data.next_poll_s', 60);
        $slowed = (string) $slow->headers->get('ETag');
        $again = $this->ask($delivery->order, headers: ['If-None-Match' => $slowed])->assertStatus(304);
        $this->assertSame('', (string) $again->getContent());
        $this->assertSame($slowed, $again->headers->get('ETag'));
        $this->geo->press(null, 0);
        $this->ask($delivery->order, headers: ['If-None-Match' => $slowed])->assertOk()->assertJsonPath('data.next_poll_s', 15);
        $this->ask($delivery->order, headers: ['If-None-Match' => $etag])->assertStatus(304);
        // Standing still: the same place, true anew: a page that hears "nothing" would hide it after two minutes
        $this->locate($this->ingest(), [], ['still' => true])->assertOk();
        $this->ask($delivery->order, headers: ['If-None-Match' => $etag])->assertOk()->assertJsonPath('data.position.age_s', 0);
        // Another state is another tag, whatever else is the same
        $etag = (string) $this->ask($delivery->order)->headers->get('ETag');
        $this->act($this->phone, 'arrived', $delivery);
        $this->ask($delivery->order, headers: ['If-None-Match' => $etag])->assertOk()->assertJsonPath('data.state', 'arrived');
    }

    public function test_the_pressure_reaches_who_still_waits(): void
    {
        $order = $this->deliveryOrder(OrderStatus::PREPARING);
        $assigned = $this->assigned();
        foreach ([$order, $assigned->order] as $waiting) {
            $etag = (string) $this->ask($waiting)->assertOk()->assertJsonPath('data.next_poll_s', 15)->headers->get('ETag');
            $this->ask($waiting, headers: ['If-None-Match' => $etag])->assertStatus(304);
            $this->geo->press(60, 600);
            $this->ask($waiting, headers: ['If-None-Match' => $etag])->assertOk()->assertJsonPath('data.state', 'waiting')->assertJsonPath('data.next_poll_s', 60);
            $this->geo->press(null, 0);
            // Not known is no pressure
            $this->geo->down = true;
            $this->ask($waiting, headers: ['If-None-Match' => $etag])->assertStatus(304);
            $this->geo->down = false;
        }
    }

    /** The server slowed the phones down: a point is good for as long as the next one may take, with one that goes missing. */
    public function test_a_courier_who_was_slowed_down_does_not_disappear_between_two_batches(): void
    {
        $delivery = $this->bring($this->phone, $this->assigned(), 'picked_up');
        foreach ([60 => 180, 120 => 300, 300 => 660] as $pace => $visible) {
            $this->geo->press(null, 0);
            $this->here();
            $this->assertSame(120, $this->see($delivery, 'delivering')['position']['visible_s']);
            $this->geo->press($pace, 86400);
            // The phone has not heard of it yet: it sends as before
            $this->assertSame(120, $this->see($delivery, 'delivering')['position']['visible_s']);
            $this->here();
            $this->assertSame($visible, $this->see($delivery, 'delivering')['position']['visible_s']);
            // The batch, the poll of the page a minute later, and a batch that went missing
            $this->travel($visible)->seconds();
            $this->assertSame(['age_s' => $visible, 'visible_s' => $visible], array_slice($this->see($delivery, 'delivering')['position'], 2));
            $this->travel(1)->seconds();
            $this->see($delivery, 'no_signal');
        }

        // Taken off: the phone hears of it with its next batch, and until then the old pace is what counts
        $this->here();
        $this->geo->press(null, 0);
        $this->travel(320)->seconds();
        $this->assertSame(660, $this->see($delivery, 'delivering')['position']['visible_s']);
        $this->here();
        $this->assertSame(120, $this->see($delivery, 'delivering')['position']['visible_s']);
        $this->travel(121)->seconds();
        $this->see($delivery, 'no_signal');
    }

    /** Another store's staff and customers, and this store's: the place is in no other answer. */
    public function test_nobody_else_gets_the_place(): void
    {
        $delivery = $this->bring($this->phone, $this->assigned(), 'picked_up');
        $this->here();
        $stranger = User::factory()->create(['role' => UserRole::CUSTOMER]);
        foreach ([$stranger, $this->manager, $this->owner, $this->courier] as $user) {
            $this->ask($delivery->order, $user)->assertStatus(404)->assertJsonMissingPath('data.position');
        }
        $foreign = $this->makeStore('Foreign');
        \Laravel\Pennant\Feature::for($foreign)->activate(Features::COURIER_APP);
        \Laravel\Pennant\Feature::for($foreign)->activate(Features::COURIER_GPS);
        $owner = User::factory()->create(['store_id' => $foreign->id, 'role' => UserRole::OWNER]);
        $this->app['auth']->forgetGuards();
        $live = $this->actingAs($owner, 'sanctum')->getJson('/api/v1/dispatch/couriers/live')->assertOk();
        $this->assertStringNotContainsString('41.28', (string) $live->getContent());
        $this->assertStringNotContainsString('Sardor', (string) $live->getContent());
        // The order in the customer's own list
        $this->app['auth']->forgetGuards();
        $page = $this->actingAs($this->customer, 'sanctum')->getJson('/api/v1/orders')->assertOk();
        $this->assertStringContainsString($delivery->order->uuid, (string) $page->getContent());
        $this->assertStringNotContainsString('41.28433', (string) $page->getContent());
    }
}
