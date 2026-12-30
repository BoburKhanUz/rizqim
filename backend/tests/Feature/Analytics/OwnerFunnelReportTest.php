<?php

namespace Tests\Feature\Analytics;

use App\Domain\Analytics\AnalyticsEvent as E;
use App\Domain\Analytics\Funnel\FunnelAggregator;
use App\Enums\UserRole;
use App\Models\FunnelDaily;
use App\Models\Product;
use App\Models\Store;
use App\Models\User;
use App\Services\Order\FunnelReportService;
use App\Services\Order\SalesInsightsExport;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Feature\AccessFixtures;
use Tests\TestCase;

/**
 * T4 step 16 (T4 design 2, 5, 8; owner decision Q2): GET /owner/reports/funnel and /menu-conversion and their files.
 * The store sees whole, finished ISO weeks only, and a week only when at least analytics.min_group (5) different
 * customers visited it; a week below it is `shown: false` with nulls and adds nothing to the steps, to the menu
 * conversion or to a file. A running week is never shown, nor a row counted before its week ended (no two answers can
 * be subtracted to get at a day). Store-wide (a branch-bound caller: 403 store_wide_report), the store's own rows
 * only, counts only.
 */
class OwnerFunnelReportTest extends TestCase
{
    use AccessFixtures;
    use FunnelFixtures;
    use RefreshDatabase;

    private Store $otherStore;

    private User $otherOwner;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-06-24 08:00:00');
        $this->setUpLifecycleStore();
        $this->otherStore = $this->makeStore('Boshqa Oshxona');
        $this->otherOwner = $this->makeStaff(UserRole::OWNER, null, $this->otherStore);
        config(['analytics.enabled' => true]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /**
     * @param  array<string, mixed>  $query
     */
    private function api(User $user, string $path, array $query = []): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs($user, 'sanctum')->json('GET', '/api/v1/owner/reports/' . $path, $query);
    }

    /** Three weeks of the store: 01.06 with 5 customers, 08.06 with 4, 15.06 with 9; and rows that are not its own */
    private function seedWeeks(): void
    {
        $this->weekRow($this->store, '2026-06-01', 5, ['sessions' => 10, 'add_to_cart_sessions' => 6, 'checkout_sessions' => 4, 'order_sessions' => 3, 'confirmed_sessions' => 2, 'delivered_sessions' => 2, 'orders_without_session' => 1]);
        $this->weekRow($this->store, '2026-06-08', 4, ['sessions' => 7, 'add_to_cart_sessions' => 7, 'checkout_sessions' => 7, 'order_sessions' => 7, 'confirmed_sessions' => 7, 'delivered_sessions' => 7, 'orders_without_session' => 7]);
        $this->weekRow($this->store, '2026-06-15', 9, ['sessions' => 30, 'add_to_cart_sessions' => 14, 'checkout_sessions' => 8, 'order_sessions' => 6, 'confirmed_sessions' => 6, 'delivered_sessions' => 5, 'orders_without_session' => 0]);
        // Another store's week, the platform's day row and this store's own day row: never part of the answer
        $this->weekRow($this->otherStore, '2026-06-01', 50, ['sessions' => 1000, 'add_to_cart_sessions' => 900]);
        DB::table('analytics_funnel_daily')->insert(['date' => '2026-06-01', 'grain' => 1, 'store_id' => 0, 'platform' => 0, 'campaign_id' => -1, 'sessions' => 5000, 'users' => 4000, 'computed_at' => now()]);
        DB::table('analytics_funnel_daily')->insert(['date' => '2026-06-01', 'grain' => 1, 'store_id' => $this->store->id, 'platform' => 0, 'campaign_id' => -1, 'sessions' => 3, 'users' => 1, 'add_to_cart_sessions' => 3, 'computed_at' => now()]);
    }

