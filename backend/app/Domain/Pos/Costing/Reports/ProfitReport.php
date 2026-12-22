<?php

namespace App\Domain\Pos\Costing\Reports;

use App\Domain\Pos\Billing\BillStatus;
use App\Domain\Pos\Costing\CostBooks;
use App\Domain\Pos\Costing\CostCalculator;
use App\Domain\Pos\Reports\AccountingExport;
use App\Domain\Pos\Reports\DayReport;
use App\Domain\Pos\Setup\PosSettings;
use App\Enums\CostStatus;
use App\Models\Branch;
use App\Models\Store;
use App\Support\Money;
use App\Support\StoreTimezone;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Wave A1 (tannarx kartasi, design 3.3): the profit of a period — what was sold, what it cost, what is left.
 *
 * The line set is the accountant's workbook's (AccountingExport) plus the online part of the day report: the lines
 * on the PAID bills of the shifts whose business day is in the period (quantity and amount as billed), and the lines
 * of the delivered online orders that did not pass the till (DayReport::onlineScopes: business days of the store's
 * time zone, compared in UTC). The kitchen lines of a combo's parts are not lines of their own: the combo line
 * carries the money and the cost.
 *
 * `basis`:
 * - recorded (default): order_item_costs, what each line cost WHEN IT WAS SOLD (CostSweeper). Only a line with the
 *   status `costed` has a cost. Everything else is "not covered": sold before the dish had a recipe (`no_recipe`),
 *   an ingredient without a price (`price_missing`), or not costed yet (`pending`: the sweeper runs every five
 *   minutes; a store without any recipe is never swept). The revenue of lines that are not covered is shown apart
 *   and is NEVER part of the profit or of a percent: profit = costed revenue - cost; coverage % = costed revenue /
 *   revenue. Nothing is costed backwards.
 * - current: an ESTIMATE, labelled so (`estimate` true): the quantity sold x what a unit of the variant costs by
 *   today's recipe and prices (CostCalculator::variant). Modifiers are not counted, and a combo or a daily set
 *   (which has no recipe of its own) is not covered.
 *
 * Bill discounts are not spread over dishes (as in the workbook): a row's profit is before the bills' discount; the
 * totals give the discount and `profit_after_discount` once. Channel commission is not subtracted.
 *
 * Money and quantities are decimal strings; percents have one decimal and are null when their base is zero. Reads
 * only.
 */
final class ProfitReport
{
    public const MAX_DAYS = AccountingExport::MAX_DAYS;

    /** SQL (aliases c = order_item_costs, %s = the quantity of the line this row bills): the line's cost share. */
    public const COST_SHARE = "coalesce(sum(case when c.status = 'costed' then round(c.cost_total * %s / nullif(c.quantity, 0), 2) end), 0)";

    /** SQL (%s = the amount this row bills): the amount whose line has a recorded cost. */
    public const COSTED_AMOUNT = "coalesce(sum(case when c.status = 'costed' then %s end), 0)";

    public const FIGURES = 'revenue: string, costed_revenue: string, uncosted_revenue: string, cost: string, profit: string, food_cost_percent: string|null, margin_percent: string|null, coverage_percent: string|null';

    public const ROW = 'array{key: string, date: string|null, product_variant_id: int|null, name: string, variant_name: string|null, category_id: int|null, category_name: string|null, unit: string|null, quantity: string|null, ' . self::FIGURES . '}';

    public const SHAPE = 'array{period: array{from: string, to: string, days: int, timezone: string, basis: string}, branch_id: int|null, group_by: string, basis: string, basis_label: string, estimate: bool, has_recipes: bool, totals: array{' . self::FIGURES . ', uncosted: array{no_recipe: string, price_missing: string, pending: string}, discount: string, profit_after_discount: string}, rows: list<' . self::ROW . '>, limits: list<string>, generated_at: string}';

