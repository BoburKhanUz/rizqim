<?php

namespace Tests\Feature\Fleet;

use App\Domain\Fleet\FleetZones;
use App\Domain\Fleet\Models\FleetTariff;
use App\Domain\Fleet\Models\FleetZone;
use App\Enums\CommissionChannel;
use App\Models\Order;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use Tests\Feature\Delivery\DistancePricingFixtures;
use Tests\Feature\DeliveryZoneFixtures;
use Tests\Feature\OrderLifecycleFixtures;
use Tests\Feature\SelfDelivery\SelfDeliveryFixtures;
use Tests\TestCase;

/** RIZQIM's zones and prices, the owner's choice of RIZQIM, and one price in the quote, the preview and the order. */
class FleetTariffTest extends TestCase
{
    use DeliveryZoneFixtures;
    use DistancePricingFixtures;
    use FleetMoneyFixtures;
    use OrderLifecycleFixtures;
    use RefreshDatabase;
    use SelfDeliveryFixtures;

    /** 1 km and 3 km north of the branches as the crow flies */
    private const NEAR = 41.311081 + 1 / 111.19493;

    private const FAR = 41.311081 + 3 / 111.19493;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->setUpLifecycleStore();
        $this->variant->update(['stock' => 1000]);
        // Not a busy hour of any test
        Carbon::setTestNow('2027-01-20 10:00:00');
    }

    private function quote(float $lat = self::NEAR, array $more = []): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->getJson('/api/v1/delivery/quote?' . http_build_query(['store' => $this->store->id, 'lat' => sprintf('%.7F', $lat), 'lng' => '69.2405620'] + $more));
    }

    private function send(string $path, float $lat = self::NEAR, array $more = []): TestResponse
    {
        return $this->actingAs($this->customer, 'sanctum')->postJson($path, $more + [
            'store_id' => $this->store->id, 'type' => 'delivery', 'payment_method' => 'cash', 'address' => 'Amir Temur 1',
            'latitude' => sprintf('%.7F', $lat), 'longitude' => '69.2405620',
            'items' => [['variant_id' => $this->variant->uuid, 'quantity' => 2]],
        ]);
    }

    private function settings(): array
    {
        $this->owner->unsetRelation('store');

        return $this->actingAs($this->owner, 'sanctum')->getJson('/api/v1/owner/settings')->assertOk()->json('data.payment_settings');
    }

    private function save(array $settings): TestResponse
    {
        $this->owner->unsetRelation('store');

        return $this->actingAs($this->owner, 'sanctum')->postJson('/api/v1/owner/settings', ['is_open' => true, 'payment_settings' => $settings + ['pickup_enabled' => true]]);
    }

    private function refused(callable $do): array
    {
        try {
            $do();
        } catch (ValidationException $e) {
            return $e->errors();
        }
        $this->fail('it was accepted');
    }

    // --- Zones and tariffs

    public function test_a_zone_without_prices_does_not_open_and_every_save_is_a_new_version(): void
    {
        $zones = app(FleetZones::class);
        $zone = $this->zone();
        $this->assertArrayHasKey('is_open', $this->refused(fn () => $zones->setOpen($zone, true)));
        $this->assertNull($zones->tariffAt(41.311081, 69.240562));

        $first = $this->fleetTariff($zone);
        $this->assertSame([1, '85.00', '1.00', null], [$first->version, $first->fresh()->courier_share, $first->fresh()->busy_factor, $first->busy_hours]);
        $this->assertNull($zones->tariffAt(41.311081, 69.240562), 'closed');
        $zones->setOpen($zone, true);
        $this->assertSame($first->id, $zones->tariffAt(41.311081, 69.240562)?->id);
        $this->assertSame($first->id, $this->fleetTariff($zone)->id, 'the same numbers are the same version');
        $second = $this->fleetTariff($zone, ['base_fee' => 9500, 'courier_share' => 80]);
        $this->assertSame([2, $second->id], [$second->version, $zones->tariffAt(41.311081, 69.240562)?->id]);
        $this->assertNull($zones->tariffAt(41.35, 69.240562), 'outside the circle');
        $this->assertSame(['fleet_zone.saved', 'fleet_tariff.saved', 'fleet_zone.opened', 'fleet_tariff.saved'], DB::table('audit_logs')->where('action', 'like', 'fleet\_%')->orderBy('id')->pluck('action')->all());

        // Never written over, by any road
        foreach (['update', 'delete'] as $write) {
            try {
                DB::transaction(fn () => $write === 'update' ? DB::table('fleet_tariffs')->update(['base_fee' => 500]) : DB::table('fleet_tariffs')->delete());
                $this->fail("a tariff row took a {$write}");
            } catch (\Illuminate\Database\QueryException $e) {
                $this->assertStringContainsString('never changed', $e->getMessage());
            }
        }
        $zones->setOpen($zone, false);
        $this->assertNull($zones->tariffAt(41.311081, 69.240562));
    }

    public function test_the_shape_and_the_numbers_of_a_zone(): void
    {
        $zones = app(FleetZones::class);
        $this->assertArrayHasKey('radius_m', $this->refused(fn () => $this->zone(radius: 3001)));
        $square = fn (float $half) => ['type' => 'Polygon', 'coordinates' => [[[69.24 - $half, 41.31 - $half], [69.24 + $half, 41.31 - $half], [69.24 + $half, 41.31 + $half], [69.24 - $half, 41.31 + $half], [69.24 - $half, 41.31 - $half]]]];
        $zone = $zones->save(['name' => "Kvadrat", 'geometry' => $square(0.01)]);
        $this->assertTrue($zone->fresh()->covers(41.315, 69.245));
        $this->assertFalse($zone->fresh()->covers(41.33, 69.245));
        $this->assertArrayHasKey('geometry', $this->refused(fn () => $zones->save(['name' => 'Katta', 'geometry' => $square(0.05)])));
        $this->assertArrayHasKey('name', $this->refused(fn () => $zones->save(['name' => '', 'geometry' => $square(0.01)])));

        foreach ([['base_fee' => 0], ['base_fee' => 8100], ['base_fee' => null], ['max_fee' => 1000], ['courier_share' => 101], ['busy_factor' => 5], ['busy_hours' => [['from' => '25:00', 'to' => '12:00']], 'busy_factor' => 1.2], ['busy_hours' => [['from' => '12:00', 'to' => '14:00']]]] as $bad) {
            $this->refused(fn () => app(FleetZones::class)->saveTariff($zone, $bad + ['base_fee' => 12000, 'included_km' => 2, 'per_km_fee' => 2000, 'max_fee' => 30000]));
        }
        $this->assertSame(0, FleetTariff::query()->count());
    }

    // --- The owner's choice

    public function test_rizqim_is_offered_only_where_its_couriers_are(): void
    {
        $refused = fn () => $this->save(['delivery_by' => 'rizqim'])->assertStatus(422)->assertJsonPath('errors', ['payment_settings.delivery_by' => ["RIZQIM kuryerlari hali ishlamayapti: hozircha buni tanlab bo'lmaydi."]]);
        $this->selfDelivery();
        $zone = $this->zone();
        $this->fleetTariff($zone);
        app(FleetZones::class)->setOpen($zone, true);
        $this->assertArrayNotHasKey('delivery_by_options', $this->settings(), 'the switch is off');
        $refused();

        $this->fleet();
        app(FleetZones::class)->setOpen($zone, false);
        $this->assertArrayNotHasKey('delivery_by_options', $this->settings(), 'the zone is closed');
        $refused();
        app(FleetZones::class)->setOpen($zone, true);
        $this->branch->update(['latitude' => 41.40]);
        $this->otherBranch->update(['latitude' => 41.40]);
        $this->assertArrayNotHasKey('delivery_by_options', $this->settings(), 'no branch in the zone');
        $refused();

        $this->branch->update(['latitude' => 41.311081]);
        $this->assertSame(['store', 'rizqim', 'none'], $this->settings()['delivery_by_options']);
        $this->assertSame('store', $this->settings()['delivery_by']);
        $this->save(['delivery_by' => 'rizqim'])->assertOk();
        $this->assertSame(['rizqim', 'rizqim'], [$this->settings()['delivery_by'], $this->store->fresh()->delivery_by]);
        $this->assertArrayNotHasKey('delivery_by', $this->store->fresh()->payment_settings);
        $this->save(['delivery_by' => 'none'])->assertOk();
        $this->assertSame(['none', false], [$this->settings()['delivery_by'], $this->settings()['delivery_enabled']]);
        $this->save(['delivery_by' => 'rizqim'])->assertOk();
        $this->assertSame(['rizqim', true], [$this->settings()['delivery_by'], $this->settings()['delivery_enabled']]);

        // The zone closes: the store carries by itself again, its choice waits, and the whole form may still be saved
        app(FleetZones::class)->setOpen($zone, false);
        $this->assertSame('store', $this->settings()['delivery_by']);
        $this->save(['delivery_by' => 'store'])->assertOk();
        app(FleetZones::class)->setOpen($zone, true);
        $this->assertSame('rizqim', $this->settings()['delivery_by']);
        $this->save(['delivery_by' => 'store'])->assertOk();
        $this->assertSame(['store', null], [$this->settings()['delivery_by'], $this->store->fresh()->delivery_by]);
        $this->selfDelivery(false);
        $this->assertArrayNotHasKey('delivery_by', $this->settings());
    }

    // --- The price

    public function test_the_quote_the_preview_and_the_order_have_the_tariffs_price(): void
    {
        $zone = $this->byRizqim(['courier_share' => 80]);
        $this->quote()->assertOk()->assertJsonPath('data.delivery_price', '12000.00')->assertJsonPath('data.delivery_by', 'rizqim')->assertJsonPath('data.zone', null);
        // 3 km as the crow flies, 3.9 by the streets: 12 000 + 1.9 × 2 000 = 15 800, by the half thousand
        $far = $this->quote(self::FAR)->assertOk()->json('data');
        $this->assertSame(['16000.00', 3.9], [$far['delivery_price'], $far['distance_km']]);
        $this->send('/api/v1/orders/preview', self::FAR)->assertOk()->assertJsonPath('data.delivery_price', '16000.00');

        // Cash pays the same: who carries it in the end changes nothing for the customer
        foreach (['cash', 'click'] as $method) {
            $order = Order::query()->where('uuid', $this->send('/api/v1/orders', self::FAR, ['payment_method' => $method])->assertCreated()->json('data.order_uuid'))->sole();
            $this->assertSame(['16000.00', '116000.00', '10000.00', 'rizqim', CommissionChannel::RIZQIM_COURIER->value], [$order->delivery_price, $order->total_price, $order->commission_amount, $order->delivery_by, $order->commission_channel]);
            $breakdown = $order->delivery_fee_breakdown;
            $this->assertSame(['rizqim', $zone->id, '80.00', 1, '3.9'], [$breakdown['delivery_by'], $breakdown['fleet_zone_id'], $breakdown['courier_share'], $breakdown['tariff_version'], (string) $breakdown['km']]);
        }

        // New prices reach new orders only
        $this->fleetTariff($zone, ['base_fee' => 20000]);
        $this->assertSame('16000.00', $order->fresh()->delivery_price);
        $this->quote()->assertJsonPath('data.delivery_price', '20000.00');
        // A closed zone: the store's own price again (one fee: the quote names none), and its own order
        app(FleetZones::class)->setOpen($zone, false);
        $this->quote()->assertStatus(422)->assertJsonPath('data.reason', 'zones_not_configured');
        $own = Order::query()->where('uuid', $this->send('/api/v1/orders')->assertCreated()->json('data.order_uuid'))->sole();
        $this->assertSame(['0.00', null, null], [$own->delivery_price, $own->delivery_by, $own->delivery_fee_breakdown]);
        $this->assertSame(CommissionChannel::OWN_DELIVERY->value, $own->commission_channel);
    }

    public function test_the_busy_hours_in_tashkent(): void
    {
        $this->byRizqim(['busy_factor' => 1.2, 'busy_hours' => [['from' => '12:00', 'to' => '14:00'], ['from' => '22:00', 'to' => '01:00']]]);
        // 12 000 × 1.2 = 14 400 → 14 500
        foreach (['06:59' => '12000.00', '07:00' => '14500.00', '08:59' => '14500.00', '09:00' => '12000.00', '17:00' => '14500.00', '19:59' => '14500.00', '20:00' => '12000.00'] as $utc => $price) {
            Carbon::setTestNow("2027-01-20 {$utc}:00");
            $this->quote()->assertJsonPath('data.delivery_price', $price);
        }
    }

    public function test_the_stores_zones_and_kilometres_say_where_and_rizqim_says_how_much(): void
    {
        $this->byRizqim();
        $zone = $this->makeZone(['min_order_amount' => 90000, 'delivery_price' => 5000, 'free_delivery_from' => 50000], box: self::CITY_BOX);
        $answer = $this->quote(more: ['subtotal' => '100000'])->assertOk()->json('data');
        $this->assertSame(['12000.00', '90000.00', false, true, $zone->id, '12000.00', null], [
            $answer['delivery_price'], $answer['min_order_amount'], $answer['free_delivery_applies'], $answer['meets_min_order'],
            $answer['zone']['id'], $answer['zone']['delivery_price'], $answer['zone']['free_delivery_from'],
        ]);
        $this->getJson("/api/v1/stores/{$this->store->id}/zones")->assertOk()->assertJsonCount(0, 'data');
        $order = Order::query()->where('uuid', $this->send('/api/v1/orders')->assertCreated()->json('data.order_uuid'))->sole();
        $this->assertSame(['12000.00', 'rizqim', $zone->id], [$order->delivery_price, $order->delivery_by, $order->delivery_zone_id]);

        $this->byDistance(['base_fee' => 5000, 'free_delivery_from' => 50000]);
        $this->quote(more: ['subtotal' => '100000'])->assertOk()->assertJsonPath('data.delivery_price', '12000.00')->assertJsonPath('data.free_delivery_applies', false);
        // Out of RIZQIM's zones the branch prices by its own kilometres
        FleetZone::query()->update(['is_open' => false]);
        $this->quote(more: ['subtotal' => '10000'])->assertOk()->assertJsonPath('data.delivery_price', '5000.00')->assertJsonMissingPath('data.delivery_by');
    }

    public function test_with_the_switch_off_the_choice_is_not_read_and_nothing_is_asked(): void
    {
        $this->selfDelivery();
        $this->store->forceFill(['payment_settings' => ['delivery_fee' => 7000] + $this->store->payment_settings])->save();
        $asked = [];
        DB::listen(function ($query) use (&$asked) {
            $asked[] = $query->sql;
        });
        $run = function () use (&$asked) {
            $asked = [];
            $answers = [$this->quote()->json(), $this->send('/api/v1/orders/preview')->json(), $this->settings()];

            return [$answers, count(array_filter($asked, fn (string $sql) => str_contains($sql, 'fleet_'))), count($asked)];
        };
        $run();
        $before = $run();
        $this->byRizqim();
        $this->fleet(false);
        $run(); // the flags are read once after a change
        $this->assertSame($before, $run());
        $this->assertSame(0, $before[1]);
        $order = Order::query()->where('uuid', $this->send('/api/v1/orders')->assertCreated()->json('data.order_uuid'))->sole();
        $this->assertSame(['7000.00', null, CommissionChannel::OWN_DELIVERY->value], [$order->delivery_price, $order->delivery_by, $order->commission_channel]);
    }
}
