<?php

namespace App\Domain\Pos\Reports\DayStory;

use App\Domain\Pos\Costing\CostBooks;
use App\Domain\Pos\Costing\CostCalculator;
use App\Domain\Pos\Costing\CostHistory;
use App\Domain\Pos\Costing\RecipeData;
use App\Domain\Pos\Stock\Consumption;
use Brick\Math\BigDecimal;
use Brick\Math\BigRational;
use Carbon\CarbonImmutable;

/**
 * Whose cost was worked out by another card on one of two days than on the other: a recipe written, corrected or removed (the
 * dish's, its variant's, of something prepared in it, of an addition), another yield or loss, another share of the qozon. Such
 * a cost differs because of what somebody typed, not because of what the day sold or paid: DayStory compares it with nothing.
 *
 * The recipes keep their versions, so a card is read at the first and the last sale of each day (Consumption: how much of every
 * raw ingredient one unit takes, no price in it). The settings of a card without a history (a variant's batch_consumption, an
 * ingredient's unit) show as a cost that is recorded otherwise than the book works it out for that very moment. Reads only.
 */
final class CostCards
{
    private const DISH = 'dish';

    private const ADDITION = 'addition';

    /** @var array<int, array{sales: DaySales, moments: array{0: int, 1: int}}> the day and the base day */
    private array $sides = [];

    /** @var array<int, array<string, array{parts: array<int, BigDecimal>, additions: list<int>}>> by side: DaySales::made(), read when it is asked for */
    private array $made = [];

    /** @var array<string, string> what a card takes at a moment */
    private array $amounts = [];

    private function __construct(private readonly CostHistory $history) {}

    /**
     * @return array{dishes: array<string, true>, additions: array<string, true>} by DaySales::variantKey(): the variants whose own cost, and those whose additions' cost, cannot be compared
     */
    public static function changed(CostBooks $books, int $storeId, DaySales $day, DaySales $base): array
    {
        [$now, $before] = [self::moments($day->rows), self::moments($base->rows)];
        if ($now === null || $before === null) {
            return ['dishes' => [], 'additions' => []];
        }
        $cards = new self($books->history($storeId, CarbonImmutable::createFromTimestampUTC(min($before[0], $now[0])), CarbonImmutable::createFromTimestampUTC(max($before[1], $now[1]))));
        $cards->sides = [['sales' => $day, 'moments' => $now], ['sales' => $base, 'moments' => $before]];

        return $cards->find();
    }

    /**
     * @return array{dishes: array<string, true>, additions: array<string, true>}
     */
    private function find(): array
    {
        $changed = ['dishes' => [], 'additions' => []];
        $rows = array_map(function (array $side) {
            $rows = [];
            foreach ($side['sales']->rows as $row) {
                if ($row['costed_from'] !== null) {
                    $rows[$row['key']][$row['branch_id']][] = $row;
                }
            }

            return $rows;
        }, $this->sides);
        $same = $this->sameRecipes();
        foreach (array_intersect_key(...$rows) as $key => $branches) {
            $key = (string) $key;
            foreach (array_intersect_key($branches, $rows[1][$key]) as $branchId => $of) {
                if (!isset($changed['dishes'][$key]) && $this->retyped($key, $branchId, $of, $rows[1][$key][$branchId])) {
                    $changed['dishes'][$key] = true;
                }
            }
            if ($same) {
                continue;
            }
            $moments = [];
            $dishes = [];
            $additions = [];
            foreach ($this->sides as $i => $side) {
                $moments[$i] = self::moments(array_merge(...array_values($rows[$i][$key]))) ?? $side['moments'];
                foreach ($rows[$i][$key] as $branchId => $of) {
                    $made = $this->made($i, $branchId, $key);
                    $dishes += $made['parts'];
                    $additions += array_flip($made['additions']);
                    // A daily set may be costed by a recipe of its own instead of its parts
                    if ($of[0]['variant_id'] !== null) {
                        $dishes[$of[0]['variant_id']] = true;
                    }
                }
            }
            foreach (array_keys($dishes) as $id) {
                if ($this->differs(self::DISH, $id, $moments)) {
                    $changed['dishes'][$key] = true;
                }
            }
            foreach (array_keys($additions) as $id) {
                if ($this->differs(self::ADDITION, $id, $moments)) {
                    $changed['additions'][$key] = true;
                }
            }
        }

        return $changed;
    }

    /** Whether the very same versions were in force at the first and the last sale of both days: then nothing was typed. */
    private function sameRecipes(): bool
    {
        $versions = [];
        foreach (array_merge(...array_column($this->sides, 'moments')) as $at) {
            $ids = array_map(fn (RecipeData $recipe) => $recipe->id, $this->history->at(CarbonImmutable::createFromTimestampUTC($at))->recipes());
            sort($ids);
            $versions[] = implode(',', $ids);
        }

        return count(array_unique($versions)) === 1;
    }