    public const LIMITS = [
        "Foyda faqat tannarxi ma'lum sotuvlar bo'yicha hisoblanadi: retseptsiz yoki narxi kiritilmagan sotuvlarning tushumi alohida ko'rsatiladi va foydaga qo'shilmaydi. Qamrov % — tushumning tannarxi ma'lum qismi.",
        "Retsept kiritilishidan oldingi sotuvlar \"retseptsiz\" bo'lib qoladi: eski sotuvlarga orqaga qarab tannarx yozilmaydi. Ular uchun \"bugungi narxda\" ko'rinishi bor — u taxminiy.",
        "\"Bugungi narxda\" (taxminiy): sotilgan miqdor × bugungi retsept va bugungi narxdagi tannarx; qo'shimchalar (modifikator) hisobga olinmaydi, kombo va komplekslar qamrovga kirmaydi.",
        "Chegirma schyot darajasida: taomlarga taqsimlanmagan. Qatordagi foyda — chegirmadan oldin; jami blokida chegirma bir marta ayiriladi.",
        "Kanal (agregator) komissiyasi, ish haqi, ijara va boshqa xarajatlar ayirilmagan: bu taom tannarxidan keyingi foyda.",
        "Kun — biznes kun (filialning kun boshi bo'yicha): kassadagi sotuv to'langan smena kuniga, onlayn buyurtma berilgan kuniga yoziladi.",
        "Tannarx sotuvdan keyin bir necha daqiqa ichida yoziladi: eng so'nggi sotuvlar qisqa vaqt \"kutilmoqda\" bo'lib turishi mumkin.",
    ];

    public function __construct(
        private readonly DayReport $days,
        private readonly CostBooks $books,
    ) {}

    /**
     * @return array<string, mixed> SHAPE
     */
    public function build(Store $store, ?Branch $branch, string $from, string $to, ProfitGroupBy $groupBy = ProfitGroupBy::DISH, ProfitBasis $basis = ProfitBasis::RECORDED): array
    {
        $zone = StoreTimezone::of($store);
        $branches = Branch::query()->where('store_id', $store->id)
            ->when($branch !== null, fn ($query) => $query->where('id', $branch?->id))
            ->orderBy('id')->get();
        $byDay = $groupBy === ProfitGroupBy::DAY;

        $lines = [...$this->billed($store, $branches->all(), $from, $to, $byDay), ...$this->online($store, $branches->all(), $from, $to, $branch === null, $zone, $byDay)];
        if ($basis === ProfitBasis::CURRENT) {
            $lines = $this->atCurrentCost((int) $store->id, $lines);
        }

        $variants = $groupBy === ProfitGroupBy::DAY ? [] : $this->variants((int) $store->id, $lines);
        $groups = [];
        $total = self::blank();
        foreach ($lines as $line) {
            $variant = $line['product_variant_id'] !== null ? ($variants[$line['product_variant_id']] ?? null) : null;
            [$key, $head] = match ($groupBy) {
                ProfitGroupBy::DAY => [(string) $line['day'], ['date' => (string) $line['day'], 'name' => (string) $line['day']]],
                ProfitGroupBy::CATEGORY => ['c:' . ($variant['category_id'] ?? 0), [
                    'category_id' => $variant['category_id'] ?? null,
                    'category_name' => $variant['category_name'] ?? null,
                    'name' => $variant['category_name'] ?? 'Boshqa',
                ]],
                ProfitGroupBy::DISH => ['v:' . ($line['product_variant_id'] ?? 0) . '|' . $line['product_name'] . '|' . $line['variant_name'] . '|' . $line['unit'], [
                    'product_variant_id' => $line['product_variant_id'],
                    'name' => $line['product_name'],
                    'variant_name' => $line['variant_name'] !== '' ? $line['variant_name'] : null,
                    'category_id' => $variant['category_id'] ?? null,
                    'category_name' => $variant['category_name'] ?? null,
                    'unit' => $line['unit'] !== '' ? $line['unit'] : null,
                ]],
            };
            $groups[$key] ??= ['head' => $head, 'sums' => self::blank()];
            $groups[$key]['sums'] = self::add($groups[$key]['sums'], $line);
            $total = self::add($total, $line);
        }

        $rows = [];
        foreach ($groups as $key => $group) {
            $rows[] = [
                'key' => (string) $key,
                'date' => null, 'product_variant_id' => null, 'name' => '', 'variant_name' => null,
                'category_id' => null, 'category_name' => null, 'unit' => null,
                ...$group['head'],
                'quantity' => $groupBy === ProfitGroupBy::DISH ? self::quantity($group['sums']['quantity']) : null,
                ...self::figures($group['sums']),
            ];
        }
        usort($rows, $byDay
            ? fn (array $a, array $b) => strcmp($a['key'], $b['key'])
            : fn (array $a, array $b) => [Money::of($b['revenue'])->compareTo($a['revenue']), $a['name'], $a['key']] <=> [0, $b['name'], $b['key']]);

        $figures = self::figures($total);
        $discount = $this->discount($store, $branches->all(), $from, $to, $branch === null);

        return [
            'period' => [
                'from' => $from, 'to' => $to,
                'days' => (int) CarbonImmutable::parse($from)->diffInDays(CarbonImmutable::parse($to)) + 1,
                'timezone' => $zone, 'basis' => 'shifts',
            ],
            'branch_id' => $branch !== null ? (int) $branch->id : null,
            'group_by' => $groupBy->value,
            'basis' => $basis->value,
            'basis_label' => $basis->label(),
            'estimate' => $basis === ProfitBasis::CURRENT,
            'has_recipes' => $this->books->storeHasRecipes((int) $store->id),
            'totals' => $figures + [
                'uncosted' => [
                    'no_recipe' => $total['no_recipe']->toString(),
                    'price_missing' => $total['price_missing']->toString(),
                    'pending' => $total['pending']->toString(),
                ],
                'discount' => $discount->toString(),
                'profit_after_discount' => Money::of($figures['profit'])->minus($discount)->toString(),
            ],
            'rows' => $rows,
            'limits' => self::LIMITS,
            'generated_at' => CarbonImmutable::now($zone)->format('Y-m-d H:i'),
        ];
    }

