<?php

namespace App\Domain\Pos\Costing\Reports;

use App\Domain\Fiscal\RefusedWaysOut;
use App\Domain\Pos\Billing\BillFiscalizer;
use App\Domain\Pos\Billing\BillStatus;
use App\Domain\Pos\Billing\CoveredOrders;
use App\Domain\Pos\Billing\HandOver;
use App\Domain\Pos\Billing\LateRefundLines;
use App\Domain\Pos\Billing\SoldOnce;
use App\Domain\Pos\Costing\CostBook;
use App\Domain\Pos\Costing\CostBooks;
use App\Domain\Pos\Costing\CostCalculator;
use App\Domain\Pos\Costing\Sweep\CostSweeper;
use App\Domain\Pos\Reports\AccountingExport;
use App\Domain\Pos\Reports\DayReport;
use App\Domain\Pos\Setup\PosSettings;
use App\Domain\Pos\Shifts\ShiftStatus;
use App\Enums\CostStatus;
use App\Models\Branch;
use App\Models\PosRefund;
use App\Models\Store;
use App\Support\Money;
use App\Support\StoreTimezone;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Wave A1 (tannarx kartasi, design 3.3): the profit of a period — what was sold, what it cost, what is left.
 *
 * The line set is the accountant's workbook's (AccountingExport) plus the online part of the day report: the lines
 * on the bills SOLD on the shifts whose business day is in the period (CoveredOrders::sold, the rule of the X and the
 * day's report: the paid ones and, with the ways out of a refused receipt on, those that wait only for their receipt;
 * quantity and amount as billed), and the lines of the delivered online orders that did not pass the till
 * (DayReport::onlineScopes: business days of the store's time zone, compared in UTC). The kitchen lines of a combo's parts are not lines of their own: the combo line
 * carries the money and the cost.
 *
 * `basis`:
 * - recorded (default): order_item_costs, what each line cost WHEN IT WAS SOLD (CostSweeper). Only a line with the
 *   status `costed` has a cost. Everything else is "not covered": sold before the dish had a recipe (`no_recipe`),
 *   an ingredient without a price (`price_missing`), or not costed yet (`pending`: the sweeper runs every five
 *   minutes; a sale that waits for its receipt is costed once its shift is closed). `pending` is only what a run of
 *   the sweeper will still cost: a line without a cost row that lies outside the sweeper's catch-up window (CostSweeper::CATCH_UP_DAYS), that is deleted, or that belongs to a store
 *   without any recipe (never swept) is counted as `no_recipe`, never "pending" for ever. The revenue of lines that
 *   are not covered is shown apart and is NEVER part of the profit or of a percent: profit = costed revenue - cost;
 *   coverage % = costed revenue / revenue. Nothing is costed backwards.
 * - current: an ESTIMATE, labelled so (`estimate` true): the quantity sold x what a unit of the variant costs by
 *   today's recipe and prices (CostCalculator::variant). Modifiers are not counted, and a combo or a daily set
 *   (which has no recipe of its own) is not covered.
 *
 * Discounts are not shown per dish (as in the workbook): a row's profit is before discount. The totals give
 * `discount` (every discount of the period's sales), `costed_discount` (the part that fell on the covered lines: the
 * bill items' own discount_amount, which BillSplitter fills; an online order's discount by the share of its covered
 * lines) and `profit_after_discount` = profit - costed_discount. The discount of lines that are not covered is not
 * taken from the profit of those that are (their revenue is not in it either).
 *
 * A line voided after its bill was paid (a refunded order that was then cancelled while still cooking) is not a
 * sale here: it was not served and the sweeper never costs it (voided after that shift was closed: the closed day
 * keeps it, L review F2). Refunds themselves are not subtracted (LIMITS), nor
 * is channel commission; charges of a bill that are not lines (service charge, room and place fees, packaging,
 * banquet packages) are not revenue here.
 *
 * A2 (ombor daftari, owner decision 4): `totals.cost_sources` splits the recorded cost by where its prices came from
 * (order_item_costs.cost_source): `ledger_average` (every priced ingredient at the branch's moving average: real
 * purchase prices), `recipe_price` (the hand-written journal price) and `mixed`; each with its `cost` and its `share`
 * of the cost in percent. No formula changed and the rows written before A2 are `recipe_price`. With basis `current`
 * the whole cost is `recipe_price` (today's journal price).
 *
 * Money and quantities are decimal strings; percents have one decimal and are null when their base is zero. Reads
 * only.
 */
final class ProfitReport
{
    public const MAX_DAYS = AccountingExport::MAX_DAYS;

    /**
     * SQL (aliases c = order_item_costs, %s = the quantity of the line this row bills): the lines' cost shares,
     * summed exactly and rounded once (a line billed in thirds costs what it cost, not a tiyin more).
     */
    public const COST_SHARE = "round(coalesce(sum(case when c.status = 'costed' then c.cost_total * %s / nullif(c.quantity, 0) end), 0), 2)";

    /**
     * SQL (first %s = a cost_source of our own constants, second = the quantity as in COST_SHARE): the cost shares of
     * the lines whose prices came from that source, exact (not rounded: the totals round once).
     */
    public const COST_BY_SOURCE = "coalesce(sum(case when c.status = 'costed' and c.cost_source = '%s' then c.cost_total * %s / nullif(c.quantity, 0) end), 0)";

    /**
     * SQL (alias l = the rows of sums(), one per dish and shift or day): the same figures added up over the dishes.
     * Every figure is added as sums() left it (the cost rounded per dish and shift, as the rows by day always were),
     * so the result is what adding the rows up one by one gives.
     */
    private const SUMMED = 'sum(l.quantity) as quantity, sum(l.revenue) as revenue, sum(l.costed_revenue) as costed_revenue, sum(l.cost) as cost, '
        . 'sum(l.cost_ledger_average) as cost_ledger_average, sum(l.cost_mixed) as cost_mixed, sum(l.cost_recipe_price) as cost_recipe_price, '
        . 'sum(l.discount) as discount, sum(l.costed_discount) as costed_discount, sum(l.no_recipe) as no_recipe, sum(l.price_missing) as price_missing, sum(l.pending) as pending';

    /** SQL (%s = the amount this row bills): the amount whose line has a recorded cost. */
    public const COSTED_AMOUNT = "coalesce(sum(case when c.status = 'costed' then %s end), 0)";

    /** SQL for a row of onlineLines(): the order's discount by the line's share of the order's live lines. */
    public const ONLINE_DISCOUNT = 'coalesce(orders.discount, 0) * oi.total_price / nullif(oi.order_lines, 0)';

    public const FIGURES = 'revenue: string, costed_revenue: string, uncosted_revenue: string, cost: string, profit: string, food_cost_percent: string|null, margin_percent: string|null, coverage_percent: string|null';

    public const ROW = 'array{key: string, date: string|null, product_variant_id: int|null, name: string, variant_name: string|null, category_id: int|null, category_name: string|null, unit: string|null, quantity: string|null, ' . self::FIGURES . '}';

    public const COST_SOURCE = 'array{cost: string, share: string|null}';

    /**
     * The money the till gave back in the period (LIMITS: not taken off the profit); `earlier`: of it, for bills sold on an
     * earlier day; `taken_again`: money given back before the period and taken again in it (no second sale).
     */
    public const REFUNDS = 'array{count: int, amount: string, taken_again: string, earlier: array{count: int, amount: string, items: list<' . LateRefundLines::LINE . '>}}';

    /** The bills `refunds.earlier` names at most (the newest; its count and amount are of them all). */
    private const EARLIER_REFUNDS = 50;

    public const SHAPE = 'array{period: array{from: string, to: string, days: int, timezone: string, basis: string}, branch_id: int|null, group_by: string, basis: string, basis_label: string, estimate: bool, has_recipes: bool, totals: array{' . self::FIGURES . ', uncosted: array{no_recipe: string, price_missing: string, pending: string}, cost_sources: array{ledger_average: ' . self::COST_SOURCE . ', mixed: ' . self::COST_SOURCE . ', recipe_price: ' . self::COST_SOURCE . '}, discount: string, costed_discount: string, profit_after_discount: string}, refunds: ' . self::REFUNDS . ', rows: list<' . self::ROW . '>, limits: list<string>, generated_at: string}';

    public const LIMITS = [
        "Foyda faqat tannarxi ma'lum sotuvlar bo'yicha hisoblanadi: retseptsiz yoki narxi kiritilmagan sotuvlarning tushumi alohida ko'rsatiladi va foydaga qo'shilmaydi. Qamrov % — tushumning tannarxi ma'lum qismi.",
        "Retsept kiritilishidan oldingi sotuvlar \"retseptsiz\" bo'lib qoladi: eski sotuvlarga orqaga qarab tannarx yozilmaydi. Ular uchun \"bugungi narxda\" ko'rinishi bor — u taxminiy.",
        "\"Bugungi narxda\" (taxminiy): sotilgan miqdor × bugungi retsept va bugungi narxdagi tannarx; qo'shimchalar hisobga olinmaydi, kombo va komplekslar qamrovga kirmaydi.",
        "Chegirma taomlar bo'yicha ko'rsatilmaydi: qatordagi foyda — chegirmadan oldin. Jami blokida foydadan faqat tannarxi ma'lum sotuvlarga to'g'ri kelgan chegirma bir marta ayiriladi; tannarxi noma'lum sotuvlarning chegirmasi foydaga ta'sir qilmaydi.",
        "RIZQIM, Yandex va Uzum komissiyasi, ish haqi, ijara va boshqa xarajatlar ayirilmagan: bu taom tannarxidan keyingi foyda.",
        "Qaytarilgan to'lovlar (vozvrat) ayirilmagan: to'langan schyot sotuv bo'lib qoladi, chunki taom berilgan. Qaytarilgan summa alohida qatorda ko'rsatiladi; oldingi kunda sotilgan schyot uchun qaytarilgan pul qaytarilgan kunga yoziladi, sotuv kuni o'zgarmaydi. Qaytarilgan schyot keyin yana to'lansa, taom ikkinchi marta sotilgan hisoblanmaydi: sotuv va tannarx birinchi to'langan kunida qoladi. To'lovdan keyin, o'sha smena yopilmasdan bekor qilinib o'chirilgan taomlar bu hisobotga kirmaydi.",
        "Xizmat haqi, xona va joy puli, qadoq hamda banket paketlari tushumga kirmaydi: bu yerda faqat taom qatorlari.",
        "Kun — savdo kuni (filialning kun boshi bo'yicha): kassadagi sotuv to'langan smena kuniga, onlayn buyurtma berilgan kuniga yoziladi.",
        "Masalliq narxi: omborga kirim qilingan masalliqlar sotuv paytidagi filialning o'rtacha xarid narxida, kirim qilinmaganlari qo'lda yozilgan narxda hisoblanadi. \"Haqiqiy xarid narxida\" ulushi — tannarxning to'liq o'rtacha xarid narxidan chiqqan qismi.",
        "Tannarx sotuvdan keyin bir necha daqiqa ichida yoziladi: eng so'nggi sotuvlar qisqa vaqt \"kutilmoqda\" bo'lib turishi mumkin. " . CostSweeper::CATCH_UP_DAYS . " kundan eski, tannarxi yozilmagan sotuvlar \"retseptsiz\" deb ko'rsatiladi.",
    ];

    /** One more of them with config('fiscal.refused_ways_out') on */
    private const WAITING_LIMIT = "Puli olingan, cheki hali chiqmagan sotuv ham tushumga kiradi. Uning tannarxi chek chiqqanda yoki smena yopilgach yoziladi, ungacha \"kutilmoqda\" bo'lib turadi va foydaga qo'shilmaydi.";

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

        $hasRecipes = $this->books->storeHasRecipes((int) $store->id);
        // Since when a line without a cost row is still "pending" (a run of the sweeper will take it); null: never
        $pendingSince = $hasRecipes ? CostSweeper::catchUpSince() : null;

        // By day with the recorded cost nothing needs the dishes: the database adds the lines up to one row per shift
        // or day. The estimate at today's cost is computed per variant, so it keeps the dishes
        $daySums = $byDay && $basis === ProfitBasis::RECORDED;
        $lines = [...$this->billed($store, $branches->all(), $from, $to, $byDay, $pendingSince, $daySums), ...$this->online($store, $branches->all(), $from, $to, $branch === null, $zone, $byDay, $pendingSince, $daySums)];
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
            'has_recipes' => $hasRecipes,
            'totals' => $figures + [
                'uncosted' => [
                    'no_recipe' => $total['no_recipe']->toString(),
                    'price_missing' => $total['price_missing']->toString(),
                    'pending' => $total['pending']->toString(),
                ],
                'cost_sources' => self::costSources($total['cost'], $total['cost_ledger_average'], $total['cost_mixed'], $total['cost_recipe_price']),
                'discount' => $discount->toString(),
                'costed_discount' => $total['costed_discount']->toString(),
                'profit_after_discount' => Money::of($figures['profit'])->minus($total['costed_discount'])->toString(),
            ],
            'refunds' => $this->refunds($store, $branches->pluck('id')->all(), $from, $to),
            'rows' => $rows,
            'limits' => RefusedWaysOut::on() ? [...self::LIMITS, self::WAITING_LIMIT] : self::LIMITS,
            'generated_at' => CarbonImmutable::now($zone)->format('Y-m-d H:i'),
        ];
    }

    /**
     * Review L (LH 4): the refunds of the period's shifts, and of them those of bills sold on an earlier business day:
     * they belong to the day the money went back, never to the day of the sale. Not a refund this report's sales do not know
     * of: of a bill voided since (given back and billed again within its shift; a sale whose receipt never came
     * has no paid_at, but its refund, unlike a payment reversed on an unpaid bill, was due a receipt), and of money that
     * was taken again by the period's end (SoldOnce: that payment is no sale of this report either). Taken again on a later day, the refund stays in
     * the closed day it was made, and that later day says `taken_again`: so revenue - amount + taken_again is what the dishes
     * brought in, of one day and of the days added up.
     *
     * @param  array<int, mixed>  $branchIds
     * @return array{count: int, amount: string, taken_again: string, earlier: array{count: int, amount: string, items: list<array{number: string|null, sale_date: string|null, amount: string, method: string}>}}
     */
    private function refunds(Store $store, array $branchIds, string $from, string $to): array
    {
        $refunds = fn () => DB::table('pos_refunds as r')
            ->join('pos_shifts as s', 's.id', '=', 'r.shift_id')
            ->leftJoin('order_bills as b', 'b.id', '=', 'r.bill_id')
            ->where('r.store_id', $store->id)
            ->where('s.store_id', $store->id);
        $rows = $refunds()
            ->leftJoin('payments as p', 'p.id', '=', 'r.payment_id')
            ->leftJoin('pos_shifts as sold', 'sold.id', '=', 'p.shift_id')
            ->whereIn('s.branch_id', $branchIds)
            ->whereBetween('s.business_date', [$from, $to])
            ->whereRaw('not (b.id is not null and b.status = ? and (b.paid_at is not null or coalesce(r.fiscal_status, ?) <> ?))', [BillStatus::VOID->value, BillFiscalizer::NO_RECEIPT, BillFiscalizer::NO_RECEIPT])
            ->orderByDesc('r.id')
            ->selectRaw('r.id, r.amount, (sold.business_date < s.business_date) as earlier')
            ->get();

        [$left, $takenAgain] = $this->takenAgain($store, $refunds, $branchIds, $from, $to);
        $rows = $rows->map(fn (object $row) => (object) ['id' => (int) $row->id, 'amount' => $left[(int) $row->id] ?? Money::of($row->amount), 'earlier' => (bool) $row->earlier])
            ->filter(fn (object $row) => $row->amount->isPositive() || !isset($left[$row->id]))->values();
        $earlier = $rows->filter(fn (object $row) => $row->earlier);
        $sum = fn (\Illuminate\Support\Collection $of) => Money::sum('0', ...$of->pluck('amount')->all())->toString();
        $named = $earlier->take(self::EARLIER_REFUNDS)->mapWithKeys(fn (object $row) => [$row->id => $row->amount->toString()])->all();

        return [
            'count' => $rows->count(),
            'amount' => $sum($rows),
            'taken_again' => $takenAgain->toString(),
            'earlier' => [
                'count' => $earlier->count(),
                'amount' => $sum($earlier),
                'items' => $named === [] ? [] : LateRefundLines::of(PosRefund::where('store_id', $store->id)->whereIn('id', array_keys($named))->get(['id', 'store_id']), $named),
            ],
        ];
    }

    /**
     * Of the refunds of bills reopened since (OrderBill::$reopened_at), what is still given back at the period's end: the
     * bills that repeat a sale (SoldOnce::bills) take the money back, the last refund first. And the money such bills of this
     * period took again of refunds made before it.
     *
     * @param  \Closure(): \Illuminate\Database\Query\Builder  $refunds  r = pos_refunds, s = their shifts, b = their bills
     * @param  array<int, mixed>  $branchIds
     * @return array{0: array<int, Money>, 1: Money} refund id => left
     */
    private function takenAgain(Store $store, \Closure $refunds, array $branchIds, string $from, string $to): array
    {
        $given = $refunds()
            ->where('s.business_date', '<=', $to)
            ->whereNotNull('b.reopened_at')
            ->orderBy('r.created_at')->orderBy('r.id')
            ->get(['r.id', 'r.order_id', 'r.amount', 'r.created_at', 's.business_date']);
        $left = [];
        $takenAgain = Money::zero();
        if ($given->isEmpty()) {
            return [$left, $takenAgain];
        }
        $bills = SoldOnce::bills((int) $store->id, $given->pluck('order_id')->map(fn ($id) => (int) $id)->unique()->values()->all());
        $days = DB::table('pos_shifts')->where('store_id', $store->id)->whereIn('branch_id', $branchIds)
            ->whereIn('id', array_values(array_unique(array_filter(array_column($bills, 'shift_id')))))
            ->pluck('business_date', 'id')->map(fn ($date) => substr((string) $date, 0, 10))->all();
        $byOrder = $given->groupBy('order_id');
        foreach ($given as $refund) {
            $left[(int) $refund->id] = Money::of($refund->amount);
        }
        foreach ($bills as $bill) {
            $day = $days[(int) $bill->shift_id] ?? null;
            if ($day === null || $day > $to) {
                continue;
            }
            $money = $bill->money;
            foreach ($byOrder[$bill->order_id]->reverse() as $refund) {
                if ((string) $refund->created_at > $bill->at || !$money->isPositive()) {
                    continue;
                }
                $taken = Money::min($money, $left[(int) $refund->id]);
                $left[(int) $refund->id] = $left[(int) $refund->id]->minus($taken);
                $money = $money->minus($taken);
                if ($day >= $from && substr((string) $refund->business_date, 0, 10) < $from) {
                    $takenAgain = $takenAgain->plus($taken);
                }
            }
        }

        return [$left, $takenAgain];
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

    /**
     * The cost by where its prices came from. The three parts are summed exactly and rounded alike; the largest one
     * takes what rounding left (the cost itself is a sum of rounded group sums), so the three add up to the cost and
     * a report whose every line is of one source shows 0.00 in the other two.
     *
     * @return array{ledger_average: array{cost: string, share: string|null}, mixed: array{cost: string, share: string|null}, recipe_price: array{cost: string, share: string|null}}
     */
    private static function costSources(Money $cost, BigDecimal $average, BigDecimal $mixed, BigDecimal $journal): array
    {
        $exact = ['ledger_average' => $average, 'mixed' => $mixed, 'recipe_price' => $journal];
        $largest = 'recipe_price';
        foreach ($exact as $source => $amount) {
            if ($amount->isGreaterThan($exact[$largest])) {
                $largest = $source;
            }
        }
        $rest = $cost;
        $parts = [];
        foreach ($exact as $source => $amount) {
            if ($source !== $largest) {
                $parts[$source] = Money::min($rest, Money::of($amount->isNegative() ? '0' : $amount->toScale(2, RoundingMode::HalfUp)->__toString()));
                $rest = $rest->minus($parts[$source]);
            }
        }
        $parts[$largest] = $rest;
        $part = fn (Money $amount) => ['cost' => $amount->toString(), 'share' => self::percent($amount, $cost)];

        return [
            'ledger_average' => $part($parts['ledger_average']),
            'mixed' => $part($parts['mixed']),
            'recipe_price' => $part($parts['recipe_price']),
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
     * The lines on the sold bills of the period's shifts, summed per dish as sold (and per business day when asked).
     *
     * @param  list<Branch>  $branches
     * @return list<array<string, mixed>>
     */
    private function billed(Store $store, array $branches, string $from, string $to, bool $byDay, ?CarbonImmutable $pendingSince, bool $daySums = false): array
    {
        if ($branches === []) {
            return [];
        }
        $shifts = [];
        // The shifts the sweeper still looks at: a business day inside its catch-up window, or still open
        $recent = [];
        $rows = DB::table('pos_shifts')
            ->where('store_id', $store->id)
            ->whereIn('branch_id', array_map(fn (Branch $branch) => (int) $branch->id, $branches))
            ->whereBetween('business_date', [$from, $to])
            ->get(['id', 'business_date', 'status']);
        foreach ($rows as $row) {
            $shifts[(int) $row->id] = (string) $row->business_date;
            if ($pendingSince !== null && ((string) $row->status === ShiftStatus::OPEN->value || substr((string) $row->business_date, 0, 10) >= $pendingSince->toDateString())) {
                $recent[] = (int) $row->id;
            }
        }
        if ($shifts === []) {
            return [];
        }
        // Integers of our own query, written into the statement (SELECT's bindings would have to be ordered by hand)
        $pending = $recent === [] ? 'false' : 'oi.deleted_at is null and b.shift_id in (' . implode(',', $recent) . ')';

        $query = self::billedLines((int) $store->id, array_keys($shifts))
            ->when($byDay, fn ($query) => $query->groupBy('b.shift_id')->addSelect('b.shift_id'));

        if (!$daySums) {
            return $query
                ->groupBy('oi.product_variant_id', 'oi.product_name', 'oi.variant_name', 'oi.unit')
                ->groupByRaw('(oi.combo_parts is not null or oi.set_parts is not null)')
                ->selectRaw('oi.product_variant_id, oi.product_name, oi.variant_name, oi.unit, (oi.combo_parts is not null or oi.set_parts is not null) as composite, '
                    . self::sums(SoldOnce::QUANTITY, SoldOnce::AMOUNT, SoldOnce::DISCOUNT, $pending))
                ->get()->map(fn (object $row) => self::lineOf($row, $byDay ? $shifts[(int) $row->shift_id] : null))->all();
        }

        // One row per shift, with the figures the rows per dish and shift add up to. The only figure that is rounded
        // per dish and shift is the cost (COST_SHARE), and only a line billed in part has a share that is not whole
        // tiyin (a line billed whole costs its cost_total): round(whole + parts) = whole + round(parts). So only the
        // lines billed in part keep their dish in the grouping; a month is then a few hundred groups, not one per
        // dish and shift (10 000). The equation needs shares that are not negative: `odd` reports a negative
        // quantity (no code path bills one), and such a period is added up the long way
        $part = "c.status = 'costed' and " . SoldOnce::QUANTITY . ' is distinct from c.quantity';
        $dish = array_map(
            fn (string $key) => "(case when {$part} then {$key} end)",
            ['oi.product_variant_id', 'oi.product_name', 'oi.variant_name', 'oi.unit', '(oi.combo_parts is not null or oi.set_parts is not null)'],
        );
        $query->groupByRaw(implode(', ', $dish))->selectRaw(
            self::sums(SoldOnce::QUANTITY, SoldOnce::AMOUNT, SoldOnce::DISCOUNT, $pending)
            . ", coalesce(bool_or(c.status = 'costed' and (bi.quantity < 0 or c.quantity < 0)), false) as odd",
        );
        $rows = DB::query()->fromSub($query, 'l')->groupBy('l.shift_id')->selectRaw('l.shift_id, bool_or(l.odd) as odd, ' . self::SUMMED)->get();
        if ($rows->contains(fn (object $row) => (bool) $row->odd)) {
            return $this->billed($store, $branches, $from, $to, $byDay, $pendingSince);
        }

        return $rows->map(fn (object $row) => self::lineOf($row, $byDay ? $shifts[(int) $row->shift_id] : null))->all();
    }

    /**
     * THE lines sold on these shifts, one row per billed line, with no select list: bi = order_bill_items, b = order_bills,
     * oi = order_items, c = order_item_costs (left), again = what the bill only repeats (SoldOnce::QUANTITY, AMOUNT and
     * DISCOUNT are the parts it sold). The day story (App\Domain\Pos\Reports\DayStory\DaySales) reads the same rows.
     *
     * @param  list<int>  $shiftIds  the store's own
     */
    public static function billedLines(int $storeId, array $shiftIds): Builder
    {
        return DB::table('order_bill_items as bi')
            ->join('order_bills as b', 'b.id', '=', 'bi.bill_id')
            ->join('order_items as oi', 'oi.id', '=', 'bi.order_item_id')
            // The store is named on the cost rows too (the tenant policy does the same for a tenant transaction)
            ->leftJoin('order_item_costs as c', fn ($join) => $join->on('c.order_item_id', '=', 'oi.id')->where('c.store_id', '=', $storeId))
            ->where('b.store_id', $storeId)
            ->tap(fn (Builder $query) => CoveredOrders::sold($query, 'b'))
            ->whereIn('b.shift_id', $shiftIds)
            // The parts of a combo are zero-priced kitchen lines: the combo line carries the money and the cost
            ->whereNull('oi.combo_parent_id')
            // Voided after its bill was paid (a refunded order cancelled while cooking): not served, not a sale. L review
            // F2: voided after the bill's shift was closed, it stays that day's sale (the refund is the later day's)
            ->where(fn ($query) => $query->whereNull('oi.voided_at')->orWhereExists(fn ($query) => $query->selectRaw('1')->from('pos_shifts as sold')
                ->whereColumn('sold.id', 'b.shift_id')->where('sold.store_id', $storeId)
                ->where('sold.status', '!=', ShiftStatus::OPEN->value)->whereColumn('sold.closed_at', '<=', 'oi.voided_at')))
            // Paid again after an earlier bill was given back: sold and costed on that bill's day, here only what goes over it
            ->leftJoinSub(SoldOnce::lines($storeId), 'again', 'again.bill_item_id', '=', 'bi.id')
            ->whereRaw(SoldOnce::SOLD);
    }

    /**
     * THE lines of delivered online orders, one row per live line: orders, oi = the line (with `composite` and `order_lines`),
     * c = order_item_costs (left).
     *
     * @param  Builder  $orders  narrowed by one of DayReport::onlineScopes()
     */
    public static function onlineLines(int $storeId, Builder $orders): Builder
    {
        // The live lines of ONE order, each with the sum of them all (what the discount is shared among). LATERAL: it
        // is read per order, through the index on order_items (order_id). Written as a plain join PostgreSQL chose,
        // for a month of one store's online orders, to read every line of every store instead
        $live = DB::table('order_items as i')
            ->whereColumn('i.order_id', 'orders.id')
            ->whereNull('i.deleted_at')
            ->whereNull('i.voided_at')
            ->whereNull('i.combo_parent_id')
            ->selectRaw('i.id, i.product_variant_id, i.product_name, i.variant_name, i.unit, (i.combo_parts is not null or i.set_parts is not null) as composite, '
                . 'i.quantity, i.total_price, i.modifiers_total, sum(i.total_price) over () as order_lines');

        return $orders
            ->joinLateral($live, 'oi')
            ->leftJoin('order_item_costs as c', fn ($join) => $join->on('c.order_item_id', '=', 'oi.id')->where('c.store_id', '=', $storeId));
    }

    /**
     * The lines of the delivered online orders that did not pass the till (DayReport::onlineScopes).
     *
     * @param  list<Branch>  $branches
     * @return list<array<string, mixed>>
     */
    private function online(Store $store, array $branches, string $from, string $to, bool $wholeStore, string $zone, bool $byDay, ?CarbonImmutable $pendingSince, bool $daySums = false): array
    {
        // A moment of our own making (Y-m-d H:i:s), written into the statement
        $pending = $pendingSince === null ? 'false' : "orders.created_at >= '" . $pendingSince->format('Y-m-d H:i:s') . "'";
        $discount = self::ONLINE_DISCOUNT;

        $starts = [0 => PosSettings::timeOf(null)];
        foreach ($branches as $branch) {
            $starts[(int) $branch->id] = PosSettings::timeOf($branch->getAttribute('business_day_starts_at'));
        }

        $lines = [];
        foreach ($this->days->onlineScopes($store, $branches, $from, $to, $wholeStore) as $branchId => $scope) {
            $query = self::onlineLines((int) $store->id, $scope(DB::table('orders')))
                ->groupBy('oi.product_variant_id', 'oi.product_name', 'oi.variant_name', 'oi.unit', 'oi.composite')
                ->selectRaw('oi.product_variant_id, oi.product_name, oi.variant_name, oi.unit, oi.composite, '
                    . self::sums('oi.quantity', 'oi.total_price', $discount, $pending));
            if ($byDay) {
                // The business day an order counts on: its local moment (HandOver) minus the branch's day start. The zone
                // is one PHP knows (StoreTimezone) and the start is HH:MM (PosSettings::timeOf): written into the
                // statement, because SELECT and GROUP BY must hold the very same expression
                $day = sprintf("((((%s at time zone 'UTC') at time zone '%s') - interval '%s:00')::date)::text", HandOver::AT, str_replace("'", "''", $zone), preg_replace('/[^0-9:]/', '', $starts[$branchId]));
                $query->selectRaw("{$day} as day")->groupByRaw($day);
            }
            $rows = $daySums
                ? DB::query()->fromSub($query, 'l')->groupBy('l.day')->selectRaw('l.day, ' . self::SUMMED)->get()
                : $query->get();
            foreach ($rows as $row) {
                $lines[] = self::lineOf($row, $byDay ? (string) $row->day : null);
            }
        }

        return $lines;
    }

    /**
     * The select list of the sums of one line set: $quantity, $amount and $discount are what the row bills of its
     * line; $pending is the SQL condition under which a line without a cost row will still be costed by the sweeper
     * (otherwise it is counted as without a recipe).
     */
    private static function sums(string $quantity, string $amount, string $discount, string $pending): string
    {
        return "sum({$quantity}) as quantity, coalesce(sum({$amount}), 0) as revenue, "
            . sprintf(self::COSTED_AMOUNT, $amount) . ' as costed_revenue, '
            . sprintf(self::COST_SHARE, $quantity) . ' as cost, '
            . sprintf(self::COST_BY_SOURCE, CostBook::SOURCE_LEDGER_AVERAGE, $quantity) . ' as cost_ledger_average, '
            . sprintf(self::COST_BY_SOURCE, CostBook::SOURCE_MIXED, $quantity) . ' as cost_mixed, '
            . sprintf(self::COST_BY_SOURCE, CostBook::SOURCE_RECIPE_PRICE, $quantity) . ' as cost_recipe_price, '
            . "round(coalesce(sum({$discount}), 0), 2) as discount, "
            . "round(coalesce(sum(case when c.status = 'costed' then {$discount} end), 0), 2) as costed_discount, "
            . "coalesce(sum(case when c.status = 'no_recipe' or (c.order_item_id is null and not ({$pending})) then {$amount} end), 0) as no_recipe, "
            . "coalesce(sum(case when c.status = 'partial' then {$amount} end), 0) as price_missing, "
            . "coalesce(sum(case when c.order_item_id is null and ({$pending}) then {$amount} end), 0) as pending";
    }

    /**
     * @return array<string, mixed>
     */
    private static function lineOf(object $row, ?string $day): array
    {
        return [
            'day' => $day,
            // A row summed by day (SUMMED) names no dish
            'product_variant_id' => ($row->product_variant_id ?? null) !== null ? (int) $row->product_variant_id : null,
            'product_name' => (string) ($row->product_name ?? ''),
            'variant_name' => (string) ($row->variant_name ?? ''),
            'unit' => (string) ($row->unit ?? ''),
            'composite' => (bool) ($row->composite ?? false),
            'quantity' => BigDecimal::of((string) $row->quantity),
            'revenue' => Money::of($row->revenue),
            'costed_revenue' => Money::of($row->costed_revenue),
            'cost' => Money::of($row->cost),
            'cost_ledger_average' => BigDecimal::of((string) $row->cost_ledger_average),
            'cost_mixed' => BigDecimal::of((string) $row->cost_mixed),
            'cost_recipe_price' => BigDecimal::of((string) $row->cost_recipe_price),
            'discount' => Money::of($row->discount),
            'costed_discount' => Money::of($row->costed_discount),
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
            foreach (['costed_revenue', 'cost', 'costed_discount', 'no_recipe', 'price_missing', 'pending'] as $key) {
                $line[$key] = Money::zero();
            }
            // Today's journal price: nothing of this estimate is a ledger average
            $line['cost_ledger_average'] = $line['cost_mixed'] = $line['cost_recipe_price'] = BigDecimal::zero();
            $variantId = $line['product_variant_id'];
            $cost = $variantId === null || $line['composite'] ? null : ($costs[$variantId] ??= $calculator->variant($variantId));
            if ($cost === null || $cost->status === CostStatus::NO_RECIPE) {
                $line['no_recipe'] = $line['revenue'];
            } elseif ($cost->status === CostStatus::PRICE_MISSING) {
                $line['price_missing'] = $line['revenue'];
            } else {
                $amount = BigDecimal::of((string) $cost->total($line['quantity']));
                $line['costed_revenue'] = $line['revenue'];
                $line['costed_discount'] = $line['discount'];
                $line['cost'] = Money::of($amount->isNegative() ? '0' : $amount->__toString());
                $line['cost_recipe_price'] = $amount->isNegative() ? BigDecimal::zero() : $amount;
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
     * Every discount of the same sales (`discount` of the totals; the part on the covered lines comes with the
     * lines: sums()): of the sold bills of the period's shifts, and of the online orders.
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
                ->tap(fn (Builder $query) => CoveredOrders::sold($query, 'b'))
                ->where('s.store_id', $store->id)
                ->whereIn('s.branch_id', array_map(fn (Branch $branch) => (int) $branch->id, $branches))
                ->whereBetween('s.business_date', [$from, $to])
                ->leftJoinSub(DB::query()->fromSub(SoldOnce::lines((int) $store->id), 'l')->groupBy('l.bill_id')->selectRaw('l.bill_id, sum(l.discount) as discount'), 'again', 'again.bill_id', '=', 'b.id')
                ->sum(DB::raw('b.discount - coalesce(again.discount, 0)')));
        }
        foreach ($this->days->onlineScopes($store, $branches, $from, $to, $wholeStore) as $scope) {
            $discount = $discount->plus($scope(DB::table('orders'))->sum('orders.discount'));
        }

        return $discount;
    }

    /**
     * @return array{quantity: BigDecimal, revenue: Money, costed_revenue: Money, cost: Money, cost_ledger_average: BigDecimal, cost_mixed: BigDecimal, cost_recipe_price: BigDecimal, costed_discount: Money, no_recipe: Money, price_missing: Money, pending: Money}
     */
    private static function blank(): array
    {
        $zero = Money::zero();

        return ['quantity' => BigDecimal::zero(), 'revenue' => $zero, 'costed_revenue' => $zero, 'cost' => $zero, 'cost_ledger_average' => BigDecimal::zero(), 'cost_mixed' => BigDecimal::zero(), 'cost_recipe_price' => BigDecimal::zero(), 'costed_discount' => $zero, 'no_recipe' => $zero, 'price_missing' => $zero, 'pending' => $zero];
    }

    /**
     * @param  array{quantity: BigDecimal, revenue: Money, costed_revenue: Money, cost: Money, cost_ledger_average: BigDecimal, cost_mixed: BigDecimal, cost_recipe_price: BigDecimal, costed_discount: Money, no_recipe: Money, price_missing: Money, pending: Money}  $sums
     * @param  array<string, mixed>  $line
     * @return array{quantity: BigDecimal, revenue: Money, costed_revenue: Money, cost: Money, cost_ledger_average: BigDecimal, cost_mixed: BigDecimal, cost_recipe_price: BigDecimal, costed_discount: Money, no_recipe: Money, price_missing: Money, pending: Money}
     */
    private static function add(array $sums, array $line): array
    {
        $sums['quantity'] = $sums['quantity']->plus($line['quantity']);
        $sums['cost_ledger_average'] = $sums['cost_ledger_average']->plus($line['cost_ledger_average']);
        $sums['cost_mixed'] = $sums['cost_mixed']->plus($line['cost_mixed']);
        $sums['cost_recipe_price'] = $sums['cost_recipe_price']->plus($line['cost_recipe_price']);
        foreach (['revenue', 'costed_revenue', 'cost', 'costed_discount', 'no_recipe', 'price_missing', 'pending'] as $key) {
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