    public function test_a_week_below_the_minimum_group_is_hidden_and_left_out_of_the_steps(): void
    {
        $this->seedWeeks();

        $data = $this->api($this->owner, 'funnel', ['from' => '2026-06-01', 'to' => '2026-06-21'])->assertOk()->json('data');

        $this->assertSame(['from' => '2026-06-01', 'to' => '2026-06-21', 'weeks' => 3, 'timezone' => 'Asia/Tashkent'], $data['period']);
        $this->assertSame([true, '2026-06-01', 5, 1], [$data['collecting'], $data['data_since'], $data['min_group'], $data['suppressed_weeks']]);
        $this->assertSame([
            ['week_start' => '2026-06-01', 'shown' => true, 'reason' => null, 'sessions' => 10, 'add_to_cart_sessions' => 6, 'checkout_sessions' => 4, 'order_sessions' => 3, 'confirmed_sessions' => 2, 'delivered_sessions' => 2, 'orders_without_session' => 1],
            ['week_start' => '2026-06-08', 'shown' => false, 'reason' => 'below_minimum', 'sessions' => null, 'add_to_cart_sessions' => null, 'checkout_sessions' => null, 'order_sessions' => null, 'confirmed_sessions' => null, 'delivered_sessions' => null, 'orders_without_session' => null],
            ['week_start' => '2026-06-15', 'shown' => true, 'reason' => null, 'sessions' => 30, 'add_to_cart_sessions' => 14, 'checkout_sessions' => 8, 'order_sessions' => 6, 'confirmed_sessions' => 6, 'delivered_sessions' => 5, 'orders_without_session' => 0],
        ], $data['weeks']);
        // The steps are the two weeks shown, nothing of the week with 4 customers
        $this->assertSame([
            ['step' => 'store_view', 'sessions' => 40, 'of_previous' => null, 'of_first' => '100.0'],
            ['step' => 'add_to_cart', 'sessions' => 20, 'of_previous' => '50.0', 'of_first' => '50.0'],
            ['step' => 'checkout_start', 'sessions' => 12, 'of_previous' => '60.0', 'of_first' => '30.0'],
            ['step' => 'order_placed', 'sessions' => 9, 'of_previous' => '75.0', 'of_first' => '22.5'],
            ['step' => 'confirmed', 'sessions' => 8, 'of_previous' => '88.9', 'of_first' => '20.0'],
            ['step' => 'delivered', 'sessions' => 7, 'of_previous' => '87.5', 'of_first' => '17.5'],
        ], $data['steps']);
        // Neither the count of customers nor a store_view column a difference could be taken from
        $this->assertStringNotContainsString('users', json_encode($data));
    }

    public function test_exactly_the_minimum_is_shown_and_one_less_is_not(): void
    {
        $this->weekRow($this->store, '2026-06-01', 5);
        $this->weekRow($this->store, '2026-06-08', 4);
        config(['analytics.min_group' => 5]);

        $weeks = $this->api($this->owner, 'funnel', ['from' => '2026-06-01', 'to' => '2026-06-14'])->assertOk()->json('data.weeks');
        $this->assertSame([true, false], array_column($weeks, 'shown'));

        // Only the week below the minimum asked for: no number; `data_since` is the store's first shown week whatever
        // was asked
        $data = $this->api($this->owner, 'funnel', ['from' => '2026-06-08', 'to' => '2026-06-14'])->assertOk()->json('data');
        $this->assertSame(['2026-06-01', 1, [0, 0, 0, 0, 0, 0]], [$data['data_since'], $data['suppressed_weeks'], array_column($data['steps'], 'sessions')]);
        $this->assertSame([null, null], [$data['steps'][1]['of_previous'], $data['steps'][1]['of_first']]);
        $this->assertSame('2026-06-01', $this->api($this->owner, 'menu-conversion', ['from' => '2026-06-08', 'to' => '2026-06-14'])->assertOk()->json('data.data_since'));
        $this->assertSame('2026-06-01', $this->api($this->owner, 'funnel', ['from' => '2026-01-05', 'to' => '2026-01-11'])->assertOk()->json('data.data_since'));
        // A store with no shown week at all (its only week has 4 customers): null
        $this->weekRow($this->otherStore, '2026-06-01', 4);
        $this->assertNull($this->api($this->otherOwner, 'funnel', ['from' => '2026-06-01', 'to' => '2026-06-14'])->assertOk()->json('data.data_since'));
    }

