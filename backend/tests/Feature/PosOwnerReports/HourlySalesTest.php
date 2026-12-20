<?php

namespace Tests\Feature\PosOwnerReports;

use App\Domain\Pos\Shifts\ShiftReport;
use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\PosRefund;
use App\Models\PosShift;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * H wave A3: sales by the hour (GET /owner/reports/hourly): the hours add up to the shifts' `received`, an offline
 * payment shows at the hour it was really taken, the online part is its own pair of columns, refunds stay in the
 * hours and have their own total, the business-day order of the hours, the peak, the 93-day limit, and who may look.
 */
class HourlySalesTest extends TestCase
{
    use OwnerReportFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->setUpPosBilling();
    }

    /** @return array<string, mixed> */
    private function hourly(string $query = 'from=2026-12-14&to=2026-12-14', ?User $user = null): array
    {
        return $this->ask($user ?? $this->owner, '/owner/reports/hourly?' . $query)->assertOk()->json('data');
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<int, array<string, mixed>>
     */
    private function byHour(array $data): array
    {
        $hours = [];
        foreach ($data['hours'] as $row) {
            $hours[$row['hour']] = $row;
        }

        return $hours;
    }

    public function test_the_hours_add_up_to_the_shift_reports_received(): void
    {
        $shift = $this->shiftOn('2026-12-14');
        $other = $this->shiftOn('2026-12-14', $this->otherBranch->id);
        // Local time is UTC+5: 08:10 UTC = 13:10, 08:50 UTC = 13:50, 14:00 UTC = 19:00
        $this->sale($shift, [['Osh', '1', '100000']], '2026-12-14 08:10:00', 'cash');
        $this->sale($shift, [['Choy', '2', '20000']], '2026-12-14 08:50:00', 'card');
        $this->sale($shift, [['Somsa', '3', '45000']], '2026-12-14 14:00:00', 'qr', ['service_charge_amount' => '4500']);
        $this->sale($other, [['Lagmon', '1', '60000']], '2026-12-14 08:20:00', 'cash');

        $data = $this->hourly();

        $this->assertSame(['from' => '2026-12-14', 'to' => '2026-12-14', 'days' => 1, 'timezone' => 'Asia/Tashkent', 'basis' => 'paid_at'], $data['period']);
        $hours = $this->byHour($data);
        $this->assertSame(3, $hours[13]['payments']);
        $this->assertSame(3, $hours[13]['bills']);
        $this->assertSame('180000.00', $hours[13]['revenue']);
        $this->assertSame('180000.00', $hours[13]['average_per_day']);
        $this->assertSame('49500.00', $hours[19]['revenue']);
        $this->assertSame('0.00', $hours[14]['revenue']);

        $this->assertSame('229500.00', $data['totals']['received']);
        $this->assertSame('0.00', $data['totals']['refunded']);
        $this->assertSame(4, $data['totals']['bills']);
        $this->assertSame($data['totals']['received'], array_reduce($data['hours'], fn (string $sum, array $row) => bcadd($sum, $row['revenue'], 2), '0.00'));

        // The same number the shifts' Z reports give
        $zSum = array_reduce(PosShift::all()->all(), fn (string $sum, PosShift $each) => bcadd($sum, app(ShiftReport::class)->build($each)['sales']['received'], 2), '0.00');
        $this->assertSame($zSum, $data['totals']['received']);

        $this->assertSame(['hour' => 13, 'revenue' => '180000.00', 'payments' => 3], $data['peak']);
    }

    public function test_hours_come_in_business_day_order_from_the_day_start(): void
    {
        $hours = array_column($this->hourly()['hours'], 'hour');
        $this->assertSame(array_merge(range(5, 23), range(0, 4)), $hours);

        $this->branch->forceFill(['business_day_starts_at' => '04:00'])->save();
        $this->otherBranch->forceFill(['business_day_starts_at' => '04:00'])->save();
        $hours = array_column($this->hourly('from=2026-12-14&to=2026-12-14&branch_id=' . $this->branch->id)['hours'], 'hour');
        $this->assertSame(array_merge(range(4, 23), range(0, 3)), $hours);
    }

    public function test_an_offline_payment_shows_at_the_hour_it_was_really_taken(): void
    {
        $shift = $this->shiftOn('2026-12-14');
        // Taken offline at 18:00 local (13:00 UTC), synced the next morning at 03:00 UTC (08:00 local)
        $this->sale($shift, [['Osh', '1', '80000']], '2026-12-15 03:00:00', 'cash', [], '2026-12-14 13:00:00');

        $hours = $this->byHour($this->hourly());
        $this->assertSame('80000.00', $hours[18]['revenue']);
        $this->assertSame('0.00', $hours[8]['revenue']);
    }

    public function test_refunds_stay_in_the_hours_and_have_their_own_total(): void
    {
        $shift = $this->shiftOn('2026-12-14');
        $bill = $this->sale($shift, [['Osh', '1', '100000']], '2026-12-14 08:10:00', 'cash', [], null, 'refunded');
        PosRefund::create([
            'store_id' => $this->store->id, 'branch_id' => $this->branch->id, 'order_id' => $bill->order_id, 'bill_id' => $bill->id,
            'payment_id' => Payment::where('bill_id', $bill->id)->value('id'), 'shift_id' => $shift->id, 'amount' => '40000', 'method' => 'cash', 'reason' => 'Mijoz qaytardi',
        ]);

        $data = $this->hourly();
        $this->assertSame('100000.00', $this->byHour($data)[13]['revenue']);
        $this->assertSame('100000.00', $data['totals']['received']);
        $this->assertSame('40000.00', $data['totals']['refunded']);
    }

    public function test_the_online_part_is_its_own_columns_and_never_counts_a_till_order_twice(): void
    {
        $shift = $this->shiftOn('2026-12-14');
        // Online, delivered, placed 15:30 local (10:30 UTC), no payment on a shift
        $this->online('telegram', OrderStatus::DELIVERED, '70000', '2026-12-14 10:30:00');
        // Online but cancelled, and another day: left out
        $this->online('telegram', OrderStatus::CANCELED, '30000', '2026-12-14 10:40:00');
        $this->online('telegram', OrderStatus::DELIVERED, '30000', '2026-12-10 10:40:00');
        // An online order paid at the till: its money is in the till's hours, not in the online columns
        $paid = $this->online('telegram', OrderStatus::DELIVERED, '50000', '2026-12-14 10:50:00');
        Payment::create(['order_id' => $paid->id, 'store_id' => $this->store->id, 'provider' => 'cash', 'amount' => '50000', 'status' => 'paid', 'paid_at' => '2026-12-14 10:55:00', 'shift_id' => $shift->id, 'device_id' => $this->till['device']->id]);

        $data = $this->hourly();
        $hours = $this->byHour($data);
        $this->assertSame(1, $hours[15]['online_orders']);
        $this->assertSame('70000.00', $hours[15]['online_revenue']);
        $this->assertSame('50000.00', $hours[15]['revenue']);
        $this->assertSame('50000.00', $data['totals']['received']);
    }

    private function online(string $channel, OrderStatus $status, string $total, string $createdAt): Order
    {
        $order = $this->makeOrder($status, ['channel' => $channel, 'total_price' => $total, 'subtotal' => $total]);
        $order->forceFill(['created_at' => $createdAt])->save();

        return $order;
    }

    public function test_the_average_per_day_and_the_peak_over_a_period(): void
    {
        foreach (['2026-12-14', '2026-12-15', '2026-12-16'] as $day) {
            $shift = $this->shiftOn($day);
            $this->sale($shift, [['Osh', '1', '100000']], "{$day} 08:10:00", 'cash');
        }
        $this->sale($this->shiftOn('2026-12-17'), [['Osh', '1', '100000']], '2026-12-17 14:10:00', 'cash');

        $data = $this->hourly('from=2026-12-14&to=2026-12-17');
        $this->assertSame(4, $data['period']['days']);
        $hours = $this->byHour($data);
        $this->assertSame('300000.00', $hours[13]['revenue']);
        $this->assertSame('75000.00', $hours[13]['average_per_day']);
        $this->assertSame(13, $data['peak']['hour']);
    }

    public function test_a_day_without_sales_has_no_peak(): void
    {
        $data = $this->hourly();
        $this->assertNull($data['peak']);
        $this->assertSame('0.00', $data['totals']['received']);
        $this->assertCount(24, $data['hours']);
    }

    public function test_another_store_and_another_branch_are_not_in_the_numbers(): void
    {
        $shift = $this->shiftOn('2026-12-14');
        $this->sale($shift, [['Osh', '1', '100000']], '2026-12-14 08:10:00');
        $this->sale($this->shiftOn('2026-12-14', $this->otherBranch->id), [['Lagmon', '1', '60000']], '2026-12-14 08:20:00');

        // Another store with its own till money on the same day
        $store = $this->makeStore('Boshqa do\'kon');
        $branch = $this->makeBranch($store, 'B');
        $foreignShift = PosShift::create(['store_id' => $store->id, 'branch_id' => $branch->id, 'business_date' => '2026-12-14', 'status' => 'closed', 'opened_by' => $this->cashier->id, 'opened_at' => '2026-12-14 03:00:00', 'opening_cash' => '0']);
        $order = Order::create(['store_id' => $store->id, 'branch_id' => $branch->id, 'user_id' => $this->cashier->id, 'status' => OrderStatus::DELIVERED, 'order_type' => 'dine_in', 'channel' => 'pos_hall', 'payment_method' => 'cash', 'payment_owner' => 'STORE', 'commission_amount' => 0]);
        Payment::create(['order_id' => $order->id, 'store_id' => $store->id, 'provider' => 'cash', 'amount' => '999000', 'status' => 'paid', 'paid_at' => '2026-12-14 08:30:00', 'shift_id' => $foreignShift->id]);

        $this->assertSame('160000.00', $this->hourly()['totals']['received']);
        $this->assertSame('100000.00', $this->hourly('from=2026-12-14&to=2026-12-14&branch_id=' . $this->branch->id)['totals']['received']);
        // A branch of another store is not found
        $this->ask($this->owner, '/owner/reports/hourly?from=2026-12-14&to=2026-12-14&branch_id=' . $branch->id)->assertNotFound();
    }

    public function test_a_branch_bound_manager_sees_only_their_branch(): void
    {
        $this->sale($this->shiftOn('2026-12-14'), [['Osh', '1', '100000']], '2026-12-14 08:10:00');
        $this->sale($this->shiftOn('2026-12-14', $this->otherBranch->id), [['Lagmon', '1', '60000']], '2026-12-14 08:20:00');

        $data = $this->hourly('from=2026-12-14&to=2026-12-14', $this->manager);
        $this->assertSame($this->branch->id, $data['branch_id']);
        $this->assertSame('100000.00', $data['totals']['received']);
        $this->ask($this->manager, '/owner/reports/hourly?from=2026-12-14&to=2026-12-14&branch_id=' . $this->otherBranch->id)->assertForbidden();
    }

    public function test_a_cashier_and_a_till_session_cannot_look(): void
    {
        $this->ask($this->cashier, '/owner/reports/hourly?from=2026-12-14&to=2026-12-14')->assertForbidden();
        $this->ask($this->waiter, '/owner/reports/hourly?from=2026-12-14&to=2026-12-14')->assertForbidden();

        $this->app['auth']->forgetGuards();
        $this->withBearer($this->cashierToken)->getJson('/api/v1/owner/reports/hourly?from=2026-12-14&to=2026-12-14')->assertForbidden();
        $this->flushHeaders();
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/owner/reports/hourly?from=2026-12-14&to=2026-12-14')->assertUnauthorized();
    }

    public function test_the_period_is_checked(): void
    {
        $this->ask($this->owner, '/owner/reports/hourly')->assertStatus(422);
        $this->ask($this->owner, '/owner/reports/hourly?from=2026-12-14&to=2026-12-13')->assertStatus(422);
        $this->ask($this->owner, '/owner/reports/hourly?from=2026-09-01&to=2026-12-14')->assertStatus(422);
        $this->ask($this->owner, '/owner/reports/hourly?from=2026-09-13&to=2026-12-14')->assertOk(); // exactly 93 days
    }

    public function test_the_result_is_kept_for_a_minute(): void
    {
        $shift = $this->shiftOn('2026-12-14');
        $this->sale($shift, [['Osh', '1', '100000']], '2026-12-14 08:10:00');
        $this->assertSame('100000.00', $this->hourly()['totals']['received']);

        $this->sale($shift, [['Osh', '1', '50000']], '2026-12-14 08:20:00');
        $this->assertSame('100000.00', $this->hourly()['totals']['received']);

        Cache::flush();
        $this->assertSame('150000.00', $this->hourly()['totals']['received']);
    }
}
