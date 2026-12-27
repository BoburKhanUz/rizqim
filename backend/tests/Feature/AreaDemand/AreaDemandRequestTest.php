<?php

namespace Tests\Feature\AreaDemand;

use App\Models\AreaDemandRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Marketplace\MarketplaceFixtures;
use Tests\TestCase;

/**
 * Wave X7: "Do'kon ochilsa xabar bering" — the customer's own request for a pin nobody delivers to: stored once per
 * customer and point (rounded to about 100 m), answered the same on a repeat, cancelled by the customer.
 */
class AreaDemandRequestTest extends TestCase
{
    use RefreshDatabase;
    use MarketplaceFixtures;

    private User $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->customer = User::create(['name' => 'Mijoz', 'phone' => '+998901110072', 'password' => bcrypt('x')])->refresh();
        // The platform's reference list of regions and districts (only Asaka tumani is switched on)
        $this->seed(\Database\Seeders\LocationSeeder::class);
    }

    private function ask(float $lat, ?string $region, ?string $district): AreaDemandRequest
    {
        $this->actingAs($this->customer, 'sanctum')
            ->postJson('/api/v1/area-demand', ['lat' => $lat, 'lng' => 60.0, 'region' => $region, 'district' => $district])
            ->assertCreated();

        return AreaDemandRequest::where('lat', number_format($lat, 3, '.', ''))->sole();
    }

    /**
     * Review of X7 (privacy): a typed street address reached the table as a "district" and the control centre's
     * demand list with it. Only a name that is a row of the regions / districts reference data is kept.
     */
    public function test_only_names_of_the_reference_data_are_stored_never_typed_text(): void
    {
        $street = $this->ask(41.1, 'Andijon viloyati', "Navoiy ko'chasi 12-uy 4-xonadon shahri");
        $this->assertSame('Andijon viloyati', $street->region);
        $this->assertNull($street->district);

        $person = $this->ask(41.2, 'Aliyev Vali', 'Bobur shoh 5 tumani');
        $this->assertNull($person->region);
        $this->assertNull($person->district);

        $this->actingAs($this->customer, 'sanctum')->postJson('/api/v1/area-demand', ['lat' => 41.3, 'lng' => 60.0, 'region' => ['x'], 'district' => 7])
            ->assertStatus(422);
    }

    public function test_rows_stored_before_the_rule_are_brought_to_it(): void
    {
        $stored = fn (float $lat, ?string $region, ?string $district, string $status = 'open') => AreaDemandRequest::create([
            'user_id' => $this->customer->id, 'lat' => $lat, 'lng' => 60.0, 'region' => $region, 'district' => $district, 'status' => $status,
        ]);
        $street = $stored(41.1, 'Andijon Viloyati', "Navoiy ko'chasi 12-uy shahri");
        $closed = $stored(41.2, 'Bobur 5', 'Asaka Tumani', 'cancelled');
        $fine = $stored(41.3, 'Andijon viloyati', 'Asaka tumani');
        $unnamed = $stored(41.4, null, null);

        (require database_path('migrations/2027_01_07_100100_keep_reference_names_on_area_demand_requests.php'))->up();

        $this->assertSame(['Andijon viloyati', null], [$street->refresh()->region, $street->district]);
        $this->assertSame(['Andijon viloyati', 'Asaka tumani'], [$closed->refresh()->region, $closed->district]);
        $this->assertSame('cancelled', $closed->status);
        $this->assertSame(['Andijon viloyati', 'Asaka tumani'], [$fine->refresh()->region, $fine->district]);
        $this->assertSame([null, null], [$unnamed->refresh()->region, $unnamed->district]);
    }

    public function test_the_geocoders_spellings_are_stored_as_the_reference_rows_name(): void
    {
        // Nominatim: capitals, a plain apostrophe, no kind for a city of regional rank; a district that is switched off
        $row = $this->ask(41.1, 'Andijon Viloyati', "Qo'rg'ontepa Tumani");
        $this->assertSame('Andijon viloyati', $row->region);
        $this->assertSame('Qo‘rg‘ontepa tumani', $row->district);

        $row = $this->ask(41.2, 'Toshkent', 'Mirzo Ulugʻbek tumani');
        $this->assertSame('Toshkent shahri', $row->region);
        $this->assertSame("Mirzo Ulug'bek tumani", $row->district);

        // Cyrillic, and "tuman" for "tumani"
        $row = $this->ask(41.3, 'Андижон вилояти', 'Асака тумани');
        $this->assertSame('Andijon viloyati', $row->region);
        $this->assertSame('Asaka tumani', $row->district);

        // "Andijon tumani" is not "Andijon shahri"; the region comes from the district when it was not named
        $row = $this->ask(41.4, null, 'Andijon shahri');
        $this->assertSame('Andijon viloyati', $row->region);
        $this->assertSame('Andijon shahri', $row->district);

        // A name two regions have says nothing without its region, and is that region's district with it
        $samarqand = \App\Models\Region::where('name_uz', 'Samarqand viloyati')->sole();
        \App\Models\District::create(['region_id' => $samarqand->id, 'name_uz' => 'Asaka tumani', 'is_active' => false]);
        $row = $this->ask(41.5, null, 'Asaka tumani');
        $this->assertNull($row->region);
        $this->assertNull($row->district);
        $row = $this->ask(41.6, 'Samarqand viloyati', 'Asaka tumani');
        $this->assertSame('Samarqand viloyati', $row->region);
        $this->assertSame('Asaka tumani', $row->district);
    }

    public function test_a_request_keeps_only_the_rounded_point_and_is_idempotent(): void
    {
        $body = ['lat' => 40.80044, 'lng' => 72.30051, 'region' => 'Andijon viloyati', 'district' => 'Andijon tumani'];

        $this->actingAs($this->customer, 'sanctum')->getJson('/api/v1/area-demand?lat=40.80044&lng=72.30051')
            ->assertOk()->assertJsonPath('data.requested', false)->assertJsonPath('data.available', true);

        $first = $this->actingAs($this->customer, 'sanctum')->postJson('/api/v1/area-demand', $body)
            ->assertCreated()->assertJsonPath('data.requested', true);
        // The same pin again, and a pin a few metres away: the same request
        $this->actingAs($this->customer, 'sanctum')->postJson('/api/v1/area-demand', $body)
            ->assertOk()->assertJsonPath('data.requested', true);
        $this->actingAs($this->customer, 'sanctum')->postJson('/api/v1/area-demand', ['lat' => 40.80012, 'lng' => 72.30070])
            ->assertOk();

        $row = AreaDemandRequest::sole();
        $this->assertSame($this->customer->id, (int) $row->user_id);
        $this->assertSame('40.800', (string) $row->lat);
        $this->assertSame('72.301', (string) $row->lng);
        $this->assertSame('Andijon viloyati', $row->region);
        $this->assertSame('Andijon tumani', $row->district);
        $this->assertSame('open', $row->status);
        // Nothing of the answer says more than the rounded point
        $this->assertStringNotContainsString('40.80044', $first->getContent());

        $this->actingAs($this->customer, 'sanctum')->getJson('/api/v1/area-demand?lat=40.80044&lng=72.30051')
            ->assertOk()->assertJsonPath('data.requested', true);
    }

    public function test_cancel_closes_the_request_and_a_new_one_can_follow(): void
    {
        $this->actingAs($this->customer, 'sanctum')->postJson('/api/v1/area-demand', ['lat' => 40.8, 'lng' => 72.3])->assertCreated();

        $this->actingAs($this->customer, 'sanctum')->deleteJson('/api/v1/area-demand?lat=40.8&lng=72.3')
            ->assertOk()->assertJsonPath('data.requested', false);
        // Again: nothing to cancel is still fine
        $this->actingAs($this->customer, 'sanctum')->deleteJson('/api/v1/area-demand?lat=40.8&lng=72.3')->assertOk();

        $row = AreaDemandRequest::sole();
        $this->assertSame('cancelled', $row->status);
        $this->assertNotNull($row->closed_at);

        $this->actingAs($this->customer, 'sanctum')->postJson('/api/v1/area-demand', ['lat' => 40.8, 'lng' => 72.3])->assertCreated();
        $this->assertSame(1, AreaDemandRequest::where('status', 'open')->count());
        $this->assertSame(2, AreaDemandRequest::count());
    }

    public function test_another_customers_request_is_not_mine_and_guests_are_refused(): void
    {
        $other = User::create(['name' => 'Boshqa', 'phone' => '+998901110073', 'password' => bcrypt('x')])->refresh();
        $this->actingAs($other, 'sanctum')->postJson('/api/v1/area-demand', ['lat' => 40.8, 'lng' => 72.3])->assertCreated();

        $this->actingAs($this->customer, 'sanctum')->getJson('/api/v1/area-demand?lat=40.8&lng=72.3')->assertJsonPath('data.requested', false);
        $this->actingAs($this->customer, 'sanctum')->deleteJson('/api/v1/area-demand?lat=40.8&lng=72.3')->assertOk();
        $this->assertSame('open', AreaDemandRequest::sole()->status);

        $this->app['auth']->forgetGuards();
        $this->postJson('/api/v1/area-demand', ['lat' => 40.8, 'lng' => 72.3])->assertUnauthorized();
    }

    public function test_bad_input_a_covered_point_the_cap_and_the_switch(): void
    {
        $this->actingAs($this->customer, 'sanctum')->postJson('/api/v1/area-demand', ['lat' => 95, 'lng' => 72.3])->assertStatus(422);
        // A name that is no place name is dropped, never stored
        $this->actingAs($this->customer, 'sanctum')->postJson('/api/v1/area-demand', ['lat' => 40.9, 'lng' => 72.4, 'district' => '<script>alert(1)</script>'])->assertCreated();
        $this->assertNull(AreaDemandRequest::sole()->district);

        // A store delivers here: there is nothing to wait for
        $this->marketStore('Yaqin', 40.7000, 72.2000, 3);
        $this->actingAs($this->customer, 'sanctum')->postJson('/api/v1/area-demand', ['lat' => 40.7, 'lng' => 72.2])
            ->assertStatus(409)->assertJsonPath('code', 'area_covered');

        // At most five open requests per customer: the oldest gives way
        foreach ([41.1, 41.2, 41.3, 41.4, 41.5] as $lat) {
            $this->actingAs($this->customer, 'sanctum')->postJson('/api/v1/area-demand', ['lat' => $lat, 'lng' => 60.0])->assertCreated();
        }
        $this->assertSame(5, AreaDemandRequest::where('status', 'open')->count());
        $this->assertSame('cancelled', AreaDemandRequest::where('lat', '40.900')->sole()->status);

        config(['marketplace.area_demand.enabled' => false]);
        $this->actingAs($this->customer, 'sanctum')->getJson('/api/v1/area-demand?lat=40.8&lng=72.3')->assertOk()->assertJsonPath('data.available', false);
        $this->actingAs($this->customer, 'sanctum')->postJson('/api/v1/area-demand', ['lat' => 42.0, 'lng' => 60.0])
            ->assertStatus(503)->assertJsonPath('code', 'area_demand_disabled');
    }

    public function test_closed_requests_are_pruned_after_ninety_days_and_open_ones_stay(): void
    {
        $make = fn (string $status, ?int $closedDaysAgo, float $lat) => AreaDemandRequest::create([
            'user_id' => $this->customer->id, 'lat' => $lat, 'lng' => 72.3, 'status' => $status,
            'closed_at' => $closedDaysAgo !== null ? now()->subDays($closedDaysAgo) : null,
        ]);
        $oldOpen = $make('open', null, 40.1);
        $oldOpen->forceFill(['created_at' => now()->subDays(400)])->save();
        $make('cancelled', 91, 40.2);
        $make('fulfilled', 91, 40.3);
        $kept = $make('fulfilled', 89, 40.4);

        $this->artisan('model:prune', ['--model' => [AreaDemandRequest::class]])->assertSuccessful();

        $this->assertEqualsCanonicalizing([$oldOpen->id, $kept->id], AreaDemandRequest::pluck('id')->all());
    }
}
