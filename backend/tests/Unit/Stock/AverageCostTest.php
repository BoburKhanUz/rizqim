<?php

namespace Tests\Unit\Stock;

use App\Domain\Pos\Stock\AverageCost;
use App\Enums\StockMovementKind;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

/**
 * A2: the moving-average table of the design (section 1), row by row, with negative stock and the void of a receipt.
 */
class AverageCostTest extends TestCase
{
    public function test_stock_in_on_a_positive_priced_balance_blends_the_average(): void
    {
        // 10 kg at 90 000 + 5 kg for 500 000 = 15 kg worth 1 400 000
        $this->assertSame(['quantity' => '15.000000', 'average' => '93333.3333'], AverageCost::in('10', '90000', '5', '500000'));
        // The same price leaves the average where it was
        $this->assertSame(['quantity' => '12.500000', 'average' => '90000.0000'], AverageCost::in('10', '90000.0000', '2.5', '225000'));
        // Grams: 0.0005 kg must not vanish
        $this->assertSame(['quantity' => '0.000600', 'average' => '100000.0000'], AverageCost::in('0.0001', '40000', '0.0005', '56'));
    }

    public function test_stock_in_on_an_empty_oversold_or_unpriced_balance_takes_the_receipts_price(): void
    {
        // Nothing yet
        $this->assertSame(['quantity' => '10.000000', 'average' => '95000.0000'], AverageCost::in('0', null, '10', '950000'));
        // Exactly empty, an old average known: what is left is worth the new price
        $this->assertSame(['quantity' => '10.000000', 'average' => '95000.0000'], AverageCost::in('0.000000', '90000.0000', '10', '950000'));
        // Oversold by 2 kg: the receipt covers them, the 8 kg left are worth what was paid per kg
        $this->assertSame(['quantity' => '8.000000', 'average' => '100000.0000'], AverageCost::in('-2', '90000', '10', '1000000'));
        // Oversold deeper than the receipt: still minus, the average is the receipt's price
        $this->assertSame(['quantity' => '-5.000000', 'average' => '100000.0000'], AverageCost::in('-15', '90000', '10', '1000000'));
        // A positive balance that never had a price (an opening balance without one)
        $this->assertSame(['quantity' => '13.000000', 'average' => '70000.0000'], AverageCost::in('3', null, '10', '700000'));
        // Paid nothing, said so: priced at 0
        $this->assertSame(['quantity' => '1.000000', 'average' => '0.0000'], AverageCost::in('0', null, '1', '0'));
    }

    public function test_stock_in_without_an_amount_keeps_the_average_or_starts_at_the_journal_price(): void
    {
        $this->assertSame(['quantity' => '15.000000', 'average' => '90000.0000'], AverageCost::in('10', '90000', '5', null));
        // The fallback is not used while an average exists
        $this->assertSame(['quantity' => '15.000000', 'average' => '90000.0000'], AverageCost::in('10', '90000', '5', null, '120000'));
        $this->assertSame(['quantity' => '5.000000', 'average' => '120000.0000'], AverageCost::in('0', null, '5', null, '120000'));
        $this->assertSame(['quantity' => '5.000000', 'average' => null], AverageCost::in('0', null, '5', null));
        // Oversold with an average: the average stays (nothing was paid to change it)
        $this->assertSame(['quantity' => '3.000000', 'average' => '90000.0000'], AverageCost::in('-2', '90000', '5', null));
    }

    public function test_a_sale_and_a_qozon_take_quantity_at_the_average_and_may_go_below_zero(): void
    {
        $this->assertSame(['quantity' => '9.850000', 'average' => '93333.3333'], AverageCost::out('10', '93333.3333', '0.15'));
        $this->assertSame(['quantity' => '-0.500000', 'average' => '90000.0000'], AverageCost::out('1.5', '90000', '2'));
        $this->assertSame(['quantity' => '-2.000000', 'average' => null], AverageCost::out('0', null, '2'));
        // Half a gram
        $this->assertSame(['quantity' => '0.999500', 'average' => null], AverageCost::out('1', null, '0.0005'));
    }

    public function test_a_return_puts_the_quantity_back_at_the_average(): void
    {
        $this->assertSame(['quantity' => '10.000000', 'average' => '93333.3333'], AverageCost::back('9.85', '93333.3333', '0.15'));
        $this->assertSame(['quantity' => '0.000000', 'average' => '90000.0000'], AverageCost::back('-0.5', '90000', '0.5'));
    }

