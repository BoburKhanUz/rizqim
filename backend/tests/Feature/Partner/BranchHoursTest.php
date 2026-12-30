<?php

namespace Tests\Feature\Partner;

use App\Domain\Pos\Setup\FormatProfile;
use App\Domain\Pos\Setup\PosModule;
use App\Domain\Pos\Setup\PosSettings;
use App\Models\Branch;
use App\Models\Order;
use App\Models\Store;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\DeliveryZoneFixtures;
use Tests\Feature\Marketplace\MarketplaceFixtures;
use Tests\TestCase;

/**
 * Phase 8, H2-F (docs/PHASE8_PLAN.md 6.8, "Ish vaqti"): a branch with working hours of its own takes customers' orders in
 * them and only in them; one without follows its store's. The checkout, its preview, the delivery quote, the card, the menu,
 * the feed, the lists and the availability say the same, with the read model and without it.
 */
class BranchHoursTest extends TestCase
{
    use DeliveryZoneFixtures;
    use MarketplaceFixtures;
    use PartnerFixtures;
    use RefreshDatabase;

    private const POINT = 'lat=41.3110&lng=69.2400';

    protected function setUp(): void
    {
        parent::setUp();
        $this->at('22:00');
        $this->setUpLifecycleStore();
        $this->partnerApp(true);
        $this->otherBranch->update(['is_active' => false, 'status' => 'inactive']);
        $this->marketProduct($this->marketStore('Qo\'shni osh', 41.3110, 69.2400), 'Osh', '30000');
    }

    /** @return array<string, array{bool}> */
    public static function readModel(): array
    {
        return ['read model' => [true], 'tables' => [false]];
    }

    /** @return array<string, array{string}> */
    public static function types(): array
    {
        return ['pickup' => ['pickup'], 'delivery by radius' => ['delivery'], 'delivery by zones' => ['zone']];
    }

    #[DataProvider('types')]
    public function test_the_checkout_takes_an_order_only_in_the_hours_of_the_branch(string $type): void
    {
        if ($type === 'zone') {
            $this->makeZone([], null, self::CITY_BOX);
        }
        $this->saveHours('09:00', '18:00', openNow: false);
        foreach (['/orders', '/orders/preview'] as $path) {
            $refused = $this->order($type, path: $path)->assertStatus($type === 'zone' ? 422 : 400);
            $this->assertStringContainsString('Filial 09:00–18:00 ishlaydi.', $refused->json('message'), $path);
            $this->assertSame($type === 'zone' ? '09:00–18:00' : null, $refused->json('data.hours'), $path); // the app says it in its own words
        }
        $this->assertSame(0, Order::query()->count());

        $this->at('17:59:59', 1);
        $this->order($type)->assertCreated();
        $this->at('18:00', 1);
        $this->assertGreaterThanOrEqual(400, $this->order($type)->status());
        $this->at('08:59:59', 2);
        $this->assertGreaterThanOrEqual(400, $this->order($type)->status());
        $this->at('09:00', 2);
        $this->order($type)->assertCreated();
        $this->assertSame(2, Order::query()->count());
    }

    #[DataProvider('types')]
    public function test_the_hours_of_the_branch_win_over_the_shorter_ones_of_its_store(string $type): void
    {
        if ($type === 'zone') {
            $this->makeZone([], null, self::CITY_BOX);
        }
        $this->storeHours('09:00', '21:00');
        $this->saveHours('09:00', '23:30', openNow: true);
        $this->order($type)->assertCreated();
        $this->assertStorefront(true);
        $this->saveHours('00:00', '00:00', openNow: true); // the same time twice: round the clock
        $this->at('04:00', 1);
        $this->order($type)->assertCreated();
        $this->assertStorefront(true);
    }