    public function test_a_running_week_is_never_shown_whatever_is_stored(): void
    {
        $this->weekRow($this->store, '2026-06-15', 9, ['sessions' => 30]);
        // Rows of the running week 22.06 .. 28.06, as a run on Tuesday and a later one on Wednesday would have left
        // them (the aggregator writes none: FunnelAggregatorTest; the reader does not rely on that)
        $ask = fn () => $this->api($this->owner, 'funnel', ['from' => '2026-06-15', 'to' => '2026-06-24'])->assertOk()->json('data');
        $menu = fn () => $this->api($this->owner, 'menu-conversion', ['from' => '2026-06-15', 'to' => '2026-06-24'])->assertOk()->json('data');
        $none = $ask();

        Carbon::setTestNow('2026-06-23 08:00:00');
        $this->weekRow($this->store, '2026-06-22', 6, ['sessions' => 8]);
        $this->productRow($this->store, '2026-06-22', $this->product->id, 6, 2, '1.000');
        [$tuesday, $tuesdayMenu] = [$ask(), $menu()];
        Carbon::setTestNow('2026-06-24 08:00:00');
        DB::table('analytics_funnel_daily')->where('date', '2026-06-22')->update(['sessions' => 15, 'users' => 11, 'computed_at' => now()]);
        $this->productRow($this->store, '2026-06-23', $this->product->id, 7, 5, '2.000');
        [$wednesday, $wednesdayMenu] = [$ask(), $menu()];

        // Tuesday's answer, Wednesday's and the answer with nothing stored are one and the same: nothing to subtract
        $this->assertSame($none, $tuesday);
        $this->assertSame($tuesday, $wednesday);
        $this->assertSame($tuesdayMenu, $wednesdayMenu);
        $this->assertSame([], $wednesdayMenu['products']);
        $this->assertSame(['week_start' => '2026-06-22', 'shown' => false, 'reason' => 'not_finished', 'sessions' => null], array_slice($wednesday['weeks'][1], 0, 4));
        $this->assertSame([30, 1], [$wednesday['steps'][0]['sessions'], $wednesday['suppressed_weeks']]);
        $this->assertStringNotContainsString('15', json_encode($wednesday['weeks'][1]));

        // Not even a row stamped after the week's end (a clock that ran ahead, a row written by hand): the calendar decides
        DB::table('analytics_funnel_daily')->where('date', '2026-06-22')->update(['computed_at' => '2026-06-29 00:00:00']);
        $this->assertSame($wednesday, $ask());
        $this->assertSame($wednesdayMenu, $menu());
        DB::table('analytics_funnel_daily')->where('date', '2026-06-22')->update(['computed_at' => '2026-06-24 08:00:00']);

        // The file: the running week is a notice, no number
        $csv = $this->api($this->owner, 'export', ['report' => 'funnel', 'from' => '2026-06-15', 'to' => '2026-06-24'])->assertOk()->streamedContent();
        $this->assertStringContainsString('2026-06-22,"' . SalesInsightsExport::UNFINISHED_WEEK . '"', $csv);
        $this->assertStringNotContainsString('2026-06-22,15', $csv);

        // Sunday 28.06 23:59:59 in Tashkent: still running. Monday 00:00: ended, but the row was counted before the end
        foreach (['2026-06-28 18:59:59' => 'not_finished', '2026-06-28 19:00:00' => 'below_minimum'] as $now => $reason) {
            Carbon::setTestNow($now);
            $this->assertSame([false, $reason], [$ask()['weeks'][1]['shown'], $ask()['weeks'][1]['reason']], $now);
        }
    }

    public function test_a_row_counted_before_its_week_ended_is_not_shown(): void
    {
        // The week 15.06 .. 21.06 ended on Monday 22.06 00:00 in Tashkent (21.06 19:00 UTC)
        $this->weekRow($this->store, '2026-06-15', 9, ['sessions' => 30]);
        $this->productRow($this->store, '2026-06-16', $this->product->id, 8, 3, '2.000');
        $at = function (string $computedAt): array {
            DB::table('analytics_funnel_daily')->where('date', '2026-06-15')->update(['computed_at' => $computedAt]);
            $funnel = $this->api($this->owner, 'funnel', ['from' => '2026-06-15', 'to' => '2026-06-21'])->assertOk()->json('data');
            $menu = $this->api($this->owner, 'menu-conversion', ['from' => '2026-06-15', 'to' => '2026-06-21'])->assertOk()->json('data');

            return [$funnel['weeks'][0]['shown'], $funnel['weeks'][0]['reason'], $funnel['steps'][0]['sessions'], $funnel['data_since'], count($menu['products'])];
        };

        // The gap after Sunday midnight: it is Monday 00:10, the last count is Sunday 23:52 (six days and 23:52 of the
        // week: showing it, and the whole week after 00:37, would give away the last eight minutes)
        Carbon::setTestNow('2026-06-21 19:10:00');
        $this->assertSame([false, 'below_minimum', 0, null, 0], $at('2026-06-21 18:52:00'));
        $this->assertSame([false, 'below_minimum', 0, null, 0], $at('2026-06-21 18:59:59'));
        // The night run at 00:37 counts the whole week: shown from then on
        Carbon::setTestNow('2026-06-21 19:38:00');
        $this->assertSame([true, null, 30, '2026-06-15', 1], $at('2026-06-21 19:37:02'));
        $this->assertSame([true, null, 30, '2026-06-15', 1], $at('2026-06-21 19:00:00'));
        // Days later an early row is still not shown
        Carbon::setTestNow('2026-06-24 08:00:00');
        $this->assertSame([false, 'below_minimum', 0, null, 0], $at('2026-06-17 08:00:00'));
    }

