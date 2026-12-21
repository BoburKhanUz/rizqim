<?php

namespace Tests\Feature\Analytics;

use App\Domain\Analytics\AnalyticsEvent as E;
use App\Domain\Analytics\AnalyticsPlatform;
use App\Domain\Analytics\EventIngestor;
use App\Domain\Analytics\Funnel\FunnelAggregator;
use App\Enums\OrderChannel;
use App\Enums\OrderStatus;
use App\Enums\PlatformRole;
use App\Enums\UserRole;
use App\Jobs\AggregateFunnelJob;
use App\Models\Campaign;
use App\Models\FunnelDaily;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantRls;
use Illuminate\Bus\UniqueLock;
use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\AccessFixtures;
use Tests\Feature\Tenancy\TenantRlsPolicyTest;
use Tests\TestCase;

/**
 * T4 step 16 (T4 design 4, 8): App\Domain\Analytics\Funnel\FunnelAggregator counts a local day (platform rows,
 * product rows) and an ended ISO week (store week rows) from analytics_events. Sessions are (user, session) and do a
 * step once; the steps are cumulative; the ids an app sent are checked against the real stores and products; the last
 * steps come from the orders; a run is idempotent, written with the query builder under an advisory lock, and does
 * nothing while off. A running week is never written, a final day or week is never rewritten (erasure), a window
 * older than the events kept is refused, one customer adds at most three sessions to a store's week.
 */
class FunnelAggregatorTest extends TestCase
{
    use AccessFixtures;
    use FunnelFixtures;
    use RefreshDatabase;

    /** 10.06.2026 12:00 in Tashkent */
    private const NOON = '2026-06-10 07:00:00';

    /** Monday 15.06.2026 00:37 in Tashkent: the night run after the week of 08.06 ended */
    private const MONDAY_NIGHT = '2026-06-14 19:37:00';

