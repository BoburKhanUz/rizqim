<?php

namespace Tests\Unit\DayStory;

use App\Domain\Pos\Reports\DayStory\Cell;
use App\Domain\Pos\Reports\DayStory\Difference;
use App\Domain\Pos\Reports\DayStory\StoryDirection;
use App\Domain\Pos\Reports\DayStory\Explained;
use App\Domain\Pos\Reports\DayStory\IngredientUse;
use App\Domain\Pos\Reports\DayStory\Reason;
use App\Domain\Pos\Reports\DayStory\StoryReasonKind;
use App\Domain\Pos\Reports\DayStory\Side;
use App\Domain\Pos\Reports\DayStory\StoryChannel;
use App\Support\Money;
use Brick\Math\BigRational;
use Brick\Math\RoundingMode;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The sum of "Kechagi kun": the shown reasons and `other` are the whole difference, to the tiyin, and no so'm is in two
 * reasons. Random days first (every seed is a day a shop could have), then the rules one by one.
 */
class DifferenceTest extends TestCase
{
    /** @return iterable<string, array{0: int}> */
    public static function seeds(): iterable
    {
        for ($seed = 1; $seed <= 400; $seed++) {
            yield "seed {$seed}" => [$seed];
        }
    }

    #[DataProvider('seeds')]
    public function test_the_reasons_and_the_rest_are_the_whole_difference(int $seed): void
    {
        mt_srand($seed);
        [$cells, $offSale, $orders, $value, $baseValue] = self::day();

        $explained = Difference::explain($value, $baseValue, $cells, $offSale, $orders, [mt_rand(0, 9), mt_rand(0, 9)]);

        $difference = $value->minus($baseValue);
        $this->assertSame($difference->toString(), $explained->difference->toString());
        $sum = Money::sum('0', ...array_map(fn (Reason $reason) => $reason->amount, $explained->reasons), ...[$explained->other]);
        $this->assertSame($difference->toString(), $sum->toString(), 'shown reasons + other = difference');

        // The same day again, its dishes read in another order: the same answer
        $shuffled = $cells;
        shuffle($shuffled);
        $again = Difference::explain($value, $baseValue, $shuffled, $offSale, $orders);
        $this->assertSame(self::amounts($explained), self::amounts($again), 'the order of the rows changes nothing');

        if ($explained->direction === StoryDirection::SAME) {
            $this->assertSame([], $explained->reasons);

            return;
        }

        $this->assertLessThanOrEqual(Difference::MAX_REASONS, count($explained->reasons));
        $previous = null;
        $taken = ['quantity' => [], 'price' => []];
        $cost = BigRational::zero();
        $costShown = false;
        foreach ($explained->reasons as $reason) {
            $size = $reason->amount->abs();
            $this->assertTrue($size->isGreaterThanOrEqualTo(10_000) && $size->times(20)->isGreaterThanOrEqualTo($difference->abs()), 'only what is worth a row');
            $this->assertTrue($previous === null || $size->isLessThanOrEqualTo($previous), 'the largest first');
            $previous = $size;

            $effect = match ($reason->kind) {
                StoryReasonKind::SOLD_OUT, StoryReasonKind::NOT_ON_SALE, StoryReasonKind::DISH_QUANTITY, StoryReasonKind::CHANNEL_ORDERS => 'quantity',
                StoryReasonKind::MENU_PRICE => 'price',
                default => null,
            };
            if ($effect !== null) {
                // The reason is its cells' own effect, added up exactly and rounded once ...
                $this->assertNotSame([], $reason->cells);
                $exact = BigRational::zero();
                foreach ($reason->cells as $i) {
                    $exact = $exact->plus(self::plainly($cells[$i])[$effect]);
                    $this->assertTrue($cells[$i]->comparable, 'a dish whose recipe came or went is no reason');
                }
                $this->assertSame($exact->toScale(2, RoundingMode::HalfUp)->__toString(), $reason->amount->toString());
                // ... and no cell is in two of them
                $this->assertSame([], array_intersect($taken[$effect], $reason->cells));
                array_push($taken[$effect], ...$reason->cells);
            }
            if ($effect === 'quantity' && $reason->quantity !== null) {
                $this->assertSame($reason->amount->isPositive(), (float) $reason->quantity > (float) $reason->baseQuantity, 'the count moved the way the money did');
            }
            if ($reason->kind === StoryReasonKind::CHANNEL_ORDERS) {
                $this->assertSame($reason->amount->isPositive(), $reason->count > $reason->baseCount);
            }
            if ($reason->kind === StoryReasonKind::INGREDIENT_PRICE || $reason->kind === StoryReasonKind::DISH_COST) {
                $cost = $cost->plus(BigRational::of($reason->amount->toString()));
                $costShown = $costShown || $reason->kind === StoryReasonKind::DISH_COST;
            }
        }
        // Where the dishes' cost has its row, the ingredients beside it are not in it a second time
        $ingredients = count(array_filter($explained->reasons, fn (Reason $reason) => $reason->kind === StoryReasonKind::INGREDIENT_PRICE));
        if ($costShown && $ingredients < Difference::MAX_REASONS - 1 && count($explained->reasons) < Difference::MAX_REASONS) {
            $all = BigRational::zero();
            foreach ($cells as $cell) {
                $all = $all->plus(self::plainly($cell)['cost']);
            }
            $this->assertTrue($all->minus($cost)->abs()->isLessThanOrEqualTo(BigRational::of('0.03')), 'ingredients + the rest = the whole change of cost');
        }
    }

