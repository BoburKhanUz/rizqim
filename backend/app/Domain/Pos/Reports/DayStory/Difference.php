<?php

namespace App\Domain\Pos\Reports\DayStory;

use App\Support\Money;
use Brick\Math\BigDecimal;
use Brick\Math\BigRational;
use Brick\Math\RoundingMode;

/**
 * The sum of "Kechagi kun": the difference of two days split into reasons, exactly. Pure: it reads nothing.
 *
 * Every Cell (channel x dish variant) is split by the same rule, q = quantity, m = revenue - cost, d = discount, of the
 * day (A) and the day it is compared with (B):
 * - quantity: (qA - qB) x B's margin per unit (not sold on B: A's per unit),
 * - price: qA x (revenue per unit A - B),
 * - cost: -qA x (cost per unit A - B),
 * - discount: -(dA - dB).
 * The four add up to the cell's whole difference, so no so'm is in two reasons. Fractions are exact; each reason is rounded
 * once, to the tiyin, and `other` is the difference less the shown reasons: what was not shown, what is no reason of the
 * business (a dish that got or lost its recipe between the days: Cell::$comparable, an average price that moved without the
 * menu price) and what rounding left.
 *
 * Each cell's quantity effect belongs to one reason: first the dishes that ran out, then, again and again, the largest
 * remaining group among "one dish in all channels" and "one channel over all dishes" whose count moved the way its money
 * did. The same figures always give the same answer.
 */
final class Difference
{
    /** Under this share of the base AND under SAME_AMOUNT the day is "almost the same" */
    public const SAME_PERCENT = 2;

    public const SAME_AMOUNT = 50_000;

    /** A reason is shown from this share of the difference AND from MIN_AMOUNT so'm, at most MAX_REASONS of them */
    public const MIN_PERCENT = 5;

    public const MIN_AMOUNT = 10_000;

    public const MAX_REASONS = 4;

    /** Groups are compared as whole millionths of a so'm (an int holds 9 trillion so'm); amounts stay exact fractions */
    private const MICRO = 1_000_000;

    private Money $difference;

    /**
     * @param  list<Cell>  $cells
     * @param  array<string, int|null>  $offSale  by Cell::$variant: the unix time it went off sale for the rest of the day; null: off the whole day
     * @param  array<string, array{0: int, 1: int}>  $orders  by StoryChannel value: the orders of the base day and of the day
     * @param  array{0: int, 1: int}  $discounted  the bills and orders with a discount: of the base day and of the day
     */
    private function __construct(
        private readonly array $cells,
        private readonly array $offSale,
        private readonly array $orders,
        private readonly array $discounted,
    ) {}

    /**
     * @param  Money  $value  the day's figure
     * @param  Money  $baseValue  the figure of the day it is compared with
     * @param  list<Cell>  $cells
     * @param  array<string, int|null>  $offSale
     * @param  array<string, array{0: int, 1: int}>  $orders
     * @param  array{0: int, 1: int}  $discounted
     */
    public static function explain(Money $value, Money $baseValue, array $cells, array $offSale = [], array $orders = [], array $discounted = [0, 0]): Explained
    {
        $difference = $value->minus($baseValue);
        if (self::almostSame($difference, $baseValue)) {
            return new Explained($difference, StoryDirection::SAME, [], $difference);
        }

        $sum = new self($cells, $offSale, $orders, $discounted);
        $sum->difference = $difference;
        $reasons = $sum->shown([...$sum->quantities(), ...$sum->discounts(), ...$sum->prices(), ...$sum->costs()]);
        $other = $difference->minus(Money::sum('0', ...array_map(fn (Reason $reason) => $reason->amount, $reasons)));

        return new Explained($difference, $difference->isPositive() ? StoryDirection::UP : StoryDirection::DOWN, $reasons, $other);
    }

    public static function almostSame(Money $difference, Money $baseValue): bool
    {
        return $difference->isZero()
            || ($difference->abs()->isLessThan(self::SAME_AMOUNT) && $difference->abs()->times(100)->isLessThan($baseValue->abs()->times(self::SAME_PERCENT)));
    }

