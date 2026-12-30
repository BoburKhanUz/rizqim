<?php

namespace Tests\Feature\Fleet;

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
        $chained('store', 'nobody');
        $chained('store', 'nobody');
        $chained('store', 'late');
        $chained('rizqim', null);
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