    #[DataProvider('seeds')]
    public function test_a_cell_is_split_without_a_rest(int $seed): void
    {
        mt_srand($seed);
        [$cells] = self::day();
        foreach ($cells as $cell) {
            $effects = Difference::effects($cell);
            $sum = $effects['quantity']->plus($effects['price'])->plus($effects['cost']);
            $whole = $cell->comparable && $cell->now->regular() && $cell->base->regular()
                ? $cell->now->revenue->minus($cell->now->cost)->minus($cell->base->revenue)->plus($cell->base->cost)
                : BigRational::zero();
            $this->assertTrue($sum->isEqualTo($whole), 'quantity + price + cost = the cell\'s difference, as a fraction');
            foreach (self::plainly($cell) as $name => $effect) {
                $this->assertTrue($effect->isEqualTo($effects[$name]), $name);
            }
        }
    }

    public function test_the_day_of_the_drawing(): void
    {
        $explained = Difference::explain(Money::of('4120000'), Money::of('5090000'), [
            // 40 were sold a week ago, 18 before it ran out: 22 x 26 600
            new Cell(StoryChannel::HALL, 'p1', "Lag'mon", 'v1', '', 'piece', new Side(18, 630_000, 151_200), new Side(40, 1_400_000, 336_000)),
            new Cell(StoryChannel::HALL, 'p2', 'Kabob', 'v2', '', 'piece', new Side(100, 3_000_000, 1_638_000, 296_800), new Side(100, 3_000_000, 1_400_000),
                ingredients: [new IngredientUse(7, 34, 3_468_000, 34, 3_230_000)]),
            new Cell(StoryChannel::ONLINE, 'p3', 'Somsa', 'v3', '', 'piece', new Side(20, 300_000, 100_000), new Side(11, 165_000, 55_000)),
            new Cell(StoryChannel::ONLINE, 'p4', 'Choy', 'v4', '', 'piece', new Side(12, 120_000, 60_000), new Side(0)),
        ], ['v1' => 1_798_621_800], ['hall' => [90, 82], 'online' => [25, 31]], [1, 7]);

        $this->assertSame(StoryDirection::DOWN, $explained->direction);
        $this->assertSame([
            ['sold_out', '-585200.00'], ['discount', '-296800.00'], ['ingredient_price', '-238000.00'], ['channel_orders', '150000.00'],
        ], array_map(fn (Reason $reason) => [$reason->kind->value, $reason->amount->toString()], $explained->reasons));
        $this->assertSame('0.00', $explained->other->toString());
        [$lagmon, $discount, $meat, $online] = $explained->reasons;
        $this->assertSame(["Lag'mon", '18', '40', 1_798_621_800], [$lagmon->name, $lagmon->quantity, $lagmon->baseQuantity, $lagmon->at]);
        $this->assertSame([7, 1], [$discount->count, $discount->baseCount]);
        $this->assertSame([7, '34', '102000.00', '95000.00'], [$meat->ingredientId, $meat->quantity, $meat->price, $meat->basePrice]);
        $this->assertSame([StoryChannel::ONLINE, 31, 25], [$online->channel, $online->count, $online->baseCount]);
    }

    public function test_a_dish_that_got_its_recipe_is_not_a_reason(): void
    {
        $cell = fn (bool $comparable) => new Cell(StoryChannel::HALL, 'p1', 'Osh', 'v1', '', 'piece', new Side(50, 2_000_000, 800_000, 100_000), new Side(), comparable: $comparable);

        $new = Difference::explain(Money::of(1_100_000), Money::zero(), [$cell(true)], [], [], [0, 5]);
        $this->assertSame([StoryReasonKind::DISH_QUANTITY, StoryReasonKind::DISCOUNT], array_map(fn (Reason $reason) => $reason->kind, $new->reasons));

        $recipe = Difference::explain(Money::of(1_100_000), Money::zero(), [$cell(false)], [], [], [0, 5]);
        $this->assertSame([], $recipe->reasons);
        $this->assertSame('1100000.00', $recipe->other->toString());
    }