    /**
     * The profit figures of sums: profit = costed revenue - cost; food cost % = cost / costed revenue; margin % =
     * profit / costed revenue; coverage % = costed revenue / revenue. One decimal, half-up; null without a base.
     *
     * @param  array{revenue: Money, costed_revenue: Money, cost: Money}  $sums
     * @return array{revenue: string, costed_revenue: string, uncosted_revenue: string, cost: string, profit: string, food_cost_percent: string|null, margin_percent: string|null, coverage_percent: string|null}
     */
    public static function figures(array $sums): array
    {
        $profit = $sums['costed_revenue']->minus($sums['cost']);

        return [
            'revenue' => $sums['revenue']->toString(),
            'costed_revenue' => $sums['costed_revenue']->toString(),
            'uncosted_revenue' => $sums['revenue']->minus($sums['costed_revenue'])->toString(),
            'cost' => $sums['cost']->toString(),
            'profit' => $profit->toString(),
            'food_cost_percent' => self::percent($sums['cost'], $sums['costed_revenue']),
            'margin_percent' => self::percent($profit, $sums['costed_revenue']),
            'coverage_percent' => self::percent($sums['costed_revenue'], $sums['revenue']),
        ];
    }

    /** $part / $whole x 100 with one decimal ("36.4"); null when $whole is not positive. */
    public static function percent(Money $part, Money $whole): ?string
    {
        if (!$whole->isPositive()) {
            return null;
        }

        return BigDecimal::of($part->toString())->multipliedBy(100)->dividedBy(BigDecimal::of($whole->toString()), 1, RoundingMode::HalfUp)->__toString();
    }

    /**
     * The lines on the paid bills of the period's shifts, summed per dish as sold (and per business day when asked).
     *
     * @param  list<Branch>  $branches
     * @return list<array<string, mixed>>
     */
    private function billed(Store $store, array $branches, string $from, string $to, bool $byDay): array
    {
        if ($branches === []) {
            return [];
        }
        $shifts = DB::table('pos_shifts')
            ->where('store_id', $store->id)
            ->whereIn('branch_id', array_map(fn (Branch $branch) => (int) $branch->id, $branches))
            ->whereBetween('business_date', [$from, $to])
            ->pluck('business_date', 'id')->all();
        if ($shifts === []) {
            return [];
        }

        $rows = DB::table('order_bill_items as bi')
            ->join('order_bills as b', 'b.id', '=', 'bi.bill_id')
            ->join('order_items as oi', 'oi.id', '=', 'bi.order_item_id')
            // The store is named on the cost rows too (the tenant policy does the same for a tenant transaction)
            ->leftJoin('order_item_costs as c', fn ($join) => $join->on('c.order_item_id', '=', 'oi.id')->where('c.store_id', '=', $store->id))
            ->where('b.store_id', $store->id)
            ->where('b.status', BillStatus::PAID->value)
            ->whereIn('b.shift_id', array_keys($shifts))
            // The parts of a combo are zero-priced kitchen lines: the combo line carries the money and the cost
            ->whereNull('oi.combo_parent_id')
            ->groupBy('oi.product_variant_id', 'oi.product_name', 'oi.variant_name', 'oi.unit')
            ->groupByRaw('(oi.combo_parts is not null or oi.set_parts is not null)')
            ->when($byDay, fn ($query) => $query->groupBy('b.shift_id')->addSelect('b.shift_id'))
            ->selectRaw('oi.product_variant_id, oi.product_name, oi.variant_name, oi.unit, (oi.combo_parts is not null or oi.set_parts is not null) as composite, '
                . self::sums('bi.quantity', 'bi.amount'))
            ->get();

        return $rows->map(fn (object $row) => self::lineOf($row, $byDay ? (string) $shifts[(int) $row->shift_id] : null))->all();
    }

