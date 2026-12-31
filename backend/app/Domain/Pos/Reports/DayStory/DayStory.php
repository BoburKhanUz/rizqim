<?php

namespace App\Domain\Pos\Reports\DayStory;

use App\Domain\Pos\Costing\CostBooks;
use App\Domain\Pos\Costing\Reports\ProfitGroupBy;
use App\Domain\Pos\Costing\Reports\ProfitReport;
use App\Domain\Pos\Hall\BusinessCalendar;
use App\Domain\Pos\Reports\DayReport;
use App\Domain\Pos\Setup\PosSettings;
use App\Enums\OrderChannel;
use App\Models\Branch;
use App\Models\Ingredient;
use App\Models\Store;
use App\Support\Money;
use App\Support\StoreTimezone;
use Brick\Math\BigDecimal;
use Brick\Math\BigRational;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * "Kechagi kun": why a business day earned more or less than the same weekday a week before, in exact so'm. A week that was a
 * holiday (of every branch that sold), sold nothing, sold next to nothing (under USUAL_PERCENT of the median of the four) or has an open shift is no day to
 * compare with: then two, three or four weeks before.
 *
 * Mode `profit`: the figure is ProfitReport's `profit_after_discount`, the same number to the tiyin; only for a caller who may
 * see costs, and only when the day and the other one cover at least config('reports.daily.profit_min_coverage_percent') of
 * their sales. A cost that is worked out by another card on one of the days (a recipe written, corrected or missing: CostCards)
 * would make a difference nobody earned: such dishes, and such additions, are compared with nothing (`compared_value` and
 * `base_value` are without them). They must be few enough for the rest to be that share of both days' sales, and their takings
 * may differ by LEFT_OUT_PERCENT of the base day's at most. Otherwise mode `revenue`: ProfitReport's revenue less its discounts (the dishes' takings: no
 * service charge, delivery or packaging), and nothing in the answer tells of costs or profit. So the same sales at the same
 * prices and purchase prices are the same day, whatever was typed into the cards.
 *
 * Only a finished day is explained: none of its shifts is open, and either one was closed or the day itself is over. The sum
 * is Difference; the sales are DaySales (ProfitReport's own lines); a dish that went off sale is OffSale. Reads only.
 */
final class DayStory
{
    /** The weeks looked back for a day to compare with */
    private const WEEKS = [1, 2, 3, 4];

    /** A day that sold less than this share of the median of these weeks was no ordinary one */
    private const USUAL_PERCENT = 30;

    /** The takings left out of the comparison may have moved by this share of the base day's; more, and profit is not compared */
    private const LEFT_OUT_PERCENT = 5;

    /** One reason: which facts it has depends on `kind` (StoryReasonKind); the others are null */
    public const REASON = 'array{kind: \App\Domain\Pos\Reports\DayStory\StoryReasonKind, amount: string, name: string|null, branch: string|null, channel: \App\Domain\Pos\Reports\DayStory\StoryChannel|null, at: string|null, quantity: string|null, base_quantity: string|null, unit: \App\Enums\MenuUnit|null, count: int|null, base_count: int|null, price: string|null, base_price: string|null}';

    public const SHAPE = 'array{date: string, state: \App\Domain\Pos\Reports\DayStory\StoryState, holiday: bool, mode: \App\Domain\Pos\Reports\DayStory\StoryMode, value: string|null, coverage_percent: string|null, compared_value: string|null, refunded: string|null, base_date: string|null, base_value: string|null, difference: string|null, direction: \App\Domain\Pos\Reports\DayStory\StoryDirection, reasons: list<' . self::REASON . '>, other: string|null}';

    public function __construct(
        private readonly DayReport $days,
        private readonly ProfitReport $profit,
        private readonly BusinessCalendar $calendar,
        private readonly CostBooks $books,
    ) {}

    /**
     * @param  list<Branch>  $branches  the store's own
     * @param  bool  $wholeStore  every branch, and the online orders without one
     * @param  bool  $money  the caller may see costs (StockView::seesMoney)
     * @return array<string, mixed> SHAPE
     */
    public function build(Store $store, array $branches, bool $wholeStore, string $date, bool $money): array
    {
        $day = DaySales::of($this->days, $store, $branches, $wholeStore, $date);
        $state = $this->unfinished($store, $branches, $day);
        $answer = fn (StoryState $state, array $known = []) => array_replace([
            'date' => $date, 'state' => $state->value, 'holiday' => $this->holiday($branches, $date, $day), 'mode' => StoryMode::REVENUE->value, 'value' => null, 'coverage_percent' => null,
            'compared_value' => null, 'refunded' => null, 'base_date' => null, 'base_value' => null, 'difference' => null, 'direction' => StoryDirection::NONE->value, 'reasons' => [], 'other' => null,
        ], $known);
        if ($state !== null) {
            return $answer($state);
        }

        $totals = $this->totals($store, $branches, $wholeStore, $date);
        $sold = $day->sales()->sold();
        $base = $sold ? $this->base($store, $branches, $wholeStore, $date) : null;
        $figure = fn (StoryMode $mode) => [
            'mode' => $mode->value, 'value' => $totals[$mode->value]->toString(), 'coverage_percent' => $mode === StoryMode::PROFIT ? $totals['coverage'] : null,
            'refunded' => $totals['refunded']->isPositive() ? $totals['refunded']->toString() : null,
        ];
        if (!$base instanceof DaySales) {
            return $answer($sold ? ($base === null ? StoryState::NO_BASE : StoryState::BASE_OPEN) : StoryState::NO_SALES,
                $figure($money && $totals['covered'] ? StoryMode::PROFIT : StoryMode::REVENUE) + ['base_date' => $base]);
        }

        $baseTotals = $this->totals($store, $branches, $wholeStore, $base->date);
        $known = $money && $totals['covered'] && $baseTotals['covered'] ? self::knownOnBoth($day, $base, CostCards::changed($this->books, (int) $store->id, $day, $base)) : null;
        $mode = $known !== null ? StoryMode::PROFIT : StoryMode::REVENUE;
        [$value, $baseValue] = [$totals[$mode->value], $baseTotals[$mode->value]];
        $products = $this->products((int) $store->id, $day, $base);
        $cells = self::cells($day, $base, $mode, $products, $known['unknown'] ?? [], $known['additions'] ?? []);
        if ($known !== null && $known['partial']) {
            [$value, $baseValue] = [self::net($cells, fn (Cell $cell) => $cell->now), self::net($cells, fn (Cell $cell) => $cell->base)];
        }
        $explained = Difference::almostSame($value->minus($baseValue), $baseValue)
            ? Difference::explain($value, $baseValue, [])
            : $this->explain($store, $branches, $day, $base, $mode, $value, $baseValue, $cells, $products);

        return $answer(StoryState::COMPARED, [
            ...$figure($mode),
            'compared_value' => $known !== null && $known['partial'] ? $value->toString() : null,
            'base_date' => $base->date,
            'base_value' => $baseValue->toString(),
            'difference' => $explained->difference->toString(),
            'direction' => $explained->direction->value,
            'reasons' => $this->reasons($store, count($day->branchesSold() + $base->branchesSold()) > 1 ? self::namesOf($branches) : [], $explained->reasons),
            'other' => $explained->other->toString(),
        ]);
    }

    /**
     * @param  array<int, string>  $places  the branches' names by id; empty: only one sold anything, it needs no name
     * @param  list<Reason>  $reasons
     * @return list<array<string, mixed>> REASON
     */
    private function reasons(Store $store, array $places, array $reasons): array
    {
        $names = Ingredient::query()->where('store_id', $store->id)
            ->whereIn('id', array_filter(array_map(fn (Reason $reason) => $reason->ingredientId, $reasons)))->get(['id', 'name', 'base_unit'])->keyBy('id');
        $zone = StoreTimezone::of($store);

        return array_map(fn (Reason $reason) => [
            'kind' => $reason->kind->value,
            'amount' => $reason->amount->toString(),
            'name' => $reason->ingredientId !== null ? (string) ($names->get($reason->ingredientId)->name ?? '') : $reason->name,
            'branch' => $reason->branch !== null ? $places[$reason->branch] ?? null : null,
            'channel' => $reason->channel?->value,
            'at' => $reason->at !== null ? CarbonImmutable::createFromTimestamp($reason->at, $zone)->format('H:i') : null,
            'quantity' => $reason->quantity,
            'base_quantity' => $reason->baseQuantity,
            'unit' => $reason->ingredientId !== null ? $names->get($reason->ingredientId)?->base_unit?->value : $reason->unit,
            'count' => $reason->count,
            'base_count' => $reason->baseCount,
            'price' => $reason->price,
            'base_price' => $reason->basePrice,
        ], $reasons);
    }

    /**
     * @param  list<Branch>  $branches
     * @return array<int, string> by id
     */
    private static function namesOf(array $branches): array
    {
        return array_column(array_map(fn (Branch $branch) => ['id' => (int) $branch->id, 'name' => (string) $branch->name], $branches), 'name', 'id');
    }

    /**
     * Why the day is not explained yet; null: it is over.
     *
     * @param  list<Branch>  $branches
     */
    private function unfinished(Store $store, array $branches, DaySales $day): ?StoryState
    {
        $today = PosSettings::businessDate(now(), StoreTimezone::of($store), PosSettings::timeOf(($branches[0] ?? null)?->getAttribute('business_day_starts_at')));

        return match (true) {
            $day->date > $today => StoryState::FUTURE,
            $day->openShift, $day->date === $today && !$day->closedShift => StoryState::OPEN,
            default => null,
        };
    }

    /**
     * Whether it was a holiday of every branch that sold something (of all of them when none did): one branch's holiday is no
     * other's.
     *
     * @param  list<Branch>  $branches
     */
    private function holiday(array $branches, string $date, DaySales $day): bool
    {
        $sold = $day->branchesSold();
        $open = array_filter($branches, fn (Branch $branch) => isset($sold[(int) $branch->id])) ?: $branches;

        return $open !== [] && array_filter($open, fn (Branch $branch) => !in_array($date, $this->calendar->holidays($branch), true)) === [];
    }

    /**
     * The nearest of the same weekdays before that is an ordinary finished day with sales. None: null, or the nearest date
     * whose shift is still open.
     *
     * @param  list<Branch>  $branches
     */
    private function base(Store $store, array $branches, bool $wholeStore, string $date): DaySales|string|null
    {
        $open = null;
        $days = [];
        $takings = [];
        foreach (self::WEEKS as $weeks) {
            $at = CarbonImmutable::parse($date, 'UTC')->subWeeks($weeks)->toDateString();
            $day = DaySales::of($this->days, $store, $branches, $wholeStore, $at);
            if ($day->openShift) {
                $open ??= $this->holiday($branches, $at, $day) ? null : $at;
            } elseif ($day->sales()->sold() && !$this->holiday($branches, $at, $day)) {
                $days[] = $day;
                $takings[] = $day->takings();
            }
        }
        usort($takings, fn (BigDecimal $a, BigDecimal $b) => $a->compareTo($b));
        $half = intdiv(count($takings), 2);
        foreach ($days as $day) {
            // Of an even number the median is between the two in the middle
            $median = $takings[$half]->plus($takings[count($takings) - 1 - $half])->toBigRational()->dividedBy(2);
            if ($day->takings()->toBigRational()->multipliedBy(100)->isGreaterThanOrEqualTo($median->multipliedBy(self::USUAL_PERCENT))) {
                return $day;
            }
        }

        return $open;
    }

    /**
     * ProfitReport's own figures of the day.
     *
     * @param  list<Branch>  $branches
     * @return array{profit: Money, revenue: Money, refunded: Money, covered: bool, coverage: string|null} `refunded`: given back on the day, taken off neither figure; `coverage`: the share of the sales whose cost is known; null: all of them
     */
    private function totals(Store $store, array $branches, bool $wholeStore, string $date): array
    {
        $sums = array_fill_keys(['profit_after_discount', 'revenue', 'costed_revenue', 'discount'], Money::zero());
        $refunded = Money::zero();
        foreach ($wholeStore ? [null] : $branches as $branch) {
            $report = $this->profit->build($store, $branch, $date, $date, ProfitGroupBy::DAY);
            foreach ($sums as $key => $sum) {
                $sums[$key] = $sum->plus($report['totals'][$key]);
            }
            $refunded = $refunded->plus($report['refunds']['amount']);
        }
        $coverage = ProfitReport::percent($sums['costed_revenue'], $sums['revenue']);

        return [
            'profit' => $sums['profit_after_discount'],
            'revenue' => $sums['revenue']->minus($sums['discount']),
            'refunded' => $refunded,
            'covered' => self::covered($coverage),
            'coverage' => self::notAll($coverage, $sums['costed_revenue']->equals($sums['revenue'])),
        ];
    }

    /** Whether so much of the sales has a cost that their profit may be shown as the day's (DailyProfitNote says so too). */
    public static function covered(?string $coveragePercent): bool
    {
        return $coveragePercent !== null && BigDecimal::of($coveragePercent)->isGreaterThanOrEqualTo(self::leastCovered());
    }

    /** The coverage to be said beside a profit: null when it is of all sales, and never "100 %" when it is not. */
    public static function notAll(?string $coveragePercent, bool $all): ?string
    {
        return $all ? null : ($coveragePercent === '100.0' ? '99.9' : $coveragePercent);
    }

    private static function leastCovered(): int
    {
        return max(0, min(100, (int) config('reports.daily.profit_min_coverage_percent', 50)));
    }

    /**
     * The variants whose profit can be compared: every sale of them has a cost, on both days, and by the same card (CostCards).
     * The same of their additions. Null: they are too little of the sales of one of the days to speak for it, or what is left
     * out sold for so much more or less that a profit without it would hide what happened.
     *
     * @param  array{dishes: array<string, true>, additions: array<string, true>}  $cards
     * @return array{unknown: array<string, true>, additions: array<string, true>, partial: bool}|null by DaySales::variantKey(). `unknown`: the other variants; `additions`: the others whose additions are left out; `partial`: the profit left out differs, so the two days' figures cannot be compared as they are
     */
    private static function knownOnBoth(DaySales $day, DaySales $base, array $cards): ?array
    {
        $unknown = $cards['dishes'];
        foreach ([...$day->rows, ...$base->rows] as ['key' => $key, 'sums' => $sums]) {
            if (!$sums['costed_quantity']->isEqualTo($sums['quantity']) || !$sums['costed_revenue']->isEqualTo($sums['revenue'])) {
                $unknown[$key] = true;
            }
        }
        $profit = [];
        $takings = [];
        foreach ([$day, $base] as $side => $sales) {
            $all = $left = $profit[$side] = $takings[$side] = BigDecimal::zero();
            foreach ($sales->rows as ['key' => $key, 'sums' => $sums]) {
                $all = $all->plus($sums['revenue']);
                if (isset($unknown[$key])) {
                    $left = $left->plus($sums['revenue']);
                    $takings[$side] = $takings[$side]->plus($sums['revenue'])->minus($sums['discount']);
                    $profit[$side] = $profit[$side]->plus($sums['costed_revenue'])->minus($sums['cost'])->minus($sums['costed_discount']);
                } elseif (isset($cards['additions'][$key])) {
                    $left = $left->plus($sums['additions']);
                    $takings[$side] = $takings[$side]->plus($sums['additions']);
                    $profit[$side] = $profit[$side]->plus($sums['additions'])->minus($sums['additions_cost']);
                }
            }
            if ($all->minus($left)->multipliedBy(100)->isLessThan($all->multipliedBy(self::leastCovered()))) {
                return null;
            }
        }
        if ($takings[0]->minus($takings[1])->abs()->multipliedBy(100)->isGreaterThan($base->takings()->abs()->multipliedBy(self::LEFT_OUT_PERCENT))) {
            return null;
        }

        return ['unknown' => $unknown, 'additions' => $cards['additions'], 'partial' => !$profit[0]->isEqualTo($profit[1])];
    }

    /**
     * @param  array<string, Cell>  $cells
     * @param  \Closure(Cell): Side  $side
     */
    private static function net(array $cells, \Closure $side): Money
    {
        $sum = array_reduce($cells, fn (BigRational $sum, Cell $cell) => $sum->plus($side($cell)->net())->simplified(), BigRational::zero());

        return Money::of($sum->toScale(Money::SCALE, RoundingMode::HalfUp));
    }

    /**
     * @param  list<Branch>  $branches
     * @param  array<string, Cell>  $cells
     * @param  array<int, int>  $products
     */
    private function explain(Store $store, array $branches, DaySales $day, DaySales $base, StoryMode $mode, Money $value, Money $baseValue, array $cells, array $products): Explained
    {
        $cells = $this->withStops($cells, OffSale::find((int) $store->id, $day, $base, $products), $base);
        $cells = $this->withMenuPrices($cells, (int) $store->id, $day, $base);
        if ($mode === StoryMode::PROFIT) {
            $cells = $this->withIngredients($cells, $day, $base);
        }
        $names = self::namesOf($branches);
        // Orders without a branch are no branch that was closed
        $alone = array_intersect_key($names, array_diff_key($day->branchesSold(), $base->branchesSold()) + array_diff_key($base->branchesSold(), $day->branchesSold()));

        return Difference::explain($value, $baseValue, array_values($cells), self::traffic($day, $base, $alone), $alone);
    }

    /**
     * @param  array<int, string>  $alone  the branches left out
     * @return array<string, ChannelTraffic> by StoryChannel value
     */
    private static function traffic(DaySales $day, DaySales $base, array $alone): array
    {
        $traffic = [];
        foreach (StoryChannel::cases() as $channel) {
            $orders = [];
            $takings = [];
            foreach ([$day, $base] as $side => $sales) {
                $orders[$side] = array_sum(array_map(fn (array $orders) => $orders[$channel->value] ?? 0, array_diff_key($sales->orders, $alone)));
                $takings[$side] = array_reduce($sales->rows, fn (BigDecimal $sum, array $row) => $row['channel'] === $channel && !isset($alone[$row['branch_id']]) ? $sum->plus($row['sums']['revenue']) : $sum, BigDecimal::zero());
            }
            $traffic[$channel->value] = new ChannelTraffic($orders[0], $orders[1], $takings[0], $takings[1]);
        }

        return $traffic;
    }

    /**
     * @param  array<int, int>  $products  product id by variant id
     * @param  array<string, true>  $unknown  the variants left out (knownOnBoth)
     * @param  array<string, true>  $bare  the variants whose additions are left out
     * @return array<string, Cell> by DaySales::key()
     */
    private static function cells(DaySales $day, DaySales $base, StoryMode $mode, array $products, array $unknown, array $bare): array
    {
        $heads = [];
        $sums = [];
        foreach (['base' => $base, 'now' => $day] as $side => $sales) {
            foreach ($sales->rows as $row) {
                if (isset($unknown[$row['key']])) {
                    continue;
                }
                $key = DaySales::key($row['branch_id'], $row['channel'], $row['key']);
                // The later day's name is the one kept
                $heads[$key] = $row;
                foreach ($row['sums'] as $name => $sum) {
                    $sums[$key][$side][$name] = ($sums[$key][$side][$name] ?? BigDecimal::zero())->plus($sum);
                }
            }
        }
        ksort($heads, SORT_STRING);

        $side = fn (?array $of, bool $additions) => match (true) {
            $of === null => new Side(),
            $mode === StoryMode::PROFIT => new Side($of['quantity'], $of['revenue']->minus($of['additions']), $of['cost']->minus($of['additions_cost']), $of['discount'], $additions ? $of['additions']->minus($of['additions_cost']) : 0),
            default => new Side($of['quantity'], $of['revenue']->minus($of['additions']), 0, $of['discount'], $of['additions']),
        };
        $cells = [];
        foreach ($heads as $key => $row) {
            $dish = isset($products[$row['variant_id'] ?? 0]) ? 'p' . $products[$row['variant_id']] : 'n' . $row['name'];
            $cells[(string) $key] = new Cell(
                $row['channel'],
                $dish . '|' . $row['unit'],
                $row['name'],
                $row['key'],
                $row['variant_name'],
                $row['unit'] !== '' ? $row['unit'] : null,
                $side($sums[$key]['now'] ?? null, !isset($bare[$row['key']])),
                $side($sums[$key]['base'] ?? null, !isset($bare[$row['key']])),
                $row['branch_id'],
            );
        }

        return $cells;
    }

    /**
     * The product of every variant sold on the two days (deleted ones too).
     *
     * @return array<int, int> by variant id
     */
    private function products(int $storeId, DaySales $day, DaySales $base): array
    {
        $ids = array_values(array_unique(array_filter(array_column([...$day->rows, ...$base->rows], 'variant_id'))));

        return DB::table('product_variants as v')->join('products as p', 'p.id', '=', 'v.product_id')->where('p.store_id', $storeId)->whereIn('v.id', $ids)
            ->pluck('v.product_id', 'v.id')->map(fn ($id) => (int) $id)->all();
    }

    /**
     * @param  array<string, Cell>  $cells
     * @param  array<string, array{at: int|null, ran_out: bool, variant_id: int, base_after: int}>  $stops  OffSale::find()
     * @return array<string, Cell>
     */
    private function withStops(array $cells, array $stops, DaySales $base): array
    {
        $times = $base->times(array_values(array_unique(array_column($stops, 'variant_id'))));
        foreach ($cells as $key => $cell) {
            $stop = $stops["{$cell->branch}|{$cell->variant}"] ?? null;
            if ($stop !== null) {
                $cells[$key] = $cell->with(stop: new DishStop($stop['at'], $stop['ran_out'], self::soldAfter($times[$key] ?? [], $stop['base_after'])));
            }
        }

        return $cells;
    }

    /**
     * @param  array<int, BigDecimal>  $times  quantities by unix time
     */
    private static function soldAfter(array $times, int $after): BigDecimal
    {
        return array_reduce(array_filter($times, fn (int $at) => $at > $after, ARRAY_FILTER_USE_KEY), fn (BigDecimal $sum, BigDecimal $quantity) => $sum->plus($quantity), BigDecimal::zero());
    }

    /**
     * The changed menu prices beside their cells, with what was sold since the change (menu_price_history knows the till's
     * channels only: an online price is never said to have changed).
     *
     * @param  array<string, Cell>  $cells
     * @return array<string, Cell>
     */
    private function withMenuPrices(array $cells, int $storeId, DaySales $day, DaySales $base): array
    {
        $channels = [StoryChannel::HALL->value => OrderChannel::POS_HALL->value, StoryChannel::TAKEAWAY->value => OrderChannel::POS_TAKEAWAY->value];
        $variants = array_filter(array_column([...$day->rows, ...$base->rows], 'variant_id', 'key'));
        $prices = [];
        foreach (['base' => $base, 'now' => $day] as $side => $sales) {
            $end = max([0, ...array_map(fn (array $row) => $sales->bounds($row['branch_id'])[1], $sales->rows)]);
            $rows = DB::table('menu_price_history')->selectRaw('distinct on (product_variant_id, channel) product_variant_id, channel, price, extract(epoch from effective_from)::bigint as since')
                ->where('store_id', $storeId)->whereIn('product_variant_id', array_values(array_unique($variants)))->whereIn('channel', array_values($channels))
                ->where('effective_from', '<', CarbonImmutable::createFromTimestampUTC($end)->format('Y-m-d H:i:s'))
                ->orderBy('product_variant_id')->orderBy('channel')->orderByDesc('effective_from')->orderByDesc('id')->get();
            foreach ($rows as $row) {
                $prices["{$row->product_variant_id}|{$row->channel}"][$side] = ['price' => (string) $row->price, 'since' => (int) $row->since];
            }
        }
        $changed = array_filter($prices, fn (array $price) => isset($price['base'], $price['now']) && !Money::of($price['base']['price'])->equals($price['now']['price']));
        $times = $day->times(array_values(array_unique(array_map(fn (string $key) => (int) $key, array_keys($changed)))));
        foreach ($cells as $key => $cell) {
            $price = $changed[($variants[$cell->variant] ?? 0) . '|' . ($channels[$cell->channel->value] ?? '')] ?? null;
            if ($price !== null) {
                // The second it was changed counts as after it, as everywhere
                $cells[$key] = $cell->with(repricing: new Repricing($price['base']['price'], $price['now']['price'], self::soldAfter($times[$key] ?? [], $price['now']['since'] - 1)));
            }
        }

        return $cells;
    }

    /**
     * What the cells were made of, where the stock ledger proves it: the ingredients their lines took, at the price they had
     * then, add up to the cost these lines were recorded with, on both days. Read only when the dishes' cost moved enough to be
     * a reason at all.
     *
     * @param  array<string, Cell>  $cells
     * @return array<string, Cell>
     */
    private function withIngredients(array $cells, DaySales $day, DaySales $base): array
    {
        $moved = array_filter($cells, fn (Cell $cell) => !Difference::effects($cell)['cost']->isZero());
        $most = array_sum(array_map(fn (Cell $cell) => abs(Difference::effects($cell)['cost']->toFloat()), $moved));
        if ($most < Difference::MIN_AMOUNT) {
            return $cells;
        }
        $used = ['now' => $day->ingredients(), 'base' => $base->ingredients()];
        $cost = [];
        foreach (['now' => $day, 'base' => $base] as $side => $sales) {
            foreach ($sales->rows as $row) {
                $key = DaySales::key($row['branch_id'], $row['channel'], $row['key']);
                $cost[$side][$key] = ($cost[$side][$key] ?? BigDecimal::zero())->plus($row['sums']['plain_cost']);
            }
        }
        foreach ($moved as $key => $cell) {
            [$now, $before] = [$used['now'][$key] ?? [], $used['base'][$key] ?? []];
            if (!self::proves($now, $cost['now'][$key] ?? BigDecimal::zero()) || !self::proves($before, $cost['base'][$key] ?? BigDecimal::zero())) {
                continue;
            }
            $uses = [];
            foreach (array_intersect_key($now, $before) as $ingredientId => $use) {
                $uses[] = new IngredientUse($ingredientId, $use['used'], $use['spent'], $before[$ingredientId]['used'], $before[$ingredientId]['spent']);
            }
            $cells[$key] = $cell->with(ingredients: $uses);
        }

        return $cells;
    }

    /**
     * The ledger holds each ingredient to six decimals and its price to four, the cost is in tiyin: they may differ by 0.1%
     * and a so'm.
     *
     * @param  array<int, array{used: BigDecimal, spent: BigDecimal}>  $ingredients
     */
    private static function proves(array $ingredients, BigDecimal $cost): bool
    {
        $spent = array_reduce($ingredients, fn (BigDecimal $sum, array $use) => $sum->plus($use['spent']), BigDecimal::zero());

        return $ingredients !== [] && $cost->minus($spent)->abs()->toBigRational()->isLessThanOrEqualTo($cost->abs()->toBigRational()->dividedBy(1000)->plus(1));
    }
}
