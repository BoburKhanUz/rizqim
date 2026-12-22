<?php

namespace Tests\Unit\Costing;

use App\Domain\Pos\Costing\CostBook;
use App\Domain\Pos\Costing\CostCalculator;
use App\Domain\Pos\Costing\RecipeData;
use App\Enums\CostStatus;
use App\Enums\MenuUnit;
use App\Enums\RecipeTarget;
use PHPUnit\Framework\TestCase;

/**
 * A1: the cost calculator, on books built from arrays (no database, no clock). Money is asserted as decimal strings.
 */
class CostCalculatorTest extends TestCase
{
    private const MEAT = 1;

    private const RICE = 2;

    private const OIL = 3;

    private const EGG = 4;

    private const ONION = 5;

    private const SAUCE = 10;

    private const DOUGH = 11;

    /**
     * @param  list<array<string, mixed>>  $recipes
     * @param  array<int, array<string, mixed>>  $variants
     * @param  array<int, array<string, mixed>>  $more
     */
    private function calculator(array $recipes, array $variants = [], array $more = []): CostCalculator
    {
        return new CostCalculator(CostBook::of($more + [
            self::MEAT => ['base_unit' => 'kg', 'price' => '95000'],
            self::RICE => ['base_unit' => 'kg', 'price' => '18000.5000'],
            self::OIL => ['base_unit' => 'l', 'price' => '21000'],
            self::EGG => ['base_unit' => 'piece', 'price' => '1500'],
            self::ONION => ['base_unit' => 'kg', 'price' => '4000'],
        ], $recipes, $variants));
    }

    /**
     * @param  list<array{0: int, 1: int|string, 2: string, 3?: int|string}>  $lines  [ingredient, quantity, unit, loss %]
     * @return array<string, mixed>
     */
    private static function recipe(string $target, int $id, array $lines, int|string $yield = 1, int $recipeId = 0): array
    {
        return [
            'id' => $recipeId ?: $id * 100,
            'target' => $target,
            'target_id' => $id,
            'yield' => $yield,
            'lines' => array_map(fn (array $line) => ['ingredient_id' => $line[0], 'quantity' => $line[1], 'unit' => $line[2], 'loss_percent' => $line[3] ?? 0], $lines),
        ];
    }

    public function test_units_convert_inside_their_family_only(): void
    {
        $calculator = $this->calculator([
            // 150 g meat + 0.2 kg rice + 30 ml oil + 0.05 l oil is not allowed twice, so: 30 ml oil + 2 eggs
            self::recipe('variant', 1, [[self::MEAT, 150, 'g'], [self::RICE, '0.2', 'kg'], [self::OIL, 30, 'ml'], [self::EGG, 2, 'piece']]),
            self::recipe('variant', 2, [[self::OIL, '0.5', 'l']]),
            // A line typed in a unit of another family (grams of a litre ingredient) is not costed
            self::recipe('variant', 3, [[self::OIL, 100, 'g'], [self::EGG, 1, 'piece']]),
        ]);

        // 0.150 x 95000 + 0.2 x 18000.5 + 0.030 x 21000 + 2 x 1500 = 14250 + 3600.1 + 630 + 3000
        $cost = $calculator->variant(1);
        $this->assertSame(CostStatus::OK, $cost->status);
        $this->assertSame('21480.1000', $cost->unitCost());
        $this->assertSame('21480.10', $cost->total());
        $this->assertSame('10500.0000', $calculator->variant(2)->unitCost());

        $wrong = $calculator->variant(3);
        $this->assertSame(CostStatus::PRICE_MISSING, $wrong->status);
        $this->assertSame([self::OIL], $wrong->missing);
        $this->assertSame('1500.0000', $wrong->unitCost(), 'the part that could be priced');
    }

    public function test_loss_percent_gives_the_gross_quantity(): void
    {
        $calculator = $this->calculator([
            // 150 g on the plate with 15 % loss: 150 / 0.85 = 176.470588… g leaves the store room
            self::recipe('variant', 1, [[self::MEAT, 150, 'g', 15]]),
            self::recipe('variant', 2, [[self::MEAT, 150, 'g', '12.5'], [self::ONION, 20, 'g', 95]]),
        ]);

        // 0.176470588… x 95000 = 16764.70588…
        $this->assertSame('16764.7059', $calculator->variant(1)->unitCost());
        $lines = $calculator->lines(RecipeData::of(self::recipe('variant', 1, [[self::MEAT, 150, 'g', 15]])));
        $this->assertSame('176.471', $lines[0]->grossQuantity());
        $this->assertSame('95000.0000', $lines[0]->unitPrice());
        $this->assertSame('16764.71', $lines[0]->cost());
        $this->assertFalse($lines[0]->isMissing());

        // 150 / 0.875 = 171.428571… g -> 16285.714285…; 20 / 0.05 = 400 g onion -> 1600
        $this->assertSame('17885.7143', $calculator->variant(2)->unitCost());
    }