    /** Tuesday 16.06.2026 00:37 in Tashkent: the second (D-2) night run after the week ended */
    private const TUESDAY_NIGHT = '2026-06-15 19:37:00';

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-06-10 08:00:00');
        $this->setUpLifecycleStore();
        config(['analytics.enabled' => true]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function aggregator(): FunnelAggregator
    {
        return app(FunnelAggregator::class);
    }

    /** @return array<string, int> */
    private function counts(int $sessions, int $users, int $storeView, int $cart, int $checkout, int $order, int $confirmed, int $delivered, int $unlinked): array
    {
        return [
            'sessions' => $sessions, 'users' => $users, 'store_view_sessions' => $storeView, 'add_to_cart_sessions' => $cart, 'checkout_sessions' => $checkout,
            'order_sessions' => $order, 'confirmed_sessions' => $confirmed, 'delivered_sessions' => $delivered, 'orders_without_session' => $unlinked,
        ];
    }

    public function test_a_day_counts_each_session_once_per_step_and_reads_the_last_steps_from_the_orders(): void
    {
        [$c1, $c2, $c3, $c4] = [$this->customer, $this->makeCustomer(), $this->makeCustomer(), $this->makeCustomer()];

        // A: every step, the store page opened twice; its order is delivered
        $a = $this->visit($c1, $this->store, [E::STORE_VIEW, E::STORE_VIEW, E::PRODUCT_VIEW, E::ADD_TO_CART, E::ADD_TO_CART, E::CHECKOUT_START], self::NOON);
        $delivered = $this->placedOrder($c1, $this->store, OrderStatus::DELIVERED, self::NOON);
        $this->orderPlaced($c1, $a, $delivered, self::NOON);
        // B: to the cart, an online order still unpaid
        $b = $this->visit($c2, $this->store, [E::STORE_VIEW, E::ADD_TO_CART], self::NOON);
        $unpaid = $this->placedOrder($c2, $this->store, OrderStatus::NEW, self::NOON, ['payment_method' => 'click', 'payment_status' => 'pending']);
        $this->orderPlaced($c2, $b, $unpaid, self::NOON);
        // C: a cash order the restaurant accepted
        $c = $this->visit($c3, $this->store, [E::STORE_VIEW], self::NOON);
        $accepted = $this->placedOrder($c3, $this->store, OrderStatus::ACCEPTED, self::NOON);
        $this->orderPlaced($c3, $c, $accepted, self::NOON);
        // D: opened the app, no store
        $this->visit($c4, $this->store, [], self::NOON);
        // E: a second order_placed of A's order from another session of the same customer: the order counts once
        $e = (string) Str::uuid();
        $this->event($c1, $e, E::APP_OPEN, '2026-06-10 07:10:00');
        $this->orderPlaced($c1, $e, $delivered, '2026-06-10 07:10:00');
        // An order whose event never came, and a till order of the same day (never a Mini App order)
        $this->placedOrder($c4, $this->store, OrderStatus::NEW, self::NOON);
        $this->placedOrder($c4, $this->store, OrderStatus::DELIVERED, self::NOON, ['channel' => OrderChannel::POS_HALL->value]);

        $done = $this->aggregator()->day(self::DAY);

        $this->assertSame([self::DAY, null], [$done['date'], $done['skipped']]);
        // B and C ordered without a checkout_start (C without a cart): a later step implies the earlier ones
        $this->assertSame($this->counts(5, 4, 3, 3, 3, 3, 2, 1, 1), $this->funnelRow(FunnelDaily::GRAIN_DAY, self::DAY, FunnelDaily::PLATFORM_STORE));
        // Platform rows only: nobody reads a store's day, and the week is the night job's
        $this->assertSame(0, DB::table('analytics_funnel_daily')->where('store_id', '!=', FunnelDaily::PLATFORM_STORE)->count());

        Carbon::setTestNow(self::MONDAY_NIGHT);
        $this->aggregator()->week(self::DAY);
        // The store: D never came to it; E did (its order event is the store's) but placed no order of its own
        $this->assertSame($this->counts(4, 3, 3, 3, 3, 3, 2, 1, 1), $this->funnelRow(FunnelDaily::GRAIN_WEEK, self::MONDAY, $this->store->id));
    }

    public function test_confirmed_is_paid_online_or_a_non_online_order_the_store_took(): void
    {
        $cases = [
            'click paid, still new' => [['payment_method' => 'click', 'payment_status' => 'paid'], OrderStatus::NEW, true],
            'click refunded after payment' => [['payment_method' => 'click', 'payment_status' => 'refunded'], OrderStatus::CANCELED, true],
            'click pending' => [['payment_method' => 'click', 'payment_status' => 'pending'], OrderStatus::NEW, false],
            'click pending, accepted' => [['payment_method' => 'click', 'payment_status' => 'pending'], OrderStatus::ACCEPTED, false],
            'cash new' => [[], OrderStatus::NEW, false],
            'cash accepted' => [[], OrderStatus::ACCEPTED, true],
            'cash on the way' => [[], OrderStatus::ON_THE_WAY, true],
            'cash rejected' => [[], OrderStatus::REJECTED, false],
            'cash canceled' => [[], OrderStatus::CANCELED, false],
        ];
        $expected = 0;
        foreach ($cases as [$attributes, $status, $confirmed]) {
            $customer = $this->makeCustomer();
            $session = $this->visit($customer, $this->store, [E::STORE_VIEW], self::NOON);
            $this->orderPlaced($customer, $session, $this->placedOrder($customer, $this->store, $status, self::NOON, $attributes), self::NOON);
            $expected += $confirmed ? 1 : 0;
        }

        $this->aggregator()->day(self::DAY);

        $row = $this->funnelRow(FunnelDaily::GRAIN_DAY, self::DAY, FunnelDaily::PLATFORM_STORE);
        $this->assertSame([count($cases), $expected, 0, 0], [$row['order_sessions'], $row['confirmed_sessions'], $row['delivered_sessions'], $row['orders_without_session']]);
    }

    public function test_ids_the_app_sent_are_checked_against_the_real_stores_and_products(): void
    {
        $other = $this->makeStore('Boshqa Oshxona');
        $theirs = Product::create(['store_id' => $other->id, 'category_id' => $this->product->category_id, 'name' => 'Ularning taomi', 'slug' => 'ularning-' . Str::random(5), 'status' => 'active']);
        $session = (string) Str::uuid();
        $this->event($this->customer, $session, E::APP_OPEN, self::NOON);
        // A store that does not exist; a product of another store named under this store; a product that does not exist
        $this->event($this->customer, $session, E::STORE_VIEW, self::NOON, ['store_id' => 987654321]);
        $this->event($this->customer, $session, E::ADD_TO_CART, self::NOON, ['store_id' => $this->store->id, 'product_id' => $theirs->id]);
        $this->event($this->customer, $session, E::PRODUCT_VIEW, self::NOON, ['store_id' => $this->store->id, 'product_id' => 987654321]);
        // An order_placed row naming another customer's order (the ingestion never stores one; the join still refuses it)
        $stranger = $this->makeCustomer();
        $this->orderPlaced($this->customer, $session, $this->placedOrder($stranger, $this->store, OrderStatus::DELIVERED, self::NOON), self::NOON);

        $this->aggregator()->day(self::DAY);
        Carbon::setTestNow(self::MONDAY_NIGHT);
        $this->aggregator()->week(self::DAY);

        $platform = $this->funnelRow(FunnelDaily::GRAIN_DAY, self::DAY, FunnelDaily::PLATFORM_STORE);
        $this->assertSame([1, 0, 0, 0], [$platform['sessions'], $platform['store_view_sessions'], $platform['add_to_cart_sessions'], $platform['order_sessions']]);
        $this->assertNull($this->funnelRow(FunnelDaily::GRAIN_WEEK, self::MONDAY, 987654321), 'no row for a store that does not exist');
        $this->assertNull($this->funnelRow(FunnelDaily::GRAIN_WEEK, self::MONDAY, $other->id));
        // The store: only the order event is a real event of it; the foreign order links to no session
        $this->assertSame($this->counts(1, 1, 0, 0, 0, 0, 0, 0, 1), $this->funnelRow(FunnelDaily::GRAIN_WEEK, self::MONDAY, $this->store->id));
        $this->assertSame(0, DB::table('analytics_product_daily')->count());
    }

    public function test_product_rows_count_sessions_and_the_delivered_mini_app_quantity(): void
    {
        $second = Product::create(['store_id' => $this->store->id, 'category_id' => $this->product->category_id, 'name' => 'Lavash', 'slug' => 'lavash-' . Str::random(5), 'status' => 'active']);
        $c2 = $this->makeCustomer();
        // Two sessions viewed the burger (one of them twice), one added it; the lavash was added without a view
        $this->visit($this->customer, $this->store, [E::STORE_VIEW, E::PRODUCT_VIEW, E::PRODUCT_VIEW, E::ADD_TO_CART], self::NOON);
        $this->visit($c2, $this->store, [E::STORE_VIEW, E::PRODUCT_VIEW], self::NOON);
        $this->visit($c2, $this->store, [E::ADD_TO_CART], self::NOON, $second);

        $variants = [
            $this->product->id => $this->variant->id,
            $second->id => ProductVariant::create(['product_id' => $second->id, 'name' => 'Katta', 'price' => 30000, 'stock' => 10, 'is_active' => true, 'uuid' => (string) Str::uuid()])->id,
        ];
        $line = fn ($order, Product $product, string $quantity, array $extra = []) => OrderItem::withoutGlobalScopes()->create($extra + [
            'order_id' => $order->id, 'product_variant_id' => $variants[$product->id], 'product_name' => $product->name, 'quantity' => $quantity, 'unit' => 'piece', 'unit_price' => 50000, 'total_price' => 50000,
        ]);
        $delivered = $this->placedOrder($this->customer, $this->store, OrderStatus::DELIVERED, self::NOON);
        $combo = $line($delivered, $this->product, '2');
        $line($delivered, $second, '1.500');
        // Not sold: a combo's kitchen part line, a deleted line, an order not delivered, a till order
        $line($delivered, $second, '1', ['combo_parent_id' => $combo->id]);
        $line($delivered, $this->product, '7')->delete();
        $line($this->placedOrder($c2, $this->store, OrderStatus::ACCEPTED, self::NOON), $this->product, '4');
        $line($this->placedOrder($c2, $this->store, OrderStatus::DELIVERED, self::NOON, ['channel' => OrderChannel::POS_TAKEAWAY->value]), $this->product, '8');

        $done = $this->aggregator()->day(self::DAY);

        $this->assertSame(2, $done['product_rows']);
        $rows = DB::table('analytics_product_daily')->orderBy('product_id')->get()->map(fn (object $row) => [(string) $row->date, (int) $row->store_id, (int) $row->product_id, (int) $row->view_sessions, (int) $row->add_to_cart_sessions, (string) $row->ordered_quantity])->all();
        $this->assertSame([
            [self::DAY, $this->store->id, $this->product->id, 2, 1, '2.000'],
            [self::DAY, $this->store->id, $second->id, 0, 1, '1.500'],
        ], $rows);
    }

    public function test_the_day_is_the_stores_local_day_and_the_platforms_is_tashkents(): void
    {
        $tokyo = $this->makeStore('Tokio Sushi');
        DB::table('stores')->where('id', $tokyo->id)->update(['timezone' => 'Asia/Tokyo']);
        $broken = $this->makeStore('Xato zona');
        DB::table('stores')->where('id', $broken->id)->update(['timezone' => 'Mars/Olympus']);
        $dish = fn ($store) => Product::create(['store_id' => $store->id, 'category_id' => $this->product->category_id, 'name' => 'Taom', 'slug' => 'taom-' . Str::random(5), 'status' => 'active']);
        [$sushi, $other] = [$dish($tokyo), $dish($broken)];
        $steps = [E::STORE_VIEW, E::PRODUCT_VIEW];

        // Tashkent's 10.06 is 09.06 19:00 .. 10.06 19:00 UTC; Tokyo's is 09.06 15:00 .. 10.06 15:00 UTC
        $this->visit($this->customer, $this->store, $steps, '2026-06-09 18:59:59');
        $this->visit($this->customer, $this->store, $steps, '2026-06-09 19:00:00');
        $this->visit($this->customer, $this->store, $steps, '2026-06-10 18:59:59');
        $this->visit($this->customer, $this->store, $steps, '2026-06-10 19:00:00');
        $this->visit($this->customer, $tokyo, $steps, '2026-06-09 16:00:00', $sushi);
        $this->visit($this->customer, $tokyo, $steps, '2026-06-10 16:00:00', $sushi);
        // A time zone PHP does not know is Asia/Tashkent, as in every other report
        $this->visit($this->customer, $broken, $steps, '2026-06-10 18:59:59', $other);

        $this->aggregator()->day(self::DAY);

        // The product rows are counted on each store's own local day
        $views = DB::table('analytics_product_daily')->where('date', self::DAY)->orderBy('store_id')->pluck('view_sessions', 'store_id')->map(fn ($count) => (int) $count)->all();
        $this->assertSame([$this->store->id => 2, $tokyo->id => 1, $broken->id => 1], $views);
        // Platform: the Tashkent window: this store's two, the broken zone's one and Tokyo's second
        $this->assertSame(4, $this->funnelRow(FunnelDaily::GRAIN_DAY, self::DAY, FunnelDaily::PLATFORM_STORE)['sessions']);
    }

    public function test_a_week_is_written_only_once_it_has_ended_in_the_stores_time_zone(): void
    {
        $tokyo = $this->makeStore('Tokio Sushi');
        DB::table('stores')->where('id', $tokyo->id)->update(['timezone' => 'Asia/Tokyo']);
        $this->visit($this->customer, $this->store, [E::STORE_VIEW], self::NOON);
        $this->visit($this->customer, $tokyo, [E::STORE_VIEW], self::NOON);

        // Wednesday, Saturday, and Sunday 23:59:59 in Tashkent: the week of 08.06 is running, nothing is written
        foreach (['2026-06-10 08:00:00', '2026-06-13 08:00:00'] as $now) {
            Carbon::setTestNow($now);
            $this->assertSame(['week' => self::MONDAY, 'store_rows' => 0, 'skipped' => FunnelAggregator::SKIPPED_NOT_ENDED], $this->aggregator()->week(self::DAY));
        }
        $this->assertSame(0, DB::table('analytics_funnel_daily')->count());

        // Sunday 20:30 in Tashkent is Monday 00:30 in Tokyo: that zone's week has ended, Tashkent's has not
        Carbon::setTestNow('2026-06-14 15:30:00');
        $this->assertSame(['week' => self::MONDAY, 'store_rows' => 1, 'skipped' => null], $this->aggregator()->week(self::DAY));
        $this->assertNull($this->funnelRow(FunnelDaily::GRAIN_WEEK, self::MONDAY, $this->store->id));
        $this->assertSame(1, $this->funnelRow(FunnelDaily::GRAIN_WEEK, self::MONDAY, $tokyo->id)['sessions']);

        Carbon::setTestNow('2026-06-14 18:59:59');
        $this->aggregator()->week(self::DAY);
        $this->assertNull($this->funnelRow(FunnelDaily::GRAIN_WEEK, self::MONDAY, $this->store->id), 'Sunday 23:59:59');
        Carbon::setTestNow('2026-06-14 19:00:00');
        $this->aggregator()->week(self::DAY);
        $this->assertSame(1, $this->funnelRow(FunnelDaily::GRAIN_WEEK, self::MONDAY, $this->store->id)['sessions'], 'Monday 00:00:00');
        // The row is stamped after the week ended: the reader shows only such rows
        $this->assertSame('2026-06-14 19:00:00', (string) DB::table('analytics_funnel_daily')->where('store_id', $this->store->id)->value('computed_at'));
    }

    public function test_the_steps_are_cumulative_so_none_is_larger_than_the_one_before(): void
    {
        [$c1, $c2, $c3, $c4] = [$this->customer, $this->makeCustomer(), $this->makeCustomer(), $this->makeCustomer()];
        // A cart kept from an earlier visit: the session goes straight to the checkout and orders
        $kept = $this->visit($c1, $this->store, [E::CHECKOUT_START], self::NOON);
        $this->orderPlaced($c1, $kept, $this->placedOrder($c1, $this->store, OrderStatus::ACCEPTED, self::NOON), self::NOON);
        // A session open across midnight: the menu and the cart on 09.06, the checkout and the order on 10.06
        $late = $this->visit($c2, $this->store, [E::STORE_VIEW, E::ADD_TO_CART], '2026-06-09 18:50:00');
        $this->event($c2, $late, E::CHECKOUT_START, '2026-06-09 19:05:00', ['store_id' => $this->store->id]);
        $this->orderPlaced($c2, $late, $this->placedOrder($c2, $this->store, OrderStatus::NEW, '2026-06-09 19:06:00'), '2026-06-09 19:06:00');
        // Delivered while the online payment is still pending (paid at the door after all): delivered is confirmed
        $paidLate = $this->visit($c3, $this->store, [], self::NOON);
        $this->orderPlaced($c3, $paidLate, $this->placedOrder($c3, $this->store, OrderStatus::DELIVERED, self::NOON, ['payment_method' => 'click', 'payment_status' => 'pending']), self::NOON);
        // An old client that sends add_to_cart without a store_view
        $this->visit($c4, $this->store, [E::ADD_TO_CART], self::NOON);

        $this->aggregator()->day(self::DAY);
        Carbon::setTestNow(self::MONDAY_NIGHT);
        $this->aggregator()->week(self::DAY);

        // Without the rule: store_view 0, cart 1, checkout 2, ordered 3, confirmed 1, delivered 1
        $this->assertSame($this->counts(4, 4, 4, 4, 3, 3, 2, 1, 0), $this->funnelRow(FunnelDaily::GRAIN_DAY, self::DAY, FunnelDaily::PLATFORM_STORE));
        $this->assertSame($this->counts(4, 4, 4, 4, 3, 3, 2, 1, 0), $this->funnelRow(FunnelDaily::GRAIN_WEEK, self::MONDAY, $this->store->id));
        foreach (DB::table('analytics_funnel_daily')->get() as $row) {
            $steps = [(int) $row->sessions, (int) $row->store_view_sessions, (int) $row->add_to_cart_sessions, (int) $row->checkout_sessions, (int) $row->order_sessions, (int) $row->confirmed_sessions, (int) $row->delivered_sessions];
            $sorted = $steps;
            rsort($sorted);
            $this->assertSame($sorted, $steps, "grain {$row->grain} store {$row->store_id} platform {$row->platform} campaign {$row->campaign_id}");
        }
    }

    public function test_one_customer_adds_at_most_three_sessions_to_a_stores_week(): void
    {
        // One account opens the store's page ten times (ten sessions) and takes five of them to the cart
        for ($i = 0; $i < 10; $i++) {
            $this->visit($this->customer, $this->store, $i < 5 ? [E::STORE_VIEW, E::ADD_TO_CART] : [E::STORE_VIEW], self::NOON);
        }
        $c2 = $this->makeCustomer();
        $this->visit($c2, $this->store, [E::STORE_VIEW], self::NOON);
        $this->visit($c2, $this->store, [E::STORE_VIEW, E::ADD_TO_CART, E::CHECKOUT_START], self::NOON);

        $this->aggregator()->day(self::DAY);
        Carbon::setTestNow(self::MONDAY_NIGHT);
        $this->aggregator()->week(self::DAY);

        $this->assertSame(FunnelAggregator::SESSIONS_PER_USER, 3);
        // 3 (of 10) + 2 sessions, 3 (of 5) + 1 carts; the customers are counted as they are
        $this->assertSame($this->counts(5, 2, 5, 4, 1, 0, 0, 0, 0), $this->funnelRow(FunnelDaily::GRAIN_WEEK, self::MONDAY, $this->store->id));
        // The platform's own rows (the team's view, never shown to a store) are not capped
        $this->assertSame(12, $this->funnelRow(FunnelDaily::GRAIN_DAY, self::DAY, FunnelDaily::PLATFORM_STORE)['sessions']);
    }

    public function test_orders_of_accounts_whose_events_are_never_stored_are_not_orders_without_a_session(): void
    {
        // The rule of EventIngestor::excluded: staff, store-bound, platform and blocked accounts send no stored event
        $blocked = $this->makeCustomer();
        $blocked->forceFill(['blocked_at' => now()])->save();
        $bound = $this->makeCustomer();
        $bound->forceFill(['store_id' => $this->store->id])->save();
        $team = $this->makeCustomer();
        $team->forceFill(['platform_role' => PlatformRole::SUPPORT->value, 'platform_roles' => [PlatformRole::SUPPORT->value]])->save();
        $plain = $this->makeCustomer();
        foreach ([$this->owner, $this->makeStaff(UserRole::CASHIER, $this->branch), $blocked, $bound, $team, $plain, $this->customer] as $user) {
            $this->assertSame(!in_array($user->id, [$plain->id, $this->customer->id], true), EventIngestor::excluded($user->refresh()));
            $this->placedOrder($user, $this->store, OrderStatus::DELIVERED, self::NOON);
        }

        $this->aggregator()->day(self::DAY);
        Carbon::setTestNow(self::MONDAY_NIGHT);
        $this->aggregator()->week(self::DAY);

        // Only the two customers' orders: the other five could never have had an event
        $this->assertSame(2, $this->funnelRow(FunnelDaily::GRAIN_DAY, self::DAY, FunnelDaily::PLATFORM_STORE)['orders_without_session']);
        $this->assertSame(2, $this->funnelRow(FunnelDaily::GRAIN_WEEK, self::MONDAY, $this->store->id)['orders_without_session']);
    }

    public function test_a_final_week_and_a_final_day_are_not_changed_by_a_later_run(): void
    {
        $c2 = $this->makeCustomer();
        $this->visit($this->customer, $this->store, [E::STORE_VIEW, E::PRODUCT_VIEW, E::ADD_TO_CART], self::NOON);
        $this->visit($c2, $this->store, [E::STORE_VIEW, E::PRODUCT_VIEW], self::NOON);
        $snapshot = fn () => [
            DB::table('analytics_funnel_daily')->orderBy('grain')->orderBy('date')->orderBy('store_id')->orderBy('platform')->orderBy('campaign_id')->get()->map(fn (object $row) => (array) $row)->all(),
            DB::table('analytics_product_daily')->orderBy('product_id')->get()->map(fn (object $row) => (array) $row)->all(),
        ];
        // The night runs: D-1 and D-2 for the day, Monday and Tuesday night for the week
        Carbon::setTestNow('2026-06-10 19:37:00');
        $this->aggregator()->day(self::DAY);
        Carbon::setTestNow('2026-06-11 19:37:00');
        $this->assertNull($this->aggregator()->day(self::DAY)['skipped']);
        Carbon::setTestNow(self::MONDAY_NIGHT);
        $this->aggregator()->week(self::DAY);
        Carbon::setTestNow(self::TUESDAY_NIGHT);
        $this->assertSame(['week' => self::MONDAY, 'store_rows' => 1, 'skipped' => null], $this->aggregator()->week(self::DAY));
        $final = $snapshot();
        $this->assertSame([2, 2, 1], [$this->funnelRow(FunnelDaily::GRAIN_WEEK, self::MONDAY, $this->store->id)['sessions'], (int) DB::table('analytics_product_daily')->value('view_sessions'), (int) DB::table('analytics_product_daily')->value('add_to_cart_sessions')]);

        // A customer asks for the statistics to be deleted (AnalyticsErasure removes the events), then a run by hand
        DB::table('analytics_events')->where('user_id', $this->customer->id)->delete();
        Carbon::setTestNow('2026-06-16 19:00:00');
        $this->assertSame(FunnelAggregator::SKIPPED_FINAL, $this->aggregator()->week(self::DAY)['skipped']);
        $this->assertSame(['date' => self::DAY, 'platform_rows' => 0, 'product_rows' => 0, 'skipped' => FunnelAggregator::SKIPPED_FINAL], $this->aggregator()->day(self::DAY));
        Carbon::setTestNow('2026-07-20 08:00:00');
        $this->aggregator()->week(self::DAY);
        $this->aggregator()->day(self::DAY);
        AggregateFunnelJob::dispatchSync(self::DAY);
        AggregateFunnelJob::dispatchSync(self::DAY, true);

        $this->assertSame($final, $snapshot(), 'the numbers a store has seen do not show that one customer was erased');
    }

    public function test_a_day_or_week_never_counted_after_its_end_can_still_be_counted_late(): void
    {
        $this->visit($this->customer, $this->store, [E::STORE_VIEW], self::NOON);
        // Counted only while it was running (the queue then stood for days): not final
        Carbon::setTestNow('2026-06-10 09:00:00');
        $this->aggregator()->day(self::DAY);
        $this->visit($this->customer, $this->store, [E::STORE_VIEW], '2026-06-10 12:00:00');

        Carbon::setTestNow('2026-06-20 08:00:00');
        $this->assertNull($this->aggregator()->day(self::DAY)['skipped']);
        $this->assertNull($this->aggregator()->week(self::DAY)['skipped']);
        $this->assertSame(2, $this->funnelRow(FunnelDaily::GRAIN_DAY, self::DAY, FunnelDaily::PLATFORM_STORE)['sessions']);
        $this->assertSame(2, $this->funnelRow(FunnelDaily::GRAIN_WEEK, self::MONDAY, $this->store->id)['sessions']);
        // Now they are counted after their end, more than two days ago: final
        $this->assertSame(FunnelAggregator::SKIPPED_FINAL, $this->aggregator()->day(self::DAY)['skipped']);
        $this->assertSame(FunnelAggregator::SKIPPED_FINAL, $this->aggregator()->week(self::DAY)['skipped']);
    }

    public function test_a_window_older_than_the_events_kept_is_refused_without_a_write(): void
    {
        // analytics_events keeps 3 months counting the current one: in June, April is the first; 01.04 Tashkent starts
        // on 31.03 19:00 UTC, in the month that is gone
        config(['partitions.tables.analytics_events.online_months' => 3]);
        DB::table('analytics_funnel_daily')->insert(['date' => '2026-03-20', 'grain' => 1, 'store_id' => 0, 'platform' => 0, 'campaign_id' => -1, 'sessions' => 500, 'users' => 400, 'computed_at' => '2026-03-22 19:37:00']);
        $this->weekRow($this->store, '2026-03-16', 9);
        $this->productRow($this->store, '2026-03-20', $this->product->id, 10, 4, '3.000');
        $this->assertSame([false, false, true, false, true], [
            FunnelAggregator::retained('2026-03-20'), FunnelAggregator::retained('2026-04-01'), FunnelAggregator::retained('2026-04-02'),
            FunnelAggregator::retained('2026-03-30', 7), FunnelAggregator::retained('2026-04-06', 7),
        ]);
        $writes = 0;
        DB::listen(function (QueryExecuted $query) use (&$writes) {
            $writes += preg_match('/^\s*(insert|update|delete)\b/i', $query->sql);
        });

        $this->assertSame(['date' => '2026-03-20', 'platform_rows' => 0, 'product_rows' => 0, 'skipped' => FunnelAggregator::SKIPPED_RETENTION], $this->aggregator()->day('2026-03-20'));
        $this->assertSame(FunnelAggregator::SKIPPED_RETENTION, $this->aggregator()->day('2026-04-01')['skipped']);
        // The rows of the old week are deleted by hand, so it is not final: still refused (its events are gone)
        DB::table('analytics_funnel_daily')->where('grain', FunnelDaily::GRAIN_WEEK)->update(['computed_at' => '2026-03-18 00:00:00']);
        $writes = 0;
        $this->assertSame(['week' => '2026-03-16', 'store_rows' => 0, 'skipped' => FunnelAggregator::SKIPPED_RETENTION], $this->aggregator()->week('2026-03-20'));
        (new AggregateFunnelJob('2026-03-20'))->handle();

        $this->assertSame(0, $writes);
        $this->assertSame(500, $this->funnelRow(FunnelDaily::GRAIN_DAY, '2026-03-20', FunnelDaily::PLATFORM_STORE)['sessions'], 'not turned into zeros');
        $this->assertSame(9, $this->funnelRow(FunnelDaily::GRAIN_WEEK, '2026-03-16', $this->store->id)['users']);
        $this->assertSame(1, DB::table('analytics_product_daily')->count());

        Bus::fake([AggregateFunnelJob::class]);
        $this->artisan('analytics:funnel-aggregate', ['--date' => '2026-03-20'])->expectsOutputToContain('older than the events kept')->assertExitCode(1);
        $this->artisan('analytics:funnel-aggregate', ['--date' => '2026-03-20', '--night' => true])->assertExitCode(1);
        Bus::assertNotDispatched(AggregateFunnelJob::class);
        // A day still kept whose week reaches back into the month that is gone: the day only
        $this->artisan('analytics:funnel-aggregate', ['--date' => '2026-04-03', '--night' => true])->expectsOutput('1 day(s) and 0 week(s) queued')->assertExitCode(0);
    }

    public function test_a_week_row_is_a_count_of_its_own_over_the_weeks_events(): void
    {
        $c2 = $this->makeCustomer();
        // One session open across two days of the week, one customer on two days, and events outside the week
        $long = $this->visit($this->customer, $this->store, [E::STORE_VIEW], '2026-06-08 18:50:00');
        $this->event($this->customer, $long, E::ADD_TO_CART, '2026-06-08 19:10:00', ['store_id' => $this->store->id, 'product_id' => $this->product->id]);
        $this->visit($c2, $this->store, [E::STORE_VIEW], '2026-06-09 07:00:00');
        $this->visit($c2, $this->store, [E::STORE_VIEW, E::CHECKOUT_START], '2026-06-12 07:00:00');
        // Monday 00:00 Tashkent is Sunday 19:00 UTC: the second before is last week, Sunday 23:59:59 is this week
        $this->visit($c2, $this->store, [E::STORE_VIEW], '2026-06-07 18:59:59');
        $this->visit($c2, $this->store, [E::STORE_VIEW], '2026-06-14 18:59:59');
        $this->visit($c2, $this->store, [E::STORE_VIEW], '2026-06-14 19:00:00');
        $this->placedOrder($c2, $this->store, OrderStatus::NEW, '2026-06-11 07:00:00');

        // Any day of the week names it
        Carbon::setTestNow(self::MONDAY_NIGHT);
        $done = $this->aggregator()->week('2026-06-12');
        $this->aggregator()->day('2026-06-08');
        $this->aggregator()->day('2026-06-09');

        $this->assertSame(['week' => self::MONDAY, 'store_rows' => 1, 'skipped' => null], $done);
        // The cart of the long session and the checkout of another: a checkout implies a cart
        $this->assertSame($this->counts(4, 2, 4, 2, 1, 0, 0, 0, 1), $this->funnelRow(FunnelDaily::GRAIN_WEEK, self::MONDAY, $this->store->id));
        // The day rows count the long session on both days: their sum is not the week
        $this->assertSame([1, 2], [
            $this->funnelRow(FunnelDaily::GRAIN_DAY, '2026-06-08', FunnelDaily::PLATFORM_STORE)['sessions'],
            $this->funnelRow(FunnelDaily::GRAIN_DAY, '2026-06-09', FunnelDaily::PLATFORM_STORE)['sessions'],
        ]);
        // No platform row at week grain, and the store's week row is the "all" row
        $this->assertSame([[$this->store->id, 0, -1]], DB::table('analytics_funnel_daily')->where('grain', FunnelDaily::GRAIN_WEEK)->get()->map(fn (object $row) => [(int) $row->store_id, (int) $row->platform, (int) $row->campaign_id])->all());
    }

    public function test_platform_rows_have_an_all_row_of_their_own_per_platform_and_campaign(): void
    {
        $campaign = Campaign::create(['code' => 'yoz26', 'name' => 'Yoz', 'channel' => 'telegram_ads', 'starts_at' => now()->subDay(), 'is_active' => true]);
        $ios = ['platform' => AnalyticsPlatform::IOS->value];
        $c2 = $this->makeCustomer();
        $this->visit($this->customer, $this->store, [E::STORE_VIEW], self::NOON, null, $ios, $campaign->id);
        $this->visit($this->customer, $this->store, [], self::NOON, null, $ios);
        $this->visit($c2, $this->store, [E::STORE_VIEW], self::NOON);
        // A client Telegram did not name: in the "all" rows only
        $this->visit($c2, $this->store, [], self::NOON, null, ['platform' => AnalyticsPlatform::UNKNOWN->value]);
        $this->placedOrder($c2, $this->store, OrderStatus::NEW, self::NOON);

        $this->aggregator()->day(self::DAY);

        $rows = DB::table('analytics_funnel_daily')->where('store_id', FunnelDaily::PLATFORM_STORE)->orderBy('platform')->orderBy('campaign_id')->get()
            ->map(fn (object $row) => [(int) $row->platform, (int) $row->campaign_id, (int) $row->sessions, (int) $row->users, (int) $row->store_view_sessions, (int) $row->orders_without_session])->all();
        $this->assertSame([
            [0, -1, 4, 2, 2, 1],
            [0, 0, 3, 2, 1, 0],
            [0, $campaign->id, 1, 1, 1, 0],
            [AnalyticsPlatform::IOS->value, -1, 2, 1, 1, 0],
            [AnalyticsPlatform::IOS->value, 0, 1, 1, 0, 0],
            [AnalyticsPlatform::IOS->value, $campaign->id, 1, 1, 1, 0],
            [AnalyticsPlatform::ANDROID->value, -1, 1, 1, 1, 0],
            [AnalyticsPlatform::ANDROID->value, 0, 1, 1, 1, 0],
        ], $rows);
        // A day has no store row at all
        $this->assertSame(0, DB::table('analytics_funnel_daily')->where('store_id', $this->store->id)->count());
    }

    public function test_a_day_without_events_still_has_its_all_row_and_its_orders_without_a_session(): void
    {
        $this->placedOrder($this->customer, $this->store, OrderStatus::DELIVERED, self::NOON);

        $this->aggregator()->day(self::DAY);

        $this->assertSame($this->counts(0, 0, 0, 0, 0, 0, 0, 0, 1), $this->funnelRow(FunnelDaily::GRAIN_DAY, self::DAY, FunnelDaily::PLATFORM_STORE));
        $this->assertSame(1, DB::table('analytics_funnel_daily')->count());
        Carbon::setTestNow(self::MONDAY_NIGHT);
        $this->aggregator()->week(self::DAY);
        $this->assertSame($this->counts(0, 0, 0, 0, 0, 0, 0, 0, 1), $this->funnelRow(FunnelDaily::GRAIN_WEEK, self::MONDAY, $this->store->id));
    }

    public function test_a_second_run_leaves_the_same_rows_and_sees_what_changed_after_the_day(): void
    {
        $session = $this->visit($this->customer, $this->store, [E::STORE_VIEW, E::PRODUCT_VIEW], self::NOON);
        $order = $this->placedOrder($this->customer, $this->store, OrderStatus::NEW, self::NOON);
        $this->orderPlaced($this->customer, $session, $order, self::NOON);
        $this->visit($this->customer, $this->store, [E::STORE_VIEW], '2026-06-09 07:00:00');
        $this->aggregator()->day('2026-06-09');
        $snapshot = fn () => [
            DB::table('analytics_funnel_daily')->orderBy('date')->orderBy('store_id')->orderBy('platform')->orderBy('campaign_id')->get()->map(fn (object $row) => array_diff_key((array) $row, ['computed_at' => 1]))->all(),
            DB::table('analytics_product_daily')->orderBy('product_id')->get()->map(fn (object $row) => array_diff_key((array) $row, ['computed_at' => 1]))->all(),
        ];

        $this->aggregator()->day(self::DAY);
        $first = $snapshot();
        $this->aggregator()->day(self::DAY);
        $this->assertSame($first, $snapshot(), 'the same rows, and the other day untouched');

        // Delivered the next day: the night run of D-2 (12.06 00:37 in Tashkent) sees it
        $order->forceFill(['status' => OrderStatus::DELIVERED])->save();
        Carbon::setTestNow('2026-06-11 19:37:00');
        $this->assertNull($this->aggregator()->day(self::DAY)['skipped']);
        $row = $this->funnelRow(FunnelDaily::GRAIN_DAY, self::DAY, FunnelDaily::PLATFORM_STORE);
        $this->assertSame([1, 1, 1], [$row['order_sessions'], $row['confirmed_sessions'], $row['delivered_sessions']]);

        // The week: Monday night, and Tuesday night again
        $week = fn () => DB::table('analytics_funnel_daily')->where('grain', FunnelDaily::GRAIN_WEEK)->get()->map(fn (object $row) => array_diff_key((array) $row, ['computed_at' => 1]))->all();
        Carbon::setTestNow(self::MONDAY_NIGHT);
        $this->aggregator()->week(self::DAY);
        $monday = $week();
        Carbon::setTestNow(self::TUESDAY_NIGHT);
        $this->assertNull($this->aggregator()->week(self::DAY)['skipped']);
        $this->assertCount(1, $monday);
        $this->assertSame($monday, $week());
    }

    public function test_a_run_is_one_transaction_under_an_advisory_lock_written_through_the_query_builder(): void
    {
        $this->visit($this->customer, $this->store, [E::STORE_VIEW, E::PRODUCT_VIEW], self::NOON);
        $queries = [];
        DB::listen(function (QueryExecuted $query) use (&$queries) {
            $queries[] = [$query->sql, $query->bindings];
        });
        $level = DB::transactionLevel();
        $inside = [];
        DB::listen(function (QueryExecuted $query) use (&$inside, $level) {
            $inside[] = DB::transactionLevel() > $level;
        });

        Carbon::setTestNow(self::MONDAY_NIGHT);
        $this->aggregator()->day(self::DAY);
        $this->aggregator()->week(self::DAY);

        $this->assertNotContains(false, $inside, 'every statement runs inside the run\'s transaction');
        $locks = array_values(array_filter($queries, fn (array $q) => str_contains($q[0], 'pg_advisory_xact_lock')));
        $this->assertSame([['analytics_funnel_daily:day:' . self::DAY], ['analytics_funnel_daily:week:' . self::MONDAY]], array_column($locks, 1));
        $this->assertStringContainsString('pg_advisory_xact_lock', $queries[0][0], 'the lock is taken first');
        $writes = array_values(array_filter(array_column($queries, 0), fn (string $sql) => preg_match('/^\s*select\b/i', $sql) !== 1));
        foreach ($writes as $sql) {
            // The shape RevisionQueryBuilder and the tenant wrap recognise: no WITH in front, no RETURNING
            $this->assertMatchesRegularExpression('/^(delete from|insert into) "analytics_(funnel|product)_daily" /', $sql);
            $this->assertDoesNotMatchRegularExpression('/\breturning\b/i', $sql);
        }
        $this->assertCount(6, $writes, 'day: 2 deletes, platform + product inserts; week: 1 delete, 1 insert');
        // A day reads the events twice (platform rows, product rows), a week once: no store pass in a day's run
        $reads = array_values(array_filter($writes, fn (string $sql) => str_contains($sql, 'analytics_events e')));
        $this->assertCount(3, $reads);
    }

    public function test_switched_off_nothing_is_read_or_written(): void
    {
        $this->visit($this->customer, $this->store, [E::STORE_VIEW], self::NOON);
        $this->weekRow($this->store, self::MONDAY, 9);
        config(['analytics.enabled' => false]);
        $queries = 0;
        DB::listen(function () use (&$queries) {
            $queries++;
        });

        $this->assertNull($this->aggregator()->day(self::DAY));
        $this->assertNull($this->aggregator()->week(self::DAY));
        (new AggregateFunnelJob(self::DAY))->handle();
        (new AggregateFunnelJob(self::DAY, true))->handle();
        $this->artisan('analytics:funnel-aggregate')->expectsOutput('analytics is switched off: nothing queued')->assertExitCode(0);

        $this->assertSame(0, $queries);
        $this->assertSame(1, DB::table('analytics_funnel_daily')->count(), 'rows counted before the switch stay');
    }

    public function test_the_job_runs_on_the_reports_queue_and_the_command_queues_the_days_and_weeks(): void
    {
        $job = new AggregateFunnelJob(self::DAY);
        $this->assertSame(['reports', 1, 120], [$job->queue, $job->tries, $job->timeout]);

        $this->visit($this->customer, $this->store, [E::STORE_VIEW], self::NOON);
        AggregateFunnelJob::dispatchSync(self::DAY);
        AggregateFunnelJob::dispatchSync(self::DAY, true);
        $this->assertSame(1, $this->funnelRow(FunnelDaily::GRAIN_DAY, self::DAY, FunnelDaily::PLATFORM_STORE)['sessions']);
        $this->assertNull($this->funnelRow(FunnelDaily::GRAIN_WEEK, self::MONDAY, $this->store->id), 'the week is running');
        Carbon::setTestNow(self::MONDAY_NIGHT);
        AggregateFunnelJob::dispatchSync(self::DAY, true);
        $this->assertSame(1, $this->funnelRow(FunnelDaily::GRAIN_WEEK, self::MONDAY, $this->store->id)['sessions']);
        Carbon::setTestNow('2026-06-10 08:00:00');

        $queued = function (array $arguments): array {
            Bus::fake([AggregateFunnelJob::class]);
            $this->artisan('analytics:funnel-aggregate', $arguments)->assertExitCode(0);
            $jobs = Bus::dispatched(AggregateFunnelJob::class);
            // The jobs are unique while queued, and a faked queue never runs them: give the places back by hand
            $jobs->each(fn (AggregateFunnelJob $job) => (new UniqueLock(app(CacheRepository::class)))->release($job));

            return $jobs->map(fn (AggregateFunnelJob $job) => [$job->date, $job->week])->all();
        };
        // Now is 10.06 13:00 in Tashkent
        $this->assertSame([[self::DAY, false]], $queued([]));
        // Wednesday: the days only, the week they are in is running
        $this->assertSame([['2026-06-09', false], ['2026-06-08', false]], $queued(['--night' => true]));
        // Monday 00:37: D-1 and D-2 are last week's Sunday and Saturday, and that week has just ended
        Carbon::setTestNow('2026-06-07 19:37:00');
        $this->assertSame([['2026-06-07', false], ['2026-06-06', false], ['2026-06-01', true]], $queued(['--night' => true]));
        // Tuesday night: D-2 is last week's Sunday: that week again (its last count), never the running one
        Carbon::setTestNow('2026-06-08 20:00:00');
        $this->assertSame([['2026-06-08', false], ['2026-06-07', false], ['2026-06-01', true]], $queued(['--night' => true]));
        // Wednesday night on: no week
        Carbon::setTestNow('2026-06-09 19:37:00');
        $this->assertSame([['2026-06-09', false], ['2026-06-08', false]], $queued(['--night' => true]));
        $this->assertSame([['2026-05-20', false]], $queued(['--date' => '2026-05-20']));
        $this->assertSame([['2026-05-20', false], ['2026-05-18', true]], $queued(['--date' => '2026-05-20', '--night' => true]));
        $this->assertSame([['2026-06-10', false]], $queued(['--date' => '2026-06-10', '--night' => true]), 'a running week is not queued by hand either');
        $this->artisan('analytics:funnel-aggregate', ['--date' => '20.05.2026'])->assertExitCode(1);
    }

    public function test_one_job_per_day_or_week_is_queued_at_a_time(): void
    {
        $job = new AggregateFunnelJob(self::DAY);
        $this->assertInstanceOf(ShouldBeUnique::class, $job);
        $this->assertSame([self::DAY . ':day', 600], [$job->uniqueId(), $job->uniqueFor]);
        // Any day of the week names the week's job
        $this->assertSame(self::MONDAY . ':week', (new AggregateFunnelJob(self::DAY, true))->uniqueId());
        $this->assertSame(self::MONDAY . ':week', (new AggregateFunnelJob('2026-06-14', true))->uniqueId());

        Bus::fake([AggregateFunnelJob::class]);
        // A slow run and the next quarter-hours: the day is queued once, another day and the week on their own
        AggregateFunnelJob::dispatch(self::DAY);
        AggregateFunnelJob::dispatch(self::DAY);
        $this->artisan('analytics:funnel-aggregate')->assertExitCode(0);
        AggregateFunnelJob::dispatch('2026-06-09');
        AggregateFunnelJob::dispatch(self::DAY, true);
        AggregateFunnelJob::dispatch('2026-06-12', true);

        $this->assertSame([[self::DAY, false], ['2026-06-09', false], [self::DAY, true]], Bus::dispatched(AggregateFunnelJob::class)->map(fn (AggregateFunnelJob $job) => [$job->date, $job->week])->all());
    }

    public function test_a_job_that_ran_gives_its_place_back(): void
    {
        $this->visit($this->customer, $this->store, [E::STORE_VIEW], self::NOON);

        // The sync queue runs the job at once; when it ends the next one of the same day is queued again
        AggregateFunnelJob::dispatch(self::DAY);
        $first = DB::table('analytics_funnel_daily')->value('computed_at');
        Carbon::setTestNow('2026-06-10 08:15:00');
        AggregateFunnelJob::dispatch(self::DAY);

        $this->assertNotSame($first, DB::table('analytics_funnel_daily')->value('computed_at'));
    }

    /**
     * Design section 8, "Tenancy": the writer is the login role, also when the sync queue runs the job inline while a
     * store is bound (QueuedJobsRunUnbound): it writes every store's rows and the platform's. A tenant transaction
     * then sees its own store's rows only, never the platform's (store_id 0). Needs the tenant role (CI tests-app-role).
     */
    public function test_under_row_level_security_the_job_writes_every_row_and_a_tenant_sees_its_own(): void
    {
        $role = TenantRlsPolicyTest::tenantRole();
        if ($role === null || !TenantRls::enabled()) {
            $this->markTestSkipped('Needs the tenant role and TENANT_RLS=1 (split roles, scripts/db-roles.sh): runs in the CI job tests-app-role.');
        }
        $other = $this->makeStore('Boshqa Oshxona');
        $theirs = Product::create(['store_id' => $other->id, 'category_id' => $this->product->category_id, 'name' => 'Ularning taomi', 'slug' => 'ularning-' . Str::random(5), 'status' => 'active']);
        $this->visit($this->customer, $this->store, [E::STORE_VIEW, E::PRODUCT_VIEW], self::NOON);
        $this->visit($this->customer, $other, [E::STORE_VIEW, E::PRODUCT_VIEW], self::NOON, $theirs);

        // Queued from inside this store's context, as a tenant request would: the job still runs as the login role
        Carbon::setTestNow(self::MONDAY_NIGHT);
        app(TenantContext::class)->runAs((int) $this->store->id, function () {
            AggregateFunnelJob::dispatch(self::DAY);
            AggregateFunnelJob::dispatch(self::DAY, true);
        });
        $stores = [0, $this->store->id, $other->id];
        sort($stores);
        $this->assertSame($stores, DB::table('analytics_funnel_daily')->distinct()->orderBy('store_id')->pluck('store_id')->map(fn ($id) => (int) $id)->all());
        $this->assertSame(2, DB::table('analytics_product_daily')->count());
        $all = DB::table('analytics_funnel_daily')->count();

        app(TenantContext::class)->runAs((int) $this->store->id, function () use ($other, $role) {
            DB::transaction(function () use ($other, $role) {
                $this->assertSame($role, DB::scalar('SELECT current_user'));
                foreach (['analytics_funnel_daily', 'analytics_product_daily'] as $table) {
                    $this->assertSame([(int) $this->store->id], DB::table($table)->distinct()->pluck('store_id')->map(fn ($id) => (int) $id)->all(), "{$table}: the tenant sees its own rows only");
                    $this->assertSame(0, DB::table($table)->whereIn('store_id', [0, $other->id])->delete(), "{$table}: no delete of another store's or the platform's rows");
                }
            });
        });
        $this->assertSame($all, DB::table('analytics_funnel_daily')->count());
    }

    public function test_staff_are_never_in_the_events_the_funnel_counts(): void
    {
        // Dropped at ingestion (owner decision 9), so no stored row can be a staff session
        $this->assertTrue(EventIngestor::excluded($this->owner));
        $this->assertTrue(EventIngestor::excluded($this->makeStaff(UserRole::CASHIER, $this->branch)));
        $this->assertFalse(EventIngestor::excluded($this->customer->refresh()));
    }
}
