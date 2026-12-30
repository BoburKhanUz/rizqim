<?php

namespace Tests\Feature\Costing\Reports;

use App\Domain\Pos\Costing\Reports\ProfitReport;
use App\Domain\Pos\Reports\AccountingExport;
use App\Domain\Pos\Shifts\ShiftStatus;
use App\Models\OrderBill;
use App\Models\OrderItem;
use App\Models\PosShift;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Stock\Sweep\StockSweepFixtures;
use Tests\TestCase;

/**
 * A sale whose money is all in and whose receipt is missing (CoveredOrders) in the profit report, and its cost: it is
 * revenue at once, as in the X and the day's report; what it cost, and what it took from the store room, is written once
 * its shift is closed (until then the whole refund of it would undo the sale), and until then it is no profit.
 */
class UnreceiptedProfitTest extends TestCase
{
    use RefreshDatabase;
    use StockSweepFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCostedMenu();
        config(['fiscal.refused_ways_out' => true]);
        $this->at('2026-12-15 12:00:00');
    }

    /**
     * Two burgers for 100 000 (cost 34 000), all paid, the receipt refused.
     *
     * @return array{0: PosShift, 1: OrderBill, 2: OrderItem}
     */
    private function waiting(bool $open = false): array
    {
        $shift = $this->shiftOn('2026-12-15');
        if ($open) {
            $shift->forceFill(['status' => ShiftStatus::OPEN->value, 'closed_at' => null])->save();
        }
        [$bill, [$item]] = $this->sold($shift, [['Cheeseburger', '2', '100000', $this->variant->id]], '2026-12-15 08:00:00');
        $bill->forceFill(['status' => 'open', 'paid_at' => null, 'fiscal_status' => 'failed', 'discount' => '10000', 'total' => '90000'])->save();
        $bill->refresh();

        return [$shift, $bill, $item];
    }

    /** @return array<string, mixed> */
    private function totals(): array
    {
        return app(ProfitReport::class)->build($this->store->refresh(), null, '2026-12-15', '2026-12-15')['totals'];
    }

    public function test_after_its_shift_was_closed_it_has_its_cost_and_its_ingredients_left(): void
    {
        [, $bill, $item] = $this->waiting();
        $before = $this->totals();
        $this->assertSame(['100000.00', '0.00', '100000.00', '10000.00'], [$before['revenue'], $before['profit'], $before['uncosted']['pending'], $before['discount']]);

        $this->sweepStock();

        $this->assertSame('34000.00', $this->costOf($item)[3] ?? null);
        $this->assertCount(2, $this->moves($item));
        $totals = $this->totals();
        $this->assertSame(['100000.00', '34000.00', '66000.00'], [$totals['revenue'], $totals['cost'], $totals['profit']]);
        $row = app(AccountingExport::class)->build($this->store, null, '2026-12-15', '2026-12-15', true)['sales']['rows'][0];
        $this->assertSame(['100000.00', '34000.00', '66000.00'], [$row['amount'], $row['cost'], $row['profit']]);

        // The receipt comes: the same figures, nothing is written twice
        $bill->forceFill(['status' => 'paid', 'paid_at' => now(), 'fiscal_status' => 'issued'])->save();
        $rows = $this->ledgerRows();
        $this->sweepStock();
        $this->assertSame([$totals, $rows], [$this->totals(), $this->ledgerRows()]);
    }

    public function test_in_an_open_shift_it_waits_for_its_cost_and_is_no_profit(): void
    {
        [$shift, $bill, $item] = $this->waiting(open: true);

        $this->sweepStock();

        $this->assertNull($this->costOf($item));
        $this->assertSame([], $this->moves($item));
        $totals = $this->totals();
        $this->assertSame(['100000.00', '0.00', '0.00', '100000.00'], [$totals['revenue'], $totals['cost'], $totals['profit'], $totals['uncosted']['pending']]);

        // Given back whole now, it never was a sale: nothing has to be put back
        $bill->forceFill(['status' => 'void', 'voided_at' => now()])->save();
        $shift->forceFill(['status' => ShiftStatus::CLOSED->value, 'closed_at' => now()])->save();
        $this->sweepStock();
        $this->assertSame([null, '0.00'], [$this->costOf($item), $this->totals()['revenue']]);
    }

    public function test_with_the_ways_out_off_it_is_neither_sold_nor_costed(): void
    {
        config(['fiscal.refused_ways_out' => false]);
        [, , $item] = $this->waiting();

        $this->sweepStock();

        $this->assertNull($this->costOf($item));
        $this->assertSame(['0.00', '0.00'], [$this->totals()['revenue'], $this->totals()['discount']]);
    }
}