    public function test_the_yield_divides_the_recipe_into_units(): void
    {
        $calculator = $this->calculator([
            // A qozon: 10 kg rice, 8 kg meat, 2 l oil gives 50 portions
            self::recipe('product', 7, [[self::RICE, 10, 'kg'], [self::MEAT, 8, 'kg'], [self::OIL, 2, 'l']], 50),
            // A weighed dish: 1.4 kg raw meat per 1 kg sold
            self::recipe('variant', 2, [[self::MEAT, '1.4', 'kg']], 1),
            // Three portions that do not divide evenly: 100000 / 3
            self::recipe('variant', 3, [[self::MEAT, '1.052', 'kg'], [self::EGG, 1, 'piece'], [self::ONION, '-0.36', 'kg']], 3),
        ], [1 => ['product_id' => 7], 2 => ['product_id' => 8, 'unit' => 'kg'], 3 => ['product_id' => 9]]);

        // (180005 + 760000 + 42000) / 50 = 19640.1
        $portion = $calculator->variant(1);
        $this->assertSame('19640.1000', $portion->unitCost());
        $this->assertTrue($portion->inherited);
        $this->assertSame(700, $portion->recipeId);

        // 133000 per kg; 0.35 kg sold
        $this->assertSame('133000.0000', $calculator->variant(2)->unitCost());
        $this->assertSame('46550.00', $calculator->soldLine(2, '0.350')->costTotal);

        // (99940 + 1500 - 1440) / 3 = 33333.3333…
        $third = $calculator->variant(3);
        $this->assertSame('33333.3333', $third->unitCost());
        $this->assertSame('33333.33', $third->total());
        // Rounded once, from the exact figure: 3 x 33333.333… = 100000.00, not 3 x 33333.33 = 99999.99
        $this->assertSame('100000.00', $third->total(3));
        $this->assertSame('100000.00', $calculator->soldLine(3, 3)->costTotal);
    }

    public function test_a_variant_without_a_recipe_takes_the_dish_recipe_times_batch_consumption(): void
    {
        $calculator = $this->calculator([
            self::recipe('product', 7, [[self::RICE, 200, 'g'], [self::MEAT, 100, 'g']]),
            self::recipe('variant', 3, [[self::RICE, 500, 'g']]),
        ], [
            1 => ['product_id' => 7],
            2 => ['product_id' => 7, 'batch_consumption' => '0.700'],
            3 => ['product_id' => 7, 'batch_consumption' => '2.000'],
            4 => ['product_id' => 99],
        ]);

        // 0.2 x 18000.5 + 0.1 x 95000 = 13100.1
        $this->assertSame('13100.1000', $calculator->variant(1)->unitCost());
        $this->assertSame('9170.0700', $calculator->variant(2)->unitCost());
        $this->assertTrue($calculator->variant(2)->inherited);
        // Its own recipe wins; batch_consumption is not applied to it
        $own = $calculator->variant(3);
        $this->assertSame('9000.2500', $own->unitCost());
        $this->assertFalse($own->inherited);
        $this->assertSame(300, $own->recipeId);

        foreach ([4, 404] as $without) {
            $none = $calculator->variant($without);
            $this->assertSame(CostStatus::NO_RECIPE, $none->status);
            $this->assertNull($none->unitCost());
            $this->assertNull($none->total(2));
        }
        $this->assertSame('9170.07', $calculator->soldLine(2, 1)->costTotal);
        $this->assertSame('27510.21', $calculator->soldLine(2, 3)->costTotal);
    }