    #[DataProvider('types')]
    public function test_a_branch_without_hours_follows_its_store(string $type): void
    {
        if ($type === 'zone') {
            $this->makeZone([], null, self::CITY_BOX);
        }
        $this->saveHours(null, null, openNow: true);
        $this->order($type)->assertCreated();
        $this->storeHours('09:00', '21:00');
        $this->saveHours(null, null, openNow: false);
        $this->assertSame('Uzr, ushbu restoran hozir yopiq yoki ish vaqtidan tashqari.', $this->order($type)->assertStatus(400)->json('message'), 'the words of before');
        $this->assertStorefront(false, '09:00');
        $this->at('20:59', 1);
        $this->order($type)->assertCreated();
        $this->assertStorefront(true);
    }

    /** A cached card turns with the clock: nothing is written between the readings. */
    #[DataProvider('readModel')]
    public function test_the_storefront_closes_and_opens_at_the_minute_without_a_write(bool $on): void
    {
        $this->withReadModel($on);
        $this->branchHours($this->branch, '09:00', '18:00');
        $this->at('17:59', 1);
        $this->assertStorefront(true);
        $this->at('18:00', 1);
        $this->assertStorefront(false, '09:00');
        $this->at('08:59:59', 2);
        $this->assertStorefront(false, '09:00');
        $this->at('09:00', 2);
        $this->assertStorefront(true);
        // A changed time: from the next request on
        $this->saveHours('10:00', '18:00', openNow: false);
        $this->assertStorefront(false, '10:00');
    }

    #[DataProvider('readModel')]
    public function test_hours_over_midnight(bool $on): void
    {
        $this->withReadModel($on);
        $this->branchHours($this->branch, '18:00', '03:00');
        foreach (['22:00' => true, '02:59' => true, '03:00' => false, '12:00' => false, '18:00' => true] as $time => $open) {
            $this->at($time, 3);
            $this->assertStorefront($open, $open ? null : '18:00');
            $this->assertSame($open ? 201 : 400, $this->order('pickup')->status(), $time);
        }
    }

    #[DataProvider('readModel')]
    public function test_the_hours_are_on_the_clock_of_the_store(bool $on): void
    {
        $this->withReadModel($on);
        $this->branchHours($this->branch, '09:00', '18:00');
        $this->assertStorefront(false, '09:00');
        $this->store->fresh()->update(['timezone' => 'Europe/London']); // 22:00 in Tashkent is 17:00 there
        $this->assertStorefront(true);
        $this->order('pickup')->assertCreated();
        $this->at('23:00');
        $this->assertStorefront(false, '09:00');
        $this->order('pickup')->assertStatus(400);
    }

    #[DataProvider('readModel')]
    public function test_a_store_is_open_while_one_of_its_branches_is(bool $on): void
    {
        $this->withReadModel($on);
        $this->otherBranch->refresh()->update(['is_active' => true, 'status' => 'active', 'latitude' => 41.3200]);
        $this->branchHours($this->branch, '09:00', '18:00');
        $this->branchHours($this->otherBranch, '08:00', '23:00');

        // 22:00: the nearer one is closed, the farther one takes the orders
        $this->assertStorefront(true, null, $this->otherBranch);
        $this->assertSame([$this->branch->id => false, $this->otherBranch->id => true], $this->branchesOpen());
        $this->order('delivery')->assertCreated();
        $this->assertSame($this->otherBranch->id, (int) Order::query()->latest('id')->first()?->branch_id);
        $this->order('pickup')->assertStatus(400);
        $this->order('pickup', branch: $this->otherBranch)->assertCreated();

        // 23:30: both are closed; the earlier opening is the next one
        $this->at('23:30');
        $this->assertStorefront(false, '08:00');
        // 08:30: only the farther one; 10:00: both, the nearer one takes them
        $this->at('08:30', 1);
        $this->assertStorefront(true, null, $this->otherBranch);
        $this->at('10:00', 1);
        $this->assertStorefront(true);
        // A pause takes the branch and its hours out of it
        $this->pauseOf($this->otherBranch);
        $this->at('20:00', 1);
        $this->assertStorefront(false, '09:00');
        $this->assertSame([$this->branch->id => false, $this->otherBranch->id => false], $this->branchesOpen());
    }