    /**
     * The lines of the delivered online orders that did not pass the till (DayReport::onlineScopes).
     *
     * @param  list<Branch>  $branches
     * @return list<array<string, mixed>>
     */
    private function online(Store $store, array $branches, string $from, string $to, bool $wholeStore, string $zone, bool $byDay): array
    {
        $starts = [0 => PosSettings::timeOf(null)];
        foreach ($branches as $branch) {
            $starts[(int) $branch->id] = PosSettings::timeOf($branch->getAttribute('business_day_starts_at'));
        }

        $lines = [];
        foreach ($this->days->onlineScopes($store, $branches, $from, $to, $wholeStore) as $branchId => $scope) {
            $query = $scope(DB::table('orders'))
                ->join('order_items as oi', 'oi.order_id', '=', 'orders.id')
                ->leftJoin('order_item_costs as c', fn ($join) => $join->on('c.order_item_id', '=', 'oi.id')->where('c.store_id', '=', $store->id))
                ->whereNull('oi.deleted_at')
                ->whereNull('oi.voided_at')
                ->whereNull('oi.combo_parent_id')
                ->groupBy('oi.product_variant_id', 'oi.product_name', 'oi.variant_name', 'oi.unit')
                ->groupByRaw('(oi.combo_parts is not null or oi.set_parts is not null)')
                ->selectRaw('oi.product_variant_id, oi.product_name, oi.variant_name, oi.unit, (oi.combo_parts is not null or oi.set_parts is not null) as composite, '
                    . self::sums('oi.quantity', 'oi.total_price'));
            if ($byDay) {
                // The business day an order was placed on: its local moment minus the branch's day start. The zone
                // is one PHP knows (StoreTimezone) and the start is HH:MM (PosSettings::timeOf): written into the
                // statement, because SELECT and GROUP BY must hold the very same expression
                $day = sprintf("((((orders.created_at at time zone 'UTC') at time zone '%s') - interval '%s:00')::date)::text", str_replace("'", "''", $zone), preg_replace('/[^0-9:]/', '', $starts[$branchId]));
                $query->selectRaw("{$day} as day")->groupByRaw($day);
            }
            foreach ($query->get() as $row) {
                $lines[] = self::lineOf($row, $byDay ? (string) $row->day : null);
            }
        }

        return $lines;
    }

    /** The select list of the sums of one line set: $quantity and $amount are what the row bills of its line. */
    private static function sums(string $quantity, string $amount): string
    {
        return "sum({$quantity}) as quantity, coalesce(sum({$amount}), 0) as revenue, "
            . sprintf(self::COSTED_AMOUNT, $amount) . ' as costed_revenue, '
            . sprintf(self::COST_SHARE, $quantity) . ' as cost, '
            . "coalesce(sum(case when c.status = 'no_recipe' then {$amount} end), 0) as no_recipe, "
            . "coalesce(sum(case when c.status = 'partial' then {$amount} end), 0) as price_missing, "
            . "coalesce(sum(case when c.order_item_id is null then {$amount} end), 0) as pending";
    }

    /**
     * @return array<string, mixed>
     */
    private static function lineOf(object $row, ?string $day): array
    {
        return [
            'day' => $day,
            'product_variant_id' => $row->product_variant_id !== null ? (int) $row->product_variant_id : null,
            'product_name' => (string) $row->product_name,
            'variant_name' => (string) ($row->variant_name ?? ''),
            'unit' => (string) ($row->unit ?? ''),
            'composite' => (bool) $row->composite,
            'quantity' => BigDecimal::of((string) $row->quantity),
            'revenue' => Money::of($row->revenue),
            'costed_revenue' => Money::of($row->costed_revenue),
            'cost' => Money::of($row->cost),
            'no_recipe' => Money::of($row->no_recipe),
            'price_missing' => Money::of($row->price_missing),
            'pending' => Money::of($row->pending),
        ];
    }