    public function test_voiding_a_receipt_line_takes_its_quantity_and_money_out_of_the_average(): void
    {
        // 10 @ 90 000, then 5 for 500 000 (15 @ 93 333.3333); the second is voided: back to 10 @ 90 000
        $this->assertSame(['quantity' => '10.000000', 'average' => '90000.0000'], AverageCost::voidIn('15', '93333.3333', '5', '500000'));
        // Part of it was sold meanwhile (12 left): (12 x 93 333.3333 - 500 000) / 7
        $this->assertSame(['quantity' => '7.000000', 'average' => '88571.4285'], AverageCost::voidIn('12', '93333.3333', '5', '500000'));
        // Nothing would be left: the average stays
        $this->assertSame(['quantity' => '0.000000', 'average' => '93333.3333'], AverageCost::voidIn('5', '93333.3333', '5', '500000'));
        $this->assertSame(['quantity' => '-3.000000', 'average' => '93333.3333'], AverageCost::voidIn('2', '93333.3333', '5', '500000'));
        // The result would not be above zero (the voided line was dearer than everything that is left): the average stays
        $this->assertSame(['quantity' => '1.000000', 'average' => '50000.0000'], AverageCost::voidIn('6', '50000', '5', '500000'));
        // A line without an amount never touched the average
        $this->assertSame(['quantity' => '10.000000', 'average' => '90000.0000'], AverageCost::voidIn('15', '90000', '5', null));
        $this->assertSame(['quantity' => '10.000000', 'average' => null], AverageCost::voidIn('15', null, '5', '500000'));
    }

    /** Money review B1: where the formula cannot apply, the voided line's price must not stay the average. */
    public function test_voiding_a_line_with_nothing_left_goes_back_to_the_average_to_restore(): void
    {
        // -1 @ 95 000, a typo of 10 for 9 500 000 (9 @ 950 000), voided: nothing is left, back to 95 000
        $this->assertSame(['quantity' => '-1.000000', 'average' => '95000.0000'], AverageCost::voidIn('9', '950000', '10', '9500000', '95000.0000'));
        $this->assertSame(['quantity' => '0.000000', 'average' => '95000.0000'], AverageCost::voidIn('10', '950000', '10', '9500000', '95000'));
        // What is left would be worth nothing or less: restored too
        $this->assertSame(['quantity' => '1.000000', 'average' => '40000.0000'], AverageCost::voidIn('6', '50000', '5', '500000', '40000'));
        // Nothing to restore: the average stays, as before
        $this->assertSame(['quantity' => '-1.000000', 'average' => '950000.0000'], AverageCost::voidIn('9', '950000', '10', '9500000', null));
        // Where the formula applies, the figure to restore is not used
        $this->assertSame(['quantity' => '10.000000', 'average' => '90000.0000'], AverageCost::voidIn('15', '93333.3333', '5', '500000', '1'));
        // An unpriced line never touched the average
        $this->assertSame(['quantity' => '-5.000000', 'average' => '90000.0000'], AverageCost::voidIn('0', '90000', '5', null, '1'));

        $this->assertTrue(AverageCost::voidNeedsRestore('9', '950000', '10', '9500000'));
        $this->assertTrue(AverageCost::voidNeedsRestore('10', '950000', '10', '9500000'));
        $this->assertTrue(AverageCost::voidNeedsRestore('6', '50000', '5', '500000'));
        $this->assertFalse(AverageCost::voidNeedsRestore('15', '93333.3333', '5', '500000'));
        $this->assertFalse(AverageCost::voidNeedsRestore('0', '90000', '5', null));
        $this->assertFalse(AverageCost::voidNeedsRestore('9', null, '10', '9500000'));

        // A stored reversal row replays with the figure it stored (stock:rebuild)
        $this->assertSame(['quantity' => '-1.000000', 'average' => '95000.0000', 'priced' => true], AverageCost::apply(StockMovementKind::IN, '9', '950000.0000', '-10.000000', '-9500000.00', '950000.0000', '95000.0000'));
        $this->assertSame(['quantity' => '10.000000', 'average' => '90000.0000', 'priced' => true], AverageCost::apply(StockMovementKind::IN, '15', '93333.3333', '-5.000000', '-500000.00', '100000.0000', '90000.0000'));
    }