    public function test_the_next_opening_is_the_nearest_one_ahead_not_the_earliest_of_the_day(): void
    {
        $this->otherBranch->refresh()->update(['is_active' => true, 'status' => 'active']);
        $this->branchHours($this->branch, '08:00', '11:00');
        $this->branchHours($this->otherBranch, '17:00', '21:00');
        $this->at('12:00', 1);
        $this->assertStorefront(false, '17:00');
        $this->at('21:30', 1);
        $this->assertStorefront(false, '08:00');
    }

    public function test_what_closes_the_whole_store_stands_above_the_hours(): void
    {
        $this->branchHours($this->branch, '00:00', '00:00');
        $this->order('pickup')->assertCreated();
        $this->store->fresh()->update(['is_open' => false]);
        foreach ([true, false] as $on) {
            $this->withReadModel($on);
            // Nobody knows when the owner opens it again
            $this->assertStorefront(false);
        }
        $this->assertSame('Uzr, ushbu restoran hozir yopiq yoki ish vaqtidan tashqari.', $this->order('pickup')->assertStatus(400)->json('message'));
        $this->store->fresh()->update(['is_open' => true, 'status' => 'finance_hold']);
        $this->order('pickup')->assertStatus(400)->assertJsonPath('message', "Restoran hozir buyurtma qabul qilmayapti. Boshqasini tanlang.");
        $this->assertSame(1, Order::query()->count());
    }

    /** A pickup for later is judged at its own time, not at the present one. */
    public function test_a_scheduled_order_is_judged_at_its_own_time(): void
    {
        $settings = PosSettings::withFormat($this->branch->fresh()->pos_settings, FormatProfile::FAST_FOOD, [PosModule::SCHEDULED_PICKUP->value => true], 'fast_food');
        $this->branch->refresh()->update(['pos_settings' => $settings]);
        $this->branchHours($this->branch, '09:00', '18:00');

        // 08:00, the store itself is round the clock
        $this->at('08:00', 1);
        $this->order('pickup')->assertStatus(400);
        $this->order('pickup', at: '10:00', days: 1)->assertCreated();
        foreach (['08:30', '18:00', '21:00'] as $closed) {
            $this->order('pickup', at: $closed, days: 1)->assertStatus(422)->assertJsonValidationErrors(['pickup_at' => 'filial yopiq']);
        }
        $times = array_column($this->read("/stores/{$this->store->id}/branches/{$this->branch->id}/pickup-slots")->assertOk()->json('data.slots'), 'time');
        $this->assertSame(['09:00', '17:45'], [min($times), max($times)]);

        // The store has closed for the day, its branch has not: a time in the hours of the branch is a good one
        $this->storeHours('09:00', '16:00');
        $this->at('17:00', 1);
        $this->order('pickup', at: '17:45', days: 1)->assertCreated();
        // Without hours of its own: the store's, as before, now and then
        $this->branchHours($this->branch, null, null);
        $this->order('pickup', at: '10:00', days: 2)->assertStatus(400);
        $this->at('15:00', 1);
        $this->order('pickup', at: '16:00', days: 1)->assertCreated();
        $this->order('pickup', at: '17:00', days: 1)->assertStatus(422);
    }

    /** "Band, yopilguncha (23:00)": it ends at the closing time, and from then on the hours keep the branch closed. */
    public function test_after_a_pause_until_closing_the_branch_is_closed_until_it_opens(): void
    {
        $this->saveHours('09:00', '23:00', openNow: true);
        $this->as('POST', "/owner/branches/{$this->branch->id}/pause", ['until_close' => true])->assertOk()->assertJsonPath('data.pause.until', '2027-01-15T18:00:00.000Z');
        $this->order('pickup')->assertStatus(400);
        $this->at('23:01');
        $this->app['auth']->forgetGuards();
        $this->artisan('branches:end-pauses')->assertSuccessful();
        $this->assertSame('active', $this->branch->fresh()->status->value);
        $this->order('pickup')->assertStatus(400);
        $this->assertStorefront(false, '09:00');
        $this->at('09:00', 1);
        $this->order('pickup')->assertCreated();
    }