    public function test_the_week_ends_in_the_stores_own_time_zone(): void
    {
        DB::table('stores')->where('id', $this->store->id)->update(['timezone' => 'Asia/Tokyo']);
        $this->weekRow($this->store, '2026-06-15', 9, ['sessions' => 30]);
        // Tokyo's week ends on 21.06 15:00 UTC, four hours before Tashkent's
        DB::table('analytics_funnel_daily')->where('date', '2026-06-15')->update(['computed_at' => '2026-06-21 15:00:00']);
        $shown = fn () => $this->api($this->owner, 'funnel', ['from' => '2026-06-15', 'to' => '2026-06-21'])->assertOk()->json('data.weeks.0.reason');

        Carbon::setTestNow('2026-06-21 14:59:59');
        $this->assertSame('not_finished', $shown());
        Carbon::setTestNow('2026-06-21 15:00:00');
        $this->assertNull($shown());
        DB::table('analytics_funnel_daily')->where('date', '2026-06-15')->update(['computed_at' => '2026-06-21 14:59:59']);
        $this->assertSame('below_minimum', $shown());
    }

    public function test_what_the_night_job_counts_is_what_the_store_is_shown(): void
    {
        // Five customers on Wednesday 17.06, one of them with four sessions; counted on Monday night
        $customers = [$this->customer, $this->makeCustomer(), $this->makeCustomer(), $this->makeCustomer(), $this->makeCustomer()];
        foreach ($customers as $i => $customer) {
            for ($n = 0; $n < ($i === 0 ? 4 : 1); $n++) {
                $this->visit($customer, $this->store, $i < 2 ? [E::STORE_VIEW, E::PRODUCT_VIEW, E::ADD_TO_CART] : [E::STORE_VIEW, E::PRODUCT_VIEW], '2026-06-17 07:00:00');
            }
        }
        $ask = fn () => $this->api($this->owner, 'funnel', ['from' => '2026-06-15', 'to' => '2026-06-21'])->assertOk()->json('data');

        // During the week the job writes nothing for it and the store is shown nothing
        Carbon::setTestNow('2026-06-18 19:37:00');
        app(FunnelAggregator::class)->day('2026-06-17');
        app(FunnelAggregator::class)->week('2026-06-17');
        $this->assertSame([false, 'not_finished'], [$ask()['weeks'][0]['shown'], $ask()['weeks'][0]['reason']]);
        $this->assertSame([], $this->api($this->owner, 'menu-conversion', ['from' => '2026-06-15', 'to' => '2026-06-21'])->assertOk()->json('data.products'));

        Carbon::setTestNow('2026-06-21 19:37:00');
        app(FunnelAggregator::class)->week('2026-06-17');
        $data = $ask();
        // 3 (of 4) + 4 sessions; 3 + 1 carts
        $this->assertSame([true, 7, 4], [$data['weeks'][0]['shown'], $data['weeks'][0]['sessions'], $data['weeks'][0]['add_to_cart_sessions']]);
        $menu = $this->api($this->owner, 'menu-conversion', ['from' => '2026-06-15', 'to' => '2026-06-21'])->assertOk()->json('data.products');
        $this->assertSame([[$this->product->id, 8, 5]], array_map(fn (array $row) => [$row['product_id'], $row['view_sessions'], $row['add_to_cart_sessions']], $menu));
    }