    /**
     * The cell's difference by its quantity, its price and its cost; all zero for a cell that cannot be compared.
     *
     * @return array{quantity: BigRational, price: BigRational, cost: BigRational}
     */
    public static function effects(Cell $cell): array
    {
        $zero = BigRational::zero();
        [$now, $base] = [$cell->now, $cell->base];
        if (!$cell->comparable || !$now->regular() || !$base->regular()) {
            return ['quantity' => $zero, 'price' => $zero, 'cost' => $zero];
        }
        if (!$now->sold() || !$base->sold()) {
            return ['quantity' => $now->margin()->minus($base->margin())->simplified(), 'price' => $zero, 'cost' => $zero];
        }
        // qA / qB: what the base day's money would be for the quantity sold now
        $scale = $now->quantity->dividedBy($base->quantity);

        return [
            'quantity' => $scale->minus(1)->multipliedBy($base->margin())->simplified(),
            'price' => $now->revenue->minus($scale->multipliedBy($base->revenue))->simplified(),
            'cost' => $scale->multipliedBy($base->cost)->minus($now->cost)->simplified(),
        ];
    }

    /**
     * @return list<Reason>
     */
    private function quantities(): array
    {
        /** @var array<int, BigRational> $effects */
        $effects = [];
        $micros = [];
        $moved = [];
        foreach ($this->cells as $i => $cell) {
            $effect = self::effects($cell)['quantity'];
            if ($effect->isZero()) {
                continue;
            }
            $effects[$i] = $effect;
            $micros[$i] = self::micros($effect);
            $moved[$i] = $cell->now->quantity->minus($cell->base->quantity);
        }

        $reasons = [];
        foreach ($this->ranOut(array_keys($effects)) as $group) {
            $cells = array_intersect_key($moved, array_flip($group));
            if (self::sum($cells)->isNegative() && array_sum(array_intersect_key($micros, $cells)) < 0) {
                $reasons[] = $this->soldOut($group, self::sum(array_intersect_key($effects, $cells)));
                $micros = array_diff_key($micros, $cells);
            }
        }

        // The sums of the groups that are left, kept up to date as groups are taken
        $groups = [];
        foreach ($micros as $i => $micro) {
            foreach (['d' . $this->cells[$i]->dish, 'c' . $this->cells[$i]->channel->value] as $key) {
                $groups[$key]['money'] = ($groups[$key]['money'] ?? 0) + $micro;
                $groups[$key]['cells'][$i] = true;
            }
        }
        while (($taken = $this->largest($groups, $moved)) !== null) {
            $cells = $groups[$taken]['cells'];
            $amount = self::sum(array_intersect_key($effects, $cells));
            $reasons[] = $taken[0] === 'd' ? $this->dish(array_keys($cells), $amount) : $this->channel(array_keys($cells), $amount);
            foreach (array_keys($cells) as $i) {
                foreach (['d' . $this->cells[$i]->dish, 'c' . $this->cells[$i]->channel->value] as $key) {
                    $groups[$key]['money'] -= $micros[$i];
                    unset($groups[$key]['cells'][$i]);
                    if ($groups[$key]['cells'] === []) {
                        unset($groups[$key]);
                    }
                }
            }
        }

        return $reasons;
    }

    /**
     * The key of the group with the most money whose count moved the way its money did; null: none is left.
     *
     * @param  array<string, array{money: int, cells: non-empty-array<int, true>}>  $groups
     * @param  array<int, BigRational>  $moved  by cell: how many more were sold than on the base day
     */
    private function largest(array $groups, array $moved): ?string
    {
        $best = null;
        foreach ($groups as $key => $group) {
            $key = (string) $key;
            // The larger one; of two alike the dish before the channel, then by the key
            $order = $best === null ? 1 : (abs($group['money']) <=> abs($groups[$best]['money']) ?: $key[0] <=> $best[0] ?: $best <=> $key);
            if ($group['money'] === 0 || $order <= 0) {
                continue;
            }
            if ($key[0] === 'd') {
                $count = self::sum(array_intersect_key($moved, $group['cells']))->getSign();
            } else {
                [$before, $now] = $this->orders[substr($key, 1)] ?? [0, 0];
                $count = $now <=> $before;
            }
            if ($count === ($group['money'] <=> 0)) {
                $best = $key;
            }
        }

        return $best;
    }

