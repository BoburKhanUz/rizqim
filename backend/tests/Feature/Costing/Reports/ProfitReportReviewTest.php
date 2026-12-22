<?php

namespace Tests\Feature\Costing\Reports;

use App\Domain\Pos\Costing\IngredientPrices;
use App\Domain\Pos\Costing\Reports\ProfitReport;
use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\OrderBillItem;
use App\Models\OrderItem;
use App\Models\Recipe;
use App\Models\RecipeLine;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Feature\Costing\Sweep\SoldLineFixtures;
use Tests\TestCase;

/**
 * A1 money review (S2, S3, S7, N1, N4, N5): what the profit report says of lines without a cost row, of discounts
 * against a part coverage, of split bills and of lines voided after their bill was paid.
 */
class ProfitReportReviewTest extends TestCase
{
    use RefreshDatabase;
    use SoldLineFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCostedMenu();
    }

    private function totals(string $from, string $to, string $query = ''): array
    {
        return $this->ask($this->owner, "/owner/reports/profit?from={$from}&to={$to}{$query}")->assertOk()->json('data.totals');
    }

    /** S2: "pending" is only what a run of the sweeper will still cost; anything older reads "retseptsiz". */
    public function test_lines_the_sweeper_will_not_reach_any_more_are_not_pending(): void
    {
        $this->sold($this->shiftOn('2026-12-11', null, '2026-12-11 04:00:00', '2026-12-11 18:00:00'), [['Cheeseburger', '2', '100000', $this->variant->id]], '2026-12-11 08:00:00');
        $this->sold($this->shiftOn('2026-12-09', null, '2026-12-09 04:00:00', '2026-12-09 18:00:00'), [['Cheeseburger', '1', '50000', $this->variant->id]], '2026-12-09 08:00:00');
        $online = $this->makeOrder(OrderStatus::DELIVERED, ['channel' => 'telegram', 'total_price' => '50000']);
        Order::whereKey($online->id)->update(['created_at' => '2026-12-10 09:00:00']);
        $line = OrderItem::create(['order_id' => $online->id, 'product_variant_id' => $this->variant->id, 'product_name' => 'Cheeseburger', 'quantity' => 1, 'unit' => 'piece', 'unit_price' => '50000', 'total_price' => '50000']);
        OrderItem::whereKey($line->id)->update(['created_at' => '2026-12-10 09:00:00']);

        // Six days later nothing was costed (the worker was down): the daily catch-up will still take them
        $this->at('2026-12-17 12:00:00');
        $this->assertSame(['no_recipe' => '0.00', 'price_missing' => '0.00', 'pending' => '200000.00'], $this->totals('2026-12-09', '2026-12-17')['uncosted']);

        // Two months later no run looks that far back: not "kutilmoqda" for ever
        $this->at('2027-02-20 12:00:00');
        $this->assertSame(['no_recipe' => '200000.00', 'price_missing' => '0.00', 'pending' => '0.00'], $this->totals('2026-12-09', '2026-12-17')['uncosted']);

        // A store without any recipe is never swept: nothing of it is pending
        $this->at('2026-12-17 12:00:00');
        RecipeLine::query()->delete();
        Recipe::query()->delete();
        $this->assertSame(['no_recipe' => '200000.00', 'price_missing' => '0.00', 'pending' => '0.00'], $this->totals('2026-12-09', '2026-12-17')['uncosted']);
    }

    /** S3: only the discount of the costed lines is taken from their profit. */
    public function test_the_discount_of_uncosted_lines_is_not_taken_from_the_profit(): void
    {
        $shift = $this->shiftOn('2026-12-14');
        // One bill: burger 100 000 (cost 17 000) + tea 100 000 (no recipe); 20 % discount = 40 000, 20 000 each
        $bill = $this->sale($shift, [['Cheeseburger', '1', '100000', $this->variant->id], ['Choy', '1', '100000']], '2026-12-14 08:00:00', 'cash', ['discount' => '40000']);
        OrderItem::where('order_id', $bill->order_id)->update(['created_at' => '2026-12-14 08:00:00']);
        Order::whereKey($bill->order_id)->update(['created_at' => '2026-12-14 08:00:00', 'business_date' => '2026-12-14']);
        OrderBillItem::where('bill_id', $bill->id)->update(['discount_amount' => '20000']);
        $this->sweep();

        $totals = $this->totals('2026-12-14', '2026-12-14');
        $this->assertSame(['83000.00', '40000.00', '20000.00', '63000.00'], [$totals['profit'], $totals['discount'], $totals['costed_discount'], $totals['profit_after_discount']]);

        // The same online: the order's discount by the share of its costed lines
        $online = $this->makeOrder(OrderStatus::DELIVERED, ['channel' => 'telegram', 'total_price' => '170000', 'subtotal' => '200000', 'discount' => '30000']);
        Order::whereKey($online->id)->update(['created_at' => '2026-12-14 09:00:00']);
        foreach ([['Cheeseburger', $this->variant->id, '50000'], ['Choy', null, '150000']] as [$name, $variantId, $amount]) {
            $line = OrderItem::create(['order_id' => $online->id, 'product_variant_id' => $variantId, 'product_name' => $name, 'quantity' => 1, 'unit' => 'piece', 'unit_price' => $amount, 'total_price' => $amount]);
            OrderItem::whereKey($line->id)->update(['created_at' => '2026-12-14 09:00:00']);
        }
        $this->sweep();

        $totals = $this->totals('2026-12-14', '2026-12-14');
        // 83 000 + (50 000 - 17 000); the costed quarter of 30 000 is 7 500
        $this->assertSame(['116000.00', '70000.00', '27500.00', '88500.00'], [$totals['profit'], $totals['discount'], $totals['costed_discount'], $totals['profit_after_discount']]);

        // At today's prices the same lines are covered
        $this->assertSame(['27500.00', '88500.00'], [$this->totals('2026-12-14', '2026-12-14', '&basis=current')['costed_discount'], $this->totals('2026-12-14', '2026-12-14', '&basis=current')['profit_after_discount']]);
    }

    /** N1: a line billed in thirds costs what it cost: the shares are summed, then rounded once. */
    public function test_the_shares_of_a_split_line_add_up_to_its_cost(): void
    {
        $shift = $this->shiftOn('2026-12-14');
        app(IngredientPrices::class)->set($this->meat, '100000.3333');
        $this->at('2026-12-14 12:10:00');
        [$bill, [$line]] = $this->sold($shift, [['Cheeseburger', '1', '50000', $this->variant->id]], '2026-12-14 12:05:00');
        OrderBillItem::where('bill_id', $bill->id)->update(['quantity' => '0.333', 'amount' => '16666.67']);
        foreach ([2, 3] as $n) {
            $copy = $bill->replicate()->fill(['number' => $n, 'uuid' => (string) Str::uuid()]);
            $copy->save();
            OrderBillItem::create(['bill_id' => $copy->id, 'order_item_id' => $line->id, 'quantity' => $n === 2 ? '0.333' : '0.334', 'amount' => '16666.66', 'discount_amount' => '0']);
        }
        $this->sweep();

        $this->assertSame('17000.05', $this->costOf($line)[3]);
        $this->assertSame('17000.05', $this->totals('2026-12-14', '2026-12-14')['cost']);
    }

    /** N4: a line voided after its bill was paid (a refunded order that was cancelled) is not a sale of the report. */
    public function test_a_line_voided_on_a_paid_bill_is_not_counted(): void
    {
        [, [$kept, $voided]] = $this->sold($this->shiftOn('2026-12-14'), [['Cheeseburger', '1', '50000', $this->variant->id], ['Cheeseburger', '1', '50000', $this->variant->id]], '2026-12-14 08:00:00');
        $voided->forceFill(['voided_at' => '2026-12-14 08:30:00', 'void_reason' => 'qaytarildi'])->saveQuietly();
        $this->sweep();

        $totals = $this->totals('2026-12-14', '2026-12-14');
        $this->assertSame(['50000.00', '17000.00', '0.00', '100.0'], [$totals['revenue'], $totals['cost'], $totals['uncosted']['pending'], $totals['coverage_percent']]);
        $this->assertNotNull($this->costOf($kept));
    }

    /** S7, N5: what the report does not count is said in its limits. */
    public function test_the_limits_name_refunds_and_the_charges_that_are_not_revenue(): void
    {
        $limits = implode("\n", ProfitReport::LIMITS);
        $this->assertStringContainsString('Qaytarilgan', $limits);
        $this->assertStringContainsString('Xizmat haqi', $limits);
        $this->assertStringContainsString('banket', $limits);
    }
}