    public function test_a_dish_with_fewer_than_two_viewing_sessions_is_left_out_of_the_menu_conversion(): void
    {
        $this->seedWeeks();
        $dish = fn (string $name) => Product::create(['store_id' => $this->store->id, 'category_id' => $this->product->category_id, 'name' => $name, 'slug' => Str::slug($name) . '-' . Str::random(5), 'status' => 'active']);
        [$once, $twice, $never] = [$dish('Bir marta'), $dish('Ikki kun'), $dish('Varaqsiz')];
        $this->productRow($this->store, '2026-06-01', $this->product->id, 2, 1, '1.000');
        // One viewing session is one customer's glance: not listed, even with a cart and a sale
        $this->productRow($this->store, '2026-06-02', $once->id, 1, 1, '1.000');
        // One a day on two days of the weeks shown: two in the answer
        $this->productRow($this->store, '2026-06-02', $twice->id, 1, 0, '0.000');
        $this->productRow($this->store, '2026-06-16', $twice->id, 1, 0, '0.000');
        // Two, but one of them in the hidden week
        $this->productRow($this->store, '2026-06-08', $once->id, 1, 0, '0.000');
        $this->productRow($this->store, '2026-06-03', $never->id, 0, 9, '9.000');
        $this->assertSame(2, FunnelReportService::MENU_MIN_VIEWS);

        $response = $this->api($this->owner, 'menu-conversion', ['from' => '2026-06-01', 'to' => '2026-06-21'])->assertOk();

        $this->assertSame([[$this->product->id, 2], [$twice->id, 2]], array_map(fn (array $row) => [$row['product_id'], $row['view_sessions']], $response->json('data.products')));
        $this->assertStringNotContainsString('Bir marta', $response->getContent());
        $csv = $this->api($this->owner, 'export', ['report' => 'menu_conversion', 'from' => '2026-06-01', 'to' => '2026-06-21'])->assertOk()->streamedContent();
        $this->assertStringNotContainsString('Bir marta', $csv);
        $this->assertStringNotContainsString('Varaqsiz', $csv);
    }

    public function test_a_single_day_is_widened_to_its_whole_week(): void
    {
        $this->seedWeeks();

        // Wednesday 17.06 alone: the answer is the whole week 15.06 .. 21.06, so no part of a week can be asked for
        $day = $this->api($this->owner, 'funnel', ['from' => '2026-06-17', 'to' => '2026-06-17'])->assertOk()->json('data');
        $week = $this->api($this->owner, 'funnel', ['from' => '2026-06-15', 'to' => '2026-06-21'])->assertOk()->json('data');

        $this->assertSame(['from' => '2026-06-15', 'to' => '2026-06-21', 'weeks' => 1, 'timezone' => 'Asia/Tashkent'], $day['period']);
        $this->assertSame($week, $day);
        $this->assertSame(30, $day['steps'][0]['sessions']);

        // Sunday to Monday touches two weeks: both whole
        $two = $this->api($this->owner, 'menu-conversion', ['from' => '2026-06-07', 'to' => '2026-06-08'])->assertOk()->json('data.period');
        $this->assertSame(['from' => '2026-06-01', 'to' => '2026-06-14', 'weeks' => 2, 'timezone' => 'Asia/Tashkent'], $two);
    }