    /** What the owner's screens show of a branch without hours: the store's, by which it works. */
    public function test_the_owner_sees_the_hours_the_branch_works_by(): void
    {
        $hours = fn () => collect($this->as('GET', '/owner/branches')->assertOk()->json('data'))->firstWhere('id', $this->branch->id);
        $this->assertTrue($hours()['working_hours']['all_day'], 'the store is round the clock');
        $this->storeHours('09:00', '21:00');
        $this->assertSame(['open' => '09:00', 'close' => '21:00', 'all_day' => false, 'overnight' => false, 'timezone' => 'Asia/Tashkent'], $hours()['working_hours']);
        $this->assertFalse($hours()['is_open_now']);
        $this->at('20:00', 1);
        $this->assertTrue($hours()['is_open_now']);
        $this->as('POST', "/owner/branches/{$this->branch->id}/pause", ['until_close' => true])->assertOk()->assertJsonPath('data.pause.until', '2027-01-16T16:00:00.000Z');
        $this->as('DELETE', "/owner/branches/{$this->branch->id}/pause")->assertOk();
        // Round the clock, whatever the store's hours are
        $this->saveHours('00:00', '00:00', openNow: true);
        $this->assertTrue($hours()['working_hours']['all_day']);
    }

    public function test_the_menu_availability_says_which_branch_is_open(): void
    {
        $this->otherBranch->refresh()->update(['is_active' => true, 'status' => 'active']);
        $this->branchHours($this->branch, '09:00', '18:00');
        foreach ([true, false] as $on) {
            $this->withReadModel($on);
            foreach (["/catalog/availability?store_id={$this->store->uuid}" => 'data.branches', "/catalog?store_id={$this->store->uuid}" => 'data.availability'] as $uri => $key) {
                $open = array_column($this->read($uri)->assertOk()->json($key), 'is_open', 'branch_id');
                $this->assertSame([$this->branch->id => false, $this->otherBranch->id => true], $open, $uri);
            }
            // A till names its branch: not asked, not told
            $this->assertArrayNotHasKey('is_open', $this->read("/catalog/availability?store_id={$this->store->uuid}&branch_id={$this->branch->id}")->assertOk()->json('data.branches.0'));
        }
    }

    public function test_the_hours_cost_the_lists_no_question_more(): void
    {
        $count = function (string $uri) {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->read($uri)->assertOk();
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };
        foreach (['/stores?' . self::POINT, "/catalog?store_id={$this->store->uuid}", '/catalog?' . self::POINT . '&view=cards', '/stores?fulfilment=pickup&' . self::POINT] as $uri) {
            $this->at('12:00', 1);
            $this->otherBranch->refresh()->update(['is_active' => true, 'status' => 'active']);
            foreach ([$this->branch, $this->otherBranch] as $branch) {
                $this->branchHours($branch, null, null);
            }
            [$cold, $warm] = [$count($uri), $count($uri)];
            $this->branchHours($this->branch, '09:00', '12:00:02');
            $this->branchHours($this->otherBranch, '08:00', '23:00');
            $this->assertLessThanOrEqual($cold, $count($uri), $uri);
            $this->assertLessThanOrEqual($warm, $count($uri), $uri);
            // One closes while the documents are warm: the clock asks for nothing
            $this->at('12:00:03', 1);
            $this->assertLessThanOrEqual($warm, $count($uri), $uri);
        }
    }

    // ---------------------------------------------------------------------------------------------------------------

