<?php

namespace App\Domain\Pos\Reports\DayStory;

use App\Support\Money;
use Brick\Math\BigRational;
use Brick\Math\RoundingMode;

/**
 * The sum of "Kechagi kun": the difference of two days split into reasons, exactly. Pure: it reads nothing.
 *
 * Every Cell (branch x channel x dish variant) is split by the same rule, q = quantity, m = revenue - cost of the dish
 * without its additions, a = what the additions brought, d = discount, of the day (A) and the day it is compared with (B):
 * - quantity: (qA - qB) x B's margin per unit (not sold on B: A's per unit),
 * - price: qA x (revenue per unit A - B),
 * - cost: -qA x (cost per unit A - B),
 *   (of a dish that earned on one of the days and lost on the other, turned(): quantity (qA - qB) x A's margin per unit, price
 *   and cost on qB; else more of a dish that earns now would be told as a loss, and more of one that loses as an earning)
 * - additions: aA - aB,
 * - discount: -(dA - dB).
 * They add up to the cell's whole difference, so no so'm is in two reasons. Fractions are exact; each reason is rounded once,
 * to the tiyin, and `other` is the difference less the shown reasons.
 *
 * A reason is told only for the money its own facts explain (the numbers beside it): a dish that ran out for what the other
 * day sold after that hour, more orders for an average order each, a menu price for its step on what was sold since. What is
 * left of the money goes to the next true reason, and at last to `other`: never into the reason that happened to be there.
 *
 * The order: a branch that sold on one of the days only (all its money, first and whatever its size); the dishes sold below
 * their cost on the day (told before the larger ones, and never a part of the orders or the average order: more of them is worse); the
 * dishes that went off sale; then, again and again, the largest of "one dish in all channels", "more or fewer orders in one channel" and "larger or
 * smaller orders in one channel". The same figures always give the same answer.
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

    /** Groups are compared as whole millionths (an int holds 9 trillion so'm); amounts stay exact fractions */
    private const MICRO = 1_000_000;

    /** Larger orders are the reason instead of one dish only when they explain this many times more */
    private const BILL_OVER_DISH = 2;

    /** @var array<int, BigRational> by cell: what of the money of its changed quantity is in no reason yet */
    private array $money = [];

    /** @var array<int, BigRational> by cell: what of its changed quantity is in no reason yet */
    private array $count = [];

    /** @var array<int, true> by cell: each one sold brings a loss */
    private array $losing = [];

    /** @var array<string, true> the groups that are a reason already */
    private array $told = [];

    /** @var array<string, true> by StoryChannel value: a part of its money went to another reason than its orders */
    private array $touched = [];

    /**
     * @param  list<Cell>  $cells
     * @param  array<string, ChannelTraffic>  $traffic  by StoryChannel value
     */
    private function __construct(
        private readonly Money $difference,
        private readonly array $cells,
        private readonly array $traffic,
    ) {}

    /**
     * @param  Money  $value  the day's figure
     * @param  Money  $baseValue  the figure of the day it is compared with
     * @param  list<Cell>  $cells
     * @param  array<string, ChannelTraffic>  $traffic  by StoryChannel value, without the branches of $alone
     * @param  array<int, string>  $alone  the names of the branches that sold something on one of the days only
     */
    public static function explain(Money $value, Money $baseValue, array $cells, array $traffic = [], array $alone = []): Explained
    {
        $difference = $value->minus($baseValue);
        if (self::almostSame($difference, $baseValue)) {
            return new Explained($difference, StoryDirection::SAME, [], $difference);
        }

        $both = array_values(array_filter($cells, fn (Cell $cell) => !isset($alone[$cell->branch])));
        $reasons = array_slice(self::branches($cells, $alone), 0, self::MAX_REASONS);
        $sum = new self($difference, $both, $traffic);
        array_push($reasons, ...array_slice($sum->shown([...$sum->quantities(), ...$sum->discounts(), ...$sum->prices(), ...$sum->additions(), ...$sum->costs()]), 0, self::MAX_REASONS - count($reasons)));
        $other = $difference->minus(Money::sum('0', ...array_map(fn (Reason $reason) => $reason->amount, $reasons)));

        return new Explained($difference, $difference->isPositive() ? StoryDirection::UP : StoryDirection::DOWN, $reasons, $other);
    }

    public static function almostSame(Money $difference, Money $baseValue): bool
    {
        return $difference->isZero()
            || ($difference->abs()->isLessThan(self::SAME_AMOUNT) && $difference->abs()->times(100)->isLessThan($baseValue->abs()->times(self::SAME_PERCENT)));
    }

    /**
     * The dish's difference (without additions and discounts) by its quantity, its price and its cost; all zero for money
     * without a quantity to divide it by.
     *
     * @return array{quantity: BigRational, price: BigRational, cost: BigRational}
     */
    public static function effects(Cell $cell): array
    {
        $zero = BigRational::zero();
        [$now, $base] = [$cell->now, $cell->base];
        if (!$now->regular() || !$base->regular()) {
            return ['quantity' => $zero, 'price' => $zero, 'cost' => $zero];
        }
        if (!$now->sold() || !$base->sold()) {
            return ['quantity' => $now->margin()->minus($base->margin())->simplified(), 'price' => $zero, 'cost' => $zero];
        }
        if (self::turned($cell)) {
            // qB / qA: what the day's money would be for the quantity sold on the base day
            $scale = $base->quantity->dividedBy($now->quantity);

            return [
                'quantity' => BigRational::one()->minus($scale)->multipliedBy($now->margin())->simplified(),
                'price' => $scale->multipliedBy($now->revenue)->minus($base->revenue)->simplified(),
                'cost' => $base->cost->minus($scale->multipliedBy($now->cost))->simplified(),
            ];
        }
        // qA / qB: what the base day's money would be for the quantity sold now
        $scale = $now->quantity->dividedBy($base->quantity);

        return [
            'quantity' => $scale->minus(1)->multipliedBy($base->margin())->simplified(),
            'price' => $now->revenue->minus($scale->multipliedBy($base->revenue))->simplified(),
            'cost' => $scale->multipliedBy($base->cost)->minus($now->cost)->simplified(),
        ];
    }

    /** Sold on both days, and its margin has another sign on the day than on the base day */
    private static function turned(Cell $cell): bool
    {
        return $cell->now->sold() && $cell->base->sold() && $cell->now->margin()->getSign() !== $cell->base->margin()->getSign();
    }

    /** The day by whose margin one more or fewer is counted. The sign of that margin is the asked day's whenever it sold then. */
    private static function countedBy(Cell $cell): Side
    {
        return $cell->base->sold() && !self::turned($cell) ? $cell->base : $cell->now;
    }

    /**
     * @param  list<Cell>  $cells
     * @param  array<int, string>  $alone
     * @return list<Reason>
     */
    private static function branches(array $cells, array $alone): array
    {
        $reasons = [];
        foreach ($alone as $id => $name) {
            $own = array_filter($cells, fn (Cell $cell) => $cell->branch === $id);
            $now = self::sum(array_map(fn (Cell $cell) => $cell->now->net(), $own));
            $base = self::sum(array_map(fn (Cell $cell) => $cell->base->net(), $own));
            $amount = self::money($now->minus($base));
            if (!$amount->isZero()) {
                $open = array_filter($own, fn (Cell $cell) => $cell->now->sold()) !== [];
                $reasons[] = new Reason($open ? StoryReasonKind::BRANCH_OPENED : StoryReasonKind::BRANCH_CLOSED, $amount, name: $name);
            }
        }
        usort($reasons, fn (Reason $a, Reason $b) => $b->amount->abs()->compareTo($a->amount->abs()) ?: $a->name <=> $b->name);

        return $reasons;
    }

    /**
     * @return list<Reason>
     */
    private function quantities(): array
    {
        foreach ($this->cells as $i => $cell) {
            $effect = self::effects($cell)['quantity'];
            if (!$effect->isZero()) {
                $this->money[$i] = $effect;
                $this->count[$i] = $cell->now->quantity->minus($cell->base->quantity);
            }
        }

        $reasons = [...$this->losses(), ...$this->stops()];
        while (($found = $this->largest()) !== null) {
            array_push($reasons, ...$this->take($found));
        }

        return $reasons;
    }

    /**
     * The dishes sold below what they cost on the day (not sold then: on the base day), whose number changed: that many more or fewer, each of them a loss. One row for a
     * variant that loses wherever it is sold, else one for the channel and branch it loses in.
     *
     * @return list<Reason>
     */
    private function losses(): array
    {
        $loss = [];
        $gaining = [];
        foreach ($this->cells as $i => $cell) {
            $from = self::countedBy($cell);
            if (!$cell->now->regular() || !$cell->base->regular() || !$from->sold()) {
                continue;
            }
            if ($from->margin()->isNegative()) {
                $loss[$i] = $from->margin()->negated()->dividedBy($from->quantity)->simplified();
                $this->losing[$i] = true;
            } else {
                $gaining[$cell->variant] = true;
            }
        }
        $groups = [];
        foreach (array_keys($loss) as $i) {
            $cell = $this->cells[$i];
            $groups[$cell->variant . (isset($gaining[$cell->variant]) ? "|{$cell->channel->value}|{$cell->branch}" : '')][] = $i;
        }
        ksort($groups, SORT_STRING);

        $reasons = [];
        foreach ($groups as $group) {
            $money = array_intersect_key($this->money, array_flip($group));
            $this->money = array_diff_key($this->money, $money);
            [$now, $base] = [self::sum(array_map(fn (int $i) => $this->cells[$i]->now->quantity, $group)), self::sum(array_map(fn (int $i) => $this->cells[$i]->base->quantity, $group))];
            [$more, $amount] = [$now->minus($base), self::sum($money)];
            // Sold here instead of there, where one loses less: no number beside it would explain that
            if ($amount->isZero() || $more->getSign() !== -$amount->getSign()) {
                continue;
            }
            $each = $amount->abs()->dividedBy($more->abs())->simplified();
            $losses = array_intersect_key($loss, array_flip($group));
            $most = array_reduce($losses, fn (BigRational $most, BigRational $of) => $of->isGreaterThan($most) ? $of : $most, BigRational::zero());
            $least = array_reduce($losses, fn (BigRational $least, BigRational $of) => $of->isLessThan($least) ? $of : $least, $most);
            if ($each->isLessThan($least)) {
                continue;
            }
            $share = $each->isGreaterThan($most) ? $most->dividedBy($each) : BigRational::one();
            $parts = array_map(fn (BigRational $of) => $of->multipliedBy($share)->simplified(), $money);
            $first = $this->cells[$group[0]];
            $here = isset($gaining[$first->variant]);
            $reasons[] = new Reason(StoryReasonKind::SOLD_AT_LOSS, self::money(self::sum($parts)), name: $this->nameOf($group), branch: $here ? $first->branch : null, channel: $here ? $first->channel : null,
                quantity: self::amount($now), baseQuantity: self::amount($base), unit: $first->unit, price: self::money($each->multipliedBy($share))->toString(), parts: $parts);
        }

        return $reasons;
    }

    /**
     * The dishes that went off sale, each branch's its own: at most what was sold after that hour on the other day, and at
     * most what fewer were sold of it. (Too little for a row stays with the dish.)
     *
     * @return list<Reason>
     */
    private function stops(): array
    {
        $groups = [];
        foreach (array_keys($this->money) as $i) {
            $cell = $this->cells[$i];
            if ($cell->stop !== null) {
                $groups[implode('|', [$cell->dish, $cell->branch, $cell->stop->kind()->value, $cell->stop->at])][] = $i;
            }
        }
        ksort($groups, SORT_STRING);

        $reasons = [];
        foreach ($groups as $group) {
            $lost = [];
            foreach ($group as $i) {
                $fewer = $this->count[$i]->negated();
                $missed = $this->cells[$i]->stop->missed ?? BigRational::zero();
                if ($fewer->isPositive() && $missed->isPositive()) {
                    $lost[$i] = $fewer->isLessThan($missed) ? $fewer : $missed;
                }
            }
            // Sold through another channel instead: not lost
            $fewer = self::sum(array_intersect_key($this->count, array_flip($group)))->negated();
            if ($lost === [] || !$fewer->isPositive()) {
                continue;
            }
            $all = self::sum($lost);
            $share = $all->isGreaterThan($fewer) ? $fewer->dividedBy($all) : BigRational::one();
            $parts = [];
            foreach ($lost as $i => $quantity) {
                $parts[$i] = $this->money[$i]->multipliedBy($quantity)->multipliedBy($share)->dividedBy($this->count[$i]->negated())->simplified();
            }
            $amount = self::sum($parts);
            if (!$amount->isNegative() || !$this->large(self::money($amount))) {
                continue;
            }
            foreach ($parts as $i => $part) {
                $this->count[$i] = $this->count[$i]->multipliedBy(BigRational::one()->minus($part->dividedBy($this->money[$i])))->simplified();
                $this->money[$i] = $this->money[$i]->minus($part)->simplified();
                $this->touched[$this->cells[$i]->channel->value] = true;
            }
            $first = $this->cells[$group[0]];
            $kind = $first->stop?->kind() ?? StoryReasonKind::NOT_ON_SALE;
            $reasons[] = new Reason($kind, self::money($amount), name: $this->nameOf($group), branch: $first->branch, at: $first->stop?->at,
                baseQuantity: self::amount(self::sum(array_map(fn (int $i) => $this->cells[$i]->stop->missed ?? BigRational::zero(), $group))), unit: $first->unit, parts: $parts);
        }

        return $reasons;
    }

    /**
     * The next reason: the group that explains the most of what is left; null: none explains enough for a row.
     *
     * @return array{key: string, cells: non-empty-list<int>, takes: 'dish'|'orders'|'bill'|'both'}|null
     */
    private function largest(): ?array
    {
        $groups = [];
        foreach ($this->money as $i => $money) {
            if ($money->isZero()) {
                continue;
            }
            [$micro, $count] = [self::micros($money), self::micros($this->count[$i])];
            foreach (['0' . $this->cells[$i]->dish, '1' . $this->cells[$i]->channel->value] as $key) {
                $groups[$key]['money'] = ($groups[$key]['money'] ?? 0) + $micro;
                $groups[$key]['count'] = ($groups[$key]['count'] ?? 0) + $count;
                $groups[$key]['cells'][] = $i;
            }
        }
        // Of two alike the dish first, then by the key
        ksort($groups, SORT_STRING);

        $best = null;
        $most = 0;
        foreach ($groups as $key => $group) {
            $key = (string) $key;
            $sign = $group['money'] <=> 0;
            if ($sign === 0) {
                continue;
            }
            $found = [];
            if ($key[0] === '0') {
                $found['dish'] = $this->dishExplains($group['cells'], $group['count'], $sign);
            } else {
                $channel = substr($key, 1);
                $orders = $this->ordersBring($channel);
                $over = $this->billBrings($channel, $sign);
                if ($orders !== null) {
                    // More orders brought more than there is: only beside orders that were as much smaller
                    $both = $this->fitsBoth($channel, $group['money'], self::micros($orders));
                    $found[$both ? 'both' : 'orders'] = $both ? abs($group['money']) : ($orders->getSign() === $sign ? abs(self::micros($orders)) : 0);
                }
                $found['bill'] = $over !== null ? intdiv(min(abs(self::micros($over)), abs($group['money'])), self::BILL_OVER_DISH) : 0;
            }
            foreach ($found as $takes => $explains) {
                $explains = min($explains, abs($group['money']));
                if ($explains > $most && !isset($this->told["{$takes}{$key}"])
                    && $this->large(self::money(BigRational::of($explains)->dividedBy(self::MICRO)->multipliedBy($takes === 'bill' ? self::BILL_OVER_DISH : 1)))) {
                    [$most, $best] = [$explains, ['key' => $key, 'cells' => $group['cells'], 'takes' => $takes]];
                }
            }
        }

        return $best;
    }

    /**
     * How much the changed count of a dish can explain, in micros: the count beside the reason moved the way the money did,
     * and each one more or fewer is worth at most the dearest of its variants and channels.
     *
     * @param  non-empty-list<int>  $cells
     */
    private function dishExplains(array $cells, int $count, int $sign): int
    {
        [$now, $base] = $this->soldOf($this->cells[$cells[0]]->dish);
        $moved = self::micros($now->minus($base));
        if (($count <=> 0) !== $sign || ($moved <=> 0) !== $sign) {
            return 0;
        }

        return self::micros($this->dearest($cells, $sign)->multipliedBy(BigRational::ofFraction(min(abs($count), abs($moved)), self::MICRO)));
    }

    /**
     * The most one of the dish brings among the cells whose money moved the way of $sign.
     *
     * @param  non-empty-list<int>  $cells
     */
    private function dearest(array $cells, int $sign): BigRational
    {
        $dearest = BigRational::zero();
        foreach ($cells as $i) {
            if ($this->money[$i]->getSign() === $sign && !$this->count[$i]->isZero()) {
                $unit = $this->money[$i]->dividedBy($this->count[$i])->simplified();
                $dearest = $unit->isGreaterThan($dearest) ? $unit : $dearest;
            }
        }

        return $dearest;
    }

    /**
     * What the changed number of orders brought: each what an order of the base day did (a dish that turned() at what it
     * brings now). Null: as many as before, or nothing
     * to go by. A channel without an order on the base day: whatever its dishes brought.
     */
    private function ordersBring(string $channel): ?BigRational
    {
        $traffic = $this->traffic[$channel] ?? null;
        if ($traffic === null || $traffic->orders === $traffic->baseOrders) {
            return null;
        }
        if ($traffic->baseOrders === 0) {
            $brought = self::sum(array_map(fn (int $i) => $this->money[$i] ?? BigRational::zero(), $this->cellsOf($channel)));

            return $brought->isPositive() ? $brought : null;
        }
        $margin = self::sum(array_map(fn (int $i) => self::ofBaseDay($this->cells[$i]), $this->cellsOf($channel)));

        return $margin->isPositive() ? $margin->multipliedBy($traffic->orders - $traffic->baseOrders)->dividedBy($traffic->baseOrders)->simplified() : null;
    }

    /** What the number sold on the base day brings, at the margin its change is counted by */
    private static function ofBaseDay(Cell $cell): BigRational
    {
        return self::turned($cell) ? $cell->now->margin()->multipliedBy($cell->base->quantity)->dividedBy($cell->now->quantity)->simplified() : $cell->base->margin();
    }

    /**
     * What larger (or smaller) orders brought, over all dishes of the channel: at most the change of the average on every
     * order, and what the dishes brought beyond the orders' number. Null: the average did not move the way of $sign.
     */
    private function billBrings(string $channel, int $sign): ?BigRational
    {
        $traffic = $this->traffic[$channel] ?? null;
        [$now, $base] = [$traffic?->average(), $traffic?->baseAverage()];
        if ($traffic === null || $now === null || $base === null || $now->compareTo($base) !== $sign) {
            return null;
        }
        $beyond = self::sum(array_map(fn (int $i) => self::effects($this->cells[$i])['quantity'], $this->cellsOf($channel)))->minus($this->ordersBring($channel) ?? 0);
        $most = $now->minus($base)->multipliedBy($traffic->orders);
        if ($beyond->getSign() !== $sign) {
            return null;
        }

        return ($beyond->abs()->isLessThan($most->abs()) ? $beyond : $most)->simplified();
    }

    /**
     * Whether the channel's money is its orders' number AND their size, one against the other: more orders that brought more
     * than there is, and orders so much smaller on average.
     */
    private function fitsBoth(string $channel, int $money, int $orders): bool
    {
        $rest = $money - $orders;
        if (isset($this->touched[$channel]) || ($rest <=> 0) === ($orders <=> 0) || $rest === 0) {
            return false;
        }
        $bill = $this->billBrings($channel, $rest <=> 0);
        $large = fn (int $micros) => $this->large(self::money(BigRational::ofFraction($micros, self::MICRO)));

        return $bill !== null && abs(self::micros($bill)) >= abs($rest) - 1 && $large($rest) && $large($orders);
    }

    /**
     * Makes the group a reason and takes its money from the cells.
     *
     * @param  array{key: string, cells: non-empty-list<int>, takes: 'dish'|'orders'|'bill'|'both'}  $found
     * @return non-empty-list<Reason>
     */
    private function take(array $found): array
    {
        ['key' => $key, 'cells' => $cells, 'takes' => $takes] = $found;
        $this->told["{$takes}{$key}"] = true;
        $money = self::sum(array_intersect_key($this->money, array_flip($cells)));
        $least = fn (BigRational $explains) => $explains->abs()->isLessThan($money->abs()) ? $explains : $money;
        $channel = substr($key, 1);

        if ($takes === 'dish') {
            [$now, $base] = $this->soldOf($this->cells[$cells[0]]->dish);
            $moved = $now->minus($base);
            $count = self::sum(array_intersect_key($this->count, array_flip($cells)));
            $explained = $this->dearest($cells, $money->getSign())->multipliedBy($count->abs()->isLessThan($moved->abs()) ? $count : $moved);
            $first = $this->cells[$cells[0]];
            $parts = $this->share($cells, $least($explained)->dividedBy($money));
            foreach ($cells as $i) {
                $this->touched[$this->cells[$i]->channel->value] = true;
            }

            return [new Reason(StoryReasonKind::DISH_QUANTITY, self::money(self::sum($parts)), name: $first->dishName, quantity: self::amount($now), baseQuantity: self::amount($base), unit: $first->unit, parts: $parts)];
        }

        $traffic = $this->traffic[$channel];
        $orders = fn (array $parts) => new Reason(StoryReasonKind::CHANNEL_ORDERS, self::money(self::sum($parts)), channel: StoryChannel::from($channel), count: $traffic->orders, baseCount: $traffic->baseOrders, parts: $parts);
        $bill = fn (array $parts) => new Reason(StoryReasonKind::AVERAGE_BILL, self::money(self::sum($parts)), channel: StoryChannel::from($channel), count: $traffic->orders,
            price: self::money($traffic->average() ?? BigRational::zero())->toString(), basePrice: self::money($traffic->baseAverage() ?? BigRational::zero())->toString(), parts: $parts);
        if ($takes === 'both') {
            $this->told["orders{$key}"] = $this->told["bill{$key}"] = true;
            $share = ($this->ordersBring($channel) ?? $money)->dividedBy($money);
            $first = $this->share($cells, $share);

            return [$orders($first), $bill($this->share($cells, null))];
        }
        $this->told["both{$key}"] = true;
        $explained = $takes === 'orders' ? $this->ordersBring($channel) : $this->billBrings($channel, $money->getSign());
        $parts = $this->share($cells, $least($explained ?? $money)->dividedBy($money));
        $this->touched[$channel] = true;

        return [$takes === 'orders' ? $orders($parts) : $bill($parts)];
    }

    /**
     * Takes this share of what is left of each cell (null: all of it).
     *
     * @param  non-empty-list<int>  $cells
     * @return array<int, BigRational> by cell
     */
    private function share(array $cells, ?BigRational $share): array
    {
        $parts = [];
        foreach ($cells as $i) {
            $parts[$i] = $share === null ? $this->money[$i] : $this->money[$i]->multipliedBy($share)->simplified();
            $this->money[$i] = $this->money[$i]->minus($parts[$i])->simplified();
            $this->count[$i] = $share === null ? BigRational::zero() : $this->count[$i]->multipliedBy(BigRational::one()->minus($share))->simplified();
        }

        return $parts;
    }

    /**
     * The channel's dishes that bring something: more orders do not explain a loss.
     *
     * @return list<int>
     */
    private function cellsOf(string $channel): array
    {
        return array_keys(array_filter(array_diff_key($this->cells, $this->losing), fn (Cell $cell) => $cell->channel->value === $channel));
    }

    /**
     * How much of a dish was sold on both days, in all its variants and channels.
     *
     * @return array{0: BigRational, 1: BigRational} the day, the base day
     */
    private function soldOf(string $dish): array
    {
        $cells = array_filter($this->cells, fn (Cell $cell) => $cell->dish === $dish);

        return [self::sum(array_map(fn (Cell $cell) => $cell->now->quantity, $cells)), self::sum(array_map(fn (Cell $cell) => $cell->base->quantity, $cells))];
    }

    /**
     * The dish's name, with the variant's when the cells are of one of several.
     *
     * @param  non-empty-list<int>  $cells
     */
    private function nameOf(array $cells): string
    {
        $first = $this->cells[$cells[0]];
        $variants = array_unique(array_map(fn (int $i) => $this->cells[$i]->variant, $cells));
        $all = array_unique(array_map(fn (Cell $cell) => $cell->variant, array_filter($this->cells, fn (Cell $cell) => $cell->dish === $first->dish)));

        return count($variants) === 1 && count($all) > 1 && $first->variantName !== '' && $first->variantName !== $first->dishName
            ? "{$first->dishName} ({$first->variantName})" : $first->dishName;
    }

    /**
     * @return list<Reason>
     */
    private function discounts(): array
    {
        $now = self::sum(array_map(fn (Cell $cell) => $cell->now->discount, $this->cells));
        $base = self::sum(array_map(fn (Cell $cell) => $cell->base->discount, $this->cells));

        return $now->isEqualTo($base) ? [] : [new Reason(StoryReasonKind::DISCOUNT, self::money($base->minus($now)), price: self::money($now)->toString(), basePrice: self::money($base)->toString())];
    }

    /**
     * @return list<Reason>
     */
    private function additions(): array
    {
        $now = self::sum(array_map(fn (Cell $cell) => $cell->now->additions, $this->cells));
        $base = self::sum(array_map(fn (Cell $cell) => $cell->base->additions, $this->cells));

        return $now->isEqualTo($base) ? [] : [new Reason(StoryReasonKind::ADDITIONS, self::money($now->minus($base)), price: self::money($now)->toString(), basePrice: self::money($base)->toString())];
    }

    /**
     * The changed menu prices: the step on what was sold since, and no more than the dish really brought more (or less) each.
     *
     * @return list<Reason>
     */
    private function prices(): array
    {
        $groups = [];
        foreach ($this->cells as $i => $cell) {
            if ($cell->repricing === null) {
                continue;
            }
            $step = $cell->repricing->effect();
            $effect = self::effects($cell)['price'];
            if (!$step->isZero() && $effect->getSign() === $step->getSign()) {
                $groups["{$cell->variant}|{$cell->repricing->before}|{$cell->repricing->now}"][$i] = $effect->abs()->isLessThan($step->abs()) ? $effect : $step;
            }
        }
        $reasons = [];
        foreach ($groups as $effects) {
            $cells = array_keys($effects);
            $repricing = $this->cells[$cells[0]]->repricing;
            $sold = self::sum(array_map(fn (int $i) => $this->cells[$i]->repricing->sold ?? BigRational::zero(), $cells));
            $reasons[] = new Reason(StoryReasonKind::MENU_PRICE, self::money(self::sum($effects)), name: $this->nameOf($cells), quantity: self::amount($sold), unit: $this->cells[$cells[0]]->unit,
                price: $repricing?->now, basePrice: $repricing?->before);
        }

        return $reasons;
    }

    /**
     * The cost effects of the dishes themselves: by ingredient where the ledger proves the price changed, the rest in one
     * reason of the dishes' cost (a changed recipe, an ingredient too small to name, what is not proven).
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
            if (!$cell->now->sold() || !$cell->base->sold()) {
                continue;
            }
            foreach ($cell->ingredients as $use) {
                if (!$use->onBothDays()) {
                    continue;
                }
                $sums = $ingredients[$use->ingredientId] ?? array_fill_keys(['effect', 'used', 'spent', 'baseUsed', 'baseSpent'], BigRational::zero());
                foreach (['effect' => $use->effect(self::turned($cell)), 'used' => $use->used, 'spent' => $use->spent, 'baseUsed' => $use->baseUsed, 'baseSpent' => $use->baseSpent] as $key => $value) {
                    $sums[$key] = $sums[$key]->plus($value)->simplified();
                }
                $ingredients[$use->ingredientId] = $sums;
            }
        }
        ksort($ingredients);

        $reasons = [];
        foreach ($ingredients as $id => $sums) {
            [$price, $basePrice] = [$sums['spent']->dividedBy($sums['used']), $sums['baseSpent']->dividedBy($sums['baseUsed'])];
            // The two prices beside it on all that was used: of dishes that used it at different prices there may be more
            $step = $basePrice->minus($price)->multipliedBy($sums['used'])->simplified();
            $effect = $step->abs()->isLessThan($sums['effect']->abs()) ? $step : $sums['effect'];
            $amount = self::money($effect);
            if (!$this->large($amount) || $step->getSign() !== $sums['effect']->getSign()) {
                continue;
            }
            $rest = $rest->minus($effect)->simplified();
            $reasons[] = new Reason(StoryReasonKind::INGREDIENT_PRICE, $amount, ingredientId: $id, quantity: self::amount($sums['used']), price: self::money($price)->toString(), basePrice: self::money($basePrice)->toString());
        }
        if (!$rest->isZero()) {
            $reasons[] = new Reason(StoryReasonKind::DISH_COST, self::money($rest));
        }

        return $reasons;
    }

    /**
     * The reasons worth a row, the largest first; a dish sold below its cost before them.
     *
     * @param  list<Reason>  $reasons
     * @return list<Reason>
     */
    private function shown(array $reasons): array
    {
        $reasons = array_values(array_filter($reasons, fn (Reason $reason) => $this->large($reason->amount)));
        // usort is stable and the reasons come in a fixed order, so equal amounts keep it
        $loss = fn (Reason $reason) => $reason->kind === StoryReasonKind::SOLD_AT_LOSS ? 0 : 1;
        usort($reasons, fn (Reason $a, Reason $b) => $loss($a) <=> $loss($b) ?: $b->amount->abs()->compareTo($a->amount->abs()));

        return $reasons;
    }

    private function large(Money $amount): bool
    {
        return $amount->abs()->isGreaterThanOrEqualTo(self::MIN_AMOUNT)
            && $amount->abs()->times(100)->isGreaterThanOrEqualTo($this->difference->abs()->times(self::MIN_PERCENT));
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