    public function test_menu_conversion_adds_up_only_the_days_of_the_weeks_shown(): void
    {
        $this->seedWeeks();
        $lavash = Product::create(['store_id' => $this->store->id, 'category_id' => $this->product->category_id, 'name' => 'Lavash', 'slug' => 'lavash-' . Str::random(5), 'status' => 'active']);
        $gone = Product::create(['store_id' => $this->store->id, 'category_id' => $this->product->category_id, 'name' => 'Eski taom', 'slug' => 'eski-' . Str::random(5), 'status' => 'active']);
        $gone->delete();
        $theirs = Product::create(['store_id' => $this->otherStore->id, 'category_id' => $this->product->category_id, 'name' => 'ZZB-ularning-taomi', 'slug' => 'ular-' . Str::random(5), 'status' => 'active']);
        // Shown weeks (01.06, 15.06)
        $this->productRow($this->store, '2026-06-01', $this->product->id, 10, 4, '3.000');
        $this->productRow($this->store, '2026-06-07', $this->product->id, 5, 1, '1.500');
        $this->productRow($this->store, '2026-06-16', $this->product->id, 5, 5, '2.000');
        $this->productRow($this->store, '2026-06-16', $lavash->id, 0, 6, '4.000');
        $this->productRow($this->store, '2026-06-21', $gone->id, 30, 3, '0.000');
        // The hidden week (08.06 .. 14.06): its days add nothing
        $this->productRow($this->store, '2026-06-08', $this->product->id, 100, 100, '100.000');
        $this->productRow($this->store, '2026-06-14', $lavash->id, 100, 100, '100.000');
        // Another store's row, and a row of this store that names another store's product (the job never writes one)
        $this->productRow($this->otherStore, '2026-06-01', $theirs->id, 999, 999, '999.000');
        $this->productRow($this->store, '2026-06-02', $theirs->id, 2, 0, '0.000');

        $response = $this->api($this->owner, 'menu-conversion', ['from' => '2026-06-03', 'to' => '2026-06-18'])->assertOk();

        $data = $response->json('data');
        $this->assertSame(['from' => '2026-06-01', 'to' => '2026-06-21', 'weeks' => 3, 'timezone' => 'Asia/Tashkent'], $data['period']);
        $this->assertSame([true, '2026-06-01', 5, 1], [$data['collecting'], $data['data_since'], $data['min_group'], $data['suppressed_weeks']]);
        $this->assertSame([
            ['product_id' => $gone->id, 'name' => "O'chirilgan taom", 'view_sessions' => 30, 'add_to_cart_sessions' => 3, 'ordered_quantity' => 0, 'cart_rate' => '10.0'],
            ['product_id' => $this->product->id, 'name' => 'Cheeseburger', 'view_sessions' => 20, 'add_to_cart_sessions' => 10, 'ordered_quantity' => 6.5, 'cart_rate' => '50.0'],
            // Another store's product id in this store's row: its name is never read
            ['product_id' => $theirs->id, 'name' => "O'chirilgan taom", 'view_sessions' => 2, 'add_to_cart_sessions' => 0, 'ordered_quantity' => 0, 'cart_rate' => '0.0'],
            // The lavash (no viewing session in the weeks shown) is left out
        ], $data['products']);
        $this->assertStringNotContainsString('ZZB', $response->getContent());

        $top = $this->api($this->owner, 'menu-conversion', ['from' => '2026-06-03', 'to' => '2026-06-18', 'limit' => 2])->assertOk()->json('data.products');
        $this->assertSame([$gone->id, $this->product->id], array_column($top, 'product_id'));

        // Only the hidden week asked for: no product at all
        $hidden = $this->api($this->owner, 'menu-conversion', ['from' => '2026-06-08', 'to' => '2026-06-14'])->assertOk()->json('data');
        $this->assertSame([[], 1, '2026-06-01'], [$hidden['products'], $hidden['suppressed_weeks'], $hidden['data_since']]);
    }

    public function test_each_store_reads_its_own_weeks_only(): void
    {
        $this->seedWeeks();

        $theirs = $this->api($this->otherOwner, 'funnel', ['from' => '2026-06-01', 'to' => '2026-06-21'])->assertOk()->json('data');

        $this->assertSame([true, false, false], array_column($theirs['weeks'], 'shown'));
        $this->assertSame([1000, 900], [$theirs['steps'][0]['sessions'], $theirs['steps'][1]['sessions']]);
        $mine = $this->api($this->owner, 'funnel', ['from' => '2026-06-01', 'to' => '2026-06-07'])->assertOk()->json('data');
        $this->assertSame(10, $mine['steps'][0]['sessions'], 'neither the other store\'s 1000 nor the platform\'s 5000 nor the day row\'s 3');
    }

    public function test_a_branch_bound_caller_and_a_caller_without_reports_are_refused(): void
    {
        $this->seedWeeks();
        $period = ['from' => '2026-06-01', 'to' => '2026-06-21'];
        $storeWideManager = $this->makeStaff(UserRole::MANAGER);
        $cashier = $this->makeStaff(UserRole::CASHIER, $this->branch);

        foreach (['funnel' => [], 'menu-conversion' => [], 'export' => ['report' => 'funnel'], 'export ' => ['report' => 'menu_conversion', 'format' => 'xlsx']] as $path => $extra) {
            $path = trim($path);
            $this->api($this->manager, $path, $period + $extra)->assertStatus(403)->assertJsonPath('data.reason', 'store_wide_report');
            // A branch named in the request does not help
            $this->api($this->manager, $path, $period + $extra + ['branch_id' => $this->branch->id])->assertStatus(403)->assertJsonPath('data.reason', 'store_wide_report');
            $this->api($cashier, $path, $period + $extra)->assertStatus(403);
            $this->api($storeWideManager, $path, $period + $extra)->assertOk();
        }
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/owner/reports/funnel?from=2026-06-01&to=2026-06-21')->assertStatus(401);
    }

