<?php

namespace Tests\Feature\Analytics;

use App\Domain\Analytics\Customers\StoreCustomerRollup;
use App\Enums\OrderStatus;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\Order;
use App\Models\User;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Feature\ManagementFixtures;
use Tests\TestCase;

/**
 * T4 step 14 (T4 design 2, 5, 8; owner decision Q3): GET /owner/reports/customers and /cohorts and their files.
 * New and returning customers of a period (live, from the period's delivered customer orders and the store's customer
 * rollup), the all-time "Doimiy mijozlar" list (20, at least 2 orders, short name and masked phone, no staff, no
 * deleted account), cohorts from the rollup. The customer's id, full name and phone never leave; a file has no phone.
 */
class OwnerCustomerReportTest extends TestCase
{
    use ManagementFixtures;
    use RefreshDatabase;

    private const OCTOBER = ['from' => '2026-10-01', 'to' => '2026-10-21'];

    private User $aziz;

    private User $bek;

    private User $dilnoza;

    private User $gone;

    protected function setUp(): void
    {
        parent::setUp();
        // 12:00 of 21.10.2026 in Tashkent
        Carbon::setTestNow(Carbon::parse('2026-10-21 07:00:00', 'UTC'));
        Cache::flush();
        $this->setUpManagement();
        config(['analytics.customers.enabled' => true]);

        $this->aziz = $this->makeCustomer(0, ['name' => 'Aziz Rahimov Karimovich', 'phone' => '+998901234567', 'telegram_id' => '5550001112']);
        $this->bek = $this->makeCustomer(0, ['name' => 'Bekzod', 'phone' => '+998931112233']);
        $this->dilnoza = $this->makeCustomer(0, ['name' => '@dilnoza_99 Yusupova', 'phone' => '+998977654321']);
        $this->gone = $this->makeCustomer(0, ['name' => 'Ketgan Mijozov', 'phone' => '+998935550000']);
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
        Cache::flush();
        $this->app['auth']->forgetGuards();

        return $this->actingAs($user, 'sanctum')->json('GET', '/api/v1/owner/reports/' . $path, $query);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function order(User $customer, string $utc, int|string $total, array $attributes = []): Order
    {
        return $this->makeOrder(OrderStatus::DELIVERED, $attributes + [
            'user_id' => $customer->id, 'created_at' => $utc, 'updated_at' => $utc, 'subtotal' => $total, 'total_price' => $total, 'channel' => 'telegram',
        ]);
    }

    /** The store's three months of orders; then the rollup is written as the night job does (a full run) */
    private function seedOrders(): void
    {
        // Aziz: the first order in August, then September and two in October (one in the mobile app, at the second branch)
        $this->order($this->aziz, '2026-08-10 08:00:00', 40000);
        $this->order($this->aziz, '2026-09-05 08:00:00', 60000);
        $this->order($this->aziz, '2026-10-05 08:00:00', 50000);
        $this->order($this->aziz, '2026-10-10 08:00:00', 70000, ['channel' => 'mobile', 'branch_id' => $this->otherBranch->id]);
        // Bekzod: new in October; a canceled order is not counted
        $this->order($this->bek, '2026-10-02 08:00:00', 30000);
        $this->order($this->bek, '2026-10-20 08:00:00', 20000);
        $this->order($this->bek, '2026-10-12 08:00:00', 99000, ['status' => OrderStatus::CANCELED]);
        // Dilnoza: 00:30 of 1 October in Tashkent (30 September in UTC): new in October
        $this->order($this->dilnoza, '2026-09-30 19:30:00', '45000.50');
        $this->order($this->dilnoza, '2026-10-15 08:00:00', 10000);
        // The owner orders at their own restaurant: a customer in the counts, never in the list
        foreach (['2026-10-03', '2026-10-04', '2026-10-06'] as $day) {
            $this->order($this->owner, "{$day} 08:00:00", 10000);
        }
        // An account deleted since: six orders in September
        foreach (range(11, 16) as $day) {
            $this->order($this->gone, "2026-09-{$day} 08:00:00", 5000);
        }
        // The till (user_id is the cashier) and an aggregator: orders without a customer
        $this->order($this->manager, '2026-10-06 09:00:00', 120000, ['channel' => 'pos_hall']);
        $this->order($this->manager, '2026-10-07 09:00:00', 30000, ['channel' => 'aggregator', 'branch_id' => $this->otherBranch->id]);
        // Another store: Aziz is a regular there too
        foreach (range(1, 5) as $day) {
            Order::create([
                'store_id' => $this->foreignStore->id, 'branch_id' => $this->foreignBranch->id, 'user_id' => $this->aziz->id, 'status' => OrderStatus::DELIVERED,
                'order_type' => 'delivery', 'payment_method' => 'cash', 'total_price' => 777000, 'channel' => 'telegram',
                'created_at' => "2026-10-0{$day} 08:00:00", 'updated_at' => "2026-10-0{$day} 08:00:00",
            ]);
        }
        // The users table has deleted_at and no SoftDeletes on the model: the mark is set as a staff path would
        DB::table('users')->where('id', $this->gone->id)->update(['deleted_at' => '2026-10-01 00:00:00']);

        $this->rollup();
    }

    private function rollup(): void
    {
        app(StoreCustomerRollup::class)->refreshStore((int) $this->store->id, true);
        app(StoreCustomerRollup::class)->refreshStore((int) $this->foreignStore->id, true);
    }

    public function test_new_and_returning_customers_of_a_period(): void
    {
        $this->seedOrders();
        DB::table('order_refund_requests')->insert([
            'uuid' => (string) Str::uuid(), 'order_id' => Order::where('user_id', $this->aziz->id)->where('store_id', $this->store->id)->value('id'), 'store_id' => $this->store->id,
            'amount' => '5000.00', 'status' => 'approved', 'reason' => 'test', 'decided_at' => '2026-10-20 08:00:00', 'created_at' => '2026-10-19 08:00:00', 'updated_at' => '2026-10-19 08:00:00',
        ]);

        $data = $this->api($this->owner, 'customers', self::OCTOBER)->assertOk()->json('data');

        $this->assertSame(['from' => '2026-10-01', 'to' => '2026-10-21', 'days' => 21, 'timezone' => 'Asia/Tashkent', 'basis' => 'created_at'], $data['period']);
        $this->assertNull($data['branch_id']);
        $this->assertTrue($data['collecting']);
        $this->assertSame('2026-10-21T07:00:00+00:00', $data['computed_at']);
        $this->assertSame([
            'active' => 4, 'new' => 3, 'returning' => 1, 'repeat_rate' => '25.0', 'delivered_orders' => 9, 'frequency' => '2.25',
            'revenue' => '255000.50', 'new_revenue' => '135000.50', 'returning_revenue' => '120000.00', 'partially_refunded' => '5000.00',
        ], $data['summary']);
        $this->assertSame(['orders' => 2, 'revenue' => '150000.00'], $data['anonymous']);
        $this->assertSame([['month' => '2026-10', 'new' => 3, 'returning' => 1, 'active' => 4, 'returned_30d' => null, 'complete' => false]], $data['months']);
        $this->assertSame(['1', '2', '3-4', '5-9', '10+'], array_column($data['histogram'], 'bucket'));
        // In the period: Aziz 2, Bekzod 2, Dilnoza 2, the owner 3
        $this->assertSame([0, 3, 1, 0, 0], array_column($data['histogram'], 'customers'));
    }

    public function test_the_revenue_adds_up_to_the_sales_report(): void
    {
        $this->seedOrders();

        foreach ([[], ['branch_id' => $this->branch->id], ['branch_id' => $this->otherBranch->id]] as $extra) {
            foreach ([self::OCTOBER, ['from' => '2026-08-01', 'to' => '2026-10-21'], ['from' => '2026-09-30', 'to' => '2026-09-30']] as $period) {
                $customers = $this->api($this->owner, 'customers', $period + $extra)->assertOk()->json('data');
                $sales = $this->api($this->owner, 'sales', $period + $extra)->assertOk()->json('data.summary');

                $sum = bcadd($customers['summary']['revenue'], $customers['anonymous']['revenue'], 2);
                $this->assertSame($sales['revenue'], $sum, json_encode($period + $extra));
                $this->assertSame($sales['delivered_count'], $customers['summary']['delivered_orders'] + $customers['anonymous']['orders']);
                $this->assertSame($customers['summary']['revenue'], bcadd($customers['summary']['new_revenue'], $customers['summary']['returning_revenue'], 2));
                $this->assertSame($customers['summary']['active'], $customers['summary']['new'] + $customers['summary']['returning']);
                $this->assertSame($customers['summary']['active'], array_sum(array_column($customers['histogram'], 'customers')));
                $this->assertSame($customers['summary']['new'], array_sum(array_column($customers['months'], 'new')));
            }
        }
        // 30 September in Tashkent ends at 19:00 UTC: Dilnoza's 19:30 order is October's
        $september = $this->api($this->owner, 'customers', ['from' => '2026-09-30', 'to' => '2026-09-30'])->json('data.summary');
        $this->assertSame([0, 0], [$september['active'], $september['delivered_orders']]);
        $this->assertSame([null, null], [$september['repeat_rate'], $september['frequency']]);
    }

    public function test_months_of_the_period_and_the_return_within_thirty_days(): void
    {
        $this->seedOrders();
        // July: two new customers; one came back a second short of 30 days (counts), the other exactly 30 days later
        // (does not: "within 30 days" is less than 30 days, the rule of the platform's reports)
        $onTime = $this->makeCustomer();
        $late = $this->makeCustomer();
        $this->order($onTime, '2026-07-01 05:00:00', 10000);
        $this->order($onTime, '2026-07-31 04:59:59', 10000);
        $this->order($late, '2026-07-01 05:00:00', 10000);
        $this->order($late, '2026-07-31 05:00:00', 10000);
        $this->rollup();

        $months = $this->api($this->owner, 'customers', ['from' => '2026-07-01', 'to' => '2026-10-21'])->assertOk()->json('data.months');

        $this->assertSame([
            ['month' => '2026-07', 'new' => 2, 'returning' => 0, 'active' => 2, 'returned_30d' => '50.0', 'complete' => true],
            // Aziz: 10 August, back on 5 September
            ['month' => '2026-08', 'new' => 1, 'returning' => 0, 'active' => 1, 'returned_30d' => '100.0', 'complete' => true],
            // The deleted account is still a customer of September in the counts. 30.09 + 30 days has not passed
            ['month' => '2026-09', 'new' => 1, 'returning' => 1, 'active' => 2, 'returned_30d' => null, 'complete' => false],
            ['month' => '2026-10', 'new' => 3, 'returning' => 1, 'active' => 4, 'returned_30d' => null, 'complete' => false],
        ], $months);

        // A month the period only touches counts the period's days of it: from 6 September Aziz's order of the 5th is out
        $part = $this->api($this->owner, 'customers', ['from' => '2026-09-06', 'to' => '2026-10-21'])->assertOk()->json('data.months');
        $this->assertSame(['month' => '2026-09', 'new' => 1, 'returning' => 0, 'active' => 1, 'returned_30d' => null, 'complete' => false], $part[0]);
        // A month without a new customer has no share
        $this->travelTo(Carbon::parse('2027-01-10 07:00:00', 'UTC'));
        $empty = $this->api($this->owner, 'customers', ['from' => '2026-11-01', 'to' => '2026-11-30'])->assertOk()->json('data.months');
        $this->assertSame([['month' => '2026-11', 'new' => 0, 'returning' => 0, 'active' => 0, 'returned_30d' => null, 'complete' => true]], $empty);
    }

    public function test_a_customer_the_rollup_has_not_seen_yet_is_new_once(): void
    {
        $this->seedOrders();
        // Ordered after the night run: no row in the rollup yet
        $fresh = $this->makeCustomer();
        $this->order($fresh, '2026-09-29 08:00:00', 10000);
        $this->order($fresh, '2026-10-21 06:00:00', 10000);

        $data = $this->api($this->owner, 'customers', ['from' => '2026-09-01', 'to' => '2026-10-21'])->assertOk()->json('data');

        // September: the deleted account and the fresh one are new; October: Bekzod, Dilnoza and the owner
        $this->assertSame([2, 3], array_column($data['months'], 'new'));
        $this->assertSame([1, 2], array_column($data['months'], 'returning'));
        $this->assertSame([5, 1], [$data['summary']['new'], $data['summary']['returning']]);
    }

    public function test_the_regulars_list_is_short_names_masked_phones_and_no_staff(): void
    {
        $this->seedOrders();
        // One order only: not a regular
        $this->order($this->makeCustomer(0, ['name' => 'Bir Marta']), '2026-10-08 08:00:00', 900000);
        $this->rollup();

        $top = $this->api($this->owner, 'customers', self::OCTOBER)->assertOk()->json('data.top');

        $this->assertCount(3, $top);
        $this->assertSame(['key', 'name', 'phone', 'orders', 'revenue', 'last_order_on'], array_keys($top[0]));
        // All time, not the period: Aziz has four orders
        $this->assertSame(['name' => 'Aziz R.', 'phone' => '+998 90 *** ** 67', 'orders' => 4, 'revenue' => '220000.00', 'last_order_on' => '2026-10-10'], array_slice($top[0], 1));
        // Equal orders: the larger revenue first. A name with a handle or a digit is not shown
        $this->assertSame(['name' => 'Mijoz', 'phone' => '+998 97 *** ** 21', 'orders' => 2, 'revenue' => '55000.50', 'last_order_on' => '2026-10-15'], array_slice($top[1], 1));
        $this->assertSame(['name' => 'Bekzod', 'phone' => '+998 93 *** ** 33', 'orders' => 2, 'revenue' => '50000.00', 'last_order_on' => '2026-10-20'], array_slice($top[2], 1));
        foreach ($top as $row) {
            // "c" first: a code of digits only would become a number in a spreadsheet
            $this->assertMatchesRegularExpression('/^c[0-9a-f]{11}$/', $row['key']);
        }
        // The HMAC has its own label
        $this->assertSame($this->key($this->aziz), $top[0]['key']);
        $this->assertNotSame(substr(hash_hmac('sha256', $this->store->id . ':' . $this->aziz->id, (string) config('app.key')), 0, 12), $top[0]['key']);

        // The same customer at another store has another key: two owners cannot match their lists
        $theirs = $this->api($this->foreignOwner, 'customers', self::OCTOBER)->assertOk()->json('data.top');
        $this->assertSame([['Aziz R.', 5, '3885000.00']], array_map(fn (array $row) => [$row['name'], $row['orders'], $row['revenue']], $theirs));
        $this->assertNotSame($top[0]['key'], $theirs[0]['key']);
    }

    public function test_the_list_holds_twenty_customers_at_most(): void
    {
        foreach (range(1, 23) as $n) {
            $customer = $this->makeCustomer();
            foreach (range(1, 2 + ($n % 3)) as $day) {
                $this->order($customer, "2026-10-0{$day} 08:00:00", 1000 * $n);
            }
        }
        $this->rollup();

        $top = $this->api($this->owner, 'customers', self::OCTOBER)->assertOk()->json('data.top');

        $this->assertCount(20, $top);
        $orders = array_column($top, 'orders');
        $sorted = $orders;
        rsort($sorted);
        $this->assertSame($sorted, $orders);
        $this->assertSame(4, $orders[0]);
    }

    public function test_a_branch_bound_manager_gets_their_branch_and_no_list(): void
    {
        $this->seedOrders();

        $data = $this->api($this->manager, 'customers', self::OCTOBER)->assertOk()->json('data');

        $this->assertSame($this->branch->id, $data['branch_id']);
        $this->assertNull($data['top']);
        // Without Aziz's order at the second branch
        $this->assertSame([4, 8, '185000.50'], [$data['summary']['active'], $data['summary']['delivered_orders'], $data['summary']['revenue']]);
        $this->assertSame(['orders' => 1, 'revenue' => '120000.00'], $data['anonymous']);
        // New and returning are about the whole store (the first order at any branch): a caller bound to one branch
        // does not get them, nor anything they could be worked out from
        $this->assertSame(
            ['new' => null, 'returning' => null, 'repeat_rate' => null, 'new_revenue' => null, 'returning_revenue' => null],
            array_intersect_key($data['summary'], array_flip(['new', 'returning', 'repeat_rate', 'new_revenue', 'returning_revenue'])),
        );
        $this->assertSame('2.00', $data['summary']['frequency']);
        $this->assertSame([['month' => '2026-10', 'new' => null, 'returning' => null, 'active' => 4, 'returned_30d' => null, 'complete' => false]], $data['months']);
        $this->assertSame([1, 2, 1, 0, 0], array_column($data['histogram'], 'customers'));
        // Also for a month whose 30 days have passed
        $august = $this->api($this->manager, 'customers', ['from' => '2026-08-01', 'to' => '2026-08-31'])->assertOk()->json('data.months.0');
        $this->assertSame(['month' => '2026-08', 'new' => null, 'returning' => null, 'active' => 1, 'returned_30d' => null, 'complete' => true], $august);
        // The owner asking for the same branch keeps them: Aziz is a returning customer at either branch
        $asOwner = $this->api($this->owner, 'customers', self::OCTOBER + ['branch_id' => $this->branch->id])->assertOk()->json('data');
        $this->assertSame($data['summary']['revenue'], $asOwner['summary']['revenue']);
        $this->assertSame([3, 1, '25.0', '135000.50', '50000.00'], [$asOwner['summary']['new'], $asOwner['summary']['returning'], $asOwner['summary']['repeat_rate'], $asOwner['summary']['new_revenue'], $asOwner['summary']['returning_revenue']]);
        $this->assertSame([3, 1], [$asOwner['months'][0]['new'], $asOwner['months'][0]['returning']]);
        // The two answers are kept apart
        $this->app['auth']->forgetGuards();
        $this->assertNull($this->actingAs($this->manager, 'sanctum')->json('GET', '/api/v1/owner/reports/customers', self::OCTOBER)->assertOk()->json('data.summary.new'));

        $this->api($this->manager, 'customers', self::OCTOBER + ['branch_id' => $this->otherBranch->id])->assertStatus(403);
        $this->api($this->manager, 'cohorts')->assertStatus(403)->assertJsonPath('data.reason', 'store_wide_report');
        $this->api($this->manager, 'cohorts', ['branch_id' => $this->branch->id])->assertStatus(403)->assertJsonPath('data.reason', 'store_wide_report');
        $this->api($this->manager, 'export', ['report' => 'cohorts'])->assertStatus(403)->assertJsonPath('data.reason', 'store_wide_report');

        // The owner asking for one branch: that branch, and no list either (the list is the whole store's)
        $branch = $this->api($this->owner, 'customers', self::OCTOBER + ['branch_id' => $this->otherBranch->id])->assertOk()->json('data');
        $this->assertSame([$this->otherBranch->id, null, 1, '70000.00'], [$branch['branch_id'], $branch['top'], $branch['summary']['active'], $branch['summary']['revenue']]);
        $this->api($this->owner, 'customers', self::OCTOBER + ['branch_id' => $this->foreignBranch->id])->assertStatus(404);

        $file = $this->api($this->manager, 'export', self::OCTOBER + ['report' => 'customers'])->assertOk()->streamedContent();
        $this->assertStringNotContainsString('Doimiy mijozlar', $file);
        $this->assertStringNotContainsString('Aziz', $file);
        $this->assertStringContainsString("\"Faol mijozlar\",4\n\"Yangi mijozlar\",\n\"Qaytgan mijozlar\",\n", $file);
        $this->assertStringContainsString("\"Yangi mijozlar tushumi (so'm)\",\n\"Qaytgan mijozlar tushumi (so'm)\",\n", $file);
        $this->assertStringContainsString("2026-10,,,4,\n", $file);
        // The audit line carries the branch (the column, and the payload)
        $line = AuditLog::where('action', 'reports.customers_exported')->latest('id')->firstOrFail();
        $this->assertSame([$this->manager->id, $this->store->id, $this->branch->id], [(int) $line->user_id, (int) $line->store_id, (int) $line->branch_id]);
        $this->assertSame($this->branch->id, $line->payload_json['branch_id']);

        $cashier = $this->makeStaff(UserRole::CASHIER, $this->branch);
        $this->api($cashier, 'customers', self::OCTOBER)->assertStatus(403);
        $this->api($cashier, 'cohorts')->assertStatus(403);
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/owner/reports/customers?from=2026-10-01&to=2026-10-21')->assertStatus(401);
        $this->getJson('/api/v1/owner/reports/cohorts')->assertStatus(401);
    }

    public function test_cohorts_by_the_month_of_the_first_order(): void
    {
        $this->seedOrders();

        $data = $this->api($this->owner, 'cohorts', ['months' => 6])->assertOk()->json('data');

        $this->assertSame(['Asia/Tashkent', 6, true, '2026-10-21T07:00:00+00:00', 'created_at'], [$data['timezone'], $data['months'], $data['collecting'], $data['computed_at'], $data['basis']]);
        $this->assertSame(['2026-05', '2026-06', '2026-07', '2026-08', '2026-09', '2026-10'], array_column($data['cohorts'], 'cohort'));
        // A month without a new customer: no share, the months it has had are zeros
        $this->assertSame([
            'cohort' => '2026-06', 'customers' => 0, 'retention' => [null, null, null, null, null, null], 'orders' => [0, 0, 0, 0, 0, null],
            'revenue' => ['0.00', '0.00', '0.00', '0.00', '0.00', null], 'ltv' => [null, null, null, null, null, null],
        ], $data['cohorts'][1]);
        // Aziz alone: August, September, two orders in October; November has not started
        $this->assertSame([
            'cohort' => '2026-08', 'customers' => 1, 'retention' => ['100.0', '100.0', '100.0', null, null, null], 'orders' => [1, 1, 2, null, null, null],
            'revenue' => ['40000.00', '60000.00', '120000.00', null, null, null], 'ltv' => ['40000.00', '100000.00', '220000.00', null, null, null],
        ], $data['cohorts'][3]);
        // September: the account deleted since (six orders), nobody in October
        $this->assertSame([[1, ['100.0', '0.0', null, null, null, null], ['30000.00', '30000.00', null, null, null, null]]], [[$data['cohorts'][4]['customers'], $data['cohorts'][4]['retention'], $data['cohorts'][4]['ltv']]]);
        // October: Bekzod, Dilnoza (00:30 of the 1st in Tashkent) and the owner
        $this->assertSame([3, ['100.0', null, null, null, null, null], [7], ['45000.17']], [$data['cohorts'][5]['customers'], $data['cohorts'][5]['retention'], array_slice($data['cohorts'][5]['orders'], 0, 1), array_slice($data['cohorts'][5]['ltv'], 0, 1)]);

        // Every customer of the rollup is in exactly one cohort
        $this->assertSame(DB::table('store_customer_stats')->where('store_id', $this->store->id)->count(), array_sum(array_column($data['cohorts'], 'customers')));

        $default = $this->api($this->owner, 'cohorts')->assertOk()->json('data');
        $this->assertSame([12, 12, '2025-11'], [$default['months'], count($default['cohorts']), $default['cohorts'][0]['cohort']]);
        $this->assertCount(12, $default['cohorts'][0]['retention']);
        $this->api($this->owner, 'cohorts', ['months' => 5])->assertStatus(422)->assertJsonValidationErrors(['months']);
        $this->api($this->owner, 'cohorts', ['months' => 25])->assertStatus(422)->assertJsonValidationErrors(['months']);
        $this->api($this->owner, 'cohorts', ['months' => 24])->assertOk();

        // The other store sees its own cohort only
        $theirs = $this->api($this->foreignOwner, 'cohorts', ['months' => 6])->assertOk()->json('data.cohorts');
        $this->assertSame([0, 0, 0, 0, 0, 1], array_column($theirs, 'customers'));
        $this->assertSame('3885000.00', $theirs[5]['revenue'][0]);
    }

    public function test_the_period_is_validated(): void
    {
        $this->api($this->owner, 'customers')->assertStatus(422)->assertJsonValidationErrors(['from', 'to']);
        $this->api($this->owner, 'customers', ['from' => '2026-10-10', 'to' => '2026-10-01'])->assertStatus(422)->assertJsonValidationErrors(['to']);
        $this->api($this->owner, 'customers', ['from' => '10.10.2026', 'to' => '2026-10-11'])->assertStatus(422)->assertJsonValidationErrors(['from']);
        $this->api($this->owner, 'customers', ['from' => '2025-10-20', 'to' => '2026-10-21'])->assertStatus(422)->assertJsonValidationErrors(['to']);
        $this->api($this->owner, 'customers', ['from' => '2025-10-21', 'to' => '2026-10-21'])->assertOk();
        $this->api($this->owner, 'customers', self::OCTOBER + ['branch_id' => 'abc'])->assertStatus(422);
        $this->api($this->owner, 'export', self::OCTOBER + ['report' => 'customers', 'format' => 'pdf'])->assertStatus(422);
        $this->api($this->owner, 'export', ['report' => 'customers'])->assertStatus(422)->assertJsonValidationErrors(['from', 'to']);
        $this->api($this->owner, 'export', ['report' => 'cohorts', 'months' => 30])->assertStatus(422)->assertJsonValidationErrors(['months']);
    }

    public function test_a_list_in_place_of_a_value_is_a_validation_error(): void
    {
        foreach (['customers', 'sales', 'branches'] as $path) {
            $this->api($this->owner, $path, ['from' => ['2026-10-01'], 'to' => '2026-10-21'])->assertStatus(422)->assertJsonValidationErrors(['from']);
            $this->api($this->owner, $path, ['from' => '2026-10-01', 'to' => ['2026-10-21']])->assertStatus(422)->assertJsonValidationErrors(['to']);
        }
        foreach (['customers', 'sales'] as $report) {
            $this->api($this->owner, 'export', ['report' => $report, 'from' => ['2026-10-01'], 'to' => '2026-10-21'])->assertStatus(422)->assertJsonValidationErrors(['from']);
        }
        $this->api($this->owner, 'export', self::OCTOBER + ['report' => ['customers']])->assertStatus(422)->assertJsonValidationErrors(['report']);
        $this->api($this->owner, 'export', self::OCTOBER + ['report' => ['sales', 'orders']])->assertStatus(422)->assertJsonValidationErrors(['report']);
        $this->api($this->owner, 'cohorts', ['months' => ['12']])->assertStatus(422)->assertJsonValidationErrors(['months']);
        // The order of the two days is still checked, with its own message
        $this->api($this->owner, 'sales', ['from' => '2026-10-10', 'to' => '2026-10-01'])->assertStatus(422)
            ->assertJsonPath('errors.to.0', "Tugash sanasi boshlanish sanasidan oldin bo'lishi mumkin emas.");
        $this->api($this->owner, 'customers', ['from' => '2026-10-10', 'to' => '2026-10-01'])->assertStatus(422)
            ->assertJsonPath('errors.to.0', "Tugash sanasi boshlanish sanasidan oldin bo'lishi mumkin emas.");
        $this->api($this->owner, 'customers', ['from' => '2026-10-10', 'to' => '2026-10-10'])->assertOk();
    }

    /** S1: a report about people is not for a PIN session on a shared terminal (as /owner/reports/day) */
    public function test_a_staff_pin_session_is_refused(): void
    {
        $this->seedOrders();
        $token = $this->pinSession($this->owner);
        $october = http_build_query(self::OCTOBER);

        foreach (["customers?{$october}", 'cohorts', "export?report=customers&{$october}", 'export?report=cohorts', "export?report=customers&format=xlsx&{$october}"] as $uri) {
            $this->bearerJson('GET', "/api/v1/owner/reports/{$uri}", $token)->assertForbidden()->assertJsonPath('data.reason', 'staff_session_not_allowed');
        }
        $this->assertSame(0, AuditLog::where('action', 'reports.customers_exported')->count());
        // The sales file stays as it was for the session
        $this->bearerJson('GET', "/api/v1/owner/reports/export?report=sales&{$october}", $token)->assertOk();
    }

    /** N3: a RIZQIM team member who ordered at the store is not shown to it */
    public function test_the_platform_team_is_not_in_the_list(): void
    {
        $this->seedOrders();
        $team = [
            $this->makeCustomer(0, ['name' => 'Platforma Xodimi', 'role' => UserRole::PLATFORM]),
            $this->makeCustomer(0, ['name' => 'Super Admin', 'role' => UserRole::SUPER_ADMIN]),
            $this->makeCustomer(0, ['name' => 'Sotuv Xodimi']),
        ];
        $team[2]->forceFill(['platform_role' => 'sales'])->save();
        foreach ($team as $member) {
            foreach (range(1, 9) as $day) {
                $this->order($member, "2026-10-0{$day} 10:00:00", 50000);
            }
        }
        $this->rollup();

        $data = $this->api($this->owner, 'customers', self::OCTOBER)->assertOk()->json('data');

        $this->assertSame(['Aziz R.', 'Mijoz', 'Bekzod'], array_column($data['top'], 'name'));
        // They are customers in the counts, as the store's own staff
        $this->assertSame(7, $data['summary']['active']);
    }

    /** B7: before the first night run nobody's first order is known: "not counted yet", not "everybody is new" */
    public function test_before_the_first_rollup_new_and_returning_are_unknown(): void
    {
        $this->order($this->aziz, '2026-08-10 08:00:00', 40000);
        $this->order($this->aziz, '2026-10-05 08:00:00', 50000);
        $this->order($this->bek, '2026-10-02 08:00:00', 30000);

        $data = $this->api($this->owner, 'customers', ['from' => '2026-08-01', 'to' => '2026-10-21'])->assertOk()->json('data');

        $this->assertSame([true, null], [$data['collecting'], $data['computed_at']]);
        $this->assertSame([
            'active' => 2, 'new' => null, 'returning' => null, 'repeat_rate' => null, 'delivered_orders' => 3, 'frequency' => '1.50',
            'revenue' => '120000.00', 'new_revenue' => null, 'returning_revenue' => null, 'partially_refunded' => '0.00',
        ], $data['summary']);
        $this->assertSame([
            ['month' => '2026-08', 'new' => null, 'returning' => null, 'active' => 1, 'returned_30d' => null, 'complete' => true],
            ['month' => '2026-09', 'new' => null, 'returning' => null, 'active' => 0, 'returned_30d' => null, 'complete' => false],
            ['month' => '2026-10', 'new' => null, 'returning' => null, 'active' => 2, 'returned_30d' => null, 'complete' => false],
        ], $data['months']);
        $this->assertSame([1, 1, 0, 0, 0], array_column($data['histogram'], 'customers'));
        $this->assertSame([], $data['top']);

        // After the run they are numbers
        $this->rollup();
        $after = $this->api($this->owner, 'customers', ['from' => '2026-08-01', 'to' => '2026-10-21'])->assertOk()->json('data.summary');
        $this->assertSame([2, 0], [$after['new'], $after['returning']]);
    }

    /** B4: `?months=` (empty) is the default, in the answer, the file and the audit line */
    public function test_an_empty_months_is_the_default(): void
    {
        $this->seedOrders();

        $data = $this->api($this->owner, 'cohorts', ['months' => ''])->assertOk()->json('data');
        $this->assertSame([12, 12], [$data['months'], count($data['cohorts'])]);

        $file = $this->api($this->owner, 'export', ['report' => 'cohorts', 'months' => '']);
        $file->assertOk();
        $this->assertStringContainsString('rizqim_cohorts_20251101_20261021.csv', (string) $file->headers->get('content-disposition'));
        $this->assertSame(['report' => 'cohorts', 'format' => 'csv', 'months' => 12], AuditLog::where('action', 'reports.customers_exported')->latest('id')->firstOrFail()->payload_json);
        $this->api($this->owner, 'export', ['report' => 'cohorts']);
        $this->assertSame(12, AuditLog::where('action', 'reports.customers_exported')->latest('id')->firstOrFail()->payload_json['months']);
    }

    /** B8: the audit line says a file was handed over: none when it could not be built */
    public function test_a_download_is_recorded_only_when_the_file_was_built(): void
    {
        $this->seedOrders();
        $this->app->bind(\App\Services\Order\SalesInsightsExport::class, fn () => throw new \RuntimeException('no file'));

        $this->api($this->owner, 'export', self::OCTOBER + ['report' => 'customers'])->assertStatus(500);
        $this->api($this->owner, 'export', ['report' => 'cohorts', 'format' => 'xlsx'])->assertStatus(500);
        $this->assertSame(0, AuditLog::where('action', 'reports.customers_exported')->count());

        unset($this->app[\App\Services\Order\SalesInsightsExport::class]);
        $this->api($this->owner, 'export', self::OCTOBER + ['report' => 'customers', 'branch_id' => $this->otherBranch->id])->assertOk();
        $line = AuditLog::where('action', 'reports.customers_exported')->sole();
        $this->assertSame([$this->owner->id, $this->store->id, $this->otherBranch->id], [(int) $line->user_id, (int) $line->store_id, (int) $line->branch_id]);
        $this->assertSame(['report' => 'customers', 'format' => 'csv', 'from' => '2026-10-01', 'to' => '2026-10-21', 'branch_id' => $this->otherBranch->id], $line->payload_json);
        // A file of the whole store has no branch
        $this->api($this->owner, 'export', self::OCTOBER + ['report' => 'customers'])->assertOk();
        $this->assertNull(AuditLog::where('action', 'reports.customers_exported')->latest('id')->firstOrFail()->branch_id);
    }

    public function test_switched_off_the_answers_have_the_same_shape_and_nothing_is_read(): void
    {
        $this->seedOrders();
        $on = [
            $this->api($this->owner, 'customers', self::OCTOBER)->assertOk()->json('data'),
            $this->api($this->owner, 'cohorts', ['months' => 6])->assertOk()->json('data'),
        ];
        config(['analytics.customers.enabled' => false]);
        $reads = 0;
        DB::listen(function (QueryExecuted $query) use (&$reads) {
            $reads += preg_match('/store_customer_stats|store_cohort_stats|from "orders"|order_refund_requests/', $query->sql);
        });

        $customers = $this->api($this->owner, 'customers', self::OCTOBER)->assertOk()->json('data');
        $cohorts = $this->api($this->owner, 'cohorts', ['months' => 6])->assertOk()->json('data');
        $file = $this->api($this->owner, 'export', self::OCTOBER + ['report' => 'customers'])->assertOk()->streamedContent();

        $this->assertSame(0, $reads);
        $this->assertSame([false, null], [$customers['collecting'], $customers['computed_at']]);
        $this->assertSame([
            'active' => 0, 'new' => 0, 'returning' => 0, 'repeat_rate' => null, 'delivered_orders' => 0, 'frequency' => null,
            'revenue' => '0.00', 'new_revenue' => '0.00', 'returning_revenue' => '0.00', 'partially_refunded' => '0.00',
        ], $customers['summary']);
        $this->assertSame(['orders' => 0, 'revenue' => '0.00'], $customers['anonymous']);
        $this->assertSame([['month' => '2026-10', 'new' => 0, 'returning' => 0, 'active' => 0, 'returned_30d' => null, 'complete' => false]], $customers['months']);
        $this->assertSame([0, 0, 0, 0, 0], array_column($customers['histogram'], 'customers'));
        $this->assertSame([], $customers['top']);
        $this->assertSame([false, null, 6, [0, 0, 0, 0, 0, 0]], [$cohorts['collecting'], $cohorts['computed_at'], count($cohorts['cohorts']), array_column($cohorts['cohorts'], 'customers')]);
        $this->assertStringNotContainsString('Aziz', $file);
        // The same keys, level by level
        $this->assertSame($this->shape($on[0]), $this->shape(array_replace($customers, ['top' => [$on[0]['top'][0]]])));
        $this->assertSame($this->shape($on[1]), $this->shape($cohorts));
    }

    public function test_the_files_hold_the_same_figures_and_never_a_phone(): void
    {
        $this->seedOrders();

        $response = $this->api($this->owner, 'export', ['report' => 'customers', 'from' => '2026-08-01', 'to' => '2026-10-21']);
        $response->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8');
        $this->assertStringContainsString('rizqim_customers_20260801_20261021.csv', (string) $response->headers->get('content-disposition'));
        $csv = $response->streamedContent();
        $lines = array_map(fn (string $line) => str_getcsv($line, ',', '"', ''), array_values(array_filter(explode("\n", substr($csv, 3)))));
        $this->assertSame('Mijozlar: 2026-08-01 — 2026-10-21 · Asia/Tashkent · created_at', $lines[0][0]);
        $this->assertContains(['Faol mijozlar', '5'], $lines);
        $this->assertContains(['Yangi mijozlar', '5'], $lines);
        $this->assertContains(['Mijozlar tushumi (so\'m)', '385000.50'], $lines);
        $this->assertContains(['Mijozsiz buyurtmalar tushumi (so\'m)', '150000.00'], $lines);
        $this->assertContains(['2026-08', '1', '0', '1', '100'], $lines);
        $this->assertContains(['2026-10', '3', '1', '4', ''], $lines);
        $this->assertContains(['Doimiy mijozlar (barcha davr)'], $lines);
        $this->assertContains(['Mijoz kodi', 'Mijoz', 'Buyurtmalar', "Tushum (so'm)", 'Oxirgi buyurtma'], $lines);
        $this->assertContains([$this->key($this->aziz), 'Aziz R.', '4', '220000.00', '2026-10-10'], $lines);
        // The buckets as texts: "3-4" and "5-9" would be read as dates by a spreadsheet
        $this->assertContains(['Buyurtmalar soni', 'Mijozlar'], $lines);
        $start = array_search(['Buyurtmalar soni', 'Mijozlar'], $lines, true);
        $this->assertSame(['1 ta', '2 ta', '3–4 ta', '5–9 ta', "10 va undan ko'p"], array_column(array_slice($lines, $start + 1, 5), 0));
        $this->assertSame(['0', '2', '2', '1', '0'], array_column(array_slice($lines, $start + 1, 5), 1));
        $this->assertStringNotContainsString('Telefon', $csv);

        $cohorts = $this->api($this->owner, 'export', ['report' => 'cohorts', 'months' => 6]);
        $cohorts->assertOk();
        $this->assertStringContainsString('rizqim_cohorts_20260501_20261021.csv', (string) $cohorts->headers->get('content-disposition'));
        $text = $cohorts->streamedContent();
        $this->assertStringContainsString("2026-08,1,100,100,100,,,\n", $text);
        $this->assertStringContainsString("2026-08,1,40000.00,100000.00,220000.00,,,\n", $text);

        foreach (['customers' => self::OCTOBER, 'cohorts' => ['months' => 6]] as $report => $query) {
            $xlsx = $this->api($this->owner, 'export', $query + ['report' => $report, 'format' => 'xlsx'])->assertOk();
            $xlsx->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            $this->assertStringContainsString($report === 'customers' ? 'Aziz R.' : '2026-08', $this->xlsxText($xlsx));
        }

        // Every download is in the store's audit log: who, which report, which period
        $log = AuditLog::where('action', 'reports.customers_exported')->where('store_id', $this->store->id)->orderBy('id')->get();
        $this->assertCount(4, $log);
        $this->assertSame($this->owner->id, (int) $log[0]->user_id);
        $this->assertSame(['report' => 'customers', 'format' => 'csv', 'from' => '2026-08-01', 'to' => '2026-10-21'], $log[0]->payload_json);
        $this->assertSame(['report' => 'cohorts', 'format' => 'csv', 'months' => 6], $log[1]->payload_json);
        $this->assertSame(0, AuditLog::where('action', 'reports.customers_exported')->where('store_id', $this->foreignStore->id)->count());
    }

    /**
     * T4 design 2, "hard rules for owner responses": every value and key of every new owner answer and every file.
     */
    public function test_no_answer_or_file_holds_a_phone_an_id_or_a_full_name(): void
    {
        $this->seedOrders();
        // A customer whose "name" is a phone, and one with a nine-digit run in it
        $phoneName = $this->makeCustomer(0, ['name' => '+998 90 765 43 21', 'phone' => '998907654321']);
        $digits = $this->makeCustomer(0, ['name' => 'Zuhriddin 901234567', 'phone' => '901234567']);
        foreach ([$phoneName, $digits] as $customer) {
            $this->order($customer, '2026-10-08 08:00:00', 15000);
            $this->order($customer, '2026-10-09 08:00:00', 15000);
        }
        $this->rollup();
        $wide = ['from' => '2026-07-01', 'to' => '2026-10-21'];

        $json = [
            'customers' => $this->api($this->owner, 'customers', $wide)->assertOk()->json(),
            'customers of a branch' => $this->api($this->owner, 'customers', $wide + ['branch_id' => $this->branch->id])->assertOk()->json(),
            'customers of the manager' => $this->api($this->manager, 'customers', $wide)->assertOk()->json(),
            'cohorts' => $this->api($this->owner, 'cohorts', ['months' => 24])->assertOk()->json(),
        ];
        $files = [
            'customers.csv' => $this->api($this->owner, 'export', $wide + ['report' => 'customers'])->assertOk()->streamedContent(),
            'customers.xlsx' => $this->xlsxText($this->api($this->owner, 'export', $wide + ['report' => 'customers', 'format' => 'xlsx'])->assertOk()),
            'cohorts.csv' => $this->api($this->owner, 'export', ['report' => 'cohorts', 'months' => 24])->assertOk()->streamedContent(),
            'cohorts.xlsx' => $this->xlsxText($this->api($this->owner, 'export', ['report' => 'cohorts', 'months' => 24, 'format' => 'xlsx'])->assertOk()),
        ];
        $this->assertCount(5, $json['customers']['data']['top']);

        $people = User::query()->whereIn('id', [$this->aziz->id, $this->bek->id, $this->dilnoza->id, $this->gone->id, $phoneName->id, $digits->id, $this->owner->id])->get();
        $forbiddenKeys = ['user_id', 'telegram_id', 'address', 'phone_full', 'email', 'id', 'customer_id', 'full_name', 'username', 'first_name', 'last_name'];

        $walked = 0;
        $walk = function (mixed $node, string $path) use (&$walk, &$walked, $forbiddenKeys, $people): void {
            if (is_array($node)) {
                foreach ($node as $key => $value) {
                    if (is_string($key)) {
                        $this->assertNotContains($key, $forbiddenKeys, "{$path}.{$key}");
                    }
                    $walk($value, "{$path}.{$key}");
                }

                return;
            }
            $walked++;
            $text = is_bool($node) || $node === null ? '' : (string) $node;
            // The opaque key is hex (it may hold a run of digits by chance); its form is its own check
            if (str_ends_with($path, '.key')) {
                $this->assertMatchesRegularExpression('/^c[0-9a-f]{11}$/', $text, $path);

                return;
            }
            $this->assertPersonFree($text, $path, $people);
            // A phone in an answer is masked: only its first two and last two digits
            if (str_ends_with($path, '.phone') && $text !== '') {
                $this->assertMatchesRegularExpression('/^(\+998 )?\d{2} \*{3} \*{2} \d{2}$/', $text, $path);
            }
        };
        foreach ($json as $name => $body) {
            $walk($body, $name);
        }
        $this->assertGreaterThan(300, $walked);

        foreach ($files as $name => $file) {
            $this->assertNotSame('', $file);
            $file = str_replace(array_column($json['customers']['data']['top'], 'key'), 'KEY', $file);
            $this->assertPersonFree($file, $name, $people);
            // A file has no phone at all, masked or not
            $this->assertStringNotContainsString('+998', $file, $name);
            $this->assertStringNotContainsString('***', $file, $name);
            $this->assertDoesNotMatchRegularExpression('/telefon|phone/iu', $file, $name);
            foreach ($forbiddenKeys as $key) {
                if ($key !== 'id') {
                    $this->assertStringNotContainsString($key, $file, $name);
                }
            }
        }
        // The names as shown
        $this->assertSame(['Aziz R.', 'Mijoz', 'Bekzod', 'Mijoz', 'Mijoz'], array_column($json['customers']['data']['top'], 'name'));
    }

    public function test_the_reads_name_the_store(): void
    {
        $this->seedOrders();
        $queries = [];
        DB::listen(function (QueryExecuted $query) use (&$queries) {
            if (preg_match('/store_customer_stats|store_cohort_stats/', $query->sql)) {
                $queries[] = $query->sql;
            }
        });

        $this->api($this->owner, 'customers', self::OCTOBER)->assertOk();
        $this->api($this->owner, 'cohorts')->assertOk();

        $this->assertGreaterThanOrEqual(4, count($queries));
        foreach ($queries as $sql) {
            $this->assertMatchesRegularExpression('/"(store_customer_stats|store_cohort_stats|s)"\."store_id" = \?/', $sql);
            $this->assertStringNotContainsString('"users"."telegram_id"', $sql);
        }
    }

    public function test_the_answer_is_kept_for_two_minutes_per_store_branch_and_period(): void
    {
        $this->seedOrders();
        $ask = function (User $user, array $query): array {
            $this->app['auth']->forgetGuards();

            return $this->actingAs($user, 'sanctum')->json('GET', '/api/v1/owner/reports/customers', $query)->assertOk()->json('data');
        };
        Cache::flush();
        $first = $ask($this->owner, self::OCTOBER);
        $this->order($this->makeCustomer(), '2026-10-20 08:00:00', 10000);

        $this->assertSame($first['summary'], $ask($this->owner, self::OCTOBER)['summary']);
        // Another branch, another period and another store are other answers
        $this->assertSame(4, $ask($this->owner, self::OCTOBER + ['branch_id' => $this->branch->id])['summary']['new']);
        $this->assertSame(1, $ask($this->owner, ['from' => '2026-10-20', 'to' => '2026-10-21'])['summary']['new']);
        $this->assertSame(1, $ask($this->foreignOwner, self::OCTOBER)['summary']['active']);
        $this->travel(121)->seconds();
        $this->assertSame(4, $ask($this->owner, self::OCTOBER)['summary']['new']);
    }

    private function key(User $customer): string
    {
        return 'c' . substr(hash_hmac('sha256', 'customer-key|' . $this->store->id . '|' . $customer->id, (string) config('app.key')), 0, 11);
    }

    /** @param  \Illuminate\Support\Collection<int, User>  $people */
    private function assertPersonFree(string $text, string $where, $people): void
    {
        $this->assertDoesNotMatchRegularExpression('/\+?998\d{9}/', $text, $where);
        $this->assertDoesNotMatchRegularExpression('/(?<![\d.])\d{9}(?!\d)/', $text, "{$where}: an unmasked 9-digit run");
        foreach ($people as $person) {
            $phone = preg_replace('/\D/', '', (string) $person->phone);
            $this->assertStringNotContainsString(substr($phone, -9), preg_replace('/\D/', '', $text), "{$where}: the phone of {$person->name}");
            if ($person->telegram_id !== null) {
                $this->assertStringNotContainsString((string) $person->telegram_id, $text, "{$where}: a Telegram id");
            }
        }
        foreach (['Rahimov', 'Karimovich', 'dilnoza', 'Yusupova', 'Mijozov', 'Ketgan', 'Zuhriddin'] as $name) {
            $this->assertStringNotContainsStringIgnoringCase($name, $text, $where);
        }
    }

    private function xlsxText(TestResponse $response): string
    {
        $zip = new \ZipArchive();
        $this->assertTrue($zip->open($response->baseResponse->getFile()->getPathname()));
        $text = '';
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $text .= $zip->getFromIndex($i);
        }
        $zip->close();

        return $text;
    }

    /** The keys of a value, level by level (a list: the keys of its first row) */
    private function shape(mixed $value): mixed
    {
        if (!is_array($value)) {
            return null;
        }
        if (array_is_list($value)) {
            return $value === [] ? [] : [$this->shape($value[0])];
        }

        return array_map(fn (mixed $item) => $this->shape($item), $value);
    }
}