    /**
     * @return array{parts: array<int, BigDecimal>, additions: list<int>}
     */
    private function made(int $side, int $branchId, string $key): array
    {
        $this->made[$side] ??= $this->sides[$side]['sales']->made();

        return $this->made[$side]["{$branchId}|{$key}"] ?? ['parts' => [], 'additions' => []];
    }

    /**
     * Whether the card took other amounts on one of the days (first asked of the days as a whole: most cards never change).
     *
     * @param  array<int, array{0: int, 1: int}>  $moments  of the variant, by side
     */
    private function differs(string $what, int $id, array $moments): bool
    {
        $takes = fn (array $of) => array_unique(array_merge(...array_map(fn (array $at) => [$this->takes($what, $id, $at[0]), $this->takes($what, $id, $at[1])], $of)));

        return count($takes(array_column($this->sides, 'moments'))) > 1 && count($takes($moments)) > 1;
    }

    private function takes(string $what, int $id, int $at): string
    {
        return $this->amounts["{$at}|{$what}|{$id}"] ??= (function () use ($what, $id, $at) {
            $consumption = new Consumption($this->history->at(CarbonImmutable::createFromTimestampUTC($at)));
            $takes = $what === self::DISH ? $consumption->variant($id) : $consumption->modifier($id);
            if ($takes === null) {
                return 'no recipe';
            }
            $takes = array_filter($takes, fn (BigRational $amount) => !$amount->isZero());
            ksort($takes);

            return implode('|', array_map(fn (int $ingredientId, BigRational $amount) => "{$ingredientId}: {$amount->simplified()}", array_keys($takes), $takes));
        })();
    }

    /**
     * Whether the branch's cost of the dish moved between the days, and on one of them it is not what the book gives for that day.
     *
     * @param  list<array<string, mixed>>  $day  DaySales::$rows of the branch and the variant
     * @param  list<array<string, mixed>>  $base
     */
    private function retyped(string $key, int $branchId, array $day, array $base): bool
    {
        $cost = [];
        $quantity = [];
        foreach ([$day, $base] as $i => $rows) {
            $sum = fn (string $name) => array_reduce($rows, fn (BigDecimal $sum, array $row) => $sum->plus($row['sums'][$name]), BigDecimal::zero());
            [$cost[$i], $quantity[$i]] = [$sum('cost')->minus($sum('additions_cost')), $sum('costed_quantity')];
            if (!$quantity[$i]->isPositive()) {
                return false;
            }
        }
        $near = fn (BigDecimal $cost, BigRational $other) => $other->minus($cost)->abs()->isLessThanOrEqualTo($cost->abs()->toBigRational()->dividedBy(1000)->plus(1));
        if ($near($cost[0], $cost[1]->toBigRational()->multipliedBy($quantity[0])->dividedBy($quantity[1]))) {
            return false;
        }
        foreach ([$day, $base] as $i => $rows) {
            $moments = self::moments($rows) ?? $this->sides[$i]['moments'];
            $given = function (array $parts) use ($cost, $i, $near, $moments, $branchId): bool {
                [$first, $last] = array_map(fn (int $at) => $this->costs($parts, $branchId, $at), $moments);
                [$least, $most] = $first->isLessThan($last) ? [$first, $last] : [$last, $first];

                return $near($cost[$i], $least) || $near($cost[$i], $most) || ($most->isGreaterThan($cost[$i]) && $least->isLessThan($cost[$i]));
            };
            $own = $rows[0]['variant_id'];
            // Not by its own recipe: a combo or a daily set, by what is in it
            if (($own === null || !$given([$own => $quantity[$i]])) && !$given($this->made($i, $branchId, $key)['parts'])) {
                return true;
            }
        }

        return false;
    }

    /**
     * What the book gives for that many of the variants at the moment.
     *
     * @param  array<int, BigDecimal>  $parts  by variant id
     */
    private function costs(array $parts, int $branchId, int $at): BigRational
    {
        $calculator = new CostCalculator($this->history->at(CarbonImmutable::createFromTimestampUTC($at), $branchId > 0 ? $branchId : null));

        return array_reduce(array_keys($parts), fn (BigRational $sum, int $id) => $sum->plus(($calculator->variant($id)->exact() ?? BigRational::zero())->multipliedBy($parts[$id]))->simplified(), BigRational::zero());
    }

    /**
     * The first and the last sale with a known cost.
     *
     * @param  list<array<string, mixed>>  $rows  DaySales::$rows
     * @return array{0: int, 1: int}|null
     */
    private static function moments(array $rows): ?array
    {
        $from = array_filter(array_column($rows, 'costed_from'), fn (?int $at) => $at !== null);
        $to = array_filter(array_column($rows, 'costed_to'), fn (?int $at) => $at !== null);

        return $from === [] || $to === [] ? null : [min($from), max($to)];
    }
}