    public function test_the_period_is_validated(): void
    {
        $this->api($this->owner, 'funnel')->assertStatus(422)->assertJsonValidationErrors(['from', 'to']);
        $this->api($this->owner, 'funnel', ['from' => '2026-06-10', 'to' => '2026-06-01'])->assertStatus(422)->assertJsonValidationErrors(['to']);
        $this->api($this->owner, 'funnel', ['from' => '10.06.2026', 'to' => '2026-06-11'])->assertStatus(422)->assertJsonValidationErrors(['from']);
        // 53 whole weeks are the most: 366 days from a Sunday to a Monday touch 54
        $this->api($this->owner, 'funnel', ['from' => '2025-06-22', 'to' => '2026-06-22'])->assertStatus(422)->assertJsonValidationErrors(['to']);
        $this->api($this->owner, 'funnel', ['from' => '2025-06-23', 'to' => '2026-06-21'])->assertOk()->assertJsonPath('data.period.weeks', 52);
        $this->api($this->owner, 'funnel', ['from' => '2025-06-22', 'to' => '2026-06-21'])->assertOk()->assertJsonPath('data.period.weeks', 53);
        $this->api($this->owner, 'funnel', ['from' => '2025-06-21', 'to' => '2026-06-22'])->assertStatus(422);
        $this->api($this->owner, 'menu-conversion', ['from' => '2026-06-01', 'to' => '2026-06-07', 'limit' => 101])->assertStatus(422)->assertJsonValidationErrors(['limit']);
        $this->api($this->owner, 'menu-conversion', ['from' => '2026-06-01', 'to' => '2026-06-07', 'limit' => 0])->assertStatus(422);
    }

    public function test_switched_off_the_answer_has_the_same_shape_and_no_rollup_is_read(): void
    {
        $this->seedWeeks();
        $this->productRow($this->store, '2026-06-01', $this->product->id, 10, 4, '3.000');
        config(['analytics.enabled' => false]);
        $rollupReads = 0;
        DB::listen(function (QueryExecuted $query) use (&$rollupReads) {
            $rollupReads += preg_match('/analytics_(funnel|product)_daily/', $query->sql);
        });

        $funnel = $this->api($this->owner, 'funnel', ['from' => '2026-06-01', 'to' => '2026-06-21'])->assertOk()->json('data');
        $menu = $this->api($this->owner, 'menu-conversion', ['from' => '2026-06-01', 'to' => '2026-06-21'])->assertOk()->json('data');

        $this->assertSame(0, $rollupReads);
        $this->assertSame([false, null, 5, 3], [$funnel['collecting'], $funnel['data_since'], $funnel['min_group'], $funnel['suppressed_weeks']]);
        $this->assertSame([0, 0, 0, 0, 0, 0], array_column($funnel['steps'], 'sessions'));
        $this->assertSame([false, false, false], array_column($funnel['weeks'], 'shown'));
        $this->assertSame([false, null, [], 3], [$menu['collecting'], $menu['data_since'], $menu['products'], $menu['suppressed_weeks']]);
    }

