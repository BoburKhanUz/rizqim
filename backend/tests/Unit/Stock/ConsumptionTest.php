<?php

namespace Tests\Unit\Stock;

use App\Domain\Pos\Costing\CostBook;
use App\Domain\Pos\Costing\CostCalculator;
use App\Domain\Pos\Stock\Consumption;
use App\Enums\MenuUnit;
use Brick\Math\BigRational;
use Brick\Math\RoundingMode;
use PHPUnit\Framework\TestCase;

/**
 * A2: what a sold line and a qozon take out of the store room (design section 2, row by row), on a book built from
 * arrays, and the rule that ties it to the cost calculator: quantity taken x price, summed, is the line's cost.
 */
class ConsumptionTest extends TestCase
{
    private const MEAT = 1;

    private const ONION = 2;

    private const BUN = 3;

    private const SAUCE = 4; // prepared

    private const OIL = 5;

    private const TOMATO = 6;

    private const NO_UNIT = 7;

    private const CHEESE = 8;

    private const RICE = 9;

    private const MARINADE = 10; // prepared, inside the sauce

    private const BURGER = 10;

    private const OSH = 20;

    private const OSH_SMALL = 21;

    private const QOZON_OSH = 30;

    private const KEBAB_KG = 40;

    private const BARE = 60;

    private function book(): CostBook
    {
        return CostBook::of([
            self::MEAT => ['base_unit' => 'kg', 'price' => '100000'],
            self::ONION => ['base_unit' => 'kg', 'price' => '5000'],
            self::BUN => ['base_unit' => 'piece', 'price' => '2000'],
            self::SAUCE => ['base_unit' => 'l', 'kind' => 'prepared'],
            self::OIL => ['base_unit' => 'l', 'price' => '30000'],
            self::TOMATO => ['base_unit' => 'kg', 'price' => '10000'],
            self::NO_UNIT => ['base_unit' => null],
            self::CHEESE => ['base_unit' => 'kg', 'price' => '80000'],
            self::RICE => ['base_unit' => 'kg', 'price' => '18000'],
            self::MARINADE => ['base_unit' => 'l', 'kind' => 'prepared'],
        ], [
            // A burger: 150 g of meat after 25 % loss (200 g gross), a bun, 30 ml of sauce, and two lines that cannot be told
            ['target' => 'variant', 'target_id' => self::BURGER, 'lines' => [
                ['ingredient_id' => self::MEAT, 'quantity' => '150', 'unit' => 'g', 'loss_percent' => '25'],
                ['ingredient_id' => self::BUN, 'quantity' => '1', 'unit' => 'piece'],
                ['ingredient_id' => self::SAUCE, 'quantity' => '30', 'unit' => 'ml'],
                ['ingredient_id' => self::NO_UNIT, 'quantity' => '5', 'unit' => 'g'],
                ['ingredient_id' => self::ONION, 'quantity' => '1', 'unit' => 'piece'], // a unit of another family
            ]],
            // The sauce: 2 l from 0.5 l of oil and 1 kg of tomatoes after 20 % loss (1.25 kg gross), and a prepared
            // ingredient inside it, which is not followed
            ['target' => 'ingredient', 'target_id' => self::SAUCE, 'yield' => '2', 'lines' => [
                ['ingredient_id' => self::OIL, 'quantity' => '0.5', 'unit' => 'l'],
                ['ingredient_id' => self::TOMATO, 'quantity' => '1', 'unit' => 'kg', 'loss_percent' => '20'],
                ['ingredient_id' => self::MARINADE, 'quantity' => '100', 'unit' => 'ml'],
            ]],
            ['target' => 'ingredient', 'target_id' => self::MARINADE, 'lines' => [['ingredient_id' => self::OIL, 'quantity' => '1', 'unit' => 'l']]],
            // Osh: one qozon of 50 portions takes 10 kg of meat, 12 kg of rice and 5 kg of onion
            ['target' => 'product', 'target_id' => 200, 'yield' => '50', 'lines' => [
                ['ingredient_id' => self::MEAT, 'quantity' => '10', 'unit' => 'kg'],
                ['ingredient_id' => self::RICE, 'quantity' => '12', 'unit' => 'kg'],
                ['ingredient_id' => self::ONION, 'quantity' => '5', 'unit' => 'kg'],
            ]],
            // The same dish sold from a tracked qozon
            ['target' => 'product', 'target_id' => 300, 'yield' => '50', 'lines' => [
                ['ingredient_id' => self::MEAT, 'quantity' => '10', 'unit' => 'kg'],
                ['ingredient_id' => self::RICE, 'quantity' => '12', 'unit' => 'kg'],
            ]],
            // Kebab by weight: 1 kg sold takes 1.2 kg of meat
            ['target' => 'variant', 'target_id' => self::KEBAB_KG, 'lines' => [['ingredient_id' => self::MEAT, 'quantity' => '1.2', 'unit' => 'kg']]],
            // Modifiers: extra cheese, no onion, and a sauce on the side
            ['target' => 'modifier', 'target_id' => 50, 'lines' => [['ingredient_id' => self::CHEESE, 'quantity' => '20', 'unit' => 'g']]],
            ['target' => 'modifier', 'target_id' => 51, 'lines' => [['ingredient_id' => self::ONION, 'quantity' => '-10', 'unit' => 'g']]],
            ['target' => 'modifier', 'target_id' => 52, 'lines' => [['ingredient_id' => self::SAUCE, 'quantity' => '50', 'unit' => 'ml']]],
        ], [
            self::BURGER => ['product_id' => 100],
            self::OSH => ['product_id' => 200],
            self::OSH_SMALL => ['product_id' => 200, 'batch_consumption' => '0.7'],
            self::QOZON_OSH => ['product_id' => 300, 'batch_tracked' => true],
            self::KEBAB_KG => ['product_id' => 400, 'unit' => 'kg'],
            self::BARE => ['product_id' => 600],
        ]);
    }

