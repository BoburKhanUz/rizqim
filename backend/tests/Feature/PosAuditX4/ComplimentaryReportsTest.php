<?php

namespace Tests\Feature\PosAuditX4;

use App\Domain\Pos\Costing\Reports\ProfitGroupBy;
use App\Domain\Pos\Costing\Reports\ProfitReport;
use App\Domain\Pos\Reports\AccountingExport;
use App\Domain\Pos\Reports\DayReport;
use App\Domain\Pos\Reports\DayReportText;
use App\Domain\Pos\Shifts\ShiftReport;
use App\Models\Branch;
use App\Models\Store;
use App\Models\PosShift;
use App\Services\Order\OwnerAnalyticsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\PosBilling\PosBillingFixtures;
use Tests\TestCase;

/**
 * Wave X round 2: a complimentary order (a 100% discount: a zero bill settled with no payment row) in the reports.
 * The one rule every reader follows: it IS an order and a bill (counted), with no takings; its dishes are sold at the
 * list price and its whole price is a discount. So the average check counts it (takings / bills, as the analytics'
 * revenue / delivered orders), and the profit report takes its discount off like any other.
 *
 * What was wrong: the shift report's `by_channel` and `by_waiter` were built from payment rows alone, so a
 * complimentary order was missing from their order counts (and a waiter whose only bill was complimentary had no row
 * at all, the bill lost from `by_waiter`); the day report and the evening Telegram message did not say that a
 * discount was a free bill.
 */
class ComplimentaryReportsTest extends TestCase
{
    use PosBillingFixtures;
    use RefreshDatabase;

    private PosShift $shift;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPosBilling();
        $this->shift = $this->openShift('100000');

        // One paid order (130 000 in cash, no waiter) and the waiter's complimentary one of the same dishes
        $paid = $this->posOrder([['Osh', '1.5', '120000'], ['Choy', '2', '10000']]);
        $this->pay($this->bill($paid)->assertCreated()->json('data.bills.0.uuid'), [['tender' => 'cash', 'amount' => '130000']])->assertOk();

        $free = $this->posOrder([['Osh', '1.5', '120000'], ['Choy', '2', '10000']], ['waiter_id' => $this->waiter->id]);
        $this->pos('POST', "/orders/{$free->uuid}/discount", ['version' => $free->version, 'kind' => 'percent', 'value' => '100', 'reason' => 'Ega mehmoni', 'approval_token' => $this->approval('orders.discount')])->assertOk();
        $this->pay($this->bill($free->refresh())->assertCreated()->json('data.bills.0.uuid'), [])->assertOk();
    }

    public function test_the_shift_report_counts_a_complimentary_order_by_channel_and_by_waiter(): void
    {
        $x = app(ShiftReport::class)->build($this->shift);

        $this->assertSame(2, $x['sales']['bills']);
        $this->assertSame([['channel' => 'pos_hall', 'orders' => 2, 'amount' => '130000.00']], $x['by_channel']);

        $rows = collect($x['by_waiter']);
        $this->assertSame($x['sales']['bills'], $rows->sum('bills'));
        $this->assertSame(2, $rows->sum('orders'));
        $own = $rows->firstWhere('waiter_id', $this->waiter->id);
        $this->assertNotNull($own, 'a waiter whose only bill is complimentary has a row');
        $this->assertSame(['orders' => 1, 'bills' => 1, 'amount' => '0.00'], ['orders' => $own['orders'], 'bills' => $own['bills'], 'amount' => $own['amount']]);
        $this->assertSame($this->waiter->name, $own['name']);
        $none = $rows->firstWhere('waiter_id', null);
        $this->assertSame(['orders' => 1, 'bills' => 1, 'amount' => '130000.00'], ['orders' => $none['orders'], 'bills' => $none['bills'], 'amount' => $none['amount']]);
        // The takings by waiter still add up to what was received
        $this->assertSame($x['sales']['received'], $this->sumOf($rows->pluck('amount')));
    }

    public function test_the_day_report_and_the_evening_message_name_the_complimentary_bills(): void
    {
        $day = app(DayReport::class)->build($this->store(), [$this->branch()], $this->shift->business_date->toDateString());

        $this->assertSame(['count' => 1, 'amount' => '130000.00'], $day['discounts']['complimentary']);
        $this->assertSame(2, collect($day['by_waiter'])->sum('orders'));
        $this->assertStringContainsString('Chegirma: 1 ta, 130 000 (100% bepul: 1 ta, 130 000)', app(DayReportText::class)->render($day));
    }

    /**
     * The readers that were right already, pinned: one rule in all of them.
     */
    public function test_every_reader_counts_the_complimentary_order_as_an_order_with_no_takings(): void
    {
        $date = $this->shift->business_date->toDateString();

        // X/Z and the day report: two bills, the average over both
        $x = app(ShiftReport::class)->build($this->shift);
        $this->assertSame(['bills' => 2, 'received' => '130000.00', 'bills_total' => '130000.00', 'average_bill' => '65000.00'], array_intersect_key($x['sales'], array_flip(['bills', 'received', 'bills_total', 'average_bill'])));
        $day = app(DayReport::class)->build($this->store(), [$this->branch()], $date);
        $this->assertSame(2, $day['sales']['bills']);
        $this->assertSame('65000.00', $day['sales']['average_bill']);
        // The best sellers count its dishes at the list price, as sold
        $this->assertSame(['name' => 'Osh', 'quantity' => 3, 'revenue' => '240000.00', 'orders' => 2], collect($day['top_products'])->firstWhere('name', 'Osh'));

        // The owner's analytics (orders, not bills): two delivered orders, the same average check
        $analytics = app(OwnerAnalyticsService::class)->forPeriod((int) $this->shift->store_id, null, 'week');
        $this->assertSame(2, $analytics['summary']['delivered_count']);
        $this->assertSame(130000.0, $analytics['summary']['revenue']);
        $this->assertSame(65000.0, $analytics['summary']['average_check']);
        $this->assertSame([['channel' => 'pos_hall', 'orders' => 2, 'revenue' => 130000.0]], $analytics['by_channel']);

        // The accountant's workbook: two bills, the dishes at the list price, the discount takes the free one off
        $export = app(AccountingExport::class)->build($this->store(), $this->branch(), $date, $date, true);
        $this->assertSame(2, $export['days'][0]['bills']);
        $this->assertSame('130000.00', $export['days'][0]['revenue']);
        $this->assertSame('130000.00', $export['days'][0]['discount']);
        $this->assertSame(['bills' => 2, 'items' => '260000.00', 'discount' => '130000.00', 'total' => '130000.00'], array_intersect_key($export['sales']['totals'], array_flip(['bills', 'items', 'discount', 'total'])));

        // The profit report: revenue before discount, the whole free bill in `discount` (food cost is over the list
        // price; profit_after_discount takes the discount of the costed lines off once)
        $profit = app(ProfitReport::class)->build($this->store(), $this->branch(), $date, $date, ProfitGroupBy::DAY)['totals'];
        $this->assertSame('260000.00', $profit['revenue']);
        $this->assertSame('130000.00', $profit['discount']);
    }

    private function store(): Store
    {
        return Store::findOrFail($this->shift->store_id);
    }

    private function branch(): Branch
    {
        return Branch::findOrFail($this->shift->branch_id);
    }
}