    public function test_the_files_hold_the_same_figures_and_nothing_of_a_hidden_week(): void
    {
        $this->seedWeeks();
        $this->productRow($this->store, '2026-06-01', $this->product->id, 10, 4, '3.500');
        $this->productRow($this->store, '2026-06-08', $this->product->id, 777, 777, '777.000');

        $response = $this->api($this->owner, 'export', ['report' => 'funnel', 'from' => '2026-06-03', 'to' => '2026-06-18']);
        $response->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8');
        $this->assertStringContainsString('rizqim_funnel_20260601_20260621.csv', (string) $response->headers->get('content-disposition'));
        $csv = $response->streamedContent();
        $lines = array_map(fn (string $line) => str_getcsv($line, ',', '"', ''), array_values(array_filter(explode("\n", substr($csv, 3)))));
        $this->assertSame("Buyurtmagacha yo'l (Mini App'ga kirishlar): 2026-06-01 — 2026-06-21 · Asia/Tashkent · faqat tugagan va kamida 5 mijoz kirgan haftalar, 1 ta hafta ko'rsatilmadi", $lines[0][0]);
        $this->assertSame(['Qadam', 'Kirishlar', 'Oldingi qadamdan (%)', 'Birinchi qadamdan (%)'], $lines[1]);
        $this->assertSame(["Restoran ko'rildi", '40', '', '100'], $lines[2]);
        $this->assertSame(["Savatga qo'shildi", '20', '50', '50'], $lines[3]);
        $this->assertSame(['Yetkazilgan', '7', '87.5', '17.5'], $lines[7]);
        $this->assertSame(['Haftalar'], $lines[8]);
        $this->assertSame(['2026-06-01', '10', '6', '4', '3', '2', '2', '1'], $lines[10]);
        $this->assertSame(['2026-06-08', SalesInsightsExport::SUPPRESSED_WEEK, '', '', '', '', '', ''], $lines[11]);
        $this->assertSame(['2026-06-15', '30', '14', '8', '6', '6', '5', '0'], $lines[12]);
        // 7 is every count of the hidden week
        $this->assertSame(0, preg_match('/(^|,)7(,|$)/m', implode("\n", array_map(fn (array $line) => implode(',', $line), array_slice($lines, 8)))));

        $menu = $this->api($this->owner, 'export', ['report' => 'menu_conversion', 'from' => '2026-06-01', 'to' => '2026-06-21'])->assertOk()->streamedContent();
        $this->assertStringContainsString("Cheeseburger,10,4,3.5,40\n", $menu);
        $this->assertStringNotContainsString('777', $menu);

        foreach (['funnel', 'menu_conversion'] as $report) {
            $xlsx = $this->api($this->owner, 'export', ['report' => $report, 'from' => '2026-06-01', 'to' => '2026-06-21', 'format' => 'xlsx'])->assertOk();
            $xlsx->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            $zip = new \ZipArchive();
            $this->assertTrue($zip->open($xlsx->baseResponse->getFile()->getPathname()));
            $text = '';
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $text .= $zip->getFromIndex($i);
            }
            $zip->close();
            $this->assertStringNotContainsString('777', $text, "{$report}.xlsx");
            $this->assertStringContainsString($report === 'funnel' ? 'kam tashrif' : 'Cheeseburger', $text);
        }
        $this->api($this->owner, 'export', ['report' => 'funnel', 'from' => '2025-06-22', 'to' => '2026-06-22'])->assertStatus(422);
    }

    public function test_no_answer_or_file_names_a_person(): void
    {
        $this->seedWeeks();
        $this->productRow($this->store, '2026-06-01', $this->product->id, 10, 4, '3.000');
        $period = ['from' => '2026-06-01', 'to' => '2026-06-21'];
        $bodies = [
            $this->api($this->owner, 'funnel', $period)->assertOk()->getContent(),
            $this->api($this->owner, 'menu-conversion', $period)->assertOk()->getContent(),
            $this->api($this->owner, 'export', $period + ['report' => 'funnel'])->assertOk()->streamedContent(),
            $this->api($this->owner, 'export', $period + ['report' => 'menu_conversion'])->assertOk()->streamedContent(),
        ];

        foreach ($bodies as $body) {
            $this->assertDoesNotMatchRegularExpression('/\+?998\d{9}/', $body);
            $this->assertDoesNotMatchRegularExpression('/(?<![\d.])\d{9}(?!\d)/', $body, 'no unmasked 9-digit run');
            foreach (['user_id', 'telegram_id', 'address', 'phone', 'email', 'session_id', '"users"'] as $key) {
                $this->assertStringNotContainsString($key, $body);
            }
        }
    }

    public function test_the_reads_name_the_store_and_only_week_rows_at_or_above_the_minimum(): void
    {
        $this->seedWeeks();
        $queries = [];
        DB::listen(function (QueryExecuted $query) use (&$queries) {
            if (str_contains($query->sql, 'analytics_')) {
                $queries[] = $query->sql;
            }
        });

        $this->api($this->owner, 'funnel', ['from' => '2026-06-01', 'to' => '2026-06-21'])->assertOk();
        $this->api($this->owner, 'menu-conversion', ['from' => '2026-06-01', 'to' => '2026-06-21'])->assertOk();

        $this->assertNotEmpty($queries);
        foreach ($queries as $sql) {
            $this->assertDoesNotMatchRegularExpression('/analytics_events/', $sql, 'a request never reads raw events');
            $this->assertMatchesRegularExpression('/"analytics_(funnel|product)_daily"\."store_id" = \?/', $sql);
            if (str_contains($sql, 'analytics_funnel_daily')) {
                $this->assertStringContainsString('"grain" = ?', $sql);
                $this->assertStringContainsString('"users" >= ?', $sql, 'a week below the minimum never leaves the database');
            }
        }
        $this->assertSame(FunnelDaily::GRAIN_WEEK, 2);
    }
}