    public function test_modifiers_follow_the_price_rule_and_a_line_never_costs_less_than_zero(): void
    {
        $calculator = $this->calculator([
            self::recipe('variant', 1, [[self::MEAT, 100, 'g']]),
            self::recipe('variant', 2, [[self::MEAT, 1, 'kg']]),
            self::recipe('variant', 3, [[self::ONION, 10, 'g']]),
            // +1 egg
            self::recipe('modifier', 50, [[self::EGG, 1, 'piece']]),
            // "piyozsiz": takes 20 g of onion away
            self::recipe('modifier', 51, [[self::ONION, -20, 'g']]),
            self::recipe('modifier', 52, [[self::MEAT, -1, 'kg']]),
        ], [1 => ['product_id' => 7], 2 => ['product_id' => 8, 'unit' => 'kg'], 3 => ['product_id' => 9]]);

        $this->assertSame('1500.0000', $calculator->modifier(50)->unitCost());
        $this->assertSame('-80.0000', $calculator->modifier(51)->unitCost());
        $this->assertSame(CostStatus::NO_RECIPE, $calculator->modifier(99)->status);

        // A piece dish: modifiers once per piece. 2 x 9500 + 2 x (2 eggs + no onion + a modifier without a recipe)
        $line = $calculator->soldLine(1, 2, [['id' => 50, 'quantity' => 2], ['id' => 51], ['id' => 99, 'quantity' => 3]]);
        $this->assertSame(CostStatus::OK, $line->status);
        $this->assertSame('9500.0000', $line->unitCost);
        $this->assertSame('5840.00', $line->modifiersCost);
        $this->assertSame('24840.00', $line->costTotal);
        $this->assertSame(100, $line->recipeId);

        // A weighed dish: modifiers once per line, whatever the weight. 0.5 x 95000 + 1500
        $weighed = $calculator->soldLine(2, '0.5', [['id' => 50, 'quantity' => 1.0]]);
        $this->assertSame('1500.00', $weighed->modifiersCost);
        $this->assertSame('49000.00', $weighed->costTotal);
        // The unit the line was sold in wins over the variant's unit today
        $this->assertSame('3000.00', $calculator->soldLine(2, 2, [['id' => 50]], MenuUnit::PIECE)->modifiersCost);

        // Taking away more than the dish holds: the modifiers' figure stays negative, the line is clamped to 0
        $clamped = $calculator->soldLine(3, 1, [['id' => 52]]);
        $this->assertSame('-95000.00', $clamped->modifiersCost);
        $this->assertSame('0.00', $clamped->costTotal);

        // No recipe on the dish: a modifier's cost alone is not the line's cost
        $bare = $calculator->soldLine(77, 1, [['id' => 50]]);
        $this->assertSame(CostStatus::NO_RECIPE, $bare->status);
        $this->assertNull($bare->unitCost);
        $this->assertNull($bare->costTotal);
        $this->assertSame('1500.00', $bare->modifiersCost);
    }

    public function test_a_prepared_ingredient_is_priced_by_its_own_recipe_one_level_deep(): void
    {
        $prepared = [
            self::SAUCE => ['kind' => 'prepared', 'base_unit' => 'l'],
            self::DOUGH => ['kind' => 'prepared', 'base_unit' => 'kg'],
        ];
        $calculator = $this->calculator([
            // 3 l of sauce: 1 l oil + 10 eggs + 500 g onion (10 % loss)
            self::recipe('ingredient', self::SAUCE, [[self::OIL, 1, 'l'], [self::EGG, 10, 'piece'], [self::ONION, 500, 'g', 10]], 3),
            // 50 ml of sauce on a dish with 100 g meat
            self::recipe('variant', 1, [[self::MEAT, 100, 'g'], [self::SAUCE, 50, 'ml']]),
            // Dough has no recipe yet
            self::recipe('variant', 2, [[self::MEAT, 100, 'g'], [self::DOUGH, 200, 'g']]),
        ], [1 => ['product_id' => 7], 2 => ['product_id' => 8]], $prepared);

        // (21000 + 15000 + 0.5 / 0.9 x 4000 = 2222.2222…) / 3 = 12740.7407… per litre
        $sauce = $calculator->ingredient(self::SAUCE);
        $this->assertSame(CostStatus::OK, $sauce->status);
        $this->assertSame('12740.7407', $sauce->unitCost());

        // 9500 + 0.05 x 12740.7407… = 10137.0370…: the fraction is carried exactly, not the rounded 12740.7407
        $this->assertSame('10137.0370', $calculator->variant(1)->unitCost());

        $missing = $calculator->variant(2);
        $this->assertSame(CostStatus::PRICE_MISSING, $missing->status);
        $this->assertSame([self::DOUGH], $missing->missing);
        $this->assertSame(CostStatus::NO_RECIPE, $calculator->ingredient(self::DOUGH)->status);
        $this->assertSame('95000.0000', $calculator->ingredient(self::MEAT)->unitCost());
    }