    public function test_a_price_is_a_reason_only_when_the_menu_price_changed(): void
    {
        $cell = fn (?array $price) => new Cell(StoryChannel::HALL, 'p1', 'Manti', 'v1', '', 'piece', new Side(100, 3_300_000), new Side(100, 3_000_000), menuPrice: $price);

        $changed = Difference::explain(Money::of(3_300_000), Money::of(3_000_000), [$cell(['30000.00', '33000.00'])]);
        $this->assertSame([[StoryReasonKind::MENU_PRICE, 'Manti', '30000.00', '33000.00']], array_map(fn (Reason $r) => [$r->kind, $r->name, $r->basePrice, $r->price], $changed->reasons));
        foreach ([null, ['33000.00', '30000.00']] as $price) {
            $additions = Difference::explain(Money::of(3_300_000), Money::of(3_000_000), [$cell($price)]);
            $this->assertSame([[], '300000.00'], [$additions->reasons, $additions->other->toString()], 'more expensive additions, or a price that went the other way');
        }
    }

    public function test_the_cost_of_a_dish_without_a_proven_ingredient_names_none(): void
    {
        $explained = Difference::explain(Money::of(1_000_000), Money::of(1_200_000), [
            new Cell(StoryChannel::HALL, 'p1', 'Osh', 'v1', '', 'kg', new Side('10.5', 2_000_000, 1_000_000), new Side('10.5', 2_000_000, 800_000)),
        ]);

        $this->assertSame([[StoryReasonKind::DISH_COST, null, '-200000.00']], array_map(fn (Reason $r) => [$r->kind, $r->ingredientId, $r->amount->toString()], $explained->reasons));
    }

    public function test_a_dish_that_ran_out_is_told_once_and_only_when_fewer_were_sold(): void
    {
        $cells = fn (int $sold) => [
            new Cell(StoryChannel::HALL, 'p1', 'Osh', 'v1', 'katta', 'piece', new Side($sold, $sold * 40_000), new Side(20, 800_000)),
            new Cell(StoryChannel::TAKEAWAY, 'p1', 'Osh', 'v1', 'katta', 'piece', new Side(5, 200_000), new Side(15, 600_000)),
            new Cell(StoryChannel::HALL, 'p1', 'Osh', 'v2', 'kichik', 'piece', new Side(10, 300_000), new Side(10, 300_000)),
        ];

        $out = Difference::explain(Money::of(900_000), Money::of(1_700_000), $cells(10), ['v1' => 100], ['hall' => [30, 20], 'takeaway' => [15, 5]]);
        $this->assertSame([[StoryReasonKind::SOLD_OUT, 'Osh (katta)', '15', '35', '-800000.00']], array_map(fn (Reason $r) => [$r->kind, $r->name, $r->quantity, $r->baseQuantity, $r->amount->toString()], $out->reasons));
        $this->assertSame(StoryReasonKind::NOT_ON_SALE, Difference::explain(Money::of(900_000), Money::of(1_700_000), $cells(10), ['v1' => null])->reasons[0]->kind);

        $more = Difference::explain(Money::of(2_100_000), Money::of(1_700_000), $cells(40), ['v1' => 100]);
        $this->assertSame([StoryReasonKind::DISH_QUANTITY], array_map(fn (Reason $r) => $r->kind, $more->reasons), 'it ran out, and more were sold: that is not why');
    }

    public function test_almost_the_same_day_has_no_reasons(): void
    {
        $same = fn (int $value, int $base) => Difference::explain(Money::of($value), Money::of($base), [])->direction;
        $this->assertSame(StoryDirection::SAME, $same(4_049_999, 4_000_000));
        $this->assertSame(StoryDirection::UP, $same(4_050_000, 4_000_000), '50 000 so\'m is told');
        $this->assertSame(StoryDirection::DOWN, $same(980_000, 1_000_000), '2% is told');
        $this->assertSame(StoryDirection::SAME, $same(0, 0));
        $this->assertSame(StoryDirection::DOWN, $same(-300_000, -200_000), 'a loss that grew');
    }