    /**
     * The cells of the variants that went off sale for the rest of the day, by dish.
     *
     * @param  list<int>  $cells
     * @return list<list<int>>
     */
    private function ranOut(array $cells): array
    {
        $groups = [];
        foreach ($cells as $i) {
            if (array_key_exists($this->cells[$i]->variant, $this->offSale)) {
                $groups[$this->cells[$i]->dish][] = $i;
            }
        }
        ksort($groups, SORT_STRING);

        return array_values($groups);
    }

    /**
     * @param  non-empty-list<int>  $cells
     */
    private function soldOut(array $cells, BigRational $amount): Reason
    {
        // None of them was sold after the last of these moments
        $times = array_filter(array_map(fn (int $i) => $this->offSale[$this->cells[$i]->variant], $cells), fn (?int $at) => $at !== null);
        $facts = $this->sold($cells);

        return $times === []
            ? new Reason(StoryReasonKind::NOT_ON_SALE, self::money($amount), ...$facts, cells: $cells)
            : new Reason(StoryReasonKind::SOLD_OUT, self::money($amount), ...$facts, at: max($times), cells: $cells);
    }

    /**
     * @param  non-empty-list<int>  $cells
     */
    private function dish(array $cells, BigRational $amount): Reason
    {
        return new Reason(StoryReasonKind::DISH_QUANTITY, self::money($amount), ...$this->sold($cells), cells: $cells);
    }

    /**
     * @param  non-empty-list<int>  $cells
     */
    private function channel(array $cells, BigRational $amount): Reason
    {
        $channel = $this->cells[$cells[0]]->channel;
        [$before, $now] = $this->orders[$channel->value] ?? [0, 0];

        return new Reason(StoryReasonKind::CHANNEL_ORDERS, self::money($amount), channel: $channel, count: $now, baseCount: $before, cells: $cells);
    }

    /**
     * How much of the cells' dish was sold on both days, and its name: with the variant's when the cells are one of several.
     *
     * @param  non-empty-list<int>  $cells
     * @return array{name: string, quantity: string, baseQuantity: string, unit: string|null}
     */
    private function sold(array $cells): array
    {
        $first = $this->cells[$cells[0]];
        $variants = array_unique(array_map(fn (int $i) => $this->cells[$i]->variant, $cells));
        $all = array_unique(array_map(fn (Cell $cell) => $cell->variant, array_filter($this->cells, fn (Cell $cell) => $cell->dish === $first->dish)));

        return [
            'name' => count($variants) === 1 && count($all) > 1 ? self::variantName($first) : $first->dishName,
            'quantity' => self::amount(self::sum(array_map(fn (int $i) => $this->cells[$i]->now->quantity, $cells))),
            'baseQuantity' => self::amount(self::sum(array_map(fn (int $i) => $this->cells[$i]->base->quantity, $cells))),
            'unit' => $first->unit,
        ];
    }

    /**
     * @return list<Reason>
     */
    private function discounts(): array
    {
        $effect = BigRational::zero();
        foreach ($this->cells as $cell) {
            if ($cell->comparable) {
                $effect = $effect->plus($cell->base->discount)->minus($cell->now->discount)->simplified();
            }
        }

        return $effect->isZero() ? [] : [new Reason(StoryReasonKind::DISCOUNT, self::money($effect), count: $this->discounted[1], baseCount: $this->discounted[0])];
    }

    /**
     * The price effects of the dishes whose menu price was changed, and went the way the change did.
     *
     * @return list<Reason>
     */
    private function prices(): array
    {
        $groups = [];
        foreach ($this->cells as $i => $cell) {
            if ($cell->menuPrice === null) {
                continue;
            }
            $effect = self::effects($cell)['price'];
            if (!$effect->isZero() && $effect->getSign() === BigDecimal::of($cell->menuPrice[1])->compareTo($cell->menuPrice[0])) {
                $groups[$cell->variant . '|' . implode('|', $cell->menuPrice)][$i] = $effect;
            }
        }
        $reasons = [];
        foreach ($groups as $effects) {
            $cells = array_keys($effects);
            [$before, $now] = $this->cells[$cells[0]]->menuPrice ?? ['0', '0'];
            $reasons[] = new Reason(StoryReasonKind::MENU_PRICE, self::money(self::sum($effects)), ...$this->sold($cells), price: $now, basePrice: $before, cells: $cells);
        }

        return $reasons;
    }

