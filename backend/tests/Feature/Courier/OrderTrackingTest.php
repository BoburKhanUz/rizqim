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

    /** The answer, which must be of the shape of the state's fixture. @return array<string, mixed> */
    private function see(Delivery|Order $of, string $state): array
    {
        $order = $of instanceof Delivery ? $of->order : $of;
        $answer = $this->ask($order, $order->user)->assertOk();
        $this->assertSame($state, $answer->json('data.state'), (string) $answer->getContent());
        $fixture = CourierContract::response("order.tracking.{$state}");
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
        $this->assertSame([['first_name' => 'Sardor'], ['lat' => 41.28433, 'lng' => 69.20518, 'age_s' => 0], 15], [$seen['courier'], $seen['position'], $seen['next_poll_s']]);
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
        $second = $this->bring($this->phone, $this->assigned(null, ['user_id' => $neighbour->id]), 'picked_up');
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
        $this->see($second, 'arrived');
        // The neighbours are strangers to each other
        $this->ask($second->order)->assertStatus(404);
        $this->ask($first->order, $neighbour)->assertStatus(404);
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
        $again = $this->ask($delivery->order, headers: ['If-None-Match' => $etag])->assertStatus(304);
        $this->assertSame('', (string) $again->getContent());
        $this->assertSame($etag, $again->headers->get('ETag'));
        $this->assertSame(60, $this->ask($delivery->order)->assertOk()->json('data.next_poll_s'));
        // Standing still: the same place, true anew: a page that hears "nothing" would hide it after two minutes
        $this->locate($this->ingest(), [], ['still' => true])->assertOk();
        $this->ask($delivery->order, headers: ['If-None-Match' => $etag])->assertOk()->assertJsonPath('data.position.age_s', 0);
        // Another state is another tag, whatever else is the same
        $etag = (string) $this->ask($delivery->order)->headers->get('ETag');
        $this->act($this->phone, 'arrived', $delivery);
        $this->ask($delivery->order, headers: ['If-None-Match' => $etag])->assertOk()->assertJsonPath('data.state', 'arrived');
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
