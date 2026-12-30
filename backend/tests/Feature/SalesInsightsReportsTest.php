<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\Permission;
use App\Enums\UserRole;
use App\Models\Order;
use App\Models\OrderStatusHistory;
use App\Models\StoreRating;
use App\Models\User;
use App\Services\Admin\Orders\StoreQualityService;
use App\Services\Auth\PermissionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use OpenSpout\Reader\XLSX\Reader;
use Tests\TestCase;

/**
 * Plan steps 9 and 19: weekdays, the weekday x hour heat map, comparison with an earlier period, the branch table,
 * cancellations, service quality and their CSV / Excel files. Orders by the day they were placed in the store's time zone.
 */
class SalesInsightsReportsTest extends TestCase
{
    use RefreshDatabase;
    use ManagementFixtures;

    private const WEEK = '?from=2026-10-12&to=2026-10-21'; // Monday .. Wednesday of the next week, 10 days

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-10-21 07:00:00', 'UTC'));
        Cache::flush();
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class); // the file limiter is not under test
        $this->setUpManagement();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function order(OrderStatus $status, string $createdAtUtc, array $attributes = []): Order
    {
        $total = $attributes['total_price'] ?? 50000;

        return $this->makeOrder($status, array_merge([
            'created_at' => $createdAtUtc,
            'updated_at' => $createdAtUtc,
            'subtotal' => $total,
            'total_price' => $total,
        ], $attributes));
    }

    private function fetch(?User $user, string $path): \Illuminate\Testing\TestResponse
    {
        return $this->as($user, 'GET', '/api/v1' . $path);
    }

    /** @return array<string, mixed> */
    private function data(string $path, ?User $user = null): array
    {
        return $this->fetch($user ?? $this->owner, $path)->assertOk()->json('data');
    }

    private function history(Order $order, string $status, string $atUtc, ?int $userId = null): void
    {
        OrderStatusHistory::create(['order_id' => $order->id, 'user_id' => $userId, 'status' => $status, 'created_at' => $atUtc, 'updated_at' => $atUtc]);
    }

    /**
     * Around the local midnight of Sunday 18 -> Monday 19 October (Tashkent is UTC+5), a few statuses, two branches
     * and another store's order that no figure may show.
     */
    private function seedWeek(): void
    {
        $this->order(OrderStatus::DELIVERED, '2026-10-18 18:59:00'); // Sun 23:59 local
        $this->order(OrderStatus::DELIVERED, '2026-10-18 19:01:00', ['total_price' => 70000]); // Mon 00:01 local
        $this->order(OrderStatus::CANCELED, '2026-10-19 07:30:00', ['total_price' => 30000]); // Mon 12:30
        $this->order(OrderStatus::DELIVERED, '2026-10-19 07:45:00', ['branch_id' => $this->otherBranch->id, 'total_price' => 120000]); // Mon 12:45
        $this->order(OrderStatus::REFUNDED, '2026-10-20 08:00:00'); // Tue 13:00
        $this->order(OrderStatus::PREPARING, '2026-10-21 06:00:00'); // Wed 11:00
        $this->order(OrderStatus::DELIVERED, '2026-10-11 19:30:00'); // Mon 12th 00:30 local: the period's first minutes
        // Outside the period (the 11th, Sunday evening local) and another store's
        $this->order(OrderStatus::DELIVERED, '2026-10-11 18:30:00');
        Order::create([
            'store_id' => $this->foreignStore->id, 'branch_id' => $this->foreignBranch->id, 'user_id' => $this->customer->id,
            'status' => OrderStatus::DELIVERED, 'order_type' => 'delivery', 'payment_method' => 'cash', 'total_price' => 999000,
            'created_at' => '2026-10-19 07:30:00', 'updated_at' => '2026-10-19 07:30:00',
        ]);
    }

    // --- weekdays, heat map ------------------------------------------------------------------------------------

    public function test_weekdays_and_the_heat_map_add_up_to_the_summary_around_local_midnight(): void
    {
        $this->seedWeek();

        $data = $this->data('/owner/reports/sales' . self::WEEK . '&include=weekdays,heatmap');

        $this->assertSame('created_at', $data['period']['basis']);
        $this->assertSame(7, $data['summary']['orders_count']);

        $weekdays = array_column($data['weekdays'], null, 'weekday');
        $this->assertCount(7, $data['weekdays']);
        $this->assertSame(['Dushanba', 'Seshanba', 'Chorshanba', 'Payshanba', 'Juma', 'Shanba', 'Yakshanba'], array_column($data['weekdays'], 'label'));
        // 12 Oct (Mon) 00:30 and 19 Oct (Mon) 00:01, 12:30, 12:45: four orders on Monday, three delivered
        $this->assertSame(4, $weekdays[1]['orders']);
        $this->assertSame(3, $weekdays[1]['delivered']);
        $this->assertSame('240000.00', $weekdays[1]['revenue']); // 50 000 + 70 000 + 120 000
        // 18 Oct 23:59 local is still Sunday
        $this->assertSame(1, $weekdays[7]['orders']);
        $this->assertSame(1, $weekdays[2]['orders']);
        $this->assertSame(1, $weekdays[3]['orders']);
        // Mon 12, Tue 13, Wed 14 ... Sun 18, Mon 19, Tue 20, Wed 21
        $this->assertSame([2, 2, 2, 1, 1, 1, 1], array_column($data['weekdays'], 'days'));

        // Reconciliation: weekdays = heat map = summary
        $this->assertSame($data['summary']['orders_count'], array_sum(array_column($data['weekdays'], 'orders')));
        $this->assertSame($data['summary']['delivered_count'], array_sum(array_column($data['weekdays'], 'delivered')));
        $this->assertSame($data['summary']['revenue'], number_format(array_sum(array_map('floatval', array_column($data['weekdays'], 'revenue'))), 2, '.', ''));
        $this->assertSame($data['summary']['orders_count'], $data['heatmap']['total']);

        $heat = array_column($data['heatmap']['rows'], 'hours', 'weekday');
        $this->assertCount(7, $data['heatmap']['rows']);
        $this->assertCount(24, $heat[1]);
        $this->assertSame(1, $heat[7][23]); // Sunday 23:xx
        $this->assertSame(2, $heat[1][0]); // Monday 00:xx: the 12th at 00:30 and the 19th at 00:01
        $this->assertSame(2, $heat[1][12]); // Monday 12:30 and 12:45
        $this->assertSame(2, $data['heatmap']['max']);
        $this->assertSame('Asia/Tashkent', $data['heatmap']['timezone']);

        // Without include nothing changes in the old shape
        $plain = $this->data('/owner/reports/sales' . self::WEEK);
        $this->assertArrayNotHasKey('weekdays', $plain);
        $this->assertArrayNotHasKey('heatmap', $plain);
        $this->assertArrayNotHasKey('previous', $plain);
        $this->assertSame($plain['summary'], $data['summary']);
    }

    public function test_a_store_in_another_timezone_moves_the_cells(): void
    {
        $this->order(OrderStatus::DELIVERED, '2026-10-18 18:59:00'); // Dubai (UTC+4): Sunday 22:59
        $this->store->update(['timezone' => 'Asia/Dubai']);

        $data = $this->data('/owner/reports/sales?from=2026-10-12&to=2026-10-21&include=heatmap');

        $heat = array_column($data['heatmap']['rows'], 'hours', 'weekday');
        $this->assertSame(1, $heat[7][22]);
        $this->assertSame('Asia/Dubai', $data['heatmap']['timezone']);
    }

    public function test_a_branch_manager_gets_their_branch_in_every_block(): void
    {
        $this->seedWeek();

        $data = $this->data('/owner/reports/sales' . self::WEEK . '&include=weekdays,heatmap&compare=previous_period', $this->manager);

        $this->assertSame($this->branch->id, $data['branch_id']);
        $this->assertSame(6, $data['summary']['orders_count']); // the 120 000 order of the other branch is out
        $this->assertSame(6, $data['heatmap']['total']);
        $this->assertSame(6, array_sum(array_column($data['weekdays'], 'orders')));
    }

    public function test_include_and_compare_are_validated(): void
    {
        foreach (['include=hourly', 'include=weekdays,,heatmap', 'compare=last_week', 'include=weekdays;drop'] as $query) {
            $this->fetch($this->owner, '/owner/reports/sales' . self::WEEK . '&' . $query)->assertStatus(422);
        }
        $this->fetch($this->owner, '/owner/reports/sales' . self::WEEK . '&include=heatmap,weekdays,hours')->assertOk();
    }

    // --- compare -----------------------------------------------------------------------------------------------

    public function test_compare_with_the_previous_period_has_the_same_shape_and_a_delta(): void
    {
        $this->seedWeek();
        // The ten days before 12 Oct: 2 Oct .. 11 Oct. The 11th Sunday-evening order is local Sunday 23:30 of the 11th
        $this->order(OrderStatus::DELIVERED, '2026-10-05 08:00:00', ['total_price' => 100000]);
        $this->order(OrderStatus::CANCELED, '2026-10-06 08:00:00');

        $data = $this->data('/owner/reports/sales' . self::WEEK . '&compare=previous_period&include=weekdays');

        $this->assertSame('previous_period', $data['compare']);
        $this->assertSame('2026-10-02', $data['previous']['period']['from']);
        $this->assertSame('2026-10-11', $data['previous']['period']['to']);
        $this->assertSame(10, $data['previous']['period']['days']);
        $this->assertSame(array_keys($data['summary']), array_keys($data['previous']['summary']));
        $this->assertCount(7, $data['previous']['weekdays']);
        // 11 Oct 18:30 UTC is local 23:30 of the 11th: previous period has it, plus the two seeded above
        $this->assertSame(3, $data['previous']['summary']['orders_count']);
        $this->assertSame('150000.00', $data['previous']['summary']['revenue']);

        $delta = $data['delta'];
        $this->assertSame(7 - 3, $delta['orders_count']['absolute']);
        $this->assertSame(133, $delta['orders_count']['percent']);
        $this->assertSame('290000.00', $data['summary']['revenue']);
        $this->assertSame('140000.00', $delta['revenue']['absolute']);
        $this->assertSame(93, $delta['revenue']['percent']);
        $this->assertSame(0, $delta['canceled_count']['absolute']); // one canceled order in each period
        $this->assertSame('72500.00', $data['summary']['average_check']);
    }

    public function test_the_percent_is_null_when_the_earlier_period_had_nothing(): void
    {
        $this->order(OrderStatus::DELIVERED, '2026-10-20 08:00:00');

        $data = $this->data('/owner/reports/sales?from=2026-10-19&to=2026-10-21&compare=previous_period');

        $this->assertSame(0, $data['previous']['summary']['orders_count']);
        $this->assertNull($data['delta']['orders_count']['percent']);
        $this->assertNull($data['delta']['revenue']['percent']);
        $this->assertSame(1, $data['delta']['orders_count']['absolute']);
        $this->assertSame('50000.00', $data['delta']['revenue']['absolute']);
    }

    public function test_previous_year_uses_the_same_dates_and_goes_back_52_weeks_for_a_week(): void
    {
        $this->order(OrderStatus::DELIVERED, '2025-10-20 08:00:00', ['total_price' => 40000]); // Monday 20 Oct 2025
        $this->order(OrderStatus::DELIVERED, '2026-10-19 08:00:00', ['total_price' => 60000]); // Monday 19 Oct 2026

        // Seven days (Mon 19 - Sun 25 Oct 2026): 364 days back, Mon 20 - Sun 26 Oct 2025, weekdays aligned
        $week = $this->data('/owner/reports/sales?from=2026-10-19&to=2026-10-25&compare=previous_year');
        $this->assertSame(['2025-10-20', '2025-10-26'], [$week['previous']['period']['from'], $week['previous']['period']['to']]);
        $this->assertSame('40000.00', $week['previous']['summary']['revenue']);
        $this->assertSame(50, $week['delta']['revenue']['percent']);

        // Any other length: the same calendar dates a year earlier
        $days = $this->data('/owner/reports/sales?from=2026-10-19&to=2026-10-21&compare=previous_year');
        $this->assertSame(['2025-10-19', '2025-10-21'], [$days['previous']['period']['from'], $days['previous']['period']['to']]);
        $this->assertSame('40000.00', $days['previous']['summary']['revenue']);

        // 29 February does not exist the year before: the 28th, no overflow into March
        $leap = $this->data('/owner/reports/sales?from=2028-02-29&to=2028-03-01&compare=previous_year');
        $this->assertSame(['2027-02-28', '2027-03-01'], [$leap['previous']['period']['from'], $leap['previous']['period']['to']]);
    }

    public function test_previous_period_has_the_length_of_the_period_whatever_the_month(): void
    {
        // March (31 days) against the 31 days before it: 29 Jan .. 1 Mar - 1 = 28 Feb
        $march = $this->data('/owner/reports/sales?from=2026-03-01&to=2026-03-31&compare=previous_period');
        $this->assertSame(['2026-01-29', '2026-02-28'], [$march['previous']['period']['from'], $march['previous']['period']['to']]);
        $this->assertSame(31, $march['previous']['period']['days']);
    }

    // --- branches ----------------------------------------------------------------------------------------------

    public function test_the_branch_table_adds_up_to_the_sales_summary(): void
    {
        $this->seedWeek();
        $this->order(OrderStatus::DELIVERED, '2026-10-20 08:00:00', ['branch_id' => null, 'total_price' => 20000]);
        $third = $this->makeBranch($this->store, 'Third Branch'); // no orders: a row of zeros

        // Times of the main branch's delivery order: accepted -> preparing 10 min; out with the courier -> delivered 30 min
        $timed = $this->order(OrderStatus::DELIVERED, '2026-10-20 09:00:00', ['total_price' => 10000]);
        $this->history($timed, 'accepted', '2026-10-20 09:01:00', $this->manager->id);
        $this->history($timed, 'preparing', '2026-10-20 09:11:00', $this->manager->id);
        $this->history($timed, 'on_the_way', '2026-10-20 09:20:00', $this->courier->id);
        $this->history($timed, 'delivered', '2026-10-20 09:50:00', $this->courier->id);

        $data = $this->data('/owner/reports/branches' . self::WEEK);
        $sales = $this->data('/owner/reports/sales' . self::WEEK);

        $this->assertSame('created_at', $data['period']['basis']);
        $this->assertNull($data['compare']);
        $this->assertNull($data['totals']['delta']);
        $byId = [];
        foreach ($data['branches'] as $row) {
            $byId[$row['branch_id'] ?? 'none'] = $row;
        }
        $this->assertCount(4, $data['branches']); // two branches with orders, one without, and the orders without a branch
        $this->assertSame(0, $byId[$third->id]['orders_count']);
        $this->assertNull($byId[$third->id]['cancel_rate']);
        $this->assertSame('0.00', $byId[$third->id]['revenue']);
        $this->assertSame('0.00', $byId[$third->id]['average_check']);
        $this->assertNull($byId[$third->id]['average_prep_seconds']);

        $main = $byId[$this->branch->id];
        $this->assertSame('Main Branch', $main['name']);
        $this->assertSame(7, $main['orders_count']); // 12th, 18th x2, 19th canceled, 20th refunded, 21st preparing, 20th timed
        $this->assertSame(1, $main['canceled_count']);
        $this->assertSame('14.3', $main['cancel_rate']); // 1 of 7
        $this->assertSame(600, $main['average_prep_seconds']);
        $this->assertSame(1800, $main['average_delivery_seconds']);
        $this->assertSame('120000.00', $byId[$this->otherBranch->id]['revenue']);
        $this->assertNull($byId['none']['name']);
        $this->assertSame('20000.00', $byId['none']['revenue']);

        // Reconciliation with the sales report of the same period
        $this->assertSame($sales['summary']['orders_count'], $data['totals']['orders_count']);
        $this->assertSame($sales['summary']['delivered_count'], $data['totals']['delivered_count']);
        $this->assertSame($sales['summary']['canceled_count'], $data['totals']['canceled_count']);
        $this->assertSame($sales['summary']['revenue'], $data['totals']['revenue']);
        $this->assertSame($sales['summary']['average_check'], $data['totals']['average_check']);
        $this->assertSame($sales['summary']['orders_count'], array_sum(array_column($data['branches'], 'orders_count')));
        // Most revenue first
        $revenues = array_map('floatval', array_column($data['branches'], 'revenue'));
        $sorted = $revenues;
        rsort($sorted);
        $this->assertSame($sorted, $revenues);
    }

    public function test_branches_compare_adds_a_delta_to_every_row(): void
    {
        $this->order(OrderStatus::DELIVERED, '2026-10-20 08:00:00', ['total_price' => 80000]);
        $this->order(OrderStatus::CANCELED, '2026-10-20 09:00:00');
        $this->order(OrderStatus::DELIVERED, '2026-10-12 08:00:00', ['total_price' => 40000]);
        $this->order(OrderStatus::DELIVERED, '2026-10-13 08:00:00', ['total_price' => 40000]);

        $data = $this->data('/owner/reports/branches?from=2026-10-19&to=2026-10-25&compare=previous_period');

        $this->assertSame('previous_period', $data['compare']);
        $this->assertSame(['2026-10-12', '2026-10-18'], [$data['previous_period']['from'], $data['previous_period']['to']]);
        $main = collect($data['branches'])->firstWhere('branch_id', $this->branch->id);
        $this->assertSame(0, $main['delta']['orders_count']['absolute']);
        $this->assertSame(2, $main['orders_count']);
        $this->assertSame('50.0', $main['cancel_rate']);
        $this->assertSame('50.0', $main['delta']['cancel_rate_points']); // 0 % before
        $this->assertSame('0.00', $main['delta']['revenue']['absolute']);
        $other = collect($data['branches'])->firstWhere('branch_id', $this->otherBranch->id);
        $this->assertSame(0, $other['delta']['orders_count']['absolute']);
        $this->assertNull($other['delta']['orders_count']['percent']);
        $this->assertNull($other['delta']['cancel_rate_points']);
        $this->assertSame(0, $data['totals']['delta']['orders_count']['absolute']);
    }

    public function test_a_branch_bound_manager_sees_one_row(): void
    {
        $this->seedWeek();

        $data = $this->data('/owner/reports/branches' . self::WEEK, $this->manager);

        $this->assertCount(1, $data['branches']);
        $this->assertSame($this->branch->id, $data['branches'][0]['branch_id']);
        $this->assertSame($this->branch->id, $data['branch_id']);
        $this->fetch($this->manager, '/owner/reports/branches' . self::WEEK . '&branch_id=' . $this->otherBranch->id)->assertForbidden();
        $this->fetch($this->owner, '/owner/reports/branches' . self::WEEK . '&branch_id=' . $this->foreignBranch->id)->assertNotFound();
        $owner = $this->data('/owner/reports/branches' . self::WEEK . '&branch_id=' . $this->otherBranch->id);
        $this->assertCount(1, $owner['branches']);
        $this->assertSame('120000.00', $owner['totals']['revenue']);
    }

    // --- cancellations -----------------------------------------------------------------------------------------

    private function cancelled(string $status, string $at, ?string $reason, ?int $by, array $extra = []): Order
    {
        return $this->order(OrderStatus::from($status), $at, array_merge(['cancel_reason' => $reason, 'cancelled_by' => $by, 'total_price' => 30000], $extra));
    }

    public function test_cancellations_by_reason_actor_and_lost_revenue(): void
    {
        $platform = User::forceCreate([
            'name' => 'RIZQIM operator', 'phone' => '+998900009999', 'password' => bcrypt('password'), 'role' => UserRole::SUPER_ADMIN->value,
            'telegram_id' => '900009999',
        ]);
        $this->cancelled('canceled', '2026-10-19 08:00:00', 'customer_request', $this->customer->id);
        $this->cancelled('canceled', '2026-10-19 09:00:00', 'customer_request', $this->customer->id);
        $this->cancelled('rejected', '2026-10-19 10:00:00', 'out_of_stock', $this->manager->id, ['total_price' => 45000]);
        $this->cancelled('canceled', '2026-10-19 11:00:00', 'courier_unavailable', $this->courier->id);
        $this->cancelled('canceled', '2026-10-20 08:00:00', 'store_closed', $platform->id, ['branch_id' => $this->otherBranch->id]);
        $this->cancelled('canceled', '2026-10-20 09:00:00', 'payment_timeout', null, ['payment_method' => 'click', 'total_price' => 80000]);
        $this->cancelled('canceled', '2026-10-20 10:00:00', null, null); // an old cancellation: no reason, no actor
        $this->order(OrderStatus::DELIVERED, '2026-10-20 11:00:00');
        $this->order(OrderStatus::REFUNDED, '2026-10-20 12:00:00');
        // Another store's cancellation is nobody's business
        Order::create([
            'store_id' => $this->foreignStore->id, 'branch_id' => $this->foreignBranch->id, 'user_id' => $this->customer->id,
            'status' => OrderStatus::CANCELED, 'order_type' => 'delivery', 'payment_method' => 'cash', 'total_price' => 999000,
            'cancel_reason' => 'other', 'created_at' => '2026-10-19 08:00:00', 'updated_at' => '2026-10-19 08:00:00',
        ]);

        $data = $this->data('/owner/reports/cancellations' . self::WEEK);
        $sales = $this->data('/owner/reports/sales' . self::WEEK);

        $this->assertSame('created_at', $data['period']['basis']);
        $this->assertSame($sales['summary']['canceled_count'], $data['summary']['canceled_count']);
        $this->assertSame(7, $data['summary']['canceled_count']);
        $this->assertSame(9, $data['summary']['orders_count']);
        $this->assertSame('77.8', $data['summary']['cancel_rate']);
        $this->assertSame('275000.00', $data['summary']['lost_revenue']); // 30+30+45+30+30+80+30 thousand = 275

        $reasons = array_column($data['by_reason'], null, 'reason');
        $this->assertSame(2, $reasons['customer_request']['count']);
        $this->assertSame('60000.00', $reasons['customer_request']['lost_revenue']);
        $this->assertSame("Mijoz so'rovi", $reasons['customer_request']['label']);
        $this->assertSame('45000.00', $reasons['out_of_stock']['lost_revenue']);
        $this->assertSame(1, $reasons['unspecified']['count']);
        $this->assertSame("Sabab ko'rsatilmagan", $reasons['unspecified']['label']);
        $this->assertSame(7, array_sum(array_column($data['by_reason'], 'count')));
        $this->assertSame('customer_request', $data['by_reason'][0]['reason']); // most first

        $actors = array_column($data['by_actor'], null, 'actor');
        $this->assertSame(['customer', 'store', 'platform', 'system', 'unknown'], array_column($data['by_actor'], 'actor'));
        $this->assertSame(2, $actors['customer']['count']);
        $this->assertSame(2, $actors['store']['count']); // a manager's rejection and a courier's cancellation
        $this->assertSame('75000.00', $actors['store']['lost_revenue']);
        $this->assertSame(1, $actors['platform']['count']);
        $this->assertSame(1, $actors['system']['count']);
        $this->assertSame(1, $actors['unknown']['count']);
        $this->assertSame(7, array_sum(array_column($data['by_actor'], 'count')));

        $this->assertSame(['count' => 1, 'lost_revenue' => '80000.00'], $data['unpaid_expired']);
        $this->assertSame(1, $data['refunds']['refunded_orders']);
        $this->assertSame('decided_at', $data['refunds']['basis']);

        $branch = $this->data('/owner/reports/cancellations' . self::WEEK . '&branch_id=' . $this->otherBranch->id);
        $this->assertSame(1, $branch['summary']['canceled_count']);
        $this->assertSame(1, array_column($branch['by_actor'], 'count', 'actor')['platform']);
    }

    public function test_partial_refunds_are_counted_on_their_own_basis_and_not_taken_off_revenue(): void
    {
        $order = $this->order(OrderStatus::DELIVERED, '2026-10-01 08:00:00', ['total_price' => 100000]);
        $other = $this->order(OrderStatus::DELIVERED, '2026-10-20 08:00:00', ['branch_id' => $this->otherBranch->id, 'total_price' => 100000]);
        $insert = fn (Order $o, string $status, string $amount, ?string $decidedAt) => DB::table('order_refund_requests')->insert([
            'uuid' => (string) \Illuminate\Support\Str::uuid(), 'order_id' => $o->id, 'store_id' => $o->store_id, 'amount' => $amount, 'status' => $status,
            'reason' => 'test', 'decided_at' => $decidedAt, 'created_at' => '2026-10-19 08:00:00', 'updated_at' => '2026-10-19 08:00:00',
        ]);
        $insert($order, 'approved', '15000.00', '2026-10-20 08:00:00'); // the order is older than the period, the decision is in it
        $insert($order, 'approved', '5000.00', '2026-10-05 08:00:00'); // decided before the period
        $insert($other, 'rejected', '9000.00', '2026-10-20 08:00:00');
        $insert($other, 'approved', '2500.50', '2026-10-21 08:00:00');

        $data = $this->data('/owner/reports/cancellations' . self::WEEK);
        $this->assertSame(2, $data['refunds']['partial_count']);
        $this->assertSame('17500.50', $data['refunds']['partial_amount']);
        $this->assertSame(0, $data['summary']['canceled_count']);
        $this->assertSame('100000.00', $this->data('/owner/reports/sales' . self::WEEK)['summary']['revenue']);

        $branch = $this->data('/owner/reports/cancellations' . self::WEEK . '&branch_id=' . $this->otherBranch->id);
        $this->assertSame(1, $branch['refunds']['partial_count']);
        $this->assertSame('2500.50', $branch['refunds']['partial_amount']);
    }

    // --- quality -----------------------------------------------------------------------------------------------

    private function marketplace(OrderStatus $status, string $createdAt, array $extra = []): Order
    {
        return $this->order($status, $createdAt, array_merge(['channel' => 'telegram', 'order_type' => 'delivery', 'payment_method' => 'cash'], $extra));
    }

    private function seedQuality(): void
    {
        // Accepted by staff 2 minutes after checkout, ready 10 minutes later
        $a = $this->marketplace(OrderStatus::DELIVERED, '2026-10-19 08:00:00');
        $this->history($a, 'accepted', '2026-10-19 08:02:00', $this->manager->id);
        $this->history($a, 'ready', '2026-10-19 08:12:00', $this->manager->id);
        // 4 minutes, ready after 20
        $b = $this->marketplace(OrderStatus::DELIVERED, '2026-10-19 09:00:00');
        $this->history($b, 'accepted', '2026-10-19 09:04:00', $this->manager->id);
        $this->history($b, 'ready', '2026-10-19 09:24:00', $this->manager->id);
        // Never accepted, rejected by the store: reached the store
        $c = $this->marketplace(OrderStatus::REJECTED, '2026-10-19 10:00:00', ['cancel_reason' => 'out_of_stock', 'cancelled_by' => $this->manager->id]);
        // Left out: the customer cancelled while it was still new; an unpaid online order that expired
        $this->marketplace(OrderStatus::CANCELED, '2026-10-19 11:00:00', ['cancel_reason' => 'customer_request', 'cancelled_by' => $this->customer->id]);
        $this->marketplace(OrderStatus::CANCELED, '2026-10-19 12:00:00', ['cancel_reason' => 'payment_timeout', 'payment_method' => 'click']);
        // A POS hall order is not a marketplace order
        $this->order(OrderStatus::DELIVERED, '2026-10-19 13:00:00', ['channel' => 'pos_hall']);
    }

    public function test_quality_has_the_rules_of_the_platforms_store_quality_check(): void
    {
        $this->seedQuality();
        $far = $this->order(OrderStatus::DELIVERED, '2026-10-19 14:00:00', ['channel' => 'telegram', 'branch_id' => $this->otherBranch->id]);
        $this->history($far, 'accepted', '2026-10-19 14:00:00'); // accepted by the payment, not by staff: no accept time, counted as accepted
        // A new order still waiting for the store has not been decided yet: left out, as in the platform's check
        $this->marketplace(OrderStatus::NEW, '2026-10-20 09:00:00');

        $data = $this->data('/owner/reports/quality?from=2026-10-12&to=2026-10-21');

        $this->assertSame('created_at', $data['period']['basis']);
        $this->assertSame(['telegram', 'mobile'], $data['channels']);
        $this->assertSame(4, $data['orders']); // a, b, c and the other branch's delivered one
        $this->assertSame(3, $data['accepted']);
        $this->assertSame('75.0', $data['acceptance_rate']);
        $this->assertSame(1, $data['canceled']);
        $this->assertSame('25.0', $data['cancel_rate']);
        $this->assertSame(180, $data['avg_accept_seconds']); // (2 + 4) / 2 minutes
        $this->assertSame(900, $data['avg_prep_seconds']); // (10 + 20) / 2 minutes
        $this->assertNull($data['closed_minutes']);

        // Parity with the platform's check over the same orders (last 30 days of every store)
        $platform = collect(app(StoreQualityService::class)->report((int) $this->store->id)['stores'])->first();
        $this->assertSame(4, $platform['orders']);
        $this->assertEqualsWithDelta((float) $data['acceptance_rate'] / 100, $platform['acceptance_rate'], 0.001);
        $this->assertEqualsWithDelta((float) $data['cancel_rate'] / 100, $platform['cancel_rate'], 0.001);
        $this->assertEqualsWithDelta($data['avg_accept_seconds'] / 60, $platform['avg_accept_minutes'], 0.1);
        $this->assertEqualsWithDelta($data['avg_prep_seconds'] / 60, $platform['avg_prep_minutes'], 0.1);

        // One branch: the other branch's order is out
        $main = $this->data('/owner/reports/quality?from=2026-10-12&to=2026-10-21&branch_id=' . $this->branch->id);
        $this->assertSame(3, $main['orders']);
        $this->assertSame('66.7', $main['acceptance_rate']); // a and b of a, b, c
    }

    public function test_quality_with_no_orders_has_nulls_not_zero_divisions(): void
    {
        $data = $this->data('/owner/reports/quality?from=2026-10-12&to=2026-10-21');

        $this->assertSame(0, $data['orders']);
        $this->assertNull($data['acceptance_rate']);
        $this->assertNull($data['cancel_rate']);
        $this->assertNull($data['avg_accept_seconds']);
        $this->assertNull($data['avg_prep_seconds']);
        $this->assertSame(['basis' => 'created_at', 'count' => 0, 'average' => null, 'distribution' => [0, 0, 0, 0, 0], 'series' => []], $data['ratings']);
    }

    public function test_ratings_spread_a_weekly_series_and_no_comments(): void
    {
        $rate = function (int $stars, string $at, ?int $orderId = null, ?string $hidden = null, string $comment = 'Juda yoqdi, tel +998901234567') {
            $rating = new StoreRating(['user_id' => $this->customer->id, 'store_id' => $this->store->id, 'order_id' => $orderId, 'rating' => $stars, 'comment' => $comment]);
            $rating->created_at = $at;
            $rating->updated_at = $at;
            if ($hidden !== null) {
                $rating->forceFill(['hidden_at' => $hidden]);
            }
            $rating->save();
        };
        $order = fn (array $extra = []) => $this->order(OrderStatus::DELIVERED, '2026-10-19 08:00:00', $extra)->id; // one rating per order
        $rate(5, '2026-10-13 08:00:00', $order());         // week of 12 Oct
        $rate(4, '2026-10-14 08:00:00', $order(['branch_id' => $this->otherBranch->id]));
        $rate(3, '2026-10-20 08:00:00');                   // week of 19 Oct, no order
        $rate(1, '2026-10-20 09:00:00', $order(), '2026-10-21 00:00:00'); // hidden by moderation: not counted
        $rate(2, '2026-09-01 09:00:00', $order());         // before the period

        $data = $this->data('/owner/reports/quality?from=2026-10-12&to=2026-10-21');

        $this->assertSame(3, $data['ratings']['count']);
        $this->assertSame('4.00', $data['ratings']['average']);
        $this->assertSame([0, 0, 1, 1, 1], $data['ratings']['distribution']);
        $this->assertSame([
            ['date' => '2026-10-12', 'count' => 2, 'average' => '4.50'],
            ['date' => '2026-10-19', 'count' => 1, 'average' => '3.00'],
        ], $data['ratings']['series']);

        $branch = $this->data('/owner/reports/quality?from=2026-10-12&to=2026-10-21&branch_id=' . $this->branch->id);
        $this->assertSame(1, $branch['ratings']['count']); // only the rating of an order of this branch
        $this->assertSame('5.00', $branch['ratings']['average']);

        $this->assertStringNotContainsString('Juda yoqdi', json_encode($data));
    }

    // --- permissions, tenancy, PII ------------------------------------------------------------------------------

    /** @return list<string> */
    private function newRoutes(): array
    {
        return [
            '/owner/reports/branches', '/owner/reports/cancellations', '/owner/reports/quality',
            '/owner/reports/export?report=weekdays', '/owner/reports/export?report=heatmap', '/owner/reports/export?report=branches',
            '/owner/reports/export?report=cancellations', '/owner/reports/export?report=quality',
        ];
    }

    private function url(string $route): string
    {
        return $route . (str_contains($route, '?') ? '&' : '?') . ltrim(self::WEEK, '?');
    }

    public function test_every_new_report_needs_reports_view(): void
    {
        $cashier = $this->makeStaff(UserRole::CASHIER, $this->branch);

        foreach ($this->newRoutes() as $route) {
            foreach ([$cashier, $this->courier, $this->customer] as $user) {
                $this->fetch($user, $this->url($route))->assertForbidden();
            }
            $this->fetch($this->owner, $this->url($route))->assertOk();
            $this->fetch($this->manager, $this->url($route))->assertOk();
        }
        $this->fetch(null, $this->url('/owner/reports/branches'))->assertUnauthorized();

        app(PermissionService::class)->setOverride($this->store, UserRole::MANAGER, Permission::REPORTS_VIEW, false);
        foreach ($this->newRoutes() as $route) {
            $this->fetch($this->manager, $this->url($route))->assertForbidden();
        }
    }

    public function test_another_stores_orders_never_show_and_a_foreign_owner_sees_zeros(): void
    {
        $this->seedWeek();
        $this->cancelled('canceled', '2026-10-19 08:00:00', 'other', null);

        foreach (['branches', 'cancellations', 'quality'] as $report) {
            $this->fetch($this->owner, $this->url("/owner/reports/{$report}") . '&branch_id=' . $this->foreignBranch->id)->assertNotFound();
        }
        $foreign = $this->data('/owner/reports/cancellations' . self::WEEK, $this->foreignOwner);
        $this->assertSame(1, $foreign['summary']['orders_count']); // its own order only (delivered: nothing lost)
        $this->assertSame(0, $foreign['summary']['canceled_count']);
        $this->assertSame('0.00', $foreign['summary']['lost_revenue']);
        $foreignSales = $this->data('/owner/reports/sales' . self::WEEK . '&include=weekdays,heatmap&compare=previous_period', $this->foreignOwner);
        $this->assertSame(1, $foreignSales['summary']['orders_count']); // its own 999 000 order only
        $this->assertSame('999000.00', $foreignSales['summary']['revenue']);
        $this->assertSame(1, $foreignSales['heatmap']['total']);
    }

    public function test_no_customer_data_in_any_new_response(): void
    {
        $this->seedWeek();
        $this->seedQuality();
        $this->customer->update(['name' => 'Secret Customer Name']);
        $this->cancelled('canceled', '2026-10-19 08:00:00', 'customer_request', $this->customer->id, ['shipping_address' => ['address' => 'Amir Temur 1, kv 7']]);

        $paths = [
            '/owner/reports/sales' . self::WEEK . '&include=weekdays,heatmap&compare=previous_period',
            ...array_map(fn (string $route) => $this->url($route), ['/owner/reports/branches', '/owner/reports/cancellations', '/owner/reports/quality']),
        ];
        foreach ($paths as $path) {
            $json = $this->fetch($this->owner, $path)->assertOk()->getContent();
            $this->assertDoesNotMatchRegularExpression('/\+?998\d{9}/', $json, $path);
            $this->assertDoesNotMatchRegularExpression('/"(phone|telegram_id|address|shipping_address|user_id|customer_id|name_of_customer)"/', $json, $path);
            $this->assertStringNotContainsString('Secret Customer Name', $json);
            $this->assertStringNotContainsString('Amir Temur', $json);
        }
    }

    // --- exports -----------------------------------------------------------------------------------------------

    private function csv(string $path, ?User $user = null): array
    {
        $response = $this->fetch($user ?? $this->owner, $path)->assertOk();
        $this->assertStringStartsWith('text/csv; charset=UTF-8', (string) $response->headers->get('Content-Type'));
        $body = $response->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $body);

        return array_map('str_getcsv', array_filter(explode("\n", substr($body, 3)), fn (string $line) => trim($line) !== ''));
    }

    public function test_csv_exports_have_the_tables_of_the_json_reports(): void
    {
        $this->seedWeek();

        $weekdays = $this->csv('/owner/reports/export?report=weekdays&from=2026-10-12&to=2026-10-21');
        $this->assertStringStartsWith('Hafta kunlari: 2026-10-12 — 2026-10-21', $weekdays[0][0]);
        $this->assertSame(['Hafta kuni', 'Kunlar soni', 'Buyurtmalar', 'Yetkazilgan', "Tushum (so'm)"], $weekdays[1]);
        $this->assertSame(['Dushanba', '2', '4', '3', '240000.00'], $weekdays[2]);
        $this->assertCount(2 + 7, $weekdays);

        $heatmap = $this->csv('/owner/reports/export?report=heatmap&from=2026-10-12&to=2026-10-21');
        $this->assertCount(2 + 7, $heatmap);
        $this->assertCount(25, $heatmap[1]);
        $this->assertSame('00:00', $heatmap[1][1]);
        $this->assertSame('2', $heatmap[2][1]); // Monday 00:xx
        $this->assertSame('Yakshanba', $heatmap[8][0]);

        $branches = $this->csv('/owner/reports/export?report=branches&from=2026-10-12&to=2026-10-21&compare=previous_period');
        $this->assertContains("Tushum o'zgarishi (so'm)", $branches[1]);
        $this->assertSame('Jami', end($branches)[0]);
        $this->assertSame('7', end($branches)[1]);

        $this->cancelled('canceled', '2026-10-19 08:00:00', 'customer_request', $this->customer->id);
        $cancellations = $this->csv('/owner/reports/export?report=cancellations&from=2026-10-12&to=2026-10-21');
        $titles = array_values(array_filter($cancellations, fn (array $row) => count($row) === 1));
        $this->assertSame(["Sabab bo'yicha"], $titles[1]);
        $this->assertSame(['Kim bekor qildi'], $titles[2]);

        $quality = $this->csv('/owner/reports/export?report=quality&from=2026-10-12&to=2026-10-21');
        $this->assertSame(["Ko'rsatkich", 'Qiymat'], $quality[1]);

        // The old exports are unchanged
        $sales = $this->csv('/owner/reports/export?report=sales&from=2026-10-12&to=2026-10-21');
        $this->assertSame(['Davr', 'Buyurtmalar', 'Yetkazilgan', "Tushum (so'm)"], $sales[0]);
    }

    public function test_xlsx_exports_have_a_sheet_per_table(): void
    {
        $this->seedWeek();

        $response = $this->fetch($this->owner, '/owner/reports/export?report=cancellations&format=xlsx&from=2026-10-12&to=2026-10-21')->assertOk();
        $this->assertSame('application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('rizqim_cancellations_20261012_20261021.xlsx', (string) $response->headers->get('Content-Disposition'));

        $path = tempnam(sys_get_temp_dir(), 'xlsx-test-');
        file_put_contents($path, $response->baseResponse->getFile()->getContent());
        $reader = new Reader();
        $reader->open($path);
        $sheets = [];
        foreach ($reader->getSheetIterator() as $sheet) {
            $rows = [];
            foreach ($sheet->getRowIterator() as $row) {
                $rows[] = array_map(fn ($cell) => $cell->getValue(), $row->getCells());
            }
            $sheets[$sheet->getName()] = $rows;
        }
        $reader->close();
        unlink($path);

        $this->assertCount(3, $sheets);
        $this->assertContains("Sabab bo'yicha", array_keys($sheets));
        $this->assertSame(["Sabab bo'yicha"], $sheets["Sabab bo'yicha"][0]); // the title row
        $this->assertSame(['Sabab', 'Soni', "Yo'qotilgan tushum (so'm)"], $sheets["Sabab bo'yicha"][1]);

        // Every analytics report is available as a workbook, the order lists are not
        foreach (['weekdays', 'heatmap', 'hours', 'branches', 'quality'] as $report) {
            $this->fetch($this->owner, "/owner/reports/export?report={$report}&format=xlsx&from=2026-10-12&to=2026-10-21")->assertOk();
        }
        $this->fetch($this->owner, '/owner/reports/export?report=orders&format=xlsx&from=2026-10-12&to=2026-10-21')->assertStatus(422)->assertJsonValidationErrors('format');
        $this->fetch($this->owner, '/owner/reports/export?report=weekdays&format=pdf&from=2026-10-12&to=2026-10-21')->assertStatus(422);
        $this->fetch($this->owner, '/owner/reports/export?report=nonsense&from=2026-10-12&to=2026-10-21')->assertStatus(422);
    }

    public function test_a_text_cell_that_looks_like_a_formula_is_quoted_in_csv(): void
    {
        $this->branch->update(['name' => '=HYPERLINK("http://x")']);
        $this->order(OrderStatus::DELIVERED, '2026-10-20 08:00:00');

        $rows = $this->csv('/owner/reports/export?report=branches&from=2026-10-12&to=2026-10-21');

        $names = array_column($rows, 0);
        $this->assertContains("'=HYPERLINK(\"http://x\")", $names);
        $this->assertNotContains('=HYPERLINK("http://x")', $names);
    }

    public function test_exports_cover_at_most_366_days(): void
    {
        $this->fetch($this->owner, '/owner/reports/export?report=weekdays&from=2025-01-01&to=2026-10-21')->assertStatus(422)->assertJsonValidationErrors('to');
        $this->fetch($this->owner, '/owner/reports/export?report=weekdays&from=2026-01-01&to=2026-10-21')->assertOk();
    }

    // --- review fixes (T1 fix A) -------------------------------------------------------------------------------

    public function test_staff_cancelling_their_own_pos_order_is_the_store_not_the_customer(): void
    {
        // A POS order: user_id is the staff member who opened it, and they cancel it themselves
        $this->cancelled('canceled', '2026-10-19 08:00:00', 'customer_request', $this->manager->id, ['user_id' => $this->manager->id, 'channel' => 'pos_hall']);
        $this->cancelled('canceled', '2026-10-19 09:00:00', 'customer_request', $this->customer->id);

        $actors = array_column($this->data('/owner/reports/cancellations' . self::WEEK)['by_actor'], 'count', 'actor');

        $this->assertSame(1, $actors['store']);
        $this->assertSame(1, $actors['customer']);
    }

    public function test_sales_include_hours_has_24_rows_on_the_created_at_basis(): void
    {
        $this->seedWeek();

        $data = $this->data('/owner/reports/sales' . self::WEEK . '&include=hours,heatmap');

        $this->assertSame('created_at', $data['hours']['basis']);
        $this->assertSame('Asia/Tashkent', $data['hours']['timezone']);
        $rows = $data['hours']['rows'];
        $this->assertSame(range(0, 23), array_column($rows, 'hour'));
        $byHour = array_column($rows, null, 'hour');
        $this->assertSame(2, $byHour[0]['orders']); // 12th 00:30 and 19th 00:01 (18th 23:59 is hour 23)
        $this->assertSame(2, $byHour[0]['delivered']);
        $this->assertSame('120000.00', $byHour[0]['revenue']); // 50 000 + 70 000
        $this->assertSame(1, $byHour[23]['orders']);
        $this->assertSame(2, $byHour[12]['orders']);
        $this->assertSame('120000.00', $byHour[12]['revenue']);
        $this->assertSame($data['summary']['orders_count'], array_sum(array_column($rows, 'orders')));
        $this->assertSame($data['summary']['delivered_count'], array_sum(array_column($rows, 'delivered')));
        $this->assertSame($data['summary']['revenue'], number_format(array_sum(array_map('floatval', array_column($rows, 'revenue'))), 2, '.', ''));
        // the heat map columns are the same hours
        $heat = array_column($data['heatmap']['rows'], 'hours');
        $this->assertSame(array_sum(array_column($heat, 12)), $byHour[12]['orders']);

        $this->fetch($this->owner, '/owner/reports/sales' . self::WEEK . '&include=nonsense')->assertStatus(422);
    }

    public function test_hours_export_csv_and_xlsx(): void
    {
        $this->seedWeek();

        $rows = $this->csv('/owner/reports/export?report=hours&from=2026-10-12&to=2026-10-21');
        $this->assertStringContainsString('created_at', $rows[0][0]);
        $this->assertStringContainsString('Asia/Tashkent', $rows[0][0]);
        $this->assertCount(2 + 24, $rows);
        $this->assertSame('00:00', $rows[2][0]);
        $this->assertSame('2', $rows[2][1]);
        $this->fetch($this->owner, '/owner/reports/export?report=hours&format=xlsx&from=2026-10-12&to=2026-10-21')->assertOk();
    }

    public function test_the_refunded_orders_figure_names_its_own_basis(): void
    {
        $this->order(OrderStatus::REFUNDED, '2026-10-20 12:00:00');

        $refunds = $this->data('/owner/reports/cancellations' . self::WEEK)['refunds'];

        $this->assertSame(1, $refunds['refunded_orders']);
        $this->assertSame('created_at', $refunds['refunded_orders_basis']);
        $this->assertSame('decided_at', $refunds['basis']);
    }

    public function test_branch_times_come_from_one_query_and_stay_the_same(): void
    {
        $timed = function (array $attributes, string $accepted, string $preparing, string $enRoute, string $delivered) {
            $order = $this->order(OrderStatus::DELIVERED, '2026-10-20 09:00:00', $attributes);
            $this->history($order, 'accepted', $accepted, $this->manager->id);
            $this->history($order, 'preparing', $preparing, $this->manager->id);
            $this->history($order, 'on_the_way', $enRoute, $this->courier->id);
            $this->history($order, 'delivered', $delivered, $this->courier->id);
        };
        $timed([], '2026-10-20 09:01:00', '2026-10-20 09:11:00', '2026-10-20 09:20:00', '2026-10-20 09:50:00'); // 600 / 1800
        $timed([], '2026-10-20 10:01:00', '2026-10-20 10:03:00', '2026-10-20 10:10:00', '2026-10-20 10:20:00'); // 120 / 600
        $timed(['branch_id' => $this->otherBranch->id], '2026-10-20 11:00:00', '2026-10-20 11:04:00', '2026-10-20 11:10:00', '2026-10-20 11:40:00'); // 240 / 1800
        $timed(['branch_id' => null], '2026-10-20 12:00:00', '2026-10-20 12:08:00', '2026-10-20 12:10:00', '2026-10-20 12:15:00'); // 480 / 300

        DB::flushQueryLog();
        DB::enableQueryLog();
        $data = $this->data('/owner/reports/branches' . self::WEEK);
        $histories = array_filter(DB::getQueryLog(), fn (array $q) => str_contains($q['query'], 'order_status_histories'));
        DB::disableQueryLog();

        $byId = [];
        foreach ($data['branches'] as $row) {
            $byId[$row['branch_id'] ?? 'none'] = $row;
        }
        $this->assertSame([360, 1200], [$byId[$this->branch->id]['average_prep_seconds'], $byId[$this->branch->id]['average_delivery_seconds']]);
        $this->assertSame([240, 1800], [$byId[$this->otherBranch->id]['average_prep_seconds'], $byId[$this->otherBranch->id]['average_delivery_seconds']]);
        $this->assertSame([480, 300], [$byId['none']['average_prep_seconds'], $byId['none']['average_delivery_seconds']]);
        // the total is over all the orders, not the average of the averages: prep (600+120+240+480)/4, delivery (1800+600+1800+300)/4
        $this->assertSame([360, 1125], [$data['totals']['average_prep_seconds'], $data['totals']['average_delivery_seconds']]);
        $this->assertCount(1, $histories);
    }

    public function test_xlsx_sheets_have_short_fixed_names_and_the_title_row(): void
    {
        $this->seedWeek();

        $read = function (string $report): array {
            $response = $this->fetch($this->owner, "/owner/reports/export?report={$report}&format=xlsx&from=2026-10-12&to=2026-10-21")->assertOk();
            $path = tempnam(sys_get_temp_dir(), 'xlsx-test-');
            file_put_contents($path, $response->baseResponse->getFile()->getContent());
            $reader = new Reader();
            $reader->open($path);
            $sheets = [];
            foreach ($reader->getSheetIterator() as $sheet) {
                foreach ($sheet->getRowIterator() as $row) {
                    $sheets[$sheet->getName()][] = array_map(fn ($cell) => $cell->getValue(), $row->getCells());
                }
            }
            $reader->close();
            unlink($path);

            return $sheets;
        };

        foreach (['weekdays', 'heatmap', 'hours', 'branches', 'cancellations', 'quality'] as $report) {
            $sheets = $read($report);
            foreach (array_keys($sheets) as $name) {
                $this->assertLessThanOrEqual(31, mb_strlen($name));
            }
            $title = array_values($sheets)[0][0][0];
            $this->assertStringContainsString('2026-10-12 — 2026-10-21', $title, $report);
            $this->assertStringContainsString('Asia/Tashkent', $title, $report);
        }
        $weekdays = $read('weekdays');
        $this->assertSame(['Hafta kunlari'], array_keys($weekdays));
        $this->assertStringContainsString('created_at', $weekdays['Hafta kunlari'][0][0]);
        $this->assertSame('Hafta kuni', $weekdays['Hafta kunlari'][1][0]);

        $csv = $this->csv('/owner/reports/export?report=heatmap&from=2026-10-12&to=2026-10-21');
        $this->assertStringContainsString('2026-10-12 — 2026-10-21', $csv[0][0]);
        $this->assertStringContainsString('Asia/Tashkent', $csv[0][0]);
        $this->assertStringContainsString('created_at', $csv[0][0]);
    }

    public function test_previous_year_goes_back_364_days_for_any_whole_number_of_weeks(): void
    {
        $fortnight = $this->data('/owner/reports/sales?from=2026-10-12&to=2026-10-25&compare=previous_year');

        $this->assertSame(['2025-10-13', '2025-10-26'], [$fortnight['previous']['period']['from'], $fortnight['previous']['period']['to']]);
        // not a whole number of weeks: the same calendar dates
        $ten = $this->data('/owner/reports/sales' . self::WEEK . '&compare=previous_year');
        $this->assertSame(['2025-10-12', '2025-10-21'], [$ten['previous']['period']['from'], $ten['previous']['period']['to']]);
    }
}