    private function consumption(): Consumption
    {
        return new Consumption($this->book());
    }

    public function test_a_plain_piece_line_takes_its_recipe_gross_times_the_quantity(): void
    {
        // Per burger: meat 0.2 kg; bun 1; sauce 0.03 l = oil 0.0075 l + tomato 0.01875 kg. The marinade inside the
        // sauce, the ingredient without a unit and the onion typed in pieces take nothing
        $this->assertSame([
            self::MEAT => '0.200000', self::BUN => '1.000000', self::OIL => '0.007500', self::TOMATO => '0.018750',
        ], Consumption::quantities($this->consumption()->soldLine(self::BURGER, 1)));

        $this->assertSame([
            self::MEAT => '0.600000', self::BUN => '3.000000', self::OIL => '0.022500', self::TOMATO => '0.056250',
        ], Consumption::quantities($this->consumption()->soldLine(self::BURGER, '3')));
    }

    public function test_a_variant_without_its_own_recipe_takes_the_dish_recipe_per_yield_times_batch_consumption(): void
    {
        // One portion of 50: meat 0.2, rice 0.24, onion 0.1
        $this->assertSame([self::MEAT => '0.400000', self::ONION => '0.200000', self::RICE => '0.480000'], Consumption::quantities($this->consumption()->soldLine(self::OSH, 2)));
        // A 0.7 portion
        $this->assertSame([self::MEAT => '0.140000', self::ONION => '0.070000', self::RICE => '0.168000'], Consumption::quantities($this->consumption()->soldLine(self::OSH_SMALL, 1)));
    }

    public function test_a_weighed_line_takes_the_recipe_times_its_weight_and_its_modifiers_once(): void
    {
        $taken = $this->consumption()->soldLine(self::KEBAB_KG, '0.350', [['id' => 50, 'quantity' => 2]], MenuUnit::KG);
        // 0.35 kg x 1.2; cheese 2 x 20 g, once for the line (not x 0.35)
        $this->assertSame([self::MEAT => '0.420000', self::CHEESE => '0.040000'], Consumption::quantities($taken));

        // The unit is read from the book when the line does not say
        $this->assertSame([self::MEAT => '0.420000', self::CHEESE => '0.040000'], Consumption::quantities($this->consumption()->soldLine(self::KEBAB_KG, '0.350', [['id' => 50, 'quantity' => 2]])));
    }

    public function test_modifiers_add_and_subtract_per_piece_and_never_below_zero(): void
    {
        // 2 osh, each with extra cheese x 1 and "no onion": onion 2 x (0.1 - 0.01)
        $taken = $this->consumption()->soldLine(self::OSH, 2, [['id' => 50], ['id' => 51, 'quantity' => 1.0], ['id' => 999]]);
        $this->assertSame([self::MEAT => '0.400000', self::ONION => '0.180000', self::CHEESE => '0.040000', self::RICE => '0.480000'], Consumption::quantities($taken));

        // "No onion" on a burger that has no onion: the sum is below zero and counts as nothing
        $taken = $this->consumption()->soldLine(self::BURGER, 1, [['id' => 51]]);
        $this->assertArrayNotHasKey(self::ONION, Consumption::quantities($taken));
        $this->assertTrue($taken[self::ONION]->isNegative());

        // A modifier made of a prepared ingredient: its raw ingredients leave
        $this->assertSame([self::OIL => '0.012500', self::TOMATO => '0.031250'], Consumption::quantities($this->consumption()->soldLine(self::BARE, 1, [['id' => 52]])));
    }