    public function test_nesting_stops_at_one_level_so_a_cycle_cannot_loop(): void
    {
        // Data the service never writes: sauce is made of dough and dough of sauce (and of itself)
        $calculator = $this->calculator([
            self::recipe('ingredient', self::SAUCE, [[self::OIL, 1, 'l'], [self::DOUGH, 1, 'kg']]),
            self::recipe('ingredient', self::DOUGH, [[self::EGG, 2, 'piece'], [self::SAUCE, 1, 'l'], [self::DOUGH, 1, 'kg']]),
            self::recipe('variant', 1, [[self::SAUCE, 100, 'ml'], [self::MEAT, 100, 'g']]),
        ], [1 => ['product_id' => 7]], [
            self::SAUCE => ['kind' => 'prepared', 'base_unit' => 'l'],
            self::DOUGH => ['kind' => 'prepared', 'base_unit' => 'kg'],
        ]);

        $sauce = $calculator->ingredient(self::SAUCE);
        $this->assertSame(CostStatus::PRICE_MISSING, $sauce->status);
        $this->assertSame([self::DOUGH], $sauce->missing);
        $this->assertSame('21000.0000', $sauce->unitCost(), 'the raw part only; the nested prepared ingredient is not followed');

        $dough = $calculator->ingredient(self::DOUGH);
        $this->assertSame(CostStatus::PRICE_MISSING, $dough->status);
        $this->assertEqualsCanonicalizing([self::SAUCE, self::DOUGH], $dough->missing);

        $dish = $calculator->variant(1);
        $this->assertSame(CostStatus::PRICE_MISSING, $dish->status);
        $this->assertSame([self::DOUGH], $dish->missing);
        $this->assertSame('11600.0000', $dish->unitCost());
        $this->assertSame(CostStatus::PRICE_MISSING, $calculator->soldLine(1, 2)->status);
    }

    public function test_a_missing_price_makes_the_cost_incomplete_never_an_error(): void
    {
        $calculator = $this->calculator([
            self::recipe('variant', 1, [[self::MEAT, 100, 'g'], [20, 50, 'g'], [21, 1, 'piece'], [404, 1, 'kg']]),
            self::recipe('modifier', 50, [[20, 10, 'g']]),
            self::recipe('variant', 2, [[self::MEAT, 100, 'g']]),
        ], [1 => ['product_id' => 7], 2 => ['product_id' => 8]], [
            20 => ['base_unit' => 'kg'],
            // Never given a base unit (an old stop-list row)
            21 => ['base_unit' => null, 'price' => '100'],
        ]);

        $cost = $calculator->variant(1);
        $this->assertSame(CostStatus::PRICE_MISSING, $cost->status);
        $this->assertFalse($cost->isComplete());
        $this->assertSame([20, 21, 404], $cost->missing);
        $this->assertSame('9500.0000', $cost->unitCost());

        $figures = CostCalculator::figures($cost, '30000');
        $this->assertSame('price_missing', $figures['status']);
        $this->assertNull($figures['unit_cost']);
        $this->assertNull($figures['margin']);
        $this->assertSame([20, 21, 404], $figures['missing']);

        // A complete dish with a modifier that lacks a price: the line is incomplete
        $line = $calculator->soldLine(2, 1, [['id' => 50]]);
        $this->assertSame(CostStatus::PRICE_MISSING, $line->status);
        $this->assertSame([20], $line->missing);
        $this->assertSame('9500.00', $line->costTotal);

        $this->assertSame(CostStatus::PRICE_MISSING, $calculator->ingredient(20)->status);
        $this->assertSame(CostStatus::PRICE_MISSING, $calculator->ingredient(404)->status);
    }