    /**
     * A random pair of days: 0 to 40 cells of dishes sold in pieces and by weight, new and vanished ones, days with money and
     * no quantity, prices and costs that moved, dishes that ran out, and a figure that also holds what no cell knows.
     *
     * @return array{0: list<Cell>, 1: array<string, int|null>, 2: array<string, array{0: int, 1: int}>, 3: Money, 4: Money}
     */
    private static function day(): array
    {
        $cells = [];
        $offSale = [];
        $value = [BigRational::zero(), BigRational::zero()];
        foreach (range(0, mt_rand(0, 12)) as $dish) {
            $weighed = mt_rand(0, 3) === 0;
            foreach (range(1, mt_rand(1, 2)) as $variant) {
                $key = "v{$dish}-{$variant}";
                $price = mt_rand(5, 80) * 1000;
                $unitCost = intdiv($price * mt_rand(20, 110), 100);
                $changed = mt_rand(0, 4) === 0 ? $price + mt_rand(-3, 6) * 1000 : $price;
                $comparable = mt_rand(0, 6) > 0;
                if (mt_rand(0, 5) === 0) {
                    $offSale[$key] = mt_rand(0, 3) === 0 ? null : mt_rand(1, 1000);
                }
                foreach (StoryChannel::cases() as $channel) {
                    if (mt_rand(0, 2) === 0) {
                        continue;
                    }
                    $side = function (int $price, bool $now) use ($weighed, $unitCost): Side {
                        $quantity = mt_rand(0, 5) === 0 ? '0' : ($weighed ? mt_rand(1, 30_000) . '/1000' : (string) mt_rand(1, 60));
                        // A dish whose money was left without a quantity (a line split to nothing)
                        $extra = mt_rand(0, 25) === 0 ? mt_rand(1, 500_000) : 0;
                        $sold = BigRational::of($quantity);

                        return new Side(
                            $sold,
                            $sold->multipliedBy($price)->plus($sold->isZero() ? $extra : mt_rand(0, 9) * 500),
                            $sold->multipliedBy($unitCost + ($now ? mt_rand(-1, 3) * 700 : 0)),
                            BigRational::of(mt_rand(0, 3) === 0 ? mt_rand(1, 900_000) . '/' . mt_rand(3, 7) : 0),
                        );
                    };
                    [$now, $base] = [$side($changed, true), $side($price, false)];
                    // Half of the time the ledger knows what they were made of: one ingredient holds a third of the cost
                    $ingredients = mt_rand(0, 1) === 1 && $now->sold() && $base->sold()
                        ? [new IngredientUse(mt_rand(1, 3), $now->quantity, $now->cost->dividedBy(3), $base->quantity, $base->cost->dividedBy(3))]
                        : [];
                    $cells[] = new Cell($channel, "p{$dish}", "Taom {$dish}", $key, "tur {$variant}", $weighed ? 'kg' : 'piece', $now, $base, $comparable,
                        $changed !== $price && mt_rand(0, 3) > 0 ? ["{$price}.00", "{$changed}.00"] : null, $ingredients);
                    $value[0] = $value[0]->plus($now->margin())->minus($now->discount);
                    $value[1] = $value[1]->plus($base->margin())->minus($base->discount);
                }
            }
        }
        $orders = [];
        foreach (StoryChannel::cases() as $channel) {
            $orders[$channel->value] = [mt_rand(0, 100), mt_rand(0, 100)];
        }
        // What the report's own figure rounds per dish, and now and then something no cell holds
        $figure = fn (BigRational $exact) => Money::of($exact->toScale(2, RoundingMode::HalfUp))->plus(mt_rand(-5, 5) . 'e-2')->plus(mt_rand(0, 4) === 0 ? mt_rand(-200_000, 200_000) : 0);

        return [$cells, $offSale, $orders, $figure($value[0]), $figure($value[1])];
    }

    /**
     * The binding formulas, written out by hand (not the way Difference computes them).
     *
     * @return array{quantity: BigRational, price: BigRational, cost: BigRational}
     */
    private static function plainly(Cell $cell): array
    {
        $zero = ['quantity' => BigRational::zero(), 'price' => BigRational::zero(), 'cost' => BigRational::zero()];
        [$a, $b] = [$cell->now, $cell->base];
        $odd = fn (Side $side) => $side->quantity->isZero() && !($side->revenue->isZero() && $side->cost->isZero());
        if (!$cell->comparable || $odd($a) || $odd($b) || ($a->quantity->isZero() && $b->quantity->isZero())) {
            return $zero;
        }
        $from = $b->quantity->isZero() ? $a : $b;
        $perUnit = $from->revenue->minus($from->cost)->dividedBy($from->quantity);
        $effects = $zero;
        $effects['quantity'] = $a->quantity->minus($b->quantity)->multipliedBy($perUnit);
        if (!$a->quantity->isZero() && !$b->quantity->isZero()) {
            $effects['price'] = $a->quantity->multipliedBy($a->revenue->dividedBy($a->quantity)->minus($b->revenue->dividedBy($b->quantity)));
            $effects['cost'] = $a->quantity->multipliedBy($a->cost->dividedBy($a->quantity)->minus($b->cost->dividedBy($b->quantity)))->negated();
        }

        return $effects;
    }

    /** @return list<array{0: string, 1: string}> */
    private static function amounts(Explained $explained): array
    {
        $rows = array_map(fn (Reason $reason) => [$reason->kind->value . '|' . $reason->name . '|' . $reason->channel?->value . '|' . $reason->ingredientId, $reason->amount->toString()], $explained->reasons);

        return [...$rows, ['other', $explained->other->toString()]];
    }
}
