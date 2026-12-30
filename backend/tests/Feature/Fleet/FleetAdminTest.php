<?php

namespace Tests\Feature\Fleet;

use App\Domain\Fleet\Chain\DeliveryProvider;
use App\Domain\Fleet\FleetCouriers;
use App\Domain\Fleet\Models\FleetEntry;
use App\Domain\Fleet\Models\FleetTariff;
use App\Domain\Fleet\Models\FleetZone;
use App\Enums\OrderStatus;
use App\Enums\PlatformRole;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\AdminFixtures;
use Tests\Support\CourierContract;
use Tests\TestCase;

/** Yetkazish in the control centre: today, the couriers, the zones and their prices. The payouts: FleetPayoutsTest. */
class FleetAdminTest extends TestCase
{
    use AdminFixtures;
    use FleetFixtures;
    use RefreshDatabase;

    private const CIRCLE = ['name' => 'Chilonzor', 'center_lat' => 41.2855, 'center_lng' => 69.2036, 'radius_m' => 1500];

    private const PRICES = ['base_fee' => 12000, 'included_km' => 2, 'per_km_fee' => 2000, 'max_fee' => 30000];

    private string $root;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpFleet();
        $this->root = $this->confirmedSession($this->makeMember());
    }

    private function zoneId(): int
    {
        return $this->adminJson('POST', '/delivery/zones', $this->root, self::CIRCLE)->assertOk()->json('data.zones.0.id');
    }

    /** @return list<string> */
    private function recorded(string $like): array
    {
        return AuditLog::query()->where('action', 'like', $like)->orderBy('id')->pluck('action')->all();
    }

    /** The control centre shows the section by this field: the fixture its own tests answer with is the server's very shape. */
    public function test_the_section_is_named_where_the_control_centre_reads_it(): void
    {
        $fixture = json_decode((string) file_get_contents(dirname(base_path()) . '/packages/api-spec/fixtures/admin/admin.me.json'), true, 32, JSON_THROW_ON_ERROR);
        foreach (['/auth/me', '/me'] as $path) {
            $answer = $this->adminJson('GET', $path, $this->root)->assertOk()->assertJsonPath('data.delivery', 'all')->json();
            $this->assertNull(CourierContract::difference($fixture['response'], $answer));
        }
        config(['fleet.enabled' => false]);
        unset($fixture['response']['data']['delivery']);
        $this->assertNull(CourierContract::difference($fixture['response'], $this->adminJson('GET', '/auth/me', $this->root)->assertOk()->json()));
    }

    /** Blocked under Mijozlar (users.blocked_at): they work nowhere, so nothing here says they do. */
    public function test_a_courier_blocked_among_the_customers_is_shown_as_blocked(): void
    {
        $zone = $this->zoneId();
        $this->adminJson('PUT', "/delivery/couriers/{$this->rizqim->id}/zone", $this->root, ['zone_id' => $zone])->assertOk()
            ->assertJsonPath('data.state_label', 'Ishlayapti')->assertJsonPath('data.account_blocked', false);
        $this->adminJson('POST', "/users/{$this->rizqim->id}/block", $this->root, ['reason' => 'Shikoyat bor'])->assertOk();
        $this->adminJson('GET', "/delivery/couriers/{$this->rizqim->id}", $this->root)->assertOk()
            ->assertJsonPath('data.state', 'blocked')->assertJsonPath('data.state_label', 'Bloklangan')->assertJsonPath('data.account_blocked', true)->assertJsonPath('data.block_reason', null);
        $list = $this->adminJson('GET', '/delivery/couriers?state=blocked', $this->root)->assertOk()->assertJsonCount(1, 'data.data')->json('data.counts');
        $this->assertSame(['new' => 0, 'approved' => 0, 'blocked' => 1], $list);
        $this->adminJson('GET', '/delivery/couriers?state=approved', $this->root)->assertOk()->assertJsonCount(0, 'data.data');
        $this->adminJson('GET', '/delivery/zones', $this->root)->assertJsonPath('data.zones.0.couriers', 0);
    }

    public function test_a_name_and_a_phone_are_corrected(): void
    {
        $url = "/delivery/couriers/{$this->rizqim->id}";
        $old = (string) $this->rizqim->phone;
        // The name alone: the sessions stay
        $this->adminJson('PUT', $url, $this->root, ['name' => 'Sardor Olimov'])->assertOk()->assertJsonPath('data.name', 'Sardor Olimov');
        $this->fleet($this->rizqimPhone, 'GET', 'me')->assertOk();
        $this->assertSame([['name' => 'Sardor Aliyev'], ['name' => 'Sardor Olimov']], array_values(AuditLog::query()->where('action', 'fleet.courier_saved')->sole()->only(['before', 'after'])));

        $second = $this->fleetCourier(true, '+998935554433');
        $this->adminJson('PUT', $url, $this->root, ['name' => 'Sardor Olimov', 'phone' => '93 555 44 33'])->assertStatus(409)->assertJsonPath('code', 'courier_exists')->assertJsonPath('data.courier_id', $second->id);
        $this->adminJson('PUT', $url, $this->root, ['name' => 'Sardor Olimov', 'phone' => '12'])->assertStatus(422);
        $this->adminJson('PUT', $url, $this->root, ['name' => ' '])->assertStatus(422);
        $this->fleet($this->rizqimPhone, 'GET', 'me')->assertOk();

        $this->adminJson('PUT', $url, $this->root, ['name' => 'Sardor Olimov', 'phone' => '90 700 11 22'])->assertOk();
        $this->fleet($this->rizqimPhone, 'GET', 'me')->assertStatus(401);
        $this->assertSame($this->rizqim->id, app(FleetCouriers::class)->accountOf('+998907001122')?->id);
        $this->assertNull(app(FleetCouriers::class)->accountOf($old));
        $row = AuditLog::query()->where('action', 'fleet.courier_saved')->latest('id')->first();
        $this->assertSame([['phone'], ['phone']], [array_keys($row->before ?? []), array_keys($row->after ?? [])]);
        $this->assertStringNotContainsString('7001122', (string) json_encode($row));
        // Nothing new: nothing is written
        $this->adminJson('PUT', $url, $this->root, ['name' => 'Sardor Olimov', 'phone' => '+998907001122'])->assertOk();
        $this->assertCount(2, $this->recorded('fleet.courier_saved'));

        // The number of a blocked courier, once their card has another one, is free for somebody else
        $this->adminJson('POST', "{$url}/block", $this->root, ['reason' => 'Ketdi'])->assertOk();
        $this->adminJson('PUT', $url, $this->root, ['name' => 'Sardor Olimov', 'phone' => '90 700 11 23'])->assertOk()->assertJsonPath('data.state', 'blocked');
        $this->adminJson('POST', '/delivery/couriers', $this->root, ['name' => 'Yangi odam', 'phone' => '90 700 11 22'])->assertOk()->assertJsonPath('data.state', 'new');
        $this->adminJson('PUT', "/delivery/couriers/{$this->owner->id}", $this->root, ['name' => 'Ali'])->assertNotFound();
        $this->adminJson('PUT', $url, $this->confirmedSession($this->makeMember(PlatformRole::OPERATOR)), ['name' => 'Ali'])->assertStatus(403);
    }

    /** Another phone, with food in hand: a blocked courier could not sign in again, so their session lasts to the end of it. */
    public function test_another_phone_does_not_strand_the_food(): void
    {
        $delivery = $this->carried($this->taken(), 'picked_up');
        $url = "/delivery/couriers/{$this->rizqim->id}";
        $this->adminJson('POST', "{$url}/block", $this->root, ['reason' => 'Shikoyat'])->assertOk()->assertJsonPath('data.finishing', true);
        $this->adminJson('PUT', $url, $this->root, ['name' => 'Sardor Aliyev', 'phone' => '90 700 11 22'])->assertOk()->assertJsonPath('data.finishing', true);
        $this->did($this->rizqimPhone, 'arrived', $delivery);
        $this->travel(5)->seconds();
        $this->assertSame('applied', $this->did($this->rizqimPhone, 'delivered', $delivery)['status']);
        app(\App\Domain\Fleet\FleetShifts::class)->sweep();
        $this->fleet($this->rizqimPhone, 'GET', 'me')->assertStatus(401);
    }

    /** Let in again: whoever still has the phone from before does not come along, whose session the block had left for the food. */
    public function test_letting_in_again_ends_the_session_of_the_phone_before(): void
    {
        $this->carried($this->taken(), 'picked_up');
        $url = "/delivery/couriers/{$this->rizqim->id}";
        $block = fn () => $this->adminJson('POST', "{$url}/block", $this->root, ['reason' => 'Shikoyat'])->assertOk()->assertJsonPath('data.finishing', true);
        // The same phone: they go on as they were
        $block();
        $this->adminJson('POST', "{$url}/approve", $this->root)->assertOk();
        $this->fleet($this->rizqimPhone, 'GET', 'me')->assertOk();

        $this->travel(5)->seconds();
        $block();
        $this->travel(5)->seconds();
        $this->adminJson('PUT', $url, $this->root, ['name' => 'Sardor Aliyev', 'phone' => '90 700 11 22'])->assertOk();
        $this->fleet($this->rizqimPhone, 'GET', 'me')->assertOk();
        $this->adminJson('POST', "{$url}/approve", $this->root)->assertOk()->assertJsonPath('data.state', 'approved');
        $this->fleet($this->rizqimPhone, 'GET', 'me')->assertStatus(401);
        $this->assertSame($this->rizqim->id, app(FleetCouriers::class)->accountOf('+998907001122')?->id);
    }

    /** What others are paid is for who sees the finances. */
    public function test_the_sums_are_for_who_sees_the_finances(): void
    {
        FleetEntry::query()->create(['op_id' => 't:1', 'courier_id' => $this->rizqim->id, 'type' => 'delivery', 'amount' => '10200.10']);
        $operator = $this->signIn($this->makeMember(PlatformRole::OPERATOR));
        $this->adminJson('GET', '/delivery/couriers', $operator)->assertOk()->assertJsonPath('data.data.0.unpaid', null);
        $card = $this->adminJson('GET', "/delivery/couriers/{$this->rizqim->id}", $operator)->assertOk()->assertJsonPath('data.unpaid', null)->json('data.earnings');
        $this->assertSame([null, null, null, 1], [$card['total'], $card['paid'], $card['unpaid'], $card['deliveries']]);
        $viewer = $this->signIn($this->makeMember(PlatformRole::VIEWER));
        $this->adminJson('GET', '/delivery/couriers', $viewer)->assertOk()->assertJsonPath('data.data.0.unpaid', '10200.10');
    }

    public function test_two_zones_over_one_place_are_told(): void
    {
        $this->adminJson('POST', '/delivery/zones', $this->root, self::CIRCLE)->assertOk()->assertJsonPath('data.overlaps', []);
        $square = fn (float $west, float $east) => ['type' => 'Polygon', 'coordinates' => [[[$west, 41.28], [$east, 41.28], [$east, 41.30], [$west, 41.30], [$west, 41.28]]]];
        // Some 5 km east; then a neighbour that shares its border; then one over both the neighbour and the circle
        $this->adminJson('POST', '/delivery/zones', $this->root, ['name' => 'Sharq', 'geometry' => $square(69.26, 69.28)])->assertOk()->assertJsonPath('data.overlaps', []);
        $third = $this->adminJson('POST', '/delivery/zones', $this->root, ['name' => "Yo'lak", 'geometry' => $square(69.24, 69.26)])->assertOk()->assertJsonPath('data.overlaps', [])->json('data.zones.2.id');
        $this->adminJson('PUT', "/delivery/zones/{$third}", $this->root, ['name' => "Yo'lak", 'geometry' => $square(69.21, 69.27)])->assertOk()->assertJsonPath('data.overlaps', ['Chilonzor', 'Sharq']);
        // Saved all the same
        $this->assertSame(69.21, FleetZone::query()->findOrFail($third)->geometry['coordinates'][0][0][0]);
        // One inside another, and the same shape twice
        $this->adminJson('POST', '/delivery/zones', $this->root, ['name' => 'Ichki', 'radius_m' => 300] + self::CIRCLE)->assertOk()->assertJsonPath('data.overlaps', ['Chilonzor']);
        $this->adminJson('POST', '/delivery/zones', $this->root, ['name' => 'Sharq 2', 'geometry' => $square(69.26, 69.28)])->assertOk()->assertJsonPath('data.overlaps', ['Sharq', "Yo'lak"]);
    }

    public function test_a_courier_is_added_approved_and_blocked(): void
    {
        $zone = $this->zoneId();
        $before = count($this->recorded('fleet.%'));
        $card = $this->adminJson('POST', '/delivery/couriers', $this->root, ['name' => ' Botir ', 'phone' => '90 700 11 22'])->assertOk()
            ->assertJsonPath('data.state', 'new')->assertJsonPath('data.name', 'Botir')->assertJsonPath('data.zone', null)->assertJsonPath('data.unpaid', '0.00')->json('data');
        $courier = User::query()->findOrFail($card['id']);
        $this->assertSame(['+998907001122', User::PHONE_VIA_VOUCHED, null], [$courier->phone, $courier->phone_verified_via, $courier->store_id]);
        // Once per phone
        $this->adminJson('POST', '/delivery/couriers', $this->root, ['name' => 'Boshqa', 'phone' => '+998907001122'])->assertStatus(409)->assertJsonPath('code', 'courier_exists')->assertJsonPath('data.courier_id', $courier->id);
        $this->adminJson('POST', '/delivery/couriers', $this->root, ['name' => 'Boshqa', 'phone' => '12'])->assertStatus(422);

        $this->adminJson('PUT', "/delivery/couriers/{$courier->id}/zone", $this->root, ['zone_id' => $zone])->assertOk()->assertJsonPath('data.zone', ['id' => $zone, 'name' => 'Chilonzor']);
        $this->adminJson('PUT', "/delivery/couriers/{$courier->id}/zone", $this->root, ['zone_id' => 999])->assertStatus(422);
        $this->adminJson('POST', "/delivery/couriers/{$courier->id}/approve", $this->root)->assertOk()->assertJsonPath('data.state', 'approved');
        $this->assertSame($courier->id, app(FleetCouriers::class)->accountOf('+998907001122')?->id);
        $this->assertSame(1, $this->adminJson('GET', '/delivery/zones', $this->root)->json('data.zones.0.couriers'));

        $phone = $this->phone($courier->refresh());
        $this->work($phone)->assertOk();
        $this->adminJson('POST', "/delivery/couriers/{$courier->id}/block", $this->root)->assertStatus(422);
        $this->adminJson('POST', "/delivery/couriers/{$courier->id}/block", $this->root, ['reason' => 'Shartnoma tugadi'])->assertOk()
            ->assertJsonPath('data.state', 'blocked')->assertJsonPath('data.block_reason', 'Shartnoma tugadi')->assertJsonPath('data.finishing', false)->assertJsonPath('data.on_shift', false);
        // Out of every phone
        $this->assertSame(0, $courier->tokens()->count());
        $this->fleet($phone, 'GET', 'me')->assertStatus(401);
        $this->adminJson('POST', "/delivery/couriers/{$courier->id}/approve", $this->root)->assertOk()->assertJsonPath('data.state', 'approved')->assertJsonPath('data.block_reason', null);

        // Each change once in the log, with who did it
        $this->assertSame(['fleet.courier_registered', 'fleet.courier_zone', 'fleet.courier_approved', 'fleet.courier_blocked', 'fleet.courier_approved'], array_slice($this->recorded('fleet.%'), $before));
        $this->assertSame([], $this->recorded('admin.delivery.%'));
        $this->assertNotNull(AuditLog::query()->where('action', 'fleet.courier_blocked')->sole()->user_id);
        $this->adminJson('POST', '/delivery/couriers/' . $this->owner->id . '/approve', $this->root)->assertNotFound();
        $this->adminJson('GET', '/delivery/couriers/' . $this->owner->id, $this->root)->assertNotFound();
    }

    /** Blocked with the food in hand: they bring it, then they are out. */
    public function test_a_blocked_courier_finishes_what_they_carry(): void
    {
        $delivery = $this->carried($this->taken(), 'picked_up');
        $this->adminJson('POST', "/delivery/couriers/{$this->rizqim->id}/block", $this->root, ['reason' => 'Shikoyat'])->assertOk()
            ->assertJsonPath('data.finishing', true)->assertJsonPath('data.on_shift', true);
        $this->did($this->rizqimPhone, 'arrived', $delivery);
        $this->travel(5)->seconds();
        $this->assertSame('applied', $this->did($this->rizqimPhone, 'delivered', $delivery)['status']);
        app(\App\Domain\Fleet\FleetShifts::class)->sweep();
        $this->adminJson('GET', "/delivery/couriers/{$this->rizqim->id}", $this->root)->assertOk()->assertJsonPath('data.finishing', false)->assertJsonPath('data.on_shift', false);
    }

    public function test_the_list_is_searched_and_the_phone_is_masked(): void
    {
        $this->fleetCourier(false, '+998935554433')->forceFill(['name' => 'Dilshod'])->save();
        $operator = $this->signIn($this->makeMember(PlatformRole::OPERATOR));
        $names = fn (string $query) => array_column($this->adminJson('GET', "/delivery/couriers?{$query}", $operator)->assertOk()->json('data.data'), 'name');
        $this->assertSame(['Dilshod', 'Sardor Aliyev'], $names(''));
        $this->assertSame(['Dilshod'], $names('state=new'));
        $this->assertSame(['Dilshod'], $names('q=DILSH'));
        $this->assertSame(['Dilshod'], $names('q=' . urlencode('93 555 44 33')));
        // A part of a phone only for who may read phones
        $this->assertSame([], $names('q=5554433'));
        $row = $this->adminJson('GET', '/delivery/couriers?state=new', $operator)->json('data');
        $this->assertSame(['+998 93 *** ** 33', ['new' => 1, 'approved' => 1, 'blocked' => 0]], [$row['data'][0]['phone'], $row['counts']]);
        $this->assertSame('+998 93 555 44 33', $this->adminJson('GET', '/delivery/couriers?q=5554433', $this->root)->json('data.data.0.phone'));
    }

    public function test_the_card_says_what_was_earned_and_what_is_owed(): void
    {
        foreach (['10200.10', '8500.20'] as $i => $amount) {
            FleetEntry::query()->create(['op_id' => "t:{$i}", 'courier_id' => $this->rizqim->id, 'type' => 'delivery', 'amount' => $amount]);
        }
        $today = now('Asia/Tashkent')->toDateString();
        $this->adminJson('GET', "/delivery/couriers/{$this->rizqim->id}?from={$today}&to={$today}", $this->root)->assertOk()->assertJsonPath('data.unpaid', '18700.30')
            ->assertJsonPath('data.earnings', ['from' => $today, 'to' => $today, 'total' => '18700.30', 'paid' => '0.00', 'unpaid' => '18700.30', 'deliveries' => 2]);
        $this->adminJson('GET', "/delivery/couriers/{$this->rizqim->id}?from=2020-01-01&to=2021-01-01", $this->root)->assertStatus(422);
        // The courier's own page says the same
        $this->fleet($this->rizqimPhone, 'GET', 'earnings')->assertOk()->assertJsonPath('data.total', '18700.30')->assertJsonPath('data.paid', '0.00')->assertJsonPath('data.unpaid', '18700.30');
    }

    public function test_a_zone_opens_with_its_prices(): void
    {
        $zone = $this->zoneId();
        $this->adminJson('PUT', "/delivery/zones/{$zone}/open", $this->root, ['is_open' => true])->assertStatus(422);
        $this->adminJson('POST', "/delivery/zones/{$zone}/tariff", $this->root, ['base_fee' => 12300] + self::PRICES)->assertStatus(422);
        $this->adminJson('POST', "/delivery/zones/{$zone}/tariff", $this->root, self::PRICES)->assertOk()->assertJsonPath('data.zones.0.tariffs.0.courier_share', '85.00');
        $this->adminJson('POST', "/delivery/zones/{$zone}/tariff", $this->root, ['base_fee' => 13000, 'busy_factor' => 1.2, 'busy_hours' => [['from' => '12:00', 'to' => '14:00']]] + self::PRICES)->assertOk();
        // The same numbers again are no new version, whatever order the database gives the keys of the hours back in
        $this->adminJson('POST', "/delivery/zones/{$zone}/tariff", $this->root, ['base_fee' => 13000, 'busy_factor' => 1.2, 'busy_hours' => [['from' => '12:00', 'to' => '14:00']]] + self::PRICES)->assertOk()->assertJsonCount(2, 'data.zones.0.tariffs');
        $this->adminJson('PUT', "/delivery/zones/{$zone}/open", $this->root, ['is_open' => true])->assertOk()->assertJsonPath('data.zones.0.is_open', true);
        $square = ['type' => 'Polygon', 'coordinates' => [[[69.20, 41.28], [69.22, 41.28], [69.22, 41.30], [69.20, 41.30], [69.20, 41.28]]]];
        $this->adminJson('PUT', "/delivery/zones/{$zone}", $this->root, ['name' => 'Chilonzor 2', 'geometry' => $square])->assertOk();
        $read = $this->adminJson('GET', '/delivery/zones', $this->root)->assertOk()->json('data.zones.0');
        $this->assertSame(['Chilonzor 2', null, 'Polygon', [2, 1]], [$read['name'], $read['radius_m'], $read['geometry']['type'], array_column($read['tariffs'], 'version')]);
        $this->assertSame([['from' => '12:00', 'to' => '14:00']], $read['tariffs'][0]['busy_hours']);
        $this->adminJson('PUT', "/delivery/zones/{$zone}/open", $this->root, ['is_open' => false])->assertOk()->assertJsonPath('data.zones.0.is_open', false);
        $this->adminJson('PUT', '/delivery/zones/999/open', $this->root, ['is_open' => false])->assertNotFound();
        $this->assertSame(['fleet_zone.saved', 'fleet_zone.opened', 'fleet_zone.saved', 'fleet_zone.closed'], $this->recorded('fleet_zone.%'));
        $this->assertSame(2, count($this->recorded('fleet_tariff.saved')));
        $this->assertSame([2, 1], [FleetTariff::query()->count(), FleetZone::query()->count()]);
    }

    public function test_today_says_who_works_and_where_the_orders_went(): void
    {
        $delivery = $this->carried($this->taken(), 'picked_up');
        $chained = function (string $provider, ?string $reason, array $more = []) {
            $order = $this->rizqimOrder(OrderStatus::PREPARING);
            \App\Domain\Courier\Models\Delivery::query()->updateOrCreate(['order_id' => $order->id], ['store_id' => $order->store_id, 'state' => 'released', 'current_provider' => $provider, 'provider_reason' => $reason] + $more);
        };
        $chained(DeliveryProvider::STORE, 'nobody');
        $chained(DeliveryProvider::STORE, 'nobody');
        $chained(DeliveryProvider::STORE, 'late');
        $chained(DeliveryProvider::RIZQIM, null);
        // Over before anybody carried them, or not paid (yet): nobody is looked for
        foreach ([OrderStatus::CANCELED, OrderStatus::REJECTED, OrderStatus::REFUNDED] as $over) {
            $this->rizqimOrder(OrderStatus::PREPARING)->forceFill(['status' => $over])->saveQuietly();
        }
        $this->rizqimOrder(OrderStatus::NEW, attributes: ['payment_status' => 'pending']);
        $this->rizqimOrder(OrderStatus::ACCEPTED, attributes: ['payment_status' => 'pending']);
        // Not RIZQIM's to bring, and one of yesterday
        $this->deliveryOrder(OrderStatus::PREPARING);
        $this->rizqimOrder(OrderStatus::PREPARING)->forceFill(['created_at' => now()->subDays(2)])->saveQuietly();

        $today = $this->adminJson('GET', '/delivery/today', $this->root)->assertOk()->json('data');
        $this->assertSame(['orders' => 5, 'courier' => 1, 'restaurant' => 3, 'searching' => 1], $today['counts']);
        $this->assertSame([['nobody', 2], ['late', 1]], array_map(fn (array $row) => [$row['reason'], $row['count']], $today['reasons']));
        $this->assertSame([[$this->rizqim->id, 'carrying']], array_map(fn (array $row) => [$row['id'], $row['state']], $today['couriers']));
        $this->assertSame([[$delivery->order?->uuid, $this->store->name, 'carrying']], array_map(fn (array $row) => [$row['order']['uuid'], $row['restaurant'], $row['state']], $today['deliveries']));
        // Nothing of the customer
        $said = json_encode($today, JSON_UNESCAPED_UNICODE) ?: '';
        foreach ([$this->customer->name, (string) $this->customer->phone, "Qo'ng'iroq"] as $private) {
            $this->assertStringNotContainsString($private, $said);
        }
    }

    public function test_who_may(): void
    {
        $operator = $this->confirmedSession($this->makeMember(PlatformRole::OPERATOR));
        foreach (['/delivery/today', '/delivery/couriers', '/delivery/zones'] as $path) {
            $this->adminJson('GET', $path, $operator)->assertOk();
            $this->adminJson('GET', $path, $this->signIn($this->makeMember(PlatformRole::SALES)))->assertStatus(403);
        }
        $this->adminJson('POST', '/delivery/zones', $operator, self::CIRCLE)->assertStatus(403);
        $this->adminJson('POST', '/delivery/couriers', $operator, ['name' => 'Ali', 'phone' => '901112233'])->assertStatus(403);
        // A change asks for the second factor again
        $this->adminJson('POST', '/delivery/zones', $this->signIn($this->makeMember()), self::CIRCLE)->assertStatus(403)->assertJsonPath('code', 'reauth_required');
        config(['fleet.enabled' => false]);
        $this->adminJson('POST', '/delivery/zones', $this->root, self::CIRCLE)->assertNotFound();
        $this->adminJson('PUT', '/delivery/couriers/1/zone', $operator, ['zone_id' => null])->assertNotFound();
    }
}