    /** Every place a customer sees the store, at once. */
    private function assertStorefront(bool $open, ?string $opensAt = null, ?Branch $pickup = null): void
    {
        $listed = collect($this->read('/stores?fulfilment=pickup&' . self::POINT)->assertOk()->json('data'))->pluck('pickup_branch_id', 'id');
        $this->assertSame($open ? ($pickup ?? $this->branch)->id : null, $listed->get($this->store->id), 'the pickup list');
        foreach (['/stores?' . self::POINT, '/stores?for=checkout&' . self::POINT] as $uri) {
            $card = collect($this->read($uri)->assertOk()->json('data'))->firstWhere('id', $this->store->id);
            $this->assertSame([$open, $opensAt], [$card['is_open'], $card['opens_at']], $uri);
            $this->assertSame($open, $card['accepting_orders'] ?? $open, $uri);
            $this->assertArrayNotHasKey('timezone', $card, $uri);
        }
        $page = $this->read("/catalog?store_id={$this->store->uuid}")->assertOk()->json('data.store');
        $this->assertSame([$open, $opensAt], [$page['is_open'], $page['opens_at']], 'the menu');
        $feed = $this->read('/catalog?' . self::POINT)->assertOk()->json('data.products');
        $this->assertSame($open, in_array($this->store->id, array_column($feed, 'store_id'), true), 'the feed');
        foreach ($feed as $product) {
            $this->assertTrue($product['store']['is_open']);
        }
    }

    /** @return array<int, bool> the branches as the store's page and the cart's list have them */
    private function branchesOpen(): array
    {
        $page = array_column($this->read("/catalog?store_id={$this->store->uuid}")->assertOk()->json('data.store.branches'), 'is_open', 'id');
        $cart = array_column(collect($this->read('/stores?for=checkout&' . self::POINT)->assertOk()->json('data'))->firstWhere('id', $this->store->id)['branches'], 'is_open', 'id');
        ksort($page);
        ksort($cart);
        $this->assertSame($page, $cart);

        return $page;
    }

    /** $time on the clock of Tashkent, $day days after 15 January. */
    private function at(string $time, int $day = 0): void
    {
        $this->travelTo($this->moment($time, $day));
    }

    private function moment(string $time, int $day = 0): CarbonImmutable
    {
        return CarbonImmutable::parse('2027-01-15 ' . $time, 'Asia/Tashkent')->addDays($day)->utc();
    }

    /** As the app's page sends it. */
    private function saveHours(?string $open, ?string $close, bool $openNow): void
    {
        $saved = $this->as('PATCH', "/owner/branches/{$this->branch->id}", ['open_time' => $open, 'close_time' => $close])->assertOk();
        $this->assertSame($openNow, $saved->json('data.is_open_now'));
    }

    private function branchHours(Branch $branch, ?string $open, ?string $close): void
    {
        $branch->refresh()->update(['open_time' => $open, 'close_time' => $close]);
    }

    /** As the panel's store settings write it. */
    private function storeHours(string $open, string $close): void
    {
        $store = Store::query()->findOrFail($this->store->id);
        $store->update(['payment_settings' => ['working_hours' => ['open' => $open, 'close' => $close]] + $store->payment_settings]);
    }

    /** @param array<string, mixed> $body */
    private function as(string $method, string $uri, array $body = []): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs($this->owner, 'sanctum')->json($method, "/api/v1{$uri}", $body);
    }

    private function read(string $uri): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs($this->customer, 'sanctum')->getJson("/api/v1{$uri}");
    }

    private function order(string $type, string $path = '/orders', ?Branch $branch = null, ?string $at = null, int $days = 0): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs($this->customer, 'sanctum')->postJson("/api/v1{$path}", [
            'items' => [['variant_id' => $this->variant->uuid, 'quantity' => 1]], 'payment_method' => 'cash', 'store_id' => $this->store->id, 'type' => $type === 'pickup' ? 'pickup' : 'delivery',
            'address' => 'Amir Temur 1', 'latitude' => 41.311081, 'longitude' => 69.240562,
        ] + ($type === 'pickup' ? ['branch_id' => ($branch ?? $this->branch)->id] : []) + ($at !== null ? ['pickup_at' => $this->moment($at, $days)->toIso8601String()] : []));
    }
}