    public function test_money_is_rounded_once_half_up_and_stays_a_decimal_string(): void
    {
        $calculator = $this->calculator([
            // 1 g at 12345 per kg = 12.345 -> 12.35 (half up), 4 decimals 12.3450
            self::recipe('variant', 1, [[30, 1, 'g']]),
            // 0.005 kg at 1 = 0.005 -> 0.01
            self::recipe('variant', 2, [[31, 5, 'g']]),
            // A huge qozon: 480 kg of meat and 999999.999 kg of rice for 7 units
            self::recipe('variant', 3, [[self::MEAT, 480, 'kg'], [self::RICE, '999999.999', 'kg']], 7),
        ], [1 => ['product_id' => 7], 2 => ['product_id' => 8], 3 => ['product_id' => 9]], [
            30 => ['base_unit' => 'kg', 'price' => '12345'],
            31 => ['base_unit' => 'kg', 'price' => '1'],
        ]);

        $this->assertSame('12.3450', $calculator->variant(1)->unitCost());
        $this->assertSame('12.35', $calculator->variant(1)->total());
        $this->assertSame('0.0050', $calculator->variant(2)->unitCost());
        $this->assertSame('0.01', $calculator->variant(2)->total());
        $this->assertSame('0.02', $calculator->variant(2)->total(3), '0.015 rounds up, once');

        // (45600000 + 999999.999 x 18000.5 = 18000499981.9995) / 7 = 2578014283.14278571…
        $this->assertSame('2578014283.1428', $calculator->variant(3)->unitCost());
        $this->assertSame('18046099981.9995', $calculator->variant(3)->scaled(7)->unitCost());
        $this->assertSame('18046099982.00', $calculator->soldLine(3, 7)->costTotal);
    }

    public function test_menu_figures_and_what_if(): void
    {
        $book = CostBook::of([
            self::MEAT => ['base_unit' => 'kg', 'price' => '95000'],
            self::ONION => ['base_unit' => 'kg', 'price' => '4000'],
        ], [
            self::recipe('variant', 1, [[self::MEAT, 150, 'g'], [self::ONION, 50, 'g']]),
            self::recipe('modifier', 51, [[self::ONION, -20, 'g']]),
        ], [1 => ['product_id' => 7]]);
        $calculator = new CostCalculator($book);

        // 14250 + 200 = 14450 on a 38 000 dish
        $figures = CostCalculator::figures($calculator->variant(1), '38000');
        $this->assertSame([
            'status' => 'ok',
            'unit_cost' => '14450.00',
            'price' => '38000.00',
            'food_cost_percent' => '38.0',
            'margin' => '23550.00',
            'margin_percent' => '62.0',
            'missing' => [],
            'inherited' => false,
        ], $figures);

        // Sold below cost: the margin is negative ("zararda")
        $loss = CostCalculator::figures($calculator->variant(1), 12000);
        $this->assertSame('-2450.00', $loss['margin']);
        $this->assertSame('120.4', $loss['food_cost_percent']);
        $this->assertSame('-20.4', $loss['margin_percent']);

        // A free dish has no percent; a negative modifier cost shows as 0
        $free = CostCalculator::figures($calculator->variant(1), 0);
        $this->assertNull($free['food_cost_percent']);
        $this->assertSame('-14450.00', $free['margin']);
        $this->assertSame('0.00', CostCalculator::figures($calculator->modifier(51), '0')['unit_cost']);
        $this->assertSame('no_recipe', CostCalculator::figures($calculator->variant(9), '1000')['status']);

        // "Go'sht 95 000 -> 110 000 bo'lsa": another book, the first one is unchanged
        $if = new CostCalculator($book->withPrices([self::MEAT => '110000']));
        $this->assertSame('16700.0000', $if->variant(1)->unitCost());
        $this->assertSame('14450.0000', $calculator->variant(1)->unitCost());
    }

    public function test_a_line_of_parts_is_the_sum_of_its_parts(): void
    {
        $calculator = $this->calculator([
            self::recipe('variant', 1, [[self::MEAT, 100, 'g']]),
            self::recipe('variant', 2, [[self::EGG, 1, 'piece']]),
        ], [1 => ['product_id' => 7], 2 => ['product_id' => 8], 3 => ['product_id' => 9]]);

        // A daily set of a main, two eggs: 9500 + 3000, sold twice
        $set = $calculator->soldParts([['variant_id' => 1, 'quantity' => 1], ['variant_id' => 2, 'quantity' => 2]], 2);
        $this->assertSame(CostStatus::OK, $set->status);
        $this->assertSame('12500.0000', $set->unitCost);
        $this->assertSame('25000.00', $set->costTotal);

        // A part without a recipe: the rest is costed, the line is incomplete
        $partial = $calculator->soldParts([['variant_id' => 1], ['variant_id' => 3]]);
        $this->assertSame(CostStatus::PRICE_MISSING, $partial->status);
        $this->assertSame('9500.00', $partial->costTotal);

        $this->assertSame(CostStatus::NO_RECIPE, $calculator->soldParts([['variant_id' => 3]])->status);
        $this->assertSame(CostStatus::NO_RECIPE, $calculator->soldParts([])->status);
    }
}