    public function test_a_line_from_a_qozon_takes_only_its_modifiers(): void
    {
        // The line says it took from a batch
        $this->assertSame([self::CHEESE => '0.060000'], Consumption::quantities($this->consumption()->soldLine(self::OSH, 3, [['id' => 50]], null, true)));
        // The dish is batch-tracked: the same, whatever the line says (an oversold portion, a closed qozon)
        $this->assertSame([self::CHEESE => '0.060000'], Consumption::quantities($this->consumption()->soldLine(self::QOZON_OSH, 3, [['id' => 50]])));
        $this->assertSame([], Consumption::quantities($this->consumption()->soldLine(self::QOZON_OSH, 3)));
    }

    public function test_a_combo_is_the_sum_of_its_parts_rounded_once(): void
    {
        $c = $this->consumption();
        // A burger, an osh from the qozon with cheese, and a third of a gram three times over
        $parts = [$c->soldLine(self::BURGER, 1), $c->soldLine(self::QOZON_OSH, 1, [['id' => 50]]), $c->soldLine(self::OSH, 2)];
        $this->assertSame([
            self::MEAT => '0.600000', self::ONION => '0.200000', self::BUN => '1.000000', self::OIL => '0.007500',
            self::TOMATO => '0.018750', self::CHEESE => '0.020000', self::RICE => '0.480000',
        ], Consumption::quantities(...$parts));

        // Rounded once over the sum: three parts of 1/3 mg make 1 mg, not 3 x 0
        $third = [self::MEAT => BigRational::of('1/3000000')];
        $this->assertSame([], Consumption::quantities($third));
        $this->assertSame([self::MEAT => '0.000001'], Consumption::quantities($third, $third, $third));
    }

    public function test_a_daily_set_takes_its_parts_times_their_quantity_times_the_lines(): void
    {
        $taken = $this->consumption()->soldParts([
            ['variant_id' => self::BURGER, 'quantity' => 1],
            ['variant_id' => self::OSH, 'quantity' => 0.5],
            ['variant_id' => self::QOZON_OSH, 'quantity' => 1], // from the qozon: nothing
            ['variant_id' => self::BARE],                        // no recipe: nothing
            ['variant_id' => 12345],                             // unknown: nothing
        ], 2);

        $this->assertSame([
            self::MEAT => '0.600000', self::ONION => '0.100000', self::BUN => '2.000000', self::OIL => '0.015000', self::TOMATO => '0.037500', self::RICE => '0.240000',
        ], Consumption::quantities($taken));
    }

    public function test_a_qozon_takes_its_output_times_the_unit_recipe(): void
    {
        $c = $this->consumption();
        // 50 portions declared: the whole recipe
        $this->assertSame([self::MEAT => '10.000000', self::RICE => '12.000000'], Consumption::quantities($c->batch(300, null, '50')));
        // A top-up of 12.5 portions
        $this->assertSame([self::MEAT => '2.500000', self::RICE => '3.000000'], Consumption::quantities($c->batch(300, null, '12.500')));
        // A variant batch: x its batch_consumption
        $this->assertSame([self::MEAT => '1.400000', self::ONION => '0.700000', self::RICE => '1.680000'], Consumption::quantities($c->batch(200, self::OSH_SMALL, 10)));
        // A variant with its own recipe: that recipe
        $this->assertSame([self::MEAT => '12.000000'], Consumption::quantities($c->batch(400, self::KEBAB_KG, 10)));
        // A variant that is gone: the dish's recipe as it is
        $this->assertSame([self::MEAT => '2.000000', self::ONION => '1.000000', self::RICE => '2.400000'], Consumption::quantities($c->batch(200, 99999, 10)));
        // No recipe at all
        $this->assertSame([], Consumption::quantities($c->batch(600, null, 10)));
    }

