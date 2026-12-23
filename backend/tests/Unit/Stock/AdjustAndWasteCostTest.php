<?php

namespace Tests\Unit\Stock;

use App\Domain\Pos\Stock\AverageCost;
use App\Enums\StockMovementKind;
use PHPUnit\Framework\TestCase;

/**
 * A3 (design D4): a stock count's `adjust` and a write-off's `waste` move the quantity at the average in force; the
 * average does not change. One exception: an `adjust` that ADDS stock where the branch has no average adopts the
 * price the row carries (a first count is the opening balance), and still does not say it priced anything.
 */
class AdjustAndWasteCostTest extends TestCase
{
    public function test_an_adjust_of_either_sign_moves_the_quantity_and_leaves_the_average(): void
    {
        // The price the row carries is the average it was valued at: it never replaces an average that exists
        $this->assertSame(['quantity' => '12.500000', 'average' => '90000.0000', 'priced' => false], AverageCost::apply(StockMovementKind::ADJUST, '10', '90000', '2.5', null, '70000'));
        $this->assertSame(['quantity' => '7.500000', 'average' => '90000.0000', 'priced' => false], AverageCost::apply(StockMovementKind::ADJUST, '10', '90000', '-2.5', null, '70000'));
        // A negative balance counted back above zero keeps its average too
        $this->assertSame(['quantity' => '4.000000', 'average' => '90000.0000', 'priced' => false], AverageCost::apply(StockMovementKind::ADJUST, '-3', '90000', '7', null, '90000'));
        // Down to nothing and below
        $this->assertSame(['quantity' => '0.000000', 'average' => '90000.0000', 'priced' => false], AverageCost::apply(StockMovementKind::ADJUST, '10', '90000', '-10'));
        $this->assertSame(['quantity' => '-0.000500', 'average' => null, 'priced' => false], AverageCost::apply(StockMovementKind::ADJUST, '0', null, '-0.0005', null, '70000'));
    }

    public function test_an_adjust_that_adds_stock_without_an_average_adopts_the_price_it_carries_and_says_nothing(): void
    {
        // Never stocked: the count is the opening balance, valued at the journal price
        $this->assertSame(['quantity' => '25.000000', 'average' => '18000.0000', 'priced' => false], AverageCost::apply(StockMovementKind::ADJUST, '0', null, '25', null, '18000'));
        // Oversold without ever being priced
        $this->assertSame(['quantity' => '3.000000', 'average' => '18000.5000', 'priced' => false], AverageCost::apply(StockMovementKind::ADJUST, '-2', null, '5', null, '18000.5'));
        // No price anywhere: the average stays unknown
        $this->assertSame(['quantity' => '25.000000', 'average' => null, 'priced' => false], AverageCost::apply(StockMovementKind::ADJUST, '0', null, '25'));
        // Taking stock away adopts nothing
        $this->assertSame(['quantity' => '-25.000000', 'average' => null, 'priced' => false], AverageCost::apply(StockMovementKind::ADJUST, '0', null, '-25', null, '18000'));
    }

    public function test_a_waste_and_its_void_move_the_quantity_and_never_touch_the_average(): void
    {
        $wasted = AverageCost::apply(StockMovementKind::WASTE, '10', '90000', '-1.25', null, '90000');
        $this->assertSame(['quantity' => '8.750000', 'average' => '90000.0000', 'priced' => false], $wasted);
        // The void is the exact negation: back where it was
        $this->assertSame(['quantity' => '10.000000', 'average' => '90000.0000', 'priced' => false], AverageCost::apply(StockMovementKind::WASTE, $wasted['quantity'], $wasted['average'], '1.25', null, '90000'));

        // Below zero is allowed, and a waste never adopts a price: not when it takes, not when its void gives back
        $this->assertSame(['quantity' => '-1.250000', 'average' => null, 'priced' => false], AverageCost::apply(StockMovementKind::WASTE, '0', null, '-1.25', null, '18000'));
        $this->assertSame(['quantity' => '0.000000', 'average' => null, 'priced' => false], AverageCost::apply(StockMovementKind::WASTE, '-1.25', null, '1.25', null, '18000'));
    }

    public function test_the_other_kinds_still_never_adopt_the_price_they_carry(): void
    {
        foreach ([StockMovementKind::SALE, StockMovementKind::BATCH_OPEN, StockMovementKind::RETURN, StockMovementKind::WASTE] as $kind) {
            foreach (['-2', '2'] as $moved) {
                $this->assertNull(AverageCost::apply($kind, '0', null, $moved, null, '18000')['average'], "{$kind->value} {$moved}");
                $this->assertSame('90000.0000', AverageCost::apply($kind, '5', '90000', $moved, null, '18000')['average'], "{$kind->value} {$moved}");
            }
        }
    }

    public function test_counts_and_write_offs_between_receipts_replay_to_the_same_balance_row_by_row(): void
    {
        // [kind, signed quantity, signed amount, unit cost as stored on the row]
        $rows = [
            [StockMovementKind::ADJUST, '40', null, '18000'],       // a first count: the opening balance at the journal price
            [StockMovementKind::SALE, '-12.5', null, '18000'],
            [StockMovementKind::WASTE, '-2', null, '18000'],
            [StockMovementKind::IN, '50', '1000000', '20000'],      // 25.5 x 18 000 + 1 000 000 over 75.5
            [StockMovementKind::ADJUST, '-5.5', null, '19324.5033'],
            [StockMovementKind::WASTE, '2', null, '18000'],         // the write-off voided
            [StockMovementKind::ADJUST, '3', null, '19324.5033'],
        ];
        $state = ['quantity' => '0', 'average' => null];
        $averages = [];
        foreach ($rows as [$kind, $quantity, $amount, $unitCost]) {
            $state = AverageCost::apply($kind, $state['quantity'], $state['average'], $quantity, $amount, $unitCost);
            $averages[] = $state['average'];
        }

        $this->assertSame('75.000000', $state['quantity']);
        $this->assertSame(['18000.0000', '18000.0000', '18000.0000', '19324.5033', '19324.5033', '19324.5033', '19324.5033'], $averages);
    }
}