    /**
     * The cost effects: by ingredient where the ledger proves the price changed, the rest in one reason of the dishes' cost
     * (a changed recipe, other additions, an ingredient too small to name, what is not proven).
     *
     * @return list<Reason>
     */
    private function costs(): array
    {
        $rest = BigRational::zero();
        /** @var array<int, array<string, BigRational>> $ingredients */
        $ingredients = [];
        foreach ($this->cells as $cell) {
            $effect = self::effects($cell)['cost'];
            $rest = $rest->plus($effect)->simplified();
            if (!$cell->comparable || !$cell->now->sold() || !$cell->base->sold()) {
                continue;
            }
            foreach ($cell->ingredients as $use) {
                if (!$use->onBothDays()) {
                    continue;
                }
                $sums = $ingredients[$use->ingredientId] ?? array_fill_keys(['effect', 'used', 'spent', 'baseUsed', 'baseSpent'], BigRational::zero());
                foreach (['effect' => $use->effect(), 'used' => $use->used, 'spent' => $use->spent, 'baseUsed' => $use->baseUsed, 'baseSpent' => $use->baseSpent] as $key => $value) {
                    $sums[$key] = $sums[$key]->plus($value)->simplified();
                }
                $ingredients[$use->ingredientId] = $sums;
            }
        }
        ksort($ingredients);

        $reasons = [];
        foreach ($ingredients as $id => $sums) {
            $price = self::money($sums['spent']->dividedBy($sums['used']));
            $basePrice = self::money($sums['baseSpent']->dividedBy($sums['baseUsed']));
            $amount = self::money($sums['effect']);
            if (!$this->large($amount) || $basePrice->compareTo($price) !== $sums['effect']->getSign()) {
                continue;
            }
            $rest = $rest->minus($sums['effect'])->simplified();
            $reasons[] = new Reason(StoryReasonKind::INGREDIENT_PRICE, $amount, ingredientId: $id, quantity: self::amount($sums['used']), price: $price->toString(), basePrice: $basePrice->toString());
        }
        if (!$rest->isZero()) {
            $reasons[] = new Reason(StoryReasonKind::DISH_COST, self::money($rest));
        }

        return $reasons;
    }

    /**
     * The reasons worth a row, the largest first.
     *
     * @param  list<Reason>  $reasons
     * @return list<Reason>
     */
    private function shown(array $reasons): array
    {
        $reasons = array_values(array_filter($reasons, fn (Reason $reason) => $this->large($reason->amount)));
        // usort is stable and the reasons come in a fixed order, so equal amounts keep it
        usort($reasons, fn (Reason $a, Reason $b) => $b->amount->abs()->compareTo($a->amount->abs()));

        return array_slice($reasons, 0, self::MAX_REASONS);
    }

    private function large(Money $amount): bool
    {
        return $amount->abs()->isGreaterThanOrEqualTo(self::MIN_AMOUNT)
            && $amount->abs()->times(100)->isGreaterThanOrEqualTo($this->difference->abs()->times(self::MIN_PERCENT));
    }

    private static function variantName(Cell $cell): string
    {
        return $cell->variantName !== '' && $cell->variantName !== $cell->dishName ? "{$cell->dishName} ({$cell->variantName})" : $cell->dishName;
    }

    /**
     * @param  array<int, BigRational>  $values
     */
    private static function sum(array $values): BigRational
    {
        $sum = BigRational::zero();
        foreach ($values as $value) {
            $sum = $sum->plus($value)->simplified();
        }

        return $sum;
    }

    private static function micros(BigRational $value): int
    {
        return $value->multipliedBy(self::MICRO)->toScale(0, RoundingMode::HalfUp)->toInt();
    }

    private static function money(BigRational $value): Money
    {
        return Money::of($value->toScale(Money::SCALE, RoundingMode::HalfUp));
    }

    /** "2.5", "3": a quantity without trailing zeros, at most three decimals. */
    private static function amount(BigRational $quantity): string
    {
        $text = $quantity->toScale(3, RoundingMode::HalfUp)->__toString();

        return str_contains($text, '.') ? rtrim(rtrim($text, '0'), '.') : $text;
    }
}