    public function test_a_line_without_a_recipe_takes_nothing_and_a_missing_price_stops_nothing(): void
    {
        $this->assertNull($this->consumption()->variant(self::BARE));
        $this->assertNull($this->consumption()->variant(424242));
        $this->assertNull($this->consumption()->modifier(999));
        $this->assertSame([], Consumption::quantities($this->consumption()->soldLine(self::BARE, 5)));

        // The same book without any price: the quantities are what they were
        $unpriced = new Consumption(CostBook::of(
            [self::MEAT => ['base_unit' => 'kg'], self::RICE => ['base_unit' => 'kg'], self::ONION => ['base_unit' => 'kg']],
            [['target' => 'product', 'target_id' => 200, 'yield' => '50', 'lines' => [
                ['ingredient_id' => self::MEAT, 'quantity' => '10', 'unit' => 'kg'],
                ['ingredient_id' => self::RICE, 'quantity' => '12', 'unit' => 'kg'],
            ]]],
            [self::OSH => ['product_id' => 200]],
        ));
        $this->assertSame([self::MEAT => '0.200000', self::RICE => '0.240000'], Consumption::quantities($unpriced->soldLine(self::OSH, 1)));
    }

    /**
     * The tie to A1: for every kind of line, the quantities taken x the book's prices, summed exactly, are the cost
     * the calculator writes for it.
     */
    public function test_consumption_times_price_is_the_calculators_cost(): void
    {
        $book = $this->book();
        $calculator = new CostCalculator($book);
        $consumption = new Consumption($book);

        $lines = [
            'burger x 3' => [self::BURGER, '3', [], null],
            'burger with cheese and sauce' => [self::BURGER, '2', [['id' => 50, 'quantity' => 2], ['id' => 52]], null],
            'osh x 7' => [self::OSH, '7', [], null],
            'small osh' => [self::OSH_SMALL, '3', [['id' => 51]], null],
            'kebab 0.735 kg' => [self::KEBAB_KG, '0.735', [['id' => 50]], MenuUnit::KG],
        ];
        foreach ($lines as $name => [$variantId, $quantity, $modifiers, $unit]) {
            $taken = $consumption->soldLine($variantId, $quantity, $modifiers, $unit);
            $sum = BigRational::of(0);
            foreach ($taken as $ingredientId => $amount) {
                $this->assertSame(CostBook::PRICE_JOURNAL, $book->priceSource($ingredientId), $name);
                $sum = $sum->plus($amount->multipliedBy($book->price($ingredientId)));
            }
            $this->assertSame($calculator->soldLine($variantId, $quantity, $modifiers, $unit)->costTotal, $sum->toScale(2, RoundingMode::HalfUp)->__toString(), $name);
        }

        // A daily set
        $parts = [['variant_id' => self::BURGER, 'quantity' => 1], ['variant_id' => self::OSH, 'quantity' => 2]];
        $sum = BigRational::of(0);
        foreach ($consumption->soldParts($parts, 3) as $ingredientId => $amount) {
            $sum = $sum->plus($amount->multipliedBy($book->price($ingredientId)));
        }
        $this->assertSame($calculator->soldParts($parts, 3)->costTotal, $sum->toScale(2, RoundingMode::HalfUp)->__toString());
    }

    public function test_the_book_says_where_a_price_and_a_cost_come_from(): void
    {
        $book = CostBook::of([
            1 => ['base_unit' => 'kg', 'price' => '95000', 'average' => true],
            2 => ['base_unit' => 'kg', 'price' => '18000'],
            3 => ['base_unit' => 'kg'],
            4 => ['base_unit' => 'kg', 'price' => '4000', 'average' => true],
        ]);

        $this->assertSame([CostBook::PRICE_AVERAGE, CostBook::PRICE_JOURNAL, null, null], [$book->priceSource(1), $book->priceSource(2), $book->priceSource(3), $book->priceSource(99)]);
        $this->assertSame(CostBook::SOURCE_LEDGER_AVERAGE, $book->costSource([1, 4]));
        // An ingredient without a price does not make it mixed
        $this->assertSame(CostBook::SOURCE_LEDGER_AVERAGE, $book->costSource([1, 3, 1]));
        $this->assertSame(CostBook::SOURCE_MIXED, $book->costSource([1, 2]));
        $this->assertSame(CostBook::SOURCE_RECIPE_PRICE, $book->costSource([2]));
        $this->assertSame(CostBook::SOURCE_RECIPE_PRICE, $book->costSource([3]));
        $this->assertSame(CostBook::SOURCE_RECIPE_PRICE, $book->costSource([]));

        // "Nima bo'lsa": a typed price is no average
        $whatIf = $book->withPrices([1 => '120000']);
        $this->assertSame([CostBook::PRICE_JOURNAL, CostBook::PRICE_AVERAGE], [$whatIf->priceSource(1), $whatIf->priceSource(4)]);
    }
}
