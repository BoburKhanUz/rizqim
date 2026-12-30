<?php

namespace Tests\Feature\Delivery;

use App\Domain\Delivery\DeliveryPricing;
use App\Domain\Delivery\DeliveryPricingMode;
use App\Domain\Marketplace\GeoGrid;
use App\Enums\BranchStatus;
use App\Models\Branch;
use App\Models\Order;
use App\Models\Store;
use App\Services\Order\StaffOrderPresenter;
use App\Services\Store\BranchService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Feature\DeliveryZoneFixtures;
use Tests\Feature\OrderLifecycleFixtures;
use Tests\TestCase;

/** Delivery by the kilometre: which way a store prices, and one price in the quote, the preview, the order and the store list. */
class DistancePricingTest extends TestCase
{
    use DeliveryZoneFixtures;
    use DistancePricingFixtures;
    use OrderLifecycleFixtures;
    use RefreshDatabase;

    private const LAT = 41.3111;

    private const LNG = 69.2797;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->setUpLifecycleStore();
        $this->branch->update(['latitude' => 41.3138, 'longitude' => 69.2790]);
        $this->otherBranch->update(['latitude' => 41.3500, 'longitude' => 69.3000]);
        $this->variant->update(['stock' => 100000]);
    }

    private function quote(float $lat = self::LAT, float $lng = self::LNG, array $more = []): TestResponse
    {
        return $this->getJson('/api/v1/delivery/quote?' . http_build_query(['store' => $this->store->id, 'lat' => sprintf('%.7F', $lat), 'lng' => sprintf('%.7F', $lng)] + $more));
    }

    private function send(string $path, float $lat = self::LAT, float $lng = self::LNG, array $more = [], int $quantity = 1): TestResponse
    {
        return $this->actingAs($this->customer, 'sanctum')->postJson($path, $more + [
            'store_id' => $this->store->id, 'type' => 'delivery', 'payment_method' => 'cash', 'address' => 'Amir Temur 1',
            'latitude' => sprintf('%.7F', $lat), 'longitude' => sprintf('%.7F', $lng),
            'items' => [['variant_id' => $this->variant->uuid, 'quantity' => $quantity]],
        ]);
    }

    private function mode(): DeliveryPricingMode
    {
        return app(DeliveryPricing::class)->modeOf(Store::query()->findOrFail($this->store->id));
    }

    /** A point $km north of the main branch. */
    private function north(float $km): float
    {
        return 41.3138 + $km / 111.19493;
    }

    private function card(string $path = '/api/v1/stores', float $lat = self::LAT, float $lng = self::LNG): ?array
    {
        $this->app['auth']->forgetGuards();
        $rows = $this->actingAs($this->customer, 'sanctum')->getJson("{$path}?lat={$lat}&lng={$lng}")->assertOk()->json('data');

        return collect($rows)->firstWhere('id', $this->store->id);
    }

    // --- Which way is in force

    public function test_the_mode_in_force(): void
    {
        $this->assertSame(DeliveryPricingMode::SINGLE, $this->mode());
        $zone = $this->makeZone();
        $this->assertSame(DeliveryPricingMode::ZONES, $this->mode());

        $this->distanceFlag();
        $this->assertSame(DeliveryPricingMode::ZONES, $this->mode(), 'nothing chosen: as it was');
        $this->choose(DeliveryPricingMode::DISTANCE);
        $this->assertSame(DeliveryPricingMode::ZONES, $this->mode(), 'kilometres without a tariff price nothing');
        $this->tariff();
        $this->assertSame(DeliveryPricingMode::DISTANCE, $this->mode());
        $this->assertSame(DeliveryPricingMode::DISTANCE, app(DeliveryPricing::class)->modeOf((int) $this->store->id));
        $this->assertSame(DeliveryPricingMode::DISTANCE, app(DeliveryPricing::class)->modeOf(Store::query()->select('id', 'name')->findOrFail($this->store->id)), 'a store read without the column');

        $this->choose(DeliveryPricingMode::SINGLE);
        $this->assertSame(DeliveryPricingMode::SINGLE, $this->mode(), 'one fee, though zones are drawn');
        $this->getJson("/api/v1/stores/{$this->store->id}/zones")->assertOk()->assertJsonCount(0, 'data');
        $this->quote()->assertStatus(422)->assertJsonPath('data.reason', 'zones_not_configured');
        $this->choose(DeliveryPricingMode::ZONES);
        $this->assertSame(DeliveryPricingMode::ZONES, $this->mode());
        $zone->update(['active' => false]);
        $this->assertSame(DeliveryPricingMode::SINGLE, $this->mode(), 'zones without an active one');

        $this->choose(DeliveryPricingMode::DISTANCE);
        $this->distanceFlag(false);
        $this->assertSame(DeliveryPricingMode::SINGLE, $this->mode(), 'the flag off: the choice is not read');
    }

    public function test_with_the_flag_off_every_answer_is_as_before_the_choice(): void
    {
        config(['marketplace.read_model' => true]);
        $this->store->forceFill(['payment_settings' => ['delivery_fee' => 7000] + $this->store->payment_settings])->save();
        $answers = fn () => [
            $this->quote()->json(), $this->send('/api/v1/orders/preview')->json(), $this->card(),
            $this->getJson("/api/v1/stores/{$this->store->id}/zones")->json(),
        ];
        foreach ([false, true] as $zones) {
            if ($zones) {
                $this->makeZone();
            }
            $this->choose(null);
            $before = $answers();
            $this->choose(DeliveryPricingMode::DISTANCE);
            if (!$zones) {
                $this->tariff();
            }
            $after = $answers();
            unset($before[2]['updated_at'], $after[2]['updated_at']);
            $this->assertSame($before, $after);
        }
        $this->send('/api/v1/orders')->assertCreated();
        $order = Order::query()->latest('id')->firstOrFail();
        $this->assertSame(['12000.00', null], [$order->delivery_price, $order->delivery_fee_breakdown]);
        $this->assertArrayNotHasKey('distance_km', app(StaffOrderPresenter::class)->order($order, $this->owner)['delivery']);
    }

    // --- One price

    public function test_the_quote_the_preview_and_the_order_are_one(): void
    {
        $this->makeZone();
        $tariff = $this->byDistance();
        $quote = $this->quote(more: ['subtotal' => 50000])->assertOk()
            ->assertJsonPath('data.zone', null)->assertJsonPath('data.eta', null)
            ->assertJsonPath('data.pricing', 'distance')->assertJsonPath('data.distance_km', 0.4)
            ->assertJsonPath('data.branch.id', $this->branch->id)
            ->assertJsonPath('data.delivery_price', '8000.00')->assertJsonPath('data.min_order_amount', '0.00');
        $this->assertSame('8000.00', $this->send('/api/v1/orders/preview')->assertOk()->json('data.delivery_price'));
        $this->send('/api/v1/orders', more: ['expected_total' => '58000'])->assertCreated()->assertJsonMissingPath('data.order.delivery_fee_breakdown');

        $order = Order::query()->latest('id')->firstOrFail();
        $this->assertSame([$this->branch->id, '8000.00', '58000.00', '5000.00'], [$order->branch_id, $order->delivery_price, $order->total_price, $order->commission_amount], 'the commission is of the food');
        $this->assertSame([null, null, null, '0.00'], [$order->delivery_zone_id, $order->delivery_zone_name, $order->delivery_zone_price, $order->delivery_min_order_amount]);
        $kept = $order->delivery_fee_breakdown;
        ksort($kept);
        $this->assertSame([
            'base_fee' => '8000.00', 'before_rounding' => '8000.00', 'busy_factor' => '1', 'detour_factor' => '1.3', 'fee' => '8000.00',
            'free' => false, 'free_delivery_from' => null, 'included_km' => '2.0', 'km' => '0.4', 'max_fee' => '30000.00', 'per_km_fee' => '1500.00',
            'pricing' => 'distance', 'straight_km' => '0.306', 'tariff_branch_id' => $this->branch->id, 'tariff_id' => $tariff->id, 'tariff_version' => 1,
        ], $kept);
        $this->assertArrayNotHasKey('delivery_fee_breakdown', $order->toArray());
        $this->assertSame(0.4, app(StaffOrderPresenter::class)->order($order, $this->owner)['delivery']['distance_km']);
        $this->assertSame(0.31, round($quote->json('data.branch.distance_km'), 2));
    }

    public function test_a_thousand_points_have_one_price_and_one_answer_everywhere(): void
    {
        config(['marketplace.read_model' => true]);
        $this->byDistance(['per_km_fee' => 1730]);
        $this->tariff($this->otherBranch, ['base_fee' => 6500, 'per_km_fee' => 2100, 'included_km' => '1.5']);
        mt_srand(20270118);
        $within = 0;
        for ($i = 0; $i < 1000; $i++) {
            [$lat, $lng] = [round(41.24 + mt_rand() / mt_getrandmax() * 0.18, 6), round(69.18 + mt_rand() / mt_getrandmax() * 0.20, 6)];
            $quote = $this->quote($lat, $lng);
            $preview = $this->send('/api/v1/orders/preview', $lat, $lng);
            $this->assertSame($quote->status(), $preview->status());
            // The list over HTTP for some of them; the rule itself for all
            $listed = false;
            foreach ([$this->branch, $this->otherBranch] as $branch) {
                $listed = $listed || GeoGrid::distanceKm($lat, $lng, $branch->latitude, $branch->longitude) <= $branch->radius_km;
            }
            $this->assertSame($listed, $quote->status() === 200);
            if ($i % 20 === 0) {
                $this->assertSame($listed, $this->card(lat: $lat, lng: $lng) !== null);
            }
            if (!$listed) {
                $this->assertSame(['outside_zone', 'outside_zone'], [$quote->json('data.reason'), $preview->json('data.reason')]);

                continue;
            }
            $within++;
            $this->assertSame([$quote->json('data.delivery_price'), $quote->json('data.branch.id')], [$preview->json('data.delivery_price'), $preview->json('data.branch_id')]);
            if ($i % 10 === 0) {
                $this->send('/api/v1/orders', $lat, $lng, ['expected_total' => $preview->json('data.total')])->assertCreated();
                $order = Order::query()->latest('id')->firstOrFail();
                $this->assertSame([$quote->json('data.delivery_price'), (float) $quote->json('data.distance_km')], [$order->delivery_price, (float) $order->delivery_fee_breakdown['km']]);
            }
        }
        $this->assertTrue($within > 200 && $within < 1000, "{$within} points within a radius");
    }

    public function test_the_edge_of_the_radius_is_one_in_the_list_and_at_checkout(): void
    {
        $this->byDistance();
        // Out of reach of them all, so that the one edge decides
        $this->otherBranch->update(['latitude' => 40.0, 'longitude' => 65.0]);
        foreach ([true, false] as $readModel) {
            config(['marketplace.read_model' => $readModel]);
            foreach ([4.999, 5.0, 5.0005, 5.001, 5.01] as $km) {
                $lat = round($this->north($km), 7);
                $within = GeoGrid::distanceKm($lat, 69.2790, 41.3138, 69.2790) <= 5.0;
                $this->assertSame([$within, $within ? 200 : 422, $within ? 200 : 422], [
                    $this->card(lat: $lat, lng: 69.2790) !== null, $this->quote($lat, 69.2790)->status(), $this->send('/api/v1/orders/preview', $lat, 69.2790)->status(),
                ], "{$km} km, read model " . (int) $readModel);
            }
        }
    }

    // --- Branches

    public function test_the_nearest_open_branch_cooks_by_its_own_numbers(): void
    {
        $this->byDistance();
        $this->otherBranch->update(['latitude' => 41.3111, 'longitude' => 69.2797]);
        $this->quote()->assertJsonPath('data.branch.id', $this->otherBranch->id)->assertJsonPath('data.delivery_price', '8000.00');
        $this->tariff($this->otherBranch, ['base_fee' => 4000]);
        $this->quote()->assertJsonPath('data.delivery_price', '4000.00');
        // What the customer chose is no matter here, in the quote as at checkout
        $this->quote(more: ['branch' => $this->branch->id])->assertJsonPath('data.branch.id', $this->otherBranch->id);
        $this->assertSame($this->otherBranch->id, $this->send('/api/v1/orders/preview', more: ['branch_id' => $this->branch->id])->json('data.branch_id'));

        $this->otherBranch->update(['status' => BranchStatus::TEMPORARILY_CLOSED]);
        $this->quote()->assertJsonPath('data.branch.id', $this->branch->id)->assertJsonPath('data.delivery_price', '8000.00');
        // As near as each other: the lower id
        $this->otherBranch->update(['status' => BranchStatus::ACTIVE, 'latitude' => 41.3138, 'longitude' => 69.2790]);
        $this->quote()->assertJsonPath('data.branch.id', $this->branch->id);
    }

    public function test_a_point_that_is_no_point_is_refused_everywhere(): void
    {
        $this->byDistance();
        foreach (['1e999', '181', '-1e999'] as $longitude) {
            foreach (['/api/v1/orders', '/api/v1/orders/preview'] as $path) {
                $this->send($path, more: ['longitude' => $longitude])->assertStatus(422)->assertJsonValidationErrors('longitude');
                $this->send($path, more: ['latitude' => '1e999'])->assertStatus(422)->assertJsonValidationErrors('latitude');
            }
            $this->postJson('/api/v1/addresses', ['title' => 'Uy', 'address' => 'Ko\'cha', 'latitude' => 41.3, 'longitude' => $longitude])->assertStatus(422)->assertJsonValidationErrors('longitude');
        }
        $address = $this->customer->addresses()->create(['title' => 'Uy', 'address' => 'Ko\'cha', 'latitude' => 41.3, 'longitude' => 69.2]);
        $this->putJson("/api/v1/addresses/{$address->id}", ['latitude' => '1e999'])->assertStatus(422)->assertJsonValidationErrors('latitude');
        $this->assertSame(0, Order::query()->count());
        $this->actingAs($this->owner, 'sanctum')->getJson('/api/v1/staff/orders')->assertOk();

        foreach ([DeliveryPricingMode::DISTANCE, DeliveryPricingMode::ZONES] as $mode) {
            $this->makeZone();
            $this->choose($mode);
            foreach ([[41.3111, INF], [NAN, 69.2797]] as [$lat, $lng]) {
                try {
                    app(\App\Domain\Delivery\DeliveryQuoter::class)->quote($this->store->refresh(), $lat, $lng);
                    $this->fail('priced a point that is none');
                } catch (\App\Domain\Delivery\DeliveryUnavailableException $e) {
                    $this->assertSame('outside_zone', $e->data()['reason']);
                }
            }
        }
        foreach ([true, false] as $readModel) {
            config(['marketplace.read_model' => $readModel]);
            foreach (['/api/v1/stores', '/api/v1/catalog'] as $path) {
                $this->actingAs($this->customer, 'sanctum')->getJson("{$path}?lat=41.3&lng=1e999")->assertOk();
            }
        }
    }

    public function test_a_number_too_big_for_json_is_refused_as_well(): void
    {
        $address = $this->customer->addresses()->create(['title' => 'Uy', 'address' => 'Ko\'cha', 'latitude' => 41.3, 'longitude' => 69.2]);
        $json = fn (string $method, string $path, array $body, string $number) => $this->actingAs($this->customer, 'sanctum')
            ->call($method, $path, server: ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'], content: str_replace('"INF"', $number, (string) json_encode($body)));
        $order = ['store_id' => $this->store->id, 'type' => 'delivery', 'payment_method' => 'cash', 'address' => 'Amir Temur 1',
            'latitude' => self::LAT, 'longitude' => 'INF', 'items' => [['variant_id' => $this->variant->uuid, 'quantity' => 1]]];
        foreach (['1e999', '-1e999'] as $number) {
            foreach (['longitude' => [], 'latitude' => ['latitude' => 'INF', 'longitude' => self::LNG]] as $field => $point) {
                foreach (['/api/v1/orders', '/api/v1/orders/preview'] as $path) {
                    $json('POST', $path, $point + $order, $number)->assertStatus(422)->assertJsonValidationErrors($field);
                }
                $json('POST', '/api/v1/addresses', $point + ['title' => 'Uy', 'address' => 'Ko\'cha', 'latitude' => 41.3, 'longitude' => 'INF'], $number)->assertStatus(422)->assertJsonValidationErrors($field);
                $json('PUT', "/api/v1/addresses/{$address->id}", [$field => 'INF'], $number)->assertStatus(422)->assertJsonValidationErrors($field);
            }
        }

        // Of a pickup the point is no matter: whatever an old app sends with it
        $pickup = ['type' => 'pickup', 'branch_id' => $this->branch->id] + $order;
        foreach (['"abc"', '181', '1e999'] as $number) {
            $json('POST', '/api/v1/orders/preview', $pickup, $number)->assertOk();
            $json('POST', '/api/v1/orders', $pickup, $number)->assertCreated();
            $this->assertEqualsWithDelta((float) $this->branch->longitude, Order::query()->latest('id')->firstOrFail()->shipping_address['longitude'], 0.0001);
        }
    }

    public function test_a_store_whose_zone_covers_the_address_is_listed_whatever_branch_is_near(): void
    {
        // The branch nearby is out of business; the one that cooks is 21 km away and reaches 5: the zone is what counts
        $this->otherBranch->update(['latitude' => 41.5, 'longitude' => 69.28, 'radius_km' => 5]);
        $this->choose(null);
        $this->distanceFlag(false);
        foreach ([null, $this->otherBranch->id] as $bound) {
            $zone = $this->makeZone(['branch_id' => $bound, 'min_order_amount' => 0]);
            foreach ([['status' => BranchStatus::INACTIVE], ['is_active' => false]] as $off) {
                $this->branch->update($off);
                $this->quote()->assertOk();
                $this->send('/api/v1/orders/preview')->assertOk();
                foreach ([true, false] as $readModel) {
                    config(['marketplace.read_model' => $readModel]);
                    $card = $this->card();
                    $this->assertNotNull($card);
                    $this->assertEqualsWithDelta(0.306, (float) $card['min_distance'], 0.001, 'as it always was');
                    $this->assertSame([$this->otherBranch->id], array_column($card['branches'], 'id'), 'but not on the card');
                    $this->assertArrayNotHasKey('status', $card['branches'][0]);
                    $this->assertTrue($this->inFeed());

                    // Zones that are not in force list nobody, and one switched on again does at once
                    $zone->update(['active' => false]);
                    $this->assertNull($this->card());
                    $this->assertFalse($this->inFeed());
                    $zone->update(['active' => true]);
                    $this->assertNotNull($this->card());
                }
                $this->assertNotNull(collect($this->getJson('/api/v1/stores?for=checkout&lat=' . self::LAT . '&lng=' . self::LNG)->json('data'))->firstWhere('id', $this->store->id));
                $this->branch->update(['status' => BranchStatus::ACTIVE, 'is_active' => true]);
            }
            $zone->delete();
        }

        // Every branch off: as before this wave, on the list and closed
        $this->makeZone();
        $this->branch->update(['status' => BranchStatus::INACTIVE]);
        $this->otherBranch->update(['status' => BranchStatus::INACTIVE]);
        foreach ([true, false] as $readModel) {
            config(['marketplace.read_model' => $readModel]);
            $this->assertFalse($this->card()['is_open']);
            $this->assertSame([], $this->listed()['branches']);
        }
        $this->otherBranch->update(['status' => BranchStatus::ACTIVE]);

        // Another way of pricing chosen: the zones are drawn, and count for nothing, while the flag is on
        $this->tariff($this->otherBranch);
        foreach ([DeliveryPricingMode::DISTANCE, DeliveryPricingMode::SINGLE] as $mode) {
            $this->choose($mode);
            foreach ([true, false] as $readModel) {
                config(['marketplace.read_model' => $readModel]);
                $this->distanceFlag(false);
                $this->choose($mode);
                $this->app['cache']->clear();
                $this->assertNotNull($this->card());
                $this->distanceFlag();
                $this->app['cache']->clear();
                $this->assertNull($this->card());
                $this->choose(DeliveryPricingMode::ZONES);
                $this->assertNotNull($this->card(), 'at once');
                $this->choose($mode);
            }
        }
    }

    private function inFeed(): bool
    {
        $this->app['auth']->forgetGuards();
        $products = $this->actingAs($this->customer, 'sanctum')->getJson('/api/v1/catalog?lat=' . self::LAT . '&lng=' . self::LNG)->assertOk()->json('data.products');

        return in_array($this->store->id, array_column($products, 'store_id'), true);
    }

    public function test_a_paused_branch_in_reach_is_closed_now_and_not_too_far(): void
    {
        // The other branch is open and out of reach
        $this->otherBranch->update(['latitude' => 40.0, 'longitude' => 65.0]);
        $this->byDistance();
        $this->branch->update(['status' => BranchStatus::TEMPORARILY_CLOSED]);
        $this->quote()->assertStatus(422)->assertJsonPath('data.reason', 'branch_closed')->assertJsonMissingPath('data.hours');
        $this->send('/api/v1/orders')->assertStatus(422)->assertJsonPath('data.reason', 'branch_closed');
        $this->quote(38.0, 66.0)->assertStatus(422)->assertJsonPath('data.reason', 'outside_zone');
        $this->choose(null);
        $this->assertSame('Uzr, filial hozir yopiq.', $this->send('/api/v1/orders')->assertStatus(400)->json('message'), 'one fee: the same answer');
        $this->assertStringContainsString('hududidan tashqarida', $this->send('/api/v1/orders', 38.0, 66.0)->assertStatus(400)->json('message'));

        // Switched off for good, it reaches nobody
        foreach ([['status' => BranchStatus::INACTIVE], ['status' => BranchStatus::ACTIVE, 'is_active' => false]] as $off) {
            $this->branch->update($off);
            $this->choose(DeliveryPricingMode::DISTANCE);
            $this->quote()->assertStatus(422)->assertJsonPath('data.reason', 'outside_zone');
            $this->choose(null);
            $this->assertStringContainsString('hududidan tashqarida', $this->send('/api/v1/orders')->assertStatus(400)->json('message'));
        }
    }

    public function test_a_branch_switched_off_brings_no_store_to_the_list(): void
    {
        $far = $this->makeBranch($this->store, 'Uzoq');
        $far->update(['latitude' => 40.0, 'longitude' => 65.0, 'region_id' => null]);
        $this->otherBranch->delete();
        foreach ([true, false] as $readModel) {
            config(['marketplace.read_model' => $readModel]);
            foreach ([['status' => BranchStatus::INACTIVE], ['is_active' => false]] as $off) {
                $this->assertNotNull($this->card());
                $this->branch->update($off);
                $this->assertNull($this->card(), 'checkout says outside_zone there');
                $this->assertSame([$far->id], array_column($this->listed()['branches'], 'id'));
                $far->update($off);
                $this->assertNull($this->listed(), 'every branch is off');
                $this->branch->update(['status' => BranchStatus::ACTIVE, 'is_active' => true]);
                $far->update(['status' => BranchStatus::ACTIVE, 'is_active' => true]);
            }
            // The nearest branch is the nearest of those that are on
            $near = $this->makeBranch($this->store, 'Yonida');
            $near->update(['latitude' => self::LAT, 'longitude' => self::LNG, 'status' => BranchStatus::INACTIVE]);
            $this->assertEqualsWithDelta(0.306, (float) $this->card()['min_distance'], 0.001);
            $near->delete();

            // Paused, or outside its hours: on the list, closed
            $this->branch->update(['status' => BranchStatus::TEMPORARILY_CLOSED]);
            $this->assertNotNull($this->card());
            $this->branch->update(['status' => BranchStatus::ACTIVE, 'open_time' => '09:00:00', 'close_time' => '18:00:00']);
            $this->travelTo(now('Asia/Tashkent')->setTime(3, 0));
            $this->assertFalse(collect($this->card()['branches'])->firstWhere('id', $this->branch->id)['is_open']);
            $this->travelBack();
            $this->branch->update(['open_time' => null, 'close_time' => null]);
        }
    }

    /** The store in the list without a location. */
    private function listed(): ?array
    {
        $this->app['auth']->forgetGuards();

        return collect($this->actingAs($this->customer, 'sanctum')->getJson('/api/v1/stores')->assertOk()->json('data'))->firstWhere('id', $this->store->id);
    }

    public function test_the_carts_store_list_asks_once_for_all_the_stores(): void
    {
        $this->byDistance();
        $ask = function (): array {
            $this->app['auth']->forgetGuards();
            $this->actingAs($this->customer, 'sanctum');
            DB::flushQueryLog();
            DB::enableQueryLog();
            $rows = $this->getJson('/api/v1/stores?for=checkout&lat=' . self::LAT . '&lng=' . self::LNG)->assertOk()->json('data');
            DB::disableQueryLog();

            return [count(DB::getQueryLog()), array_column($rows, 'delivery_fee_from', 'id')];
        };
        $ask();
        [$one] = $ask();
        $expected = [$this->store->id => '8000.00'];
        foreach ([1, 2, 3] as $i) {
            $store = $this->makeStore("Yana {$i}");
            $branch = $this->makeBranch($store, "Yana {$i}");
            $this->distanceFlag(true, $store);
            $this->choose(DeliveryPricingMode::DISTANCE, $store);
            $this->tariff($branch, ['base_fee' => 5000 + $i * 500]);
            $expected[$store->id] = (5000 + $i * 500) . '.00';
        }
        $ask();
        [$four, $fees] = $ask();
        ksort($fees);
        $this->assertSame($expected, $fees);
        $this->assertSame($one, $four);
    }

    public function test_a_branch_without_a_point_or_a_radius_delivers_nowhere(): void
    {
        $this->byDistance();
        DB::table('branches')->where('id', $this->branch->id)->update(['latitude' => null, 'longitude' => null]);
        $this->quote()->assertOk()->assertJsonPath('data.branch.id', $this->otherBranch->id);
        DB::table('branches')->where('id', $this->otherBranch->id)->update(['latitude' => null, 'longitude' => null]);
        $this->quote()->assertStatus(422)->assertJsonPath('data.reason', 'outside_zone');
        $this->send('/api/v1/orders')->assertStatus(422)->assertJsonPath('data.reason', 'outside_zone');
        $this->assertNull($this->card());
    }

    public function test_a_closed_branch_and_a_foreign_one_are_refused_as_with_zones(): void
    {
        $this->byDistance();
        Branch::query()->where('store_id', $this->store->id)->get()->each->update(['open_time' => '09:00:00', 'close_time' => '18:00:00']);
        $this->travelTo(now('Asia/Tashkent')->setTime(3, 0));
        $quote = $this->quote()->assertStatus(422)->assertJsonPath('data.reason', 'branch_closed')->assertJsonPath('data.hours', '09:00–18:00');
        $this->send('/api/v1/orders')->assertStatus(422)->assertJsonPath('data.reason', 'branch_closed');
        $this->makeZone();
        $this->choose(DeliveryPricingMode::ZONES);
        $this->assertSame($this->quote()->assertStatus(422)->json('data'), $quote->json('data'));
        $this->travelBack();
        $this->choose(DeliveryPricingMode::DISTANCE);
        $foreign = $this->makeBranch($this->makeStore('Boshqa'), 'Boshqa');
        $this->travelTo(now('Asia/Tashkent')->setTime(12, 0));
        $this->quote()->assertOk();
        $this->quote(more: ['branch' => $foreign->id])->assertStatus(422);
        Branch::query()->where('store_id', $this->store->id)->get()->each->update(['status' => BranchStatus::TEMPORARILY_CLOSED]);
        $this->quote()->assertStatus(422)->assertJsonPath('data.store_closed', true);
    }

    public function test_a_deleted_branch_leaves_its_numbers_to_those_that_went_by_them(): void
    {
        $this->byDistance(['base_fee' => 9000]);
        app(BranchService::class)->delete(Branch::query()->findOrFail($this->branch->id));
        $this->assertSame(DeliveryPricingMode::DISTANCE, $this->mode());
        $this->quote(41.35, 69.30)->assertOk()->assertJsonPath('data.branch.id', $this->otherBranch->id)->assertJsonPath('data.delivery_price', '9000.00');
        $this->assertDatabaseMissing('branch_delivery_tariffs', ['branch_id' => $this->branch->id]);
    }

    // --- Money rules

    public function test_the_minimum_order_is_the_stores(): void
    {
        $this->makeZone(['min_order_amount' => 1000]);
        $this->store->forceFill(['min_order_amount' => 60000])->save();
        $this->byDistance();
        $this->quote(more: ['subtotal' => 59999])->assertOk()->assertJsonPath('data.min_order_amount', '60000.00')->assertJsonPath('data.meets_min_order', false);
        $this->send('/api/v1/orders/preview')->assertOk()->assertJsonPath('data.meets_min_order', false);
        $refused = $this->send('/api/v1/orders')->assertStatus(422)->assertJsonPath('data.reason', 'below_minimum_order')->assertJsonPath('data.min_order_amount', '60000.00');
        $this->assertStringContainsString('Eng kam buyurtma summasi: 60 000', $refused->json('message'));
        $this->send('/api/v1/orders', quantity: 2)->assertCreated();
        $this->assertSame('60000.00', Order::query()->latest('id')->firstOrFail()->delivery_min_order_amount);
    }

    public function test_free_from_the_threshold(): void
    {
        $this->byDistance(['free_delivery_from' => 100000]);
        $this->quote(more: ['subtotal' => 99999])->assertJsonPath('data.delivery_price', '8000.00')->assertJsonPath('data.free_delivery_applies', false);
        $this->quote(more: ['subtotal' => 100000])->assertJsonPath('data.delivery_price', '0.00')->assertJsonPath('data.free_delivery_applies', true);
        $this->send('/api/v1/orders', quantity: 2)->assertCreated();
        $order = Order::query()->latest('id')->firstOrFail();
        $this->assertSame(['0.00', '100000.00', '8000.00', true], [$order->delivery_price, $order->total_price, $order->delivery_fee_breakdown['fee'], $order->delivery_fee_breakdown['free']]);
    }

    public function test_numbers_changed_after_the_preview_place_nothing_unseen(): void
    {
        $this->byDistance();
        $total = $this->send('/api/v1/orders/preview')->json('data.total');
        $this->tariff(null, ['base_fee' => 10000]);
        $this->send('/api/v1/orders', more: ['expected_total' => $total])->assertStatus(422)->assertJsonPath('data.reason', 'total_changed')->assertJsonPath('data.total', '60000.00');
        $this->assertSame(0, Order::query()->count());
        $this->send('/api/v1/orders', more: ['expected_total' => '60000'])->assertCreated();
        $order = Order::query()->sole();
        $this->tariff(null, ['base_fee' => 20000]);
        $this->assertSame(['10000.00', 2], [$order->refresh()->delivery_price, $order->delivery_fee_breakdown['tariff_version']]);
    }

    // --- The store cards

    public function test_the_cards_say_from_which_price(): void
    {
        $this->store->forceFill(['payment_settings' => ['delivery_fee' => 7000] + $this->store->payment_settings])->save();
        foreach ([true, false] as $readModel) {
            config(['marketplace.read_model' => $readModel]);
            $this->choose(null);
            $this->distanceFlag();
            $this->assertArrayNotHasKey('delivery_fee_from', $this->card());
            $this->assertEquals(7000, $this->card()['delivery_fee']);

            $this->choose(DeliveryPricingMode::DISTANCE);
            $this->tariff(null, ['base_fee' => 9000]);
            $this->tariff($this->otherBranch, ['base_fee' => 6500]);
            $this->assertSame('6500.00', $this->card()['delivery_fee_from']);
            $this->assertEquals(6500, $this->card()['delivery_fee']);
            $this->assertArrayNotHasKey('delivery_pricing_mode', $this->card());
            // A new version is on the list at once, and a branch that does not work has no say
            $this->tariff($this->otherBranch, ['base_fee' => 6000]);
            $this->assertSame('6000.00', $this->card()['delivery_fee_from']);
            $page = $this->actingAs($this->customer, 'sanctum')->getJson("/api/v1/catalog?store_id={$this->store->id}")->assertOk();
            $this->assertStringContainsString('"delivery_fee_from":"6000.00"', (string) $page->getContent(), 'the store page');
            $pickup = $this->getJson('/api/v1/stores?fulfilment=pickup&lat=' . self::LAT . '&lng=' . self::LNG)->assertOk()->json('data');
            $this->assertSame('6000.00', collect($pickup)->firstWhere('id', $this->store->id)['delivery_fee_from'] ?? null, 'the pickup list');
            $this->otherBranch->update(['status' => BranchStatus::INACTIVE]);
            $this->assertSame('9000.00', $this->card()['delivery_fee_from']);
            $this->otherBranch->update(['status' => BranchStatus::ACTIVE]);

            $this->distanceFlag(false);
            $this->assertArrayNotHasKey('delivery_fee_from', $this->card());
            $this->assertEquals(7000, $this->card()['delivery_fee']);
        }
    }
}