    public function test_a_stored_row_is_applied_by_its_kind_and_sign(): void
    {
        $in = AverageCost::apply(StockMovementKind::IN, '10', '90000', '5.000000', '500000.00', '100000.0000');
        $this->assertSame(['quantity' => '15.000000', 'average' => '93333.3333', 'priced' => true], $in);

        $void = AverageCost::apply(StockMovementKind::IN, '15', '93333.3333', '-5.000000', '-500000.00', '100000.0000');
        $this->assertSame(['quantity' => '10.000000', 'average' => '90000.0000', 'priced' => true], $void);

        // Without an amount: the unit cost is the fallback, used only when there is no average. The balance is valued
        // at it, but the row does not say it set an average (money review S1: that figure is the journal's)
        $this->assertSame(['quantity' => '5.000000', 'average' => '120000.0000', 'priced' => false], AverageCost::apply(StockMovementKind::IN, '0', null, '5', null, '120000'));
        $this->assertSame(['quantity' => '15.000000', 'average' => '90000.0000', 'priced' => false], AverageCost::apply(StockMovementKind::IN, '10', '90000.0000', '5', null, null));
        $this->assertSame(['quantity' => '5.000000', 'average' => null, 'priced' => false], AverageCost::apply(StockMovementKind::IN, '0', null, '5', null, null));
        // The void of a line without an amount
        $this->assertSame(['quantity' => '10.000000', 'average' => '90000.0000', 'priced' => false], AverageCost::apply(StockMovementKind::IN, '15', '90000', '-5', null, null));

        foreach ([StockMovementKind::SALE, StockMovementKind::BATCH_OPEN, StockMovementKind::WASTE] as $kind) {
            $this->assertSame(['quantity' => '9.800000', 'average' => '90000.0000', 'priced' => false], AverageCost::apply($kind, '10', '90000', '-0.2'), $kind->value);
        }
        foreach ([StockMovementKind::RETURN, StockMovementKind::ADJUST] as $kind) {
            $this->assertSame(['quantity' => '10.200000', 'average' => null, 'priced' => false], AverageCost::apply($kind, '10', null, '0.2'), $kind->value);
        }
    }

    public function test_the_average_is_rounded_once_per_event_half_up(): void
    {
        // 10 / 3 = 3.33333...
        $this->assertSame('3.3333', AverageCost::in('0', null, '3', '10')['average']);
        // 20 / 3 = 6.66666... -> 6.6667
        $this->assertSame('6.6667', AverageCost::in('0', null, '3', '20')['average']);
        $this->assertSame('6.6667', AverageCost::unitPrice('20', '3'));
        $this->assertSame('95000.0000', AverageCost::unitPrice('950000.00', '10.000'));
        // The next event starts from the stored 4 decimals: 3 x 3.3333 + 10 = 19.9999 over 6
        $this->assertSame('3.3333', AverageCost::in('3', '3.3333', '3', '10')['average']);
        $this->assertSame('3.3334', AverageCost::in('3', '3.3334', '3', '10')['average']);
    }

    public function test_a_long_day_of_events_keeps_quantity_and_average_together(): void
    {
        $state = ['quantity' => '0', 'average' => null];
        $events = [
            [StockMovementKind::IN, '20', '1900000'],        // 20 @ 95 000
            [StockMovementKind::SALE, '-12.345678', null],
            [StockMovementKind::IN, '10', '1000000'],        // 7.654322 x 95 000 + 1 000 000 over 17.654322
            [StockMovementKind::BATCH_OPEN, '-25', null],    // below zero
            [StockMovementKind::RETURN, '0.345678', null],
            [StockMovementKind::IN, '30', '2700000'],        // oversold: 90 000
        ];
        foreach ($events as [$kind, $quantity, $amount]) {
            $state = AverageCost::apply($kind, $state['quantity'], $state['average'], $quantity, $amount);
        }

        $this->assertSame('23.000000', $state['quantity']);
        $this->assertSame('90000.0000', $state['average']);
    }

    public function test_impossible_input_is_refused(): void
    {
        foreach ([
            fn () => AverageCost::in('1', null, '0', '10'),
            fn () => AverageCost::in('1', null, '-1', '10'),
            fn () => AverageCost::in('1', null, '1', '-10'),
            fn () => AverageCost::unitPrice('10', '0'),
        ] as $i => $call) {
            try {
                $call();
                $this->fail("Case {$i} was accepted.");
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }
}
