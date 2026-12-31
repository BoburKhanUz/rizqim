<?php

namespace App\Domain\Pos\Reports\DayStory;

use App\Domain\Pos\Costing\Reports\ProfitGroupBy;
use App\Domain\Pos\Costing\Reports\ProfitReport;
use App\Domain\Pos\Reports\DayReport;
use App\Domain\Pos\Setup\PosSettings;
use App\Enums\OrderChannel;
use App\Models\Branch;
use App\Models\Ingredient;
use App\Models\Store;
use App\Support\Money;
use App\Support\StoreTimezone;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * "Kechagi kun": why a business day earned more or less than the same weekday a week before (or, when nothing was sold then,
 * two, three or four weeks before), in exact so'm.
 *
 * Mode `profit`: the figure is ProfitReport's `profit_after_discount`, the same number to the tiyin; only for a caller who may
 * see costs, and only when both days cover at least config('reports.daily.profit_min_coverage_percent') of their sales.
 * Otherwise mode `revenue`: ProfitReport's revenue less its discounts (the dishes' takings: no service charge, delivery or
 * packaging), and nothing in the answer tells of costs or profit.
 *
 * Only a finished day is explained: none of its shifts is open, and either one was closed or the day itself is over. The sum
 * is Difference; the sales are DaySales (ProfitReport's own lines); a dish that ran out is OffSale. Reads only.
 */
final class DayStory
{
    /** The weeks looked back for a day to compare with */
    private const WEEKS = [1, 2, 3, 4];

    /** One reason: which facts it has depends on `kind` (StoryReasonKind); the others are null */
    public const REASON = 'array{kind: \App\Domain\Pos\Reports\DayStory\StoryReasonKind, amount: string, name: string|null, channel: \App\Domain\Pos\Reports\DayStory\StoryChannel|null, at: string|null, quantity: string|null, base_quantity: string|null, unit: \App\Enums\MenuUnit|null, count: int|null, base_count: int|null, price: string|null, base_price: string|null}';

    public const SHAPE = 'array{date: string, finished: bool, has_sales: bool, mode: \App\Domain\Pos\Reports\DayStory\StoryMode, value: string|null, base_date: string|null, base_value: string|null, difference: string|null, direction: \App\Domain\Pos\Reports\DayStory\StoryDirection, reasons: list<' . self::REASON . '>, other: string|null}';

    public function __construct(
        private readonly DayReport $days,
        private readonly ProfitReport $profit,
    ) {}

    /**
     * @param  list<Branch>  $branches  the store's own
     * @param  bool  $wholeStore  every branch, and the online orders without one
     * @param  bool  $money  the caller may see costs (StockView::seesMoney)
     * @return array<string, mixed> SHAPE
     */
    public function build(Store $store, array $branches, bool $wholeStore, string $date, bool $money): array
    {
        $answer = [
            'date' => $date, 'finished' => false, 'has_sales' => false, 'mode' => StoryMode::REVENUE->value, 'value' => null,
            'base_date' => null, 'base_value' => null, 'difference' => null, 'direction' => StoryDirection::NONE->value, 'reasons' => [], 'other' => null,
        ];
        $day = DaySales::of($this->days, $store, $branches, $wholeStore, $date);
        if (!$this->finished($store, $branches, $day)) {
            return $answer;
        }
        $answer['finished'] = true;
        $totals = $this->totals($store, $branches, $wholeStore, $date);
        $answer['has_sales'] = $day->sales()->sold();
        $base = $answer['has_sales'] ? $this->base($store, $branches, $wholeStore, $date) : null;
        $baseTotals = $base !== null ? $this->totals($store, $branches, $wholeStore, $base->date) : null;
        $mode = $money && $totals['covered'] && ($baseTotals === null || $baseTotals['covered']) ? StoryMode::PROFIT : StoryMode::REVENUE;
        $value = $totals[$mode->value];
        $answer = ['mode' => $mode->value, 'value' => $value->toString()] + $answer;
        if ($base === null || $baseTotals === null) {
            return $this->ordered($answer);
        }

        $baseValue = $baseTotals[$mode->value];
        $explained = Difference::almostSame($value->minus($baseValue), $baseValue)
            ? Difference::explain($value, $baseValue, [])
            : $this->explain($store, $day, $base, $mode, $value, $baseValue);
        $names = Ingredient::query()->where('store_id', $store->id)
            ->whereIn('id', array_filter(array_map(fn (Reason $reason) => $reason->ingredientId, $explained->reasons)))->get(['id', 'name', 'base_unit'])->keyBy('id');
        $zone = StoreTimezone::of($store);

        return $this->ordered([
            'base_date' => $base->date,
            'base_value' => $baseValue->toString(),
            'difference' => $explained->difference->toString(),
            'direction' => $explained->direction->value,
            'reasons' => array_map(fn (Reason $reason) => [
                'kind' => $reason->kind->value,
                'amount' => $reason->amount->toString(),
                'name' => $reason->ingredientId !== null ? (string) ($names->get($reason->ingredientId)->name ?? '') : $reason->name,
                'channel' => $reason->channel?->value,
                'at' => $reason->at !== null ? CarbonImmutable::createFromTimestamp($reason->at, $zone)->format('H:i') : null,
                'quantity' => $reason->quantity,
                'base_quantity' => $reason->baseQuantity,
                'unit' => $reason->ingredientId !== null ? $names->get($reason->ingredientId)?->base_unit?->value : $reason->unit,
                'count' => $reason->count,
                'base_count' => $reason->baseCount,
                'price' => $reason->price,
                'base_price' => $reason->basePrice,
            ], $explained->reasons),
            'other' => $explained->other->toString(),
        ] + $answer);
    }

    /**
     * @param  list<Branch>  $branches
     */
    private function finished(Store $store, array $branches, DaySales $day): bool
    {
        if ($day->openShift) {
            return false;
        }
        $today = PosSettings::businessDate(now(), StoreTimezone::of($store), PosSettings::timeOf(($branches[0] ?? null)?->getAttribute('business_day_starts_at')));

        return $day->date < $today || ($day->date === $today && $day->closedShift);
    }

    /**
     * The nearest of the same weekdays before that is finished and sold something.
     *
     * @param  list<Branch>  $branches
     */
    private function base(Store $store, array $branches, bool $wholeStore, string $date): ?DaySales
    {
        foreach (self::WEEKS as $weeks) {
            $base = DaySales::of($this->days, $store, $branches, $wholeStore, CarbonImmutable::parse($date, 'UTC')->subWeeks($weeks)->toDateString());
            if (!$base->openShift && $base->sales()->sold()) {
                return $base;
            }
        }

        return null;
    }

    /**
     * ProfitReport's own figures of the day.
     *
     * @param  list<Branch>  $branches
     * @return array{profit: Money, revenue: Money, covered: bool}
     */
    private function totals(Store $store, array $branches, bool $wholeStore, string $date): array
    {
        $sums = array_fill_keys(['profit_after_discount', 'revenue', 'costed_revenue', 'discount'], Money::zero());
        foreach ($wholeStore ? [null] : $branches as $branch) {
            $totals = $this->profit->build($store, $branch, $date, $date, ProfitGroupBy::DAY)['totals'];
            foreach ($sums as $key => $sum) {
                $sums[$key] = $sum->plus($totals[$key]);
            }
        }

        return [
            'profit' => $sums['profit_after_discount'],
            'revenue' => $sums['revenue']->minus($sums['discount']),
            'covered' => self::covered(ProfitReport::percent($sums['costed_revenue'], $sums['revenue'])),
        ];
    }

    /** Whether so much of the sales has a cost that their profit may be shown as the day's (DailyProfitNote says so too). */
    public static function covered(?string $coveragePercent): bool
    {
        return $coveragePercent !== null
            && BigDecimal::of($coveragePercent)->isGreaterThanOrEqualTo(max(0, min(100, (int) config('reports.daily.profit_min_coverage_percent', 50))));
    }

    private function explain(Store $store, DaySales $day, DaySales $base, StoryMode $mode, Money $value, Money $baseValue): Explained
    {
        $products = $this->products((int) $store->id, $day, $base);
        $cells = $this->cells($day, $base, $mode, $products);
        $cells = $this->withMenuPrices($cells, (int) $store->id, $day, $base);
        if ($mode === StoryMode::PROFIT) {
            $cells = $this->withIngredients($cells, $day, $base);
        }
        $orders = [];
        foreach (StoryChannel::cases() as $channel) {
            $orders[$channel->value] = [$base->orders[$channel->value] ?? 0, $day->orders[$channel->value] ?? 0];
        }

        return Difference::explain($value, $baseValue, array_values($cells), OffSale::find((int) $store->id, $day, $base, $products), $orders, [$base->discounted, $day->discounted]);
    }

    /**
     * @param  array<int, int>  $products  product id by variant id
     * @return array<string, Cell> by DaySales::key()
     */
    private function cells(DaySales $day, DaySales $base, StoryMode $mode, array $products): array
    {
        $keys = $mode === StoryMode::PROFIT ? ['costed_quantity', 'costed_revenue', 'cost', 'costed_discount'] : ['quantity', 'revenue', null, 'discount'];
        $heads = [];
        $sums = [];
        // The variants a part of whose sales has no recorded cost, on either day
        $uncovered = [];
        foreach (['base' => $base, 'now' => $day] as $side => $sales) {
            foreach ($sales->rows as $row) {
                $key = DaySales::key($row['channel'], $row['key']);
                // The later day's name is the one kept
                $heads[$key] = $row;
                foreach ($keys as $i => $column) {
                    $sums[$key][$side][$i] = ($sums[$key][$side][$i] ?? BigDecimal::zero())->plus($column !== null ? $row[$column] : 0);
                }
                if (!$row['costed_quantity']->isEqualTo($row['quantity']) || !$row['costed_revenue']->isEqualTo($row['revenue'])) {
                    $uncovered[$row['key']] = true;
                }
            }
        }
        ksort($heads, SORT_STRING);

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
                new Side(...($sums[$key]['now'] ?? [])),
                new Side(...($sums[$key]['base'] ?? [])),
                comparable: $mode === StoryMode::REVENUE || !isset($uncovered[$row['key']]),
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
     * The menu price of both days beside the cells whose variant's price was changed between them (menu_price_history knows
     * the till's channels only: an online price is never said to have changed).
     *
     * @param  array<string, Cell>  $cells
     * @return array<string, Cell>
     */
    private function withMenuPrices(array $cells, int $storeId, DaySales $day, DaySales $base): array
    {
        $channels = [OrderChannel::POS_HALL->value => StoryChannel::HALL, OrderChannel::POS_TAKEAWAY->value => StoryChannel::TAKEAWAY];
        $variants = [];
        foreach ([...$day->rows, ...$base->rows] as $row) {
            if ($row['variant_id'] !== null) {
                $variants[$row['variant_id']][$row['key']] = true;
            }
        }
        $prices = [];
        foreach (['base' => $base, 'now' => $day] as $side => $sales) {
            $end = max([0, ...array_map(fn (array $row) => $sales->bounds($row['branch_id'])[1], $sales->rows)]);
            $rows = DB::table('menu_price_history')->selectRaw('distinct on (product_variant_id, channel) product_variant_id, channel, price')
                ->where('store_id', $storeId)->whereIn('product_variant_id', array_keys($variants))->whereIn('channel', array_keys($channels))
                ->where('effective_from', '<', CarbonImmutable::createFromTimestampUTC($end)->format('Y-m-d H:i:s'))
                ->orderBy('product_variant_id')->orderBy('channel')->orderByDesc('effective_from')->orderByDesc('id')->get();
            foreach ($rows as $row) {
                foreach (array_keys($variants[(int) $row->product_variant_id]) as $key) {
                    $prices[DaySales::key($channels[(string) $row->channel], (string) $key)][$side] = (string) $row->price;
                }
            }
        }
        foreach ($cells as $key => $cell) {
            $price = $prices[$key] ?? [];
            if (isset($price['base'], $price['now']) && !Money::of($price['base'])->equals($price['now'])) {
                $cells[$key] = $cell->with(menuPrice: [$price['base'], $price['now']]);
            }
        }

        return $cells;
    }

    /**
     * What the cells were made of, where the stock ledger proves it: the ingredients a cell's lines took, at the price they
     * had then, add up to the cost these lines were recorded with, on both days. Read only when the dishes' cost moved enough
     * to be a reason at all.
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
        foreach ($moved as $key => $cell) {
            [$now, $before] = [$used['now'][$key] ?? [], $used['base'][$key] ?? []];
            if (!self::proves($now, $cell->now) || !self::proves($before, $cell->base)) {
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
    private static function proves(array $ingredients, Side $side): bool
    {
        $spent = array_reduce($ingredients, fn (BigDecimal $sum, array $use) => $sum->plus($use['spent']), BigDecimal::zero());

        return $ingredients !== [] && $side->cost->minus($spent)->abs()->isLessThanOrEqualTo($side->cost->abs()->dividedBy(1000)->plus(1));
    }

    /**
     * The answer's keys in the documented order.
     *
     * @param  array<string, mixed>  $answer
     * @return array<string, mixed>
     */
    private function ordered(array $answer): array
    {
        return array_replace(array_flip(['date', 'finished', 'has_sales', 'mode', 'value', 'base_date', 'base_value', 'difference', 'direction', 'reasons', 'other']), $answer);
    }
}
