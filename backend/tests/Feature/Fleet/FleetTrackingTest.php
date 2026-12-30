<?php

namespace Tests\Feature\Fleet;

use App\Domain\Courier\Models\Delivery;
use App\Domain\Courier\Tracking\GeoPoint;
use App\Domain\Courier\Tracking\GeoStore;
use App\Domain\Courier\Tracking\Gps;
use App\Domain\Courier\Tracking\IngestClaims;
use App\Enums\OrderStatus;
use App\Features\Features;
use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Pennant\Feature;
use Tests\Support\ArrayGeo;
use Tests\TestCase;

/**
 * Docs/PHASE8_COURIERS_PLAN.md, 5.4: a customer sees the RIZQIM courier who comes to them, and never where another customer
 * lives, whichever store that one ordered from. No phone of theirs reports places yet: the points here are put in by hand.
 */
class FleetTrackingTest extends TestCase
{
    use FleetFixtures;
    use RefreshDatabase;

    /** Four kilometres from the door of rizqimOrder(), and a hundred metres from it */
    private const FAR = [41.28433, 69.20518];

    private const HOME = [41.3111, 69.2405];

    private ArrayGeo $places;

    protected function setUp(): void
    {
        parent::setUp();
        $this->freezeSecond();
        $this->setUpFleet();
        config(['courier.gps.enabled' => true, 'courier.gps.ingest_key' => str_repeat('k', Gps::MIN_KEY_LENGTH)]);
        foreach ([$this->store, $this->other] as $store) {
            Feature::for($store)->activate(Features::COURIER_GPS);
        }
        $this->places = new ArrayGeo();
        $this->app->instance(GeoStore::class, $this->places);
    }

    /** @param array{float, float} $at */
    private function at(array $at, ?User $courier = null): void
    {
        $this->travel(5)->seconds();
        $shift = $this->fleetShift($courier);
        $now = now()->getTimestamp();
        $this->places->batch(new IngestClaims((int) $shift->id, (int) $shift->courier_id, 0, (int) $shift->device_id, $now + 3600), $now, false, new GeoPoint($at[0], $at[1], 10.0, $now * 1000), false);
    }

    /** @return array<string, mixed> */
    private function sees(Delivery $delivery): array
    {
        $this->app['auth']->forgetGuards();
        $order = Order::query()->findOrFail($delivery->order_id);

        return $this->actingAs($order->user, 'sanctum')->getJson("/api/v1/orders/{$order->uuid}/tracking")->assertOk()->json('data');
    }

    /** An order of the other store to $door, on whose doorstep its courier stands. */
    private function handedOver(array $door, bool $elsewhere, string $state = 'delivered'): Delivery
    {
        $order = $this->rizqimOrder(OrderStatus::PREPARING, $elsewhere, ['user_id' => $this->makeCustomer()->id, 'shipping_address' => ['address' => 'Boshqa uy 7', 'latitude' => $door[0], 'longitude' => $door[1]]]);

        return $this->carried($this->taken($order), $state);
    }

    public function test_the_customer_sees_the_courier_who_comes(): void
    {
        $delivery = $this->carried($this->taken(), 'picked_up');
        $this->assertNull($this->sees($delivery)['position']);
        $this->at(self::FAR);
        $seen = $this->sees($delivery);
        $this->assertSame(['delivering', ['first_name' => 'Sardor'], self::FAR[0]], [$seen['state'], $seen['courier'], $seen['position']['lat']]);
    }

    /** Just handed over to somebody of another store: this customer is told of the courier, not of the place. */
    public function test_near_another_stores_customer_the_place_is_withheld(): void
    {
        $this->handedOver(self::FAR, true);
        $mine = $this->carried($this->taken(), 'picked_up');
        $this->at(self::FAR);
        $seen = $this->sees($mine);
        $this->assertSame([null, ['first_name' => 'Sardor']], [$seen['position'], $seen['courier']]);
        $said = (string) json_encode($seen, JSON_UNESCAPED_UNICODE);
        foreach (['Boshqa', (string) $this->other->name, '41.284'] as $private) {
            $this->assertStringNotContainsString($private, $said);
        }
        // On the way from there: shown again
        $this->at([41.2990, 69.2200]);
        $this->assertNotNull($this->sees($mine)['position']);
    }

    /** The same store, and a courier of theirs who was somewhere else: the rule asks of this courier alone. */
    public function test_another_couriers_customer_hides_nothing(): void
    {
        $colleague = $this->phone($this->fleetCourier());
        $order = $this->rizqimOrder(OrderStatus::PREPARING, true, ['shipping_address' => ['address' => 'Uy', 'latitude' => self::FAR[0], 'longitude' => self::FAR[1]]]);
        $this->carried($this->taken($order, $colleague), 'delivered', $colleague);
        $mine = $this->carried($this->taken(), 'picked_up');
        $this->at(self::FAR);
        $this->assertNotNull($this->sees($mine)['position']);
    }

    public function test_near_an_earlier_customer_of_the_same_store_too(): void
    {
        $this->handedOver(self::FAR, false);
        $mine = $this->carried($this->taken(), 'picked_up');
        $this->at(self::FAR);
        $this->assertNull($this->sees($mine)['position']);
    }
}
