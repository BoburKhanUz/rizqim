<?php

namespace Tests\Unit\DayStory;

use App\Domain\Pos\Reports\DayStory\Cell;
use App\Domain\Pos\Reports\DayStory\ChannelTraffic;
use App\Domain\Pos\Reports\DayStory\Difference;
use App\Domain\Pos\Reports\DayStory\DishStop;
use App\Domain\Pos\Reports\DayStory\Explained;
use App\Domain\Pos\Reports\DayStory\IngredientUse;
use App\Domain\Pos\Reports\DayStory\Reason;
use App\Domain\Pos\Reports\DayStory\Repricing;
use App\Domain\Pos\Reports\DayStory\Side;
use App\Domain\Pos\Reports\DayStory\StoryChannel;
use App\Domain\Pos\Reports\DayStory\StoryDirection;
use App\Domain\Pos\Reports\DayStory\StoryReasonKind;
use App\Support\Money;
use Brick\Math\BigRational;
use Brick\Math\RoundingMode;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The sum of "Kechagi kun": the shown reasons and `other` are the whole difference, to the tiyin, no so'm is in two reasons, and
 * no reason claims more than the numbers beside it explain. Random days first (every seed is a day a shop could have), then the
 * rules one by one.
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
        [$cells, $traffic, $alone, $value, $baseValue] = self::day();

        $explained = Difference::explain($value, $baseValue, $cells, $traffic, $alone);

        $difference = $value->minus($baseValue);
        $this->assertSame($difference->toString(), $explained->difference->toString());
        $sum = Money::sum('0', ...array_map(fn (Reason $reason) => $reason->amount, $explained->reasons), ...[$explained->other]);
        $this->assertSame($difference->toString(), $sum->toString(), 'shown reasons + other = difference');

        // The same day again, its dishes read in another order: the same answer
        $shuffled = $cells;
        shuffle($shuffled);
        $this->assertSame(self::amounts($explained), self::amounts(Difference::explain($value, $baseValue, $shuffled, $traffic, $alone)), 'the order of the rows changes nothing');

        if ($explained->direction === StoryDirection::SAME) {
            $this->assertSame([], $explained->reasons);

            return;
        }

        $this->assertLessThanOrEqual(Difference::MAX_REASONS, count($explained->reasons));
        $previous = null;
        $losses = true;
        $rows = [];
        foreach ($explained->reasons as $i => $reason) {
            $size = $reason->amount->abs();
            if (in_array($reason->kind, [StoryReasonKind::BRANCH_CLOSED, StoryReasonKind::BRANCH_OPENED], true)) {
                $this->assertNull($previous, 'a branch that sold on one of the days only comes first');

                continue;
            }
            $this->assertTrue($size->isGreaterThanOrEqualTo(10_000) && $size->times(20)->isGreaterThanOrEqualTo($difference->abs()), 'only what is worth a row');
            if ($reason->kind === StoryReasonKind::SOLD_AT_LOSS) {
                $this->assertTrue($previous === null || $losses, 'what is sold below its cost comes before the rest');
            } elseif ($losses) {
                [$previous, $losses] = [null, false];
            }
            $this->assertTrue($previous === null || $size->isLessThanOrEqualTo($previous), 'the largest first');
            $previous = $size;
            $rows[] = implode('|', [$reason->kind->value, $reason->name, $reason->branch, $reason->channel?->value, $reason->ingredientId, $reason->at, $reason->price]);
        }
        $this->assertSame($rows, array_unique($rows), 'no reason is told twice');
    }

    /** The heart of it: the numbers a person reads beside a reason are enough for its money, and point the same way. */
    #[DataProvider('seeds')]
    public function test_no_reason_claims_more_than_its_own_numbers_explain(int $seed): void
    {
        mt_srand($seed);
        [$cells, $traffic, $alone, $value, $baseValue] = self::day();
        $explained = Difference::explain($value, $baseValue, $cells, $traffic, $alone);
        $open = array_values(array_filter($cells, fn (Cell $cell) => !isset($alone[$cell->branch])));

        foreach ($explained->reasons as $reason) {
            $amount = BigRational::of($reason->amount->toString());
            [$most, $way] = self::mostOf($reason, $cells, $open, $traffic, $alone);
            $text = "{$reason->kind->value} {$reason->name}: {$reason->amount->toString()} of {$most->toScale(2, RoundingMode::HalfUp)}";
            // A tiyin for the rounding of the row itself
            $this->assertTrue($amount->abs()->isLessThanOrEqualTo($most->plus(BigRational::of('0.01'))), $text);
            if ($way !== null) {
                $this->assertSame($way, $amount->getSign(), "{$text}: the numbers moved the way the money did");
            }
        }

        // Also of a day without a reason: what no row explains is said to be of other reasons, and nothing else is
        $rows = array_map(fn (Reason $reason) => $reason->amount, $explained->reasons);
        $this->assertSame($value->minus($baseValue)->toString(), Money::sum('0', $explained->other, ...$rows)->toString(), 'the rows and the rest are the difference');

        // What the changed quantity of one dish brought is in no two reasons, and never more than all of it
        $told = [];
        foreach ($explained->reasons as $reason) {
            if ($reason->parts !== []) {
                $this->assertSame(self::add($reason->parts)->toScale(2, RoundingMode::HalfUp)->__toString(), $reason->amount->toString());
            }
            foreach ($reason->parts as $i => $part) {
                // Lost on the asked day; of a dish not sold that day, on the day compared with
                $asked = $open[$i]->now->sold() ? $open[$i]->now : $open[$i]->base;
                $this->assertSame($reason->kind === StoryReasonKind::SOLD_AT_LOSS, $asked->revenue->isLessThan($asked->cost), 'what loses is told as a loss, what earns as an earning');
                $told[$i] = ($told[$i] ?? BigRational::zero())->plus($part)->simplified();
            }
        }
        foreach ($told as $i => $part) {
            $all = self::plainly($open[$i])['quantity'];
            // More orders that were smaller are two reasons one against the other: the first may be more than there is
            $signs = array_unique(array_map(fn (Reason $reason) => $reason->amount->isPositive(), array_filter($explained->reasons, fn (Reason $reason) => $reason->channel === $open[$i]->channel)));
            $within = $part->abs()->isLessThanOrEqualTo($all->abs()) && ($part->isZero() || $part->getSign() === $all->getSign());
            $this->assertTrue($within || count($signs) === 2 || count($explained->reasons) === Difference::MAX_REASONS && $signs !== [], 'no so\'m twice');
        }
    }

    /**
     * The most the numbers printed beside a reason can explain, worked out from the day itself by hand, and the way they moved.
     *
     * @param  list<Cell>  $all
     * @param  list<Cell>  $open
     * @param  array<string, ChannelTraffic>  $traffic
     * @param  array<int, string>  $alone
     * @return array{0: BigRational, 1: int|null}
     */
    private static function mostOf(Reason $reason, array $all, array $open, array $traffic, array $alone): array
    {
        $of = fn (?string $number) => BigRational::of($number ?? '0');
        $step = $of($reason->price)->minus($of($reason->basePrice));
        $dish = array_filter($open, fn (Cell $cell) => $reason->name !== null && ($cell->dishName === $reason->name || "{$cell->dishName} ({$cell->variantName})" === $reason->name));
        // What the dearest of the dish was sold for
        $dearest = BigRational::zero();
        foreach ($dish as $cell) {
            foreach ([$cell->now, $cell->base] as $side) {
                if ($side->sold()) {
                    $each = $side->revenue->dividedBy($side->quantity);
                    $dearest = $each->isGreaterThan($dearest) ? $each : $dearest;
                }
            }
        }

        switch ($reason->kind) {
            case StoryReasonKind::DISH_QUANTITY:
                self::assertSame([self::number(self::add(array_map(fn (Cell $cell) => $cell->now->quantity, $dish))), self::number(self::add(array_map(fn (Cell $cell) => $cell->base->quantity, $dish)))],
                    [$reason->quantity, $reason->baseQuantity], 'all of the dish that was sold');
                $more = $of($reason->quantity)->minus($of($reason->baseQuantity));

                return [$more->abs()->multipliedBy($dearest), $more->getSign()];
            case StoryReasonKind::SOLD_AT_LOSS:
                $here = array_filter($dish, fn (Cell $cell) => self::each($cell)->isNegative() && in_array($reason->channel, [null, $cell->channel], true) && in_array($reason->branch, [null, $cell->branch], true));
                self::assertSame([self::number(self::add(array_map(fn (Cell $cell) => $cell->now->quantity, $here))), self::number(self::add(array_map(fn (Cell $cell) => $cell->base->quantity, $here)))],
                    [$reason->quantity, $reason->baseQuantity], 'all that was sold at a loss');
                if ($reason->channel === null) {
                    self::assertSame([], array_filter($dish, fn (Cell $cell) => self::each($cell)->isPositive() && in_array($cell->variant, array_map(fn (Cell $cell) => $cell->variant, $here), true)), 'a loss everywhere');
                }
                $each = array_map(fn (Cell $cell) => (float) self::each($cell)->negated()->toScale(4, RoundingMode::HalfUp)->__toString(), $here);
                self::assertGreaterThanOrEqual(min([INF, ...$each]) - 0.01, (float) $reason->price, 'one of them loses that much');
                self::assertLessThanOrEqual(max([0, ...$each]) + 0.01, (float) $reason->price, 'and none more');
                $more = $of($reason->quantity)->minus($of($reason->baseQuantity));

                return [$more->abs()->multipliedBy($of($reason->price)->plus(BigRational::of('0.01'))), -$more->getSign()];
            case StoryReasonKind::SOLD_OUT:
            case StoryReasonKind::TAKEN_OFF:
            case StoryReasonKind::NOT_ON_SALE:
                self::assertSame([$reason->at === null, $reason->quantity], [$reason->kind === StoryReasonKind::NOT_ON_SALE, null]);

                return [$of($reason->baseQuantity)->multipliedBy($dearest), -1];
            case StoryReasonKind::CHANNEL_ORDERS:
                self::assertNotNull($reason->channel);
                $day = $traffic[$reason->channel->value];
                self::assertSame([$day->orders, $day->baseOrders], [$reason->count, $reason->baseCount]);
                // What is sold below its cost is no part of what an order brings
                $here = array_filter($open, fn (Cell $cell) => $cell->channel === $reason->channel && !self::each($cell)->isNegative());
                $each = $day->baseOrders > 0
                    ? self::add(array_map(fn (Cell $cell) => self::turned($cell) ? self::each($cell)->multipliedBy($cell->base->quantity) : $cell->base->margin(), $here))->dividedBy($day->baseOrders)
                    : self::add(array_map(fn (Cell $cell) => $cell->now->margin()->isPositive() ? $cell->now->margin() : BigRational::zero(), $here))->dividedBy($day->orders);

                return [$each->multipliedBy(abs($day->orders - $day->baseOrders)), $day->orders <=> $day->baseOrders];
            case StoryReasonKind::AVERAGE_BILL:
                self::assertNotNull($reason->channel);
                self::assertSame($traffic[$reason->channel->value]->orders, $reason->count);

                // The averages are printed to the tiyin
                return [$step->abs()->plus(BigRational::of('0.01'))->multipliedBy($reason->count ?? 0), $step->getSign()];
            case StoryReasonKind::ADDITIONS:
                return [$step->abs()->plus(BigRational::of('0.01')), $step->getSign()];
            case StoryReasonKind::DISCOUNT:
                return [$step->abs()->plus(BigRational::of('0.01')), -$step->getSign()];
            case StoryReasonKind::MENU_PRICE:
                return [$of($reason->quantity)->multipliedBy($step->abs()), $step->getSign()];
            case StoryReasonKind::INGREDIENT_PRICE:
                return [$of($reason->quantity)->multipliedBy($step->abs()->plus(BigRational::of('0.01'))), -$step->getSign()];
            case StoryReasonKind::DISH_COST:
                return [self::add(array_map(fn (Cell $cell) => self::plainly($cell)['cost']->abs(), $open)), null];
            case StoryReasonKind::BRANCH_CLOSED:
            case StoryReasonKind::BRANCH_OPENED:
                $id = array_search($reason->name, $alone, true);
                $whole = self::add(array_map(fn (Cell $cell) => self::whole($cell), array_filter($all, fn (Cell $cell) => $cell->branch === $id)));
                self::assertSame($whole->toScale(2, RoundingMode::HalfUp)->__toString(), $reason->amount->toString(), 'all the money of the branch');

                return [$whole->abs(), null];
        }
    }

    /** Whether one of it earned on one of the days and lost on the other */
    private static function turned(Cell $cell): bool
    {
        return $cell->now->quantity->isPositive() && $cell->base->quantity->isPositive() && $cell->now->revenue->compareTo($cell->now->cost) !== $cell->base->revenue->compareTo($cell->base->cost);
    }

    /** What one of the cell brings, by which its changed number is counted: the base day's; the day's of a new dish and of one that turned */
    private static function each(Cell $cell): BigRational
    {
        $from = $cell->base->quantity->isPositive() && !self::turned($cell) ? $cell->base : $cell->now;

        return $from->quantity->isPositive() && $cell->now->regular() && $cell->base->regular() ? $from->revenue->minus($from->cost)->dividedBy($from->quantity) : BigRational::zero();
    }

    /** @param  array<int, BigRational>  $values */
    private static function add(array $values): BigRational
    {
        return array_reduce($values, fn (BigRational $sum, BigRational $value) => $sum->plus($value)->simplified(), BigRational::zero());
    }

    private static function number(BigRational $value): string
    {
        return (string) (float) $value->toScale(3)->__toString();
    }

    private static function whole(Cell $cell): BigRational
    {
        $net = fn (Side $side) => $side->revenue->minus($side->cost)->plus($side->additions)->minus($side->discount);

        return $net($cell->now)->minus($net($cell->base));
    }

    #[DataProvider('seeds')]
    public function test_a_cell_is_split_without_a_rest(int $seed): void
    {
        mt_srand($seed);
        [$cells] = self::day();
        foreach ($cells as $cell) {
            $effects = Difference::effects($cell);
            $sum = $effects['quantity']->plus($effects['price'])->plus($effects['cost']);
            $whole = $cell->now->regular() && $cell->base->regular()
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
            // 40 were sold a week ago, 22 of them after the hour it ran out now: 22 x 26 600
            new Cell(StoryChannel::HALL, 'p1', "Lag'mon", 'v1', '', 'piece', new Side(18, 630_000, 151_200), new Side(40, 1_400_000, 336_000), stop: new DishStop(1_798_621_800, true, 22)),
            new Cell(StoryChannel::HALL, 'p2', 'Kabob', 'v2', '', 'piece', new Side(100, 3_000_000, 1_638_000, 296_800), new Side(100, 3_000_000, 1_400_000),
                ingredients: [new IngredientUse(7, 34, 3_468_000, 34, 3_230_000)]),
            // 6 orders more, each of 2 somsas and a tea
            new Cell(StoryChannel::ONLINE, 'p3', 'Somsa', 'v3', '', 'piece', new Side(62, 930_000, 310_000), new Side(50, 750_000, 250_000)),
            new Cell(StoryChannel::ONLINE, 'p4', 'Choy', 'v4', '', 'piece', new Side(31, 310_000, 155_000), new Side(25, 250_000, 125_000)),
        ], ['hall' => new ChannelTraffic(82, 90, 3_630_000, 4_400_000), 'online' => new ChannelTraffic(31, 25, 1_240_000, 1_000_000)]);

        $this->assertSame(StoryDirection::DOWN, $explained->direction);
        $this->assertSame([
            ['sold_out', '-585200.00'], ['discount', '-296800.00'], ['ingredient_price', '-238000.00'], ['channel_orders', '150000.00'],
        ], self::told($explained));
        $this->assertSame('0.00', $explained->other->toString());
        [$lagmon, $discount, $meat, $online] = $explained->reasons;
        $this->assertSame(["Lag'mon", '22', 1_798_621_800], [$lagmon->name, $lagmon->baseQuantity, $lagmon->at]);
        $this->assertSame(['296800.00', '0.00'], [$discount->price, $discount->basePrice]);
        $this->assertSame([7, '34', '102000.00', '95000.00'], [$meat->ingredientId, $meat->quantity, $meat->price, $meat->basePrice]);
        $this->assertSame([StoryChannel::ONLINE, 31, 25], [$online->channel, $online->count, $online->baseCount]);
    }

    public function test_a_price_is_a_reason_for_what_was_sold_since_and_no_more_than_it_brought(): void
    {
        $told = fn (?Repricing $repricing, int $takings = 3_240_000) => self::told(Difference::explain(Money::of($takings), Money::of(3_000_000), [
            new Cell(StoryChannel::HALL, 'p1', 'Manti', 'v1', '', 'piece', new Side(100, $takings), new Side(100, 3_000_000), repricing: $repricing),
        ]));
        $this->assertSame([['menu_price', '240000.00']], $told(new Repricing('30000.00', '33000.00', 80)));
        $this->assertSame([['menu_price', '120000.00']], $told(new Repricing('30000.00', '33000.00', 40)), 'the rest was dearer for another reason');
        $this->assertSame([['menu_price', '150000.00']], $told(new Repricing('30000.00', '33000.00', 80), 3_150_000), 'not all of them were sold for the new price');
        $this->assertSame([], $told(null));
        $this->assertSame([], $told(new Repricing('33000.00', '30000.00', 100)), 'the menu went the other way');
        $this->assertSame([], $told(new Repricing('30000.00', '33000.00', 0)), 'not one was sold since');
    }

    public function test_the_cost_of_a_dish_without_a_proven_ingredient_names_none(): void
    {
        $explained = Difference::explain(Money::of(1_000_000), Money::of(1_200_000), [
            new Cell(StoryChannel::HALL, 'p1', 'Osh', 'v1', '', 'kg', new Side('10.5', 2_000_000, 1_000_000), new Side('10.5', 2_000_000, 800_000)),
        ]);

        $this->assertSame([[StoryReasonKind::DISH_COST, null, '-200000.00']], array_map(fn (Reason $r) => [$r->kind, $r->ingredientId, $r->amount->toString()], $explained->reasons));
    }

    public function test_a_dish_that_went_off_sale_explains_what_was_missed_and_only_when_fewer_were_sold(): void
    {
        $cells = fn (int $sold, DishStop $hall, DishStop $takeaway) => [
            new Cell(StoryChannel::HALL, 'p1', 'Osh', 'v1', 'katta', 'piece', new Side($sold, $sold * 40_000), new Side(20, 800_000), stop: $hall),
            new Cell(StoryChannel::TAKEAWAY, 'p1', 'Osh', 'v1', 'katta', 'piece', new Side(5, 200_000), new Side(15, 600_000), stop: $takeaway),
            new Cell(StoryChannel::HALL, 'p1', 'Osh', 'v2', 'kichik', 'piece', new Side(10, 300_000), new Side(10, 300_000)),
        ];
        $told = fn (array $cells, int $now) => array_map(fn (Reason $r) => [$r->kind->value, $r->name, $r->quantity, $r->baseQuantity, $r->amount->toString()], Difference::explain(Money::of($now), Money::of(1_700_000), $cells)->reasons);
        $stop = fn (int|string $missed, bool $ranOut = true, ?int $at = 100) => new DishStop($at, $ranOut, $missed);

        $this->assertSame([['sold_out', 'Osh (katta)', null, '20', '-800000.00']], $told($cells(10, $stop(10), $stop(10)), 900_000));
        // 6 were missed of the 20 fewer; the others were not sold before it went off sale
        $this->assertSame([['dish_quantity', 'Osh', '25', '45', '-560000.00'], ['taken_off', 'Osh (katta)', null, '6', '-240000.00']], $told($cells(10, $stop(4, false), $stop(2, false)), 900_000));
        $this->assertSame([['not_on_sale', 'Osh (katta)', null, '35', '-800000.00']], $told($cells(10, $stop(20, true, null), $stop(15, true, null)), 900_000));
        $this->assertSame([['dish_quantity', 'Osh', '55', '45', '400000.00']], $told($cells(40, $stop(10), $stop(10)), 2_100_000), 'it ran out, and more were sold: that is not why');
    }

    /** @return list<array<int, mixed>> */
    private static function steak(int $sold, int $baseSold, int $baseCost = 110_000, int $cost = 110_000, array $more = []): array
    {
        // The steak is sold for 100 000; beside it 100 soups of 40 000 that cost 20 000, in as many orders on both days
        $explained = Difference::explain(Money::of(2_000_000 + $sold * (100_000 - $cost) + ($more[0] ?? 0)), Money::of(2_000_000 + $baseSold * (100_000 - $baseCost) + ($more[1] ?? 0)), [
            new Cell(StoryChannel::HALL, 'p1', 'Steyk', 'v1', '', 'piece', new Side($sold, $sold * 100_000, $sold * $cost), new Side($baseSold, $baseSold * 100_000, $baseSold * $baseCost)),
            new Cell(StoryChannel::HALL, 'p2', 'Mastava', 'v2', '', 'piece', new Side(100, 4_000_000, 2_000_000), new Side(100, 4_000_000, 2_000_000)),
            ...($more[2] ?? []),
        ], ['hall' => new ChannelTraffic(100 + $sold, 100 + $baseSold, 4_000_000 + $sold * 100_000, 4_000_000 + $baseSold * 100_000)]);

        return array_map(fn (Reason $r) => [$r->kind->value, $r->name, $r->channel?->value, $r->quantity, $r->baseQuantity, $r->price, $r->amount->toString()], $explained->reasons);
    }

    public function test_a_dish_sold_below_its_cost_is_a_reason_of_its_own_and_no_part_of_the_orders(): void
    {
        $this->assertSame([['sold_at_loss', 'Steyk', null, '5', '20', '10000.00', '150000.00']], self::steak(5, 20), 'fewer of them: better');
        $this->assertSame([['sold_at_loss', 'Steyk', null, '30', '10', '10000.00', '-200000.00']], self::steak(30, 10), 'more of them: worse');
        $this->assertSame([], self::steak(20, 20), 'as many as before: it moved nothing');
        $this->assertSame([['dish_cost', null, null, null, null, null, '-400000.00']], self::steak(20, 20, 90_000), 'dearer to make is the cost\'s reason');
        // It brings something in the takeaway: there more of them are better
        $away = [3_000_000, 500_000, [new Cell(StoryChannel::TAKEAWAY, 'p1', 'Steyk', 'v1', '', 'piece', new Side(60, 9_600_000, 6_600_000), new Side(10, 1_600_000, 1_100_000))]];
        $this->assertSame([['sold_at_loss', 'Steyk', 'hall', '30', '10', '10000.00', '-200000.00'], ['dish_quantity', 'Steyk', null, '90', '20', null, '2500000.00']], self::steak(30, 10, more: $away));
    }

    public function test_a_dish_that_turned_between_loss_and_earning_is_counted_by_what_it_did_on_the_asked_day(): void
    {
        $told = function (Side $now, Side $base, ?Repricing $repricing = null, array $ingredients = []): array {
            $explained = Difference::explain(Money::of($now->margin()->toScale(2)), Money::of($base->margin()->toScale(2)), [new Cell(StoryChannel::HALL, 'p1', 'Steyk', 'v1', '', 'piece', $now, $base, repricing: $repricing, ingredients: $ingredients)]);
            $this->assertSame('0.00', $explained->other->toString());

            return array_map(fn (Reason $r) => [$r->kind->value, $r->quantity, $r->baseQuantity, $r->price, $r->amount->toString()], $explained->reasons);
        };
        // Lost 12 000 each; the price went up by 25 000 and it earns 13 000
        $this->assertSame([['menu_price', '30', null, '125000.00', '500000.00'], ['dish_quantity', '30', '20', null, '130000.00']],
            $told(new Side(30, 3_750_000, 3_360_000), new Side(20, 2_000_000, 2_240_000), new Repricing('100000.00', '125000.00', 30)));
        // Earned 10 000 each; the meat is 20 000 dearer and it loses 10 000
        $this->assertSame([['sold_at_loss', '40', '10', '10000.00', '-300000.00'], ['ingredient_price', '40', null, '110000.00', '-200000.00']],
            $told(new Side(40, 4_000_000, 4_400_000), new Side(10, 1_000_000, 900_000), null, [new IngredientUse(1, 40, 4_400_000, 10, 900_000)]));
        // The same, and fewer of them: 10 that lose 10 000 each less
        $this->assertSame([['sold_at_loss', '30', '40', '10000.00', '100000.00'], ['ingredient_price', '30', null, '110000.00', '-600000.00'], ['dish_cost', null, null, null, '-200000.00']],
            $told(new Side(30, 3_000_000, 3_300_000), new Side(40, 4_000_000, 3_600_000), null, [new IngredientUse(1, 30, 3_300_000, 40, 3_600_000)]));
    }

    public function test_more_orders_are_worth_what_the_dishes_that_bring_something_brought(): void
    {
        // 20 orders more, each of two dishes that bring 20 000; and 20 steaks more that lose 10 000 each
        $dish = fn (string $id, int $price, int $cost, int $sold, int $baseSold) => new Cell(StoryChannel::HALL, $id, "Taom {$id}", "v{$id}", '', 'piece', new Side($sold, $sold * $price, $sold * $cost), new Side($baseSold, $baseSold * $price, $baseSold * $cost));
        $explained = Difference::explain(Money::of(4_800_000 - 300_000), Money::of(4_000_000 - 100_000), [$dish('1', 40_000, 20_000, 120, 100), $dish('2', 40_000, 20_000, 120, 100), $dish('3', 100_000, 110_000, 30, 10)],
            ['hall' => new ChannelTraffic(120, 100, 12_600_000, 9_000_000)]);

        $this->assertSame([['sold_at_loss', '-200000.00'], ['channel_orders', '800000.00']], self::told($explained));
        $this->assertSame('0.00', $explained->other->toString());

        // The steak lost 12 000 and, dearer now, earns 13 000: an order more brings it what it earns now
        $steak = new Cell(StoryChannel::HALL, '3', 'Steyk', 'v3', '', 'piece', new Side(120, 15_000_000, 13_440_000), new Side(100, 10_000_000, 11_200_000));
        $explained = Difference::explain(Money::of(4_800_000 + 1_560_000), Money::of(4_000_000 - 1_200_000), [$dish('1', 40_000, 20_000, 120, 100), $dish('2', 40_000, 20_000, 120, 100), $steak],
            ['hall' => new ChannelTraffic(120, 100, 24_600_000, 18_000_000)]);
        $this->assertSame([['channel_orders', '1060000.00']], self::told($explained));
        $this->assertSame('2500000.00', $explained->other->toString(), 'the price, not proven by the menu');
    }

    public function test_orders_and_their_size_are_two_reasons(): void
    {
        $dishes = fn (int $now) => array_map(fn (int $i) => new Cell(StoryChannel::HALL, "p{$i}", "Taom {$i}", "v{$i}", '', 'piece', new Side($now, $now * 40_000), new Side(100, 4_000_000)), range(1, 10));
        $told = fn (int $sold, int $orders, int $baseOrders = 100) => array_map(
            fn (Reason $r) => [$r->kind->value, $r->amount->toString(), $r->price ?? $r->count, $r->basePrice ?? $r->baseCount],
            Difference::explain(Money::of($sold * 400_000), Money::of(40_000_000), $dishes($sold), ['hall' => new ChannelTraffic($orders, $baseOrders, $sold * 400_000, 40_000_000)])->reasons,
        );

        $this->assertSame([['channel_orders', '8000000.00', 120, 100]], $told(120, 120));
        $this->assertSame([['average_bill', '8000000.00', '480000.00', '400000.00']], $told(120, 100));
        $this->assertSame([['average_bill', '16000000.00', '533333.33', '400000.00'], ['channel_orders', '8000000.00', 120, 100]], $told(160, 120));
        // Half as many orders again, each smaller: the number and the size, one against the other
        $this->assertSame([['channel_orders', '20000000.00', 150, 100], ['average_bill', '-12000000.00', '320000.00', '400000.00']], $told(120, 150));
        $this->assertSame([['average_bill', '-14000000.00', '288000.00', '400000.00'], ['channel_orders', '10000000.00', 125, 100]], $told(90, 125));
    }

    public function test_a_branch_that_sold_on_one_day_only_is_said_first_and_its_dishes_not_again(): void
    {
        $explained = Difference::explain(Money::of(900_000), Money::of(1_520_000), [
            new Cell(StoryChannel::HALL, 'p1', 'Osh', 'v1', '', 'piece', new Side(20, 900_000), new Side(33, 1_500_000), 1),
            new Cell(StoryChannel::HALL, 'p1', 'Osh', 'v1', '', 'piece', new Side(), new Side(1, 30_000, 5_000, 6_000, 1_000), 2),
        ], ['hall' => new ChannelTraffic(20, 33, 900_000, 1_500_000)], [2 => 'Chilonzor']);

        $this->assertSame([['branch_closed', '-20000.00'], ['dish_quantity', '-590909.09']], self::told($explained));
        $this->assertSame(['Chilonzor', '20', '33'], [$explained->reasons[0]->name, $explained->reasons[1]->quantity, $explained->reasons[1]->baseQuantity]);
        $this->assertSame('-9090.91', $explained->other->toString());
    }

    public function test_additions_are_one_reason_of_what_they_left(): void
    {
        $explained = Difference::explain(Money::of(1_080_000), Money::of(1_000_000), [
            new Cell(StoryChannel::HALL, 'p1', 'Osh', 'v1', '', 'piece', new Side(50, 2_000_000, 1_000_000, 0, 130_000), new Side(50, 2_000_000, 1_000_000, 0, 50_000)),
        ]);
        $this->assertSame([['additions', '80000.00']], self::told($explained));
        $this->assertSame(['130000.00', '50000.00'], [$explained->reasons[0]->price, $explained->reasons[0]->basePrice]);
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
     * A random pair of days: 1 to 3 branches (one of them now and then open on one of the days only), 1 to 13 dishes sold in
     * pieces and by weight, new and vanished ones, days with money and no quantity, prices and costs that moved, additions,
     * dishes that went off sale, and a figure that also holds what no cell knows.
     *
     * @return array{0: list<Cell>, 1: array<string, ChannelTraffic>, 2: array<int, string>, 3: Money, 4: Money}
     */
    private static function day(): array
    {
        $cells = [];
        $value = [BigRational::zero(), BigRational::zero()];
        $takings = [];
        $branches = range(1, mt_rand(1, 3));
        $alone = count($branches) > 1 && mt_rand(0, 2) === 0 ? [2 => 'Chilonzor'] : [];
        $sellsNow = mt_rand(0, 1) === 1;
        // Every other day the same people came and bought the same: what differs is prices, costs, additions
        $quiet = mt_rand(0, 1) === 1;
        foreach (range(0, mt_rand(0, 12)) as $dish) {
            $weighed = mt_rand(0, 3) === 0;
            foreach (range(1, mt_rand(1, 2)) as $variant) {
                $price = mt_rand(5, 80) * 1000;
                // One in four is sold for about what it costs: a small step turns an earning into a loss
                $unitCost = intdiv($price * (mt_rand(0, 3) === 0 ? mt_rand(94, 106) : mt_rand(20, 110)), 100);
                $changed = mt_rand(0, 4) === 0 ? $price + mt_rand(-3, 6) * 1000 : $price;
                foreach ($branches as $branch) {
                    $stopped = mt_rand(0, 5) === 0 ? [mt_rand(0, 3) === 0 ? null : mt_rand(1, 1000), mt_rand(0, 1) === 1] : null;
                    foreach (StoryChannel::cases() as $channel) {
                        if (mt_rand(0, 2) === 0) {
                            continue;
                        }
                        $side = function (int $price, bool $now, ?Side $like = null) use ($weighed, $unitCost, $quiet): Side {
                            $quantity = $quiet && $like !== null && mt_rand(0, 9) > 0 ? $like->quantity : (mt_rand(0, 5) === 0 ? '0' : ($weighed ? mt_rand(1, 30_000) . '/1000' : (string) mt_rand(1, 60)));
                            // A dish whose money was left without a quantity (a line split to nothing)
                            $extra = mt_rand(0, 25) === 0 ? mt_rand(1, 500_000) : 0;
                            $sold = BigRational::of($quantity);

                            return new Side(
                                $sold,
                                $sold->multipliedBy($price)->plus($sold->isZero() ? $extra : mt_rand(0, 9) * 500),
                                $sold->multipliedBy($unitCost + ($now ? mt_rand(-1, 3) * ($quiet ? 2100 : 700) : 0)),
                                BigRational::of(mt_rand(0, 3) === 0 ? mt_rand(1, 900_000) . '/' . mt_rand(3, 7) : 0),
                                mt_rand(0, 3) === 0 ? mt_rand(-40_000, 90_000) : 0,
                            );
                        };
                        $base = $side($price, false);
                        $now = $side($changed, true, $base);
                        if (isset($alone[$branch])) {
                            [$now, $base] = $sellsNow ? [$now, new Side()] : [new Side(), $base];
                        }
                        // Half of the time the ledger knows what they were made of: one ingredient holds a third of the cost
                        $ingredients = mt_rand(0, 1) === 1 && $now->sold() && $base->sold()
                            ? [new IngredientUse(mt_rand(1, 3), $now->quantity, $now->cost->dividedBy(3), $base->quantity, $base->cost->dividedBy(3))]
                            : [];
                        $share = fn (BigRational $of) => $of->multipliedBy(BigRational::of(mt_rand(0, 4) . '/4'))->toScale(3, RoundingMode::Down);
                        $cells[] = new Cell($channel, "p{$dish}", "Taom {$dish}", "v{$dish}-{$variant}", "tur {$variant}", $weighed ? 'kg' : 'piece', $now, $base, $branch,
                            $stopped !== null ? new DishStop($stopped[0], $stopped[1], $stopped[0] === null ? $base->quantity : $share($base->quantity)) : null,
                            $changed !== $price && mt_rand(0, 3) > 0 ? new Repricing("{$price}.00", "{$changed}.00", $share($now->quantity)) : null, $ingredients);
                        $value[0] = $value[0]->plus($now->net());
                        $value[1] = $value[1]->plus($base->net());
                        if (!isset($alone[$branch])) {
                            foreach ([$now, $base] as $i => $of) {
                                $takings[$channel->value][$i] = ($takings[$channel->value][$i] ?? BigRational::zero())->plus($of->revenue);
                            }
                        }
                    }
                }
            }
        }
        $traffic = [];
        foreach (StoryChannel::cases() as $channel) {
            [$now, $base] = $takings[$channel->value] ?? [BigRational::zero(), BigRational::zero()];
            $baseOrders = $base->isZero() ? 0 : mt_rand(1, 100);
            // No takings without an order; now and then the takings hold dishes the cells do not (their cost is not known)
            $traffic[$channel->value] = new ChannelTraffic($now->isZero() ? 0 : ($quiet && $baseOrders > 0 ? $baseOrders + mt_rand(0, 2) : mt_rand(1, 100)), $baseOrders,
                $now->isZero() ? 0 : $now->plus(mt_rand(0, 3) === 0 ? mt_rand(0, 2_000_000) : 0), $base);
        }
        // What the report's own figure rounds per dish, and now and then something no cell holds
        $figure = fn (BigRational $exact) => Money::of($exact->toScale(2, RoundingMode::HalfUp))->plus(mt_rand(-5, 5) . 'e-2')->plus(mt_rand(0, 4) === 0 ? mt_rand(-200_000, 200_000) : 0);

        return [$cells, $traffic, $alone, $figure($value[0]), $figure($value[1])];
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
        if ($odd($a) || $odd($b) || ($a->quantity->isZero() && $b->quantity->isZero())) {
            return $zero;
        }
        $turned = self::turned($cell);
        $from = $b->quantity->isZero() || $turned ? $a : $b;
        // Which day's number the price and the cost are counted on
        $on = $turned ? $b->quantity : $a->quantity;
        $perUnit = $from->revenue->minus($from->cost)->dividedBy($from->quantity);
        $effects = $zero;
        $effects['quantity'] = $a->quantity->minus($b->quantity)->multipliedBy($perUnit);
        if (!$a->quantity->isZero() && !$b->quantity->isZero()) {
            $effects['price'] = $on->multipliedBy($a->revenue->dividedBy($a->quantity)->minus($b->revenue->dividedBy($b->quantity)));
            $effects['cost'] = $on->multipliedBy($a->cost->dividedBy($a->quantity)->minus($b->cost->dividedBy($b->quantity)))->negated();
        }

        return $effects;
    }

    /** @return list<array{0: string, 1: string}> */
    private static function told(Explained $explained): array
    {
        return array_map(fn (Reason $reason) => [$reason->kind->value, $reason->amount->toString()], $explained->reasons);
    }

    /** @return list<array{0: string, 1: string}> */
    private static function amounts(Explained $explained): array
    {
        $rows = array_map(fn (Reason $reason) => [implode('|', [$reason->kind->value, $reason->name, $reason->branch, $reason->channel?->value, $reason->ingredientId]), $reason->amount->toString()], $explained->reasons);

        return [...$rows, ['other', $explained->other->toString()]];
    }
}