    /**
     * The same lines with today's cost instead of the recorded one: quantity x the variant's unit cost by the
     * recipes and prices in force now. Nothing is `pending` here: a line is covered, without a recipe, or lacks a
     * price.
     *
     * @param  list<array<string, mixed>>  $lines
     * @return list<array<string, mixed>>
     */
    private function atCurrentCost(int $storeId, array $lines): array
    {
        $calculator = new CostCalculator($this->books->current($storeId));
        $costs = [];
        foreach ($lines as $k => $line) {
            foreach (['costed_revenue', 'cost', 'no_recipe', 'price_missing', 'pending'] as $key) {
                $line[$key] = Money::zero();
            }
            $variantId = $line['product_variant_id'];
            $cost = $variantId === null || $line['composite'] ? null : ($costs[$variantId] ??= $calculator->variant($variantId));
            if ($cost === null || $cost->status === CostStatus::NO_RECIPE) {
                $line['no_recipe'] = $line['revenue'];
            } elseif ($cost->status === CostStatus::PRICE_MISSING) {
                $line['price_missing'] = $line['revenue'];
            } else {
                $amount = BigDecimal::of((string) $cost->total($line['quantity']));
                $line['costed_revenue'] = $line['revenue'];
                $line['cost'] = Money::of($amount->isNegative() ? '0' : $amount->__toString());
            }
            $lines[$k] = $line;
        }

        return $lines;
    }

    /**
     * The dish and category of the lines' variants (deleted ones too: a line sold last month may name one).
     *
     * @param  list<array<string, mixed>>  $lines
     * @return array<int, array{category_id: int|null, category_name: string|null}>
     */
    private function variants(int $storeId, array $lines): array
    {
        $ids = array_values(array_unique(array_filter(array_column($lines, 'product_variant_id'))));
        $variants = [];
        foreach (array_chunk($ids, 1000) as $chunk) {
            $rows = DB::table('product_variants as pv')
                ->join('products as p', 'p.id', '=', 'pv.product_id')
                ->leftJoin('categories as cat', 'cat.id', '=', 'p.category_id')
                ->where('p.store_id', $storeId)
                ->whereIn('pv.id', $chunk)
                ->get(['pv.id', 'p.category_id', 'cat.name as category_name']);
            foreach ($rows as $row) {
                $variants[(int) $row->id] = [
                    'category_id' => $row->category_id !== null ? (int) $row->category_id : null,
                    'category_name' => $row->category_name !== null ? (string) $row->category_name : null,
                ];
            }
        }

        return $variants;
    }

    /**
     * The discounts of the same sales: of the paid bills of the period's shifts, and of the online orders.
     *
     * @param  list<Branch>  $branches
     */
    private function discount(Store $store, array $branches, string $from, string $to, bool $wholeStore): Money
    {
        $discount = Money::zero();
        if ($branches !== []) {
            $discount = $discount->plus(DB::table('order_bills as b')
                ->join('pos_shifts as s', 's.id', '=', 'b.shift_id')
                ->where('b.store_id', $store->id)
                ->where('b.status', BillStatus::PAID->value)
                ->where('s.store_id', $store->id)
                ->whereIn('s.branch_id', array_map(fn (Branch $branch) => (int) $branch->id, $branches))
                ->whereBetween('s.business_date', [$from, $to])
                ->sum('b.discount'));
        }
        foreach ($this->days->onlineScopes($store, $branches, $from, $to, $wholeStore) as $scope) {
            $discount = $discount->plus($scope(DB::table('orders'))->sum('orders.discount'));
        }

        return $discount;
    }

    /**
     * @return array{quantity: BigDecimal, revenue: Money, costed_revenue: Money, cost: Money, no_recipe: Money, price_missing: Money, pending: Money}
     */
    private static function blank(): array
    {
        $zero = Money::zero();

        return ['quantity' => BigDecimal::zero(), 'revenue' => $zero, 'costed_revenue' => $zero, 'cost' => $zero, 'no_recipe' => $zero, 'price_missing' => $zero, 'pending' => $zero];
    }

    /**
     * @param  array{quantity: BigDecimal, revenue: Money, costed_revenue: Money, cost: Money, no_recipe: Money, price_missing: Money, pending: Money}  $sums
     * @param  array<string, mixed>  $line
     * @return array{quantity: BigDecimal, revenue: Money, costed_revenue: Money, cost: Money, no_recipe: Money, price_missing: Money, pending: Money}
     */
    private static function add(array $sums, array $line): array
    {
        $sums['quantity'] = $sums['quantity']->plus($line['quantity']);
        foreach (['revenue', 'costed_revenue', 'cost', 'no_recipe', 'price_missing', 'pending'] as $key) {
            $sums[$key] = $sums[$key]->plus($line[$key]);
        }

        return $sums;
    }

    /** "2.5", "3": a quantity without trailing zeros. */
    private static function quantity(BigDecimal $quantity): string
    {
        $text = $quantity->toScale(3, RoundingMode::HalfUp)->__toString();

        return str_contains($text, '.') ? rtrim(rtrim($text, '0'), '.') : $text;
    }
}
