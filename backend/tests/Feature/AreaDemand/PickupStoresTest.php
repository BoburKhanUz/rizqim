<?php

namespace Tests\Feature\AreaDemand;

use App\Models\Branch;
use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Marketplace\MarketplaceFixtures;
use Tests\TestCase;

/**
 * Wave X7: GET /stores?fulfilment=pickup — the nearest stores a customer can collect an order from when nobody delivers
 * to the pin: no delivery-area filter, only open stores that take pickup orders, nearest first, within a radius.
 */
class PickupStoresTest extends TestCase
{
    use RefreshDatabase;
    use MarketplaceFixtures;

    // A pin in Andijon tumani that no store's delivery circle reaches
    private const PIN = 'lat=40.8000&lng=72.3000';

    private User $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->customer = User::create(['name' => 'Mijoz', 'phone' => '+998901110071', 'password' => bcrypt('x')]);
    }

    /** @return list<array<string, mixed>> */
    private function pickup(string $query = ''): array
    {
        return $this->actingAs($this->customer, 'sanctum')
            ->getJson('/api/v1/stores?fulfilment=pickup&'.self::PIN.$query)
            ->assertOk()
            ->json('data');
    }

    public function test_nearest_pickup_stores_come_first_with_their_distance_and_no_delivery_filter(): void
    {
        $asaka = $this->marketStore('Asaka osh', 40.6400, 72.2400, 3);       // about 18 km
        $andijon = $this->marketStore('Andijon kabob', 40.7800, 72.3400, 2); // about 4 km
        $this->marketStore('Toshkent somsa', 41.3110, 69.2400, 5);           // far outside the radius

        // Nobody delivers to the pin
        $this->assertSame([], $this->actingAs($this->customer, 'sanctum')->getJson('/api/v1/stores?'.self::PIN)->assertOk()->json('data'));

        foreach ([true, false] as $readModel) {
            $this->withReadModel($readModel);
            $stores = $this->pickup();
            $this->assertSame([$andijon->id, $asaka->id], array_column($stores, 'id'));
            $this->assertEqualsWithDelta(4.0, $stores[0]['min_distance'], 0.6);
            $this->assertEqualsWithDelta(18.5, $stores[1]['min_distance'], 1.0);
            $this->assertSame($andijon->uuid, $stores[0]['uuid']);
            $this->assertTrue($stores[0]['accepting_orders']);
            $this->assertSame(Branch::where('store_id', $andijon->id)->value('id'), $stores[0]['pickup_branch_id']);
        }
    }

    public function test_only_open_listed_stores_that_take_pickup_with_an_active_branch(): void
    {
        $ok = $this->marketStore('Olib ketish bor', 40.7800, 72.3400, 2);
        $this->marketStore('Olib ketish yoq', 40.7810, 72.3410, 2, [
            'payment_settings' => ['cash' => ['enabled' => true], 'delivery_enabled' => true, 'pickup_enabled' => false],
        ]);
        $this->marketStore('Yopiq', 40.7820, 72.3420, 2, ['is_open' => false]);
        $this->marketStore('Nofaol', 40.7830, 72.3430, 2, ['is_active' => false]);
        $paused = $this->marketStore('Filiali toxtagan', 40.7840, 72.3440, 2);
        Branch::where('store_id', $paused->id)->update(['status' => 'temporarily_closed']);

        $this->assertSame([$ok->id], array_column($this->pickup(), 'id'));
    }

    public function test_radius_and_limit(): void
    {
        $near = $this->marketStore('Yaqin', 40.7800, 72.3400, 2);
        $mid = $this->marketStore('Orta', 40.6400, 72.2400, 3);
        $edge = $this->marketStore('Chetda', 40.4500, 72.3000, 3); // about 39 km

        $this->assertSame([$near->id, $mid->id, $edge->id], array_column($this->pickup(), 'id'));
        $this->assertSame([$near->id, $mid->id], array_column($this->pickup('&radius_km=30'), 'id'));
        $this->assertSame([$near->id], array_column($this->pickup('&limit=1'), 'id'));
        // The radius is capped: a store 300 km away is never a pickup suggestion
        $this->marketStore('Toshkent somsa', 41.3110, 69.2400, 5);
        $this->assertCount(3, $this->pickup('&radius_km=5000'));
    }

    /**
     * Review of X7: the cached candidates were keyed by the radius and the limit as well, so a client could make a
     * new document (and its queries) with every value of either. One document per cell, built once with the largest
     * radius and limit; the radius and the limit asked for are applied to it per request, with the same answers.
     */
    public function test_one_cached_document_per_cell_answers_every_radius_and_limit(): void
    {
        $this->withReadModel(true);
        $near = $this->marketStore('Yaqin', 40.7800, 72.3400, 2);
        $mid = $this->marketStore('Orta', 40.6400, 72.2400, 3);
        $edge = $this->marketStore('Chetda', 40.4500, 72.3000, 3);  // about 39 km
        $far = $this->marketStore('Uzoqroq', 40.1000, 72.3000, 3);  // about 78 km: past the default radius

        $this->assertSame([$near->id, $mid->id, $edge->id], array_column($this->pickup(), 'id'));

        $answers = [];
        $tables = $this->tablesRead(function () use (&$answers) {
            foreach (['&radius_km=30', '&radius_km=7', '&limit=1', '&limit=2&radius_km=45', '&radius_km=100', '&limit=20&radius_km=99'] as $query) {
                $answers[$query] = array_column($this->pickup($query), 'id');
            }
        });
        $this->assertSame([
            '&radius_km=30' => [$near->id, $mid->id],
            '&radius_km=7' => [$near->id],
            '&limit=1' => [$near->id],
            '&limit=2&radius_km=45' => [$near->id, $mid->id],
            '&radius_km=100' => [$near->id, $mid->id, $edge->id, $far->id],
            '&limit=20&radius_km=99' => [$near->id, $mid->id, $edge->id, $far->id],
        ], $answers);
        // Answered from the document of the first request: the store and branch tables are not read again
        $this->assertNotContains('branches', $tables);
        $this->assertNotContains('stores', $tables);
    }

    public function test_the_point_is_required_and_a_change_is_seen_at_once(): void
    {
        $this->actingAs($this->customer, 'sanctum')->getJson('/api/v1/stores?fulfilment=pickup')->assertStatus(422);

        $store = $this->marketStore('Yaqin', 40.7800, 72.3400, 2);
        $this->assertCount(1, $this->pickup());
        Store::query()->whereKey($store->id)->update(['is_active' => false]);
        $this->assertSame([], $this->pickup());
    }
}
