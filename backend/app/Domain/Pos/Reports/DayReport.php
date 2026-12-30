<?php

namespace App\Domain\Pos\Reports;

use App\Domain\Fiscal\RefusedWaysOut;
use App\Domain\Pos\Billing\BillStatus;
use App\Domain\Pos\Billing\CoveredOrders;
use App\Domain\Pos\Billing\HandOver;
use App\Domain\Pos\Billing\SoldOnce;
use App\Domain\Pos\Contracts\PosTender;
use App\Domain\Pos\Setup\PosSettings;
use App\Domain\Pos\Shifts\CashMovementType;
use App\Domain\Pos\Shifts\DrawerLedger;
use App\Domain\Pos\Shifts\OpeningCheck;
use App\Enums\OrderChannel;
use App\Enums\OrderStatus;
use App\Models\Branch;
use App\Models\PosShift;
use App\Models\Store;
use App\Models\User;
use App\Support\Money;
use App\Support\Quantity;
use App\Support\StoreTimezone;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Wave H (docs/H_DESIGN.md 2): one business day of a store (or of some of its branches) as the nightly Telegram
 * report, GET /owner/reports/day and the accounting export read it.
 *
 * Not a second report engine: the till part is the SUM of the day's shift reports (ReportShifts::report: the frozen Z
 * of a closed shift, the X of an open one), so "the day's takings = the sum of the day's Z reports" holds by
 * construction, to the tiyin. A key an older Z report lacks counts as zero.
 *
 * `voids` is the one figure that is not a sum of the Z reports: a shift report counts the lines voided in its BRANCH
 * during its time, so two tills of a branch open at the same moment both hold the same void. The day counts each
 * voided line once: the lines voided in a branch within the union of the times of its shifts of the day.
 *
 * Beside the till:
 * - `online`: delivered orders of a non-POS channel placed (a cash pickup: handed over, HandOver) within the business day that have no payment on any shift
 *   (money that did not pass the till). An online order paid at the till is in the shift already and is not counted
 *   again. `grand_total` = sales.received + online.revenue + late_payments.amount;
 * - `late_payments`: the sum of the shift reports' `late_payments` — money a till took offline that reached the
 *   server after its shift was closed, adopted by a shift of THIS day (ShiftReport). Not in `sales` or `by_tender`
 *   (the equality with the Z reports' sales stays), but revenue of this day: counted once, in `grand_total`. The day
 *   is the adopting shift's business day: till money is dated by its shift, and the closed shift's Z is frozen;
 * - `unassigned_payments`: payments taken on a terminal that belong to no shift (an offline payment that arrived
 *   after its shift was closed: PosSyncApplier, until the till's next shift adopts it — then it is that day's
 *   `late_payments`). On their own line, never in the takings: the equality with the Z
 *   reports stays. A payment of an order the online part counts is not here: an order is in one of the two;
 * - `top_products`: the best sellers among the dishes on the bills paid on the day's shifts, whatever became of the order
 *   since, and the online orders (voided lines left out). A dish split between two days' shifts counts on each by the part
 *   its bill sold (SoldOnce);
 * - `repayments`, `deposits` (wave L): debts returned and booking advances taken on the day's shifts: money that is
 *   not takings; `cash.drawer`: the drawers of the day line by line, opening + in - out = expected. Not a sum of the
 *   shifts: cash handed on from one shift to the next on the same till is counted once (DrawerLedger::ofDay);
 *   `cash.tills`: how many drawers it adds up;
 * - `compare`: sales.received against the day before and the same weekday a week before, always recomputed.
 *
 * The day is the branch's business day (branches.business_day_starts_at) in the store's time zone; a moment is
 * compared as its UTC instant. Money is a decimal string; nothing here is a float. Reads only, no locks; every query
 * names the store (the scheduler and the queue run without a tenant binding).
 */
final class DayReport
{
    /** The best sellers kept in a report. */
    public const TOP_LIMIT = 10;

    private const COUNT_AMOUNT = 'array{count: int, amount: string}';

    private const COUNT_AMOUNT_CASH = 'array{count: int, amount: string, cash: string}';

    /** The till and online figures of the day (DayReport::summary()). */
    public const SUMMARY_FIELDS = 'business_date: string, timezone: string, generated_at: string, basis: string, final: bool, store: array{id: int, name: string}, sales: array{bills: int, received: string, refunded: string, net: string, bills_total: string, subtotal: string, discount: string, room_fee: string, min_spend_topup: string, service_charge: string, place_fee: string, packaging: string, average_bill: string}, by_tender: list<array{tender: string, count: int, amount: string}>, by_waiter: list<array{waiter_id: int|null, name: string|null, orders: int, bills: int, amount: string, service_charge: string}>, discounts: array{count: int, amount: string, offline: ' . self::COUNT_AMOUNT . ', complimentary: ' . self::COUNT_AMOUNT . '}, voids: ' . self::COUNT_AMOUNT . ', refunds: array{count: int, amount: string, by_method: list<array{method: string, count: int, amount: string}>, late: array{count: int, amount: string, items: list<' . \App\Domain\Pos\Billing\LateRefundLines::LINE . '>}}, cash: array{purchases: string, cash_out: string, wages: string, total: string, by_category: list<array{type: string, category: string|null, amount: string}>, tills: int, drawer: ' . DrawerLedger::SHAPE . '}, repayments: ' . self::COUNT_AMOUNT_CASH . ', deposits: array{taken: ' . self::COUNT_AMOUNT_CASH . ', refunded: ' . self::COUNT_AMOUNT_CASH . '}, batch_writeoffs: array{count: int, items: list<array{product_id: int, product_name: string|null, unit: string, reason: string, reason_label: string, quantity: int|float}>}, shifts: list<array{uuid: string, branch_id: int, branch_name: string|null, device_name: string|null, z_number: int|null, status: string, opened_by: string|null, opened_at: string|null, closed_at: string|null, bills: int, received: string, refunded: string, net: string, opening_check: ' . OpeningCheck::SHAPE . '}>, branches: list<array{branch_id: int, name: string, bills: int, received: string, refunded: string, net: string, open_shifts: int, online_orders: int, online_revenue: string}>, online: array{orders: int, revenue: string}, late_payments: ' . \App\Domain\Pos\Shifts\ShiftReport::LATE_PAYMENTS . ', grand_total: string';

    /** GET /owner/reports/day and the Telegram report (DayReport::build()). */
    public const REPORT = 'array{' . self::SUMMARY_FIELDS . ', unassigned_payments: ' . self::COUNT_AMOUNT . ', top_products: list<array{name: string, quantity: int|float, revenue: string, orders: int}>, compare: array{previous_day: array{date: string, received: string, percent: int|null}, previous_week: array{date: string, received: string, percent: int|null}}}';

    public function __construct(
        private readonly ReportShifts $shifts,
    ) {}

    /**
     * Every branch of the store, as a report of the whole store takes them (build(), summary() and totals() then
     * also count the online orders that have no branch).
     *
     * @return list<Branch>
     */
    public function branchesOf(Store $store): array
    {
        return array_values(Branch::where('store_id', $store->id)->orderBy('id')->get()->all());
    }

    /**
     * The whole day report (REPORT).
     *
     * @param  list<Branch>  $branches  the store's branches the report covers
     * @param  string  $businessDate  YYYY-MM-DD
     * @param  bool  $wholeStore  the report is of the whole store: online orders without a branch count too
     * @return array<string, mixed>
     */
    public function build(Store $store, array $branches, string $businessDate, bool $wholeStore = false): array
    {
        $branches = $this->own($store, $branches);
        $shifts = $this->shifts->forDay((int) $store->id, $this->ids($branches), $businessDate);
        $report = $this->assemble($store, $branches, $businessDate, $wholeStore, $shifts);

        $date = CarbonImmutable::parse($businessDate, 'UTC');
        $compare = [];
        foreach (['previous_day' => $date->subDay(), 'previous_week' => $date->subDays(7)] as $key => $day) {
            $previous = $this->till($this->shifts->forDay((int) $store->id, $this->ids($branches), $day->toDateString()))['sales']['received'];
            $compare[$key] = [
                'date' => $day->toDateString(),
                'received' => $previous,
                'percent' => self::percentChange($previous, $report['sales']['received']),
            ];
        }

        return $report + [
            'unassigned_payments' => $this->unassignedPayments($store, $branches, $businessDate),
            'top_products' => $this->topProducts($store, $branches, $businessDate, $wholeStore, $shifts->pluck('id')->all()),
            'compare' => $compare,
        ];
    }

    /**
     * The day's till and online figures without the best sellers, the comparison and the payments outside shifts
     * (SUMMARY_FIELDS): what a table of many days needs (the accounting export's "Kunlar" sheet).
     *
     * @param  list<Branch>  $branches
     * @return array<string, mixed>
     */
    public function summary(Store $store, array $branches, string $businessDate, bool $wholeStore = false): array
    {
        $branches = $this->own($store, $branches);

        return $this->assemble($store, $branches, $businessDate, $wholeStore, $this->shifts->forDay((int) $store->id, $this->ids($branches), $businessDate));
    }

    /**
     * Many days at once (the accounting export's "Kunlar" sheet): per business day and branch that has a shift or an
     * online order, the figures summary() gives for that day and branch — the same sum of the same shift reports
     * (till()) — from one read of the period's shifts and one online query per branch. `branch_id` null: the online
     * orders without a branch (a whole-store report). By day, then by branch.
     *
     * An online order's day is the local date of the moment it was placed minus the branch's day start: the day
     * dayBounds() puts it in.
     *
     * @param  list<Branch>  $branches
     * @return list<array{business_date: string, branch_id: int|null, sales: array<string, mixed>, by_tender: list<array{tender: string, count: int, amount: string}>, discounts: array<string, mixed>, late_payments: array{count: int, amount: string, cash: string, tips?: string}, online: array{orders: int, revenue: string}}>
     */
    public function days(Store $store, array $branches, string $from, string $to, bool $wholeStore = false): array
    {
        $branches = $this->own($store, $branches);
        $shifts = $this->shifts->between((int) $store->id, $this->ids($branches), $from, $to);
        [$openers, $devices] = $this->names($shifts);
        /** @var array<string, array<int, \Illuminate\Support\Collection<int, PosShift>>> $tills */
        $tills = [];
        foreach ($shifts->groupBy(fn (PosShift $shift) => $shift->business_date->toDateString() . '|' . (int) $shift->branch_id) as $key => $group) {
            [$date, $branchId] = explode('|', (string) $key);
            $tills[$date][(int) $branchId] = $group->values();
        }

        $zone = StoreTimezone::of($store);
        $starts = [0 => PosSettings::timeOf(null)];
        foreach ($branches as $branch) {
            $starts[(int) $branch->id] = PosSettings::timeOf($branch->getAttribute('business_day_starts_at'));
        }
        $online = [];
        foreach ($this->onlineScopes($store, $branches, $from, $to, $wholeStore) as $branchId => $scope) {
            $rows = $scope(DB::table('orders'))
                ->selectRaw('((((' . HandOver::AT . " at time zone 'UTC') at time zone ?) - ?::interval)::date)::text as day, count(*) as orders, coalesce(sum(orders.total_price), 0) as revenue", [$zone, $starts[$branchId] . ':00'])
                ->groupByRaw('1')
                ->get();
            foreach ($rows as $row) {
                $online[(string) $row->day][$branchId] = ['orders' => (int) $row->orders, 'revenue' => Money::of($row->revenue)->toString()];
            }
        }

        $dates = array_unique([...array_keys($tills), ...array_keys($online)]);
        sort($dates);
        $result = [];
        foreach ($dates as $date) {
            foreach ([...$this->ids($branches), 0] as $branchId) {
                if (!isset($tills[$date][$branchId]) && !isset($online[$date][$branchId])) {
                    continue;
                }
                $till = $this->till($tills[$date][$branchId] ?? new \Illuminate\Support\Collection(), $openers, $devices);
                $result[] = [
                    'business_date' => (string) $date,
                    'branch_id' => $branchId ?: null,
                    'sales' => $till['sales'],
                    'by_tender' => $till['by_tender'],
                    'discounts' => $till['discounts'],
                    'late_payments' => $till['late_payments'],
                    'online' => $online[$date][$branchId] ?? ['orders' => 0, 'revenue' => '0.00'],
                ];
            }
        }

        return $result;
    }

    /**
     * The few figures a sent report is remembered and compared by (owner_report_runs.totals): the takings, the bills,
     * the online part and which shifts were still open.
     *
     * @param  list<Branch>  $branches
     * @return array{bills: int, received: string, refunded: string, net: string, late: string, online_orders: int, online_revenue: string, shifts: int, open_shifts: int}
     */
    public function totals(Store $store, array $branches, string $businessDate, bool $wholeStore = false): array
    {
        $branches = $this->own($store, $branches);
        $shifts = $this->shifts->forDay((int) $store->id, $this->ids($branches), $businessDate);
        $till = $this->till($shifts);
        $online = $this->online($store, $branches, $businessDate, $wholeStore);

        return [
            'bills' => $till['sales']['bills'],
            'received' => $till['sales']['received'],
            'refunded' => $till['sales']['refunded'],
            'net' => $till['sales']['net'],
            // Wave X round 2: late money the day's shifts adopted (revenue of the day outside `received`)
            'late' => $till['late_payments']['amount'],
            'online_orders' => array_sum(array_column($online, 'orders')),
            'online_revenue' => Money::sum(...array_column($online, 'revenue'))->toString(),
            'shifts' => $shifts->count(),
            'open_shifts' => $shifts->filter(fn (PosShift $shift) => $shift->isOpen())->count(),
        ];
    }

    /**
     * The change from $previous to $current in whole percent (half away from zero), in tiyin integers; null when
     * there is nothing to compare with (the earlier amount is zero).
     */
    public static function percentChange(string $previous, string $current): ?int
    {
        $before = Money::of($previous)->toTiyin();
        if ($before <= 0) {
            return null;
        }
        $change = (Money::of($current)->toTiyin() - $before) * 100;

        return intdiv(abs($change) * 2 + $before, $before * 2) * ($change < 0 ? -1 : 1);
    }

    /**
     * [start, end) of a business day in UTC: from the day start (HH:MM, the store's local time) to the next one.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public static function dayBounds(string $businessDate, string $timezone, string $dayStart): array
    {
        $next = CarbonImmutable::parse($businessDate, $timezone)->addDay()->toDateString();

        return [
            CarbonImmutable::parse("{$businessDate} {$dayStart}", $timezone)->utc(),
            CarbonImmutable::parse("{$next} {$dayStart}", $timezone)->utc(),
        ];
    }

    /**
     * @param  list<Branch>  $branches
     * @param  \Illuminate\Support\Collection<int, PosShift>  $shifts
     * @return array<string, mixed>
     */
    private function assemble(Store $store, array $branches, string $businessDate, bool $wholeStore, \Illuminate\Support\Collection $shifts): array
    {
        $till = $this->till($shifts);
        $online = $this->online($store, $branches, $businessDate, $wholeStore);
        $onlineRevenue = Money::sum(...array_column($online, 'revenue'));

        $rows = [];
        foreach ($branches as $branch) {
            $own = $till['shifts']->where('branch_id', (int) $branch->id);
            $received = Money::sum(...$own->pluck('received')->all());
            $refunded = Money::sum(...$own->pluck('refunded')->all());
            $rows[] = [
                'branch_id' => (int) $branch->id,
                'name' => (string) $branch->name,
                'bills' => (int) $own->sum('bills'),
                'received' => $received->toString(),
                'refunded' => $refunded->toString(),
                'net' => $received->minus($refunded)->toString(),
                'open_shifts' => $own->where('status', 'open')->count(),
                'online_orders' => $online[(int) $branch->id]['orders'] ?? 0,
                'online_revenue' => $online[(int) $branch->id]['revenue'] ?? '0.00',
            ];
        }

        $names = [];
        foreach ($branches as $branch) {
            $names[(int) $branch->id] = (string) $branch->name;
        }

        return [
            'business_date' => $businessDate,
            'timezone' => StoreTimezone::of($store),
            'generated_at' => now()->toIso8601String(),
            // The till part follows the shifts (payments by shift), not the orders' calendar day
            'basis' => 'shifts',
            // false while a shift of the day is still open: its figures are an X report as of now
            'final' => $till['shifts']->where('status', 'open')->isEmpty(),
            'store' => ['id' => (int) $store->id, 'name' => (string) $store->name],
            'sales' => $till['sales'],
            'by_tender' => $till['by_tender'],
            'by_waiter' => $till['by_waiter'],
            'discounts' => $till['discounts'],
            'voids' => $this->voids($store, $shifts),
            'refunds' => $till['refunds'],
            'cash' => $till['cash'],
            // Wave L: money of the day that is not its takings (its cash part is in `cash.drawer`)
            'repayments' => $till['repayments'],
            'deposits' => $till['deposits'],
            'batch_writeoffs' => $till['batch_writeoffs'],
            'shifts' => $till['shifts']->map(fn (array $row) => ['branch_name' => $names[$row['branch_id']] ?? null] + $row)
                ->map(fn (array $row) => [
                    'uuid' => $row['uuid'], 'branch_id' => $row['branch_id'], 'branch_name' => $row['branch_name'], 'device_name' => $row['device_name'],
                    'z_number' => $row['z_number'], 'status' => $row['status'], 'opened_by' => $row['opened_by'], 'opened_at' => $row['opened_at'],
                    'closed_at' => $row['closed_at'], 'bills' => $row['bills'], 'received' => $row['received'], 'refunded' => $row['refunded'], 'net' => $row['net'],
                    'opening_check' => $row['opening_check'],
                ])->values()->all(),
            'branches' => $rows,
            'online' => ['orders' => array_sum(array_column($online, 'orders')), 'revenue' => $onlineRevenue->toString()],
            // Wave X round 2: money of an earlier, closed shift that a shift of this day adopted: this day's revenue,
            // outside `sales` (see the class comment)
            'late_payments' => $till['late_payments'],
            'grand_total' => Money::of($till['sales']['received'])->plus($onlineRevenue)->plus($till['late_payments']['amount'])->toString(),
        ];
    }

    /**
     * The sum of the shifts' reports (all but the voids: voids()).
     *
     * @param  \Illuminate\Support\Collection<int, PosShift>  $shifts
     * @param  \Illuminate\Support\Collection<int, string>|null  $openers  names by user id, when the caller read them already (days())
     * @param  \Illuminate\Support\Collection<int, string>|null  $devices  names by device id, likewise
     * @return array{sales: array<string, mixed>, by_tender: list<array{tender: string, count: int, amount: string}>, by_waiter: list<array<string, mixed>>, discounts: array<string, mixed>, late_payments: array{count: int, amount: string, cash: string, tips?: string}, refunds: array<string, mixed>, cash: array<string, mixed>, repayments: array{count: int, amount: string, cash: string}, deposits: array<string, array{count: int, amount: string, cash: string}>, batch_writeoffs: array<string, mixed>, shifts: \Illuminate\Support\Collection<int, array{uuid: string, branch_id: int, device_name: string|null, z_number: int|null, status: string, opened_by: string|null, opened_at: string, closed_at: string|null, bills: int, received: string, refunded: string, net: string, opening_check: array{previous_close: string, difference: string, reason: string|null, note: string|null}|null}>}
     */
    private function till(\Illuminate\Support\Collection $shifts, ?\Illuminate\Support\Collection $openers = null, ?\Illuminate\Support\Collection $devices = null): array
    {
        $money = array_fill_keys(['received', 'refunded', 'bills_total', 'subtotal', 'discount', 'room_fee', 'min_spend_topup', 'service_charge', 'place_fee', 'packaging'], Money::zero());
        $bills = 0;
        $tenders = [];
        foreach (PosTender::cases() as $tender) {
            $tenders[$tender->value] = ['tender' => $tender->value, 'count' => 0, 'amount' => Money::zero()];
        }
        $waiters = [];
        $discounts = ['count' => 0, 'amount' => Money::zero(), 'offline' => ['count' => 0, 'amount' => Money::zero()], 'complimentary' => ['count' => 0, 'amount' => Money::zero()]];
        $late = ['count' => 0, 'amount' => Money::zero(), 'cash' => Money::zero(), 'tips' => Money::zero()];
        $refunds = ['count' => 0, 'amount' => Money::zero(), 'late' => ['count' => 0, 'amount' => Money::zero(), 'items' => []]];
        $methods = [];
        $cash = ['purchases' => Money::zero(), 'cash_out' => Money::zero(), 'wages' => Money::zero()];
        $categories = [];
        $tills = [];
        $apart = array_fill_keys(['repayments', 'taken', 'refunded'], ['count' => 0, 'amount' => Money::zero(), 'cash' => Money::zero()]);
        $writeOffs = ['count' => 0, 'items' => []];
        $rows = [];

        if ($openers === null || $devices === null) {
            [$openers, $devices] = $this->names($shifts);
        }

        foreach ($shifts as $shift) {
            $report = $this->shifts->report($shift);
            $sales = is_array($report['sales'] ?? null) ? $report['sales'] : [];

            foreach (array_keys($money) as $key) {
                $money[$key] = $money[$key]->plus(self::amount($sales[$key] ?? null));
            }
            $bills += (int) ($sales['bills'] ?? 0);

            foreach (self::rows($report['by_tender'] ?? null) as $row) {
                $tender = (string) ($row['tender'] ?? '');
                $tenders[$tender] ??= ['tender' => $tender, 'count' => 0, 'amount' => Money::zero()];
                $tenders[$tender]['count'] += (int) ($row['count'] ?? 0);
                $tenders[$tender]['amount'] = $tenders[$tender]['amount']->plus(self::amount($row['amount'] ?? null));
            }

            foreach (self::rows($report['by_waiter'] ?? null) as $row) {
                $id = isset($row['waiter_id']) ? (int) $row['waiter_id'] : 0;
                $waiters[$id] ??= ['waiter_id' => $id ?: null, 'name' => null, 'orders' => 0, 'bills' => 0, 'amount' => Money::zero(), 'service_charge' => Money::zero()];
                $waiters[$id]['name'] = isset($row['name']) ? (string) $row['name'] : $waiters[$id]['name'];
                $waiters[$id]['orders'] += (int) ($row['orders'] ?? 0);
                $waiters[$id]['bills'] += (int) ($row['bills'] ?? 0);
                $waiters[$id]['amount'] = $waiters[$id]['amount']->plus(self::amount($row['amount'] ?? null));
                $waiters[$id]['service_charge'] = $waiters[$id]['service_charge']->plus(self::amount($row['service_charge'] ?? null));
            }

            $discounts['count'] += (int) ($report['discounts']['count'] ?? 0);
            $discounts['amount'] = $discounts['amount']->plus(self::amount($report['discounts']['amount'] ?? null));
            $discounts['offline']['count'] += (int) ($report['discounts']['offline']['count'] ?? 0);
            $discounts['offline']['amount'] = $discounts['offline']['amount']->plus(self::amount($report['discounts']['offline']['amount'] ?? null));
            // Round 2: of them, bills a 100% discount took whole (no payment, no receipt): bills of the day with no
            // takings, counted in `sales.bills` and the average bill like any other
            $discounts['complimentary']['count'] += (int) ($report['discounts']['complimentary']['count'] ?? 0);
            $discounts['complimentary']['amount'] = $discounts['complimentary']['amount']->plus(self::amount($report['discounts']['complimentary']['amount'] ?? null));

            $late['count'] += (int) ($report['late_payments']['count'] ?? 0);
            $late['amount'] = $late['amount']->plus(self::amount($report['late_payments']['amount'] ?? null));
            $late['cash'] = $late['cash']->plus(self::amount($report['late_payments']['cash'] ?? null));
            $late['tips'] = $late['tips']->plus(self::amount($report['late_payments']['tips'] ?? null));

            $refunds['count'] += (int) ($report['refunds']['count'] ?? 0);
            $refunds['amount'] = $refunds['amount']->plus(self::amount($report['refunds']['amount'] ?? null));
            // Review L (LH 4): of them, refunds of bills sold in an earlier, closed shift (that shift's day does not change)
            $refunds['late']['count'] += (int) ($report['refunds']['late']['count'] ?? 0);
            $refunds['late']['amount'] = $refunds['late']['amount']->plus(self::amount($report['refunds']['late']['amount'] ?? null));
            foreach (self::rows($report['refunds']['late']['items'] ?? null) as $row) {
                $refunds['late']['items'][] = ['number' => $row['number'] ?? null, 'sale_date' => $row['sale_date'] ?? null, 'amount' => self::amount($row['amount'] ?? null)->toString(), 'method' => (string) ($row['method'] ?? '')];
            }
            foreach (self::rows($report['refunds']['by_method'] ?? null) as $row) {
                $method = (string) ($row['method'] ?? '');
                $methods[$method] ??= ['method' => $method, 'count' => 0, 'amount' => Money::zero()];
                $methods[$method]['count'] += (int) ($row['count'] ?? 0);
                $methods[$method]['amount'] = $methods[$method]['amount']->plus(self::amount($row['amount'] ?? null));
            }

            foreach (array_keys($cash) as $key) {
                $cash[$key] = $cash[$key]->plus(self::amount($report['cash'][$key] ?? null));
            }
            // Wave L: the drawer line by line, and the debts returned and booking advances of the day
            // (a drawer is a till in a branch, as OpeningCheck has it; $shifts are the oldest first). Closed by force with
            // no banknote named: nobody counted
            $tills[$shift->device_id !== null ? $shift->device_id . '|' . $shift->branch_id : 'shift|' . $shift->id][] = [
                'drawer' => DrawerLedger::of($report),
                'counted' => $shift->counted_cash === null || ($shift->force_closed && ($shift->counted_breakdown ?? []) === []) ? null : Money::of($shift->counted_cash),
            ];
            foreach (['repayments' => $report['credit']['repayments'] ?? [], 'taken' => $report['deposits']['taken'] ?? [], 'refunded' => $report['deposits']['refunded'] ?? []] as $key => $row) {
                $apart[$key] = [
                    'count' => $apart[$key]['count'] + (int) ($row['count'] ?? 0),
                    'amount' => $apart[$key]['amount']->plus(self::amount($row['amount'] ?? null)),
                    'cash' => $apart[$key]['cash']->plus(self::amount($row['cash'] ?? null)),
                ];
            }
            // What the money left the drawer for, by category (for reading only: the totals above are the report's
            // own). Tips paid out are a wage movement of their own (cash.tip_payouts), not a wage
            foreach (self::rows($report['movements'] ?? null) as $row) {
                $type = (string) ($row['type'] ?? '');
                $category = isset($row['category']) ? (string) $row['category'] : null;
                if (!in_array($type, [CashMovementType::PURCHASE->value, CashMovementType::CASH_OUT->value, CashMovementType::WAGE->value], true)
                    || ($type === CashMovementType::WAGE->value && $category === CashMovementType::TIPS_CATEGORY)) {
                    continue;
                }
                $key = $type . '|' . $category;
                $categories[$key] ??= ['type' => $type, 'category' => $category, 'amount' => Money::zero()];
                $categories[$key]['amount'] = $categories[$key]['amount']->plus(self::amount($row['amount'] ?? null));
            }

            $writeOffs['count'] += (int) ($report['batch_writeoffs']['count'] ?? 0);
            foreach (self::rows($report['batch_writeoffs']['items'] ?? null) as $row) {
                $key = ($row['product_id'] ?? '') . '|' . ($row['unit'] ?? '') . '|' . ($row['reason'] ?? '');
                $writeOffs['items'][$key] ??= [
                    'product_id' => (int) ($row['product_id'] ?? 0),
                    'product_name' => isset($row['product_name']) ? (string) $row['product_name'] : null,
                    'unit' => (string) ($row['unit'] ?? ''),
                    'reason' => (string) ($row['reason'] ?? ''),
                    'reason_label' => (string) ($row['reason_label'] ?? ($row['reason'] ?? '')),
                    'quantity' => Quantity::zero(),
                ];
                $writeOffs['items'][$key]['quantity'] = $writeOffs['items'][$key]['quantity']->plus(Quantity::tryOf($row['quantity'] ?? null) ?? Quantity::zero());
            }

            $received = self::amount($sales['received'] ?? null);
            $refunded = self::amount($sales['refunded'] ?? null);
            $rows[] = [
                'uuid' => (string) $shift->uuid,
                'branch_id' => (int) $shift->branch_id,
                'device_name' => $shift->device_id !== null && isset($devices[$shift->device_id]) ? (string) $devices[$shift->device_id] : null,
                'z_number' => $shift->z_number,
                'status' => $shift->isOpen() ? 'open' : 'closed',
                'opened_by' => $shift->getAttribute('opened_by') !== null && isset($openers[$shift->getAttribute('opened_by')]) ? (string) $openers[$shift->getAttribute('opened_by')] : null,
                'opened_at' => $shift->opened_at->toIso8601String(),
                'closed_at' => $shift->closed_at?->toIso8601String(),
                'bills' => (int) ($sales['bills'] ?? 0),
                'received' => $received->toString(),
                'refunded' => $refunded->toString(),
                'net' => $received->minus($refunded)->toString(),
                // Wave L (finding 9): the opening cash against the last count of the drawer
                'opening_check' => OpeningCheck::of($shift),
            ];
        }

        $text = fn (Money $amount) => $amount->toString();
        $line = fn (array $row) => ['count' => $row['count'], 'amount' => $text($row['amount']), 'cash' => $text($row['cash'])];
        usort($waiters, fn (array $a, array $b) => $b['amount']->compareTo($a['amount']) ?: [$a['waiter_id'] === null, $a['waiter_id']] <=> [$b['waiter_id'] === null, $b['waiter_id']]);
        usort($categories, fn (array $a, array $b) => $b['amount']->compareTo($a['amount']) ?: strcmp($a['type'] . '|' . $a['category'], $b['type'] . '|' . $b['category']));
        ksort($methods);

        return [
            'sales' => [
                'bills' => $bills,
                'received' => $text($money['received']),
                'refunded' => $text($money['refunded']),
                // Each Z report's net is its received - refunded, so the sum of the nets is the same subtraction
                'net' => $text($money['received']->minus($money['refunded'])),
                'bills_total' => $text($money['bills_total']),
                'subtotal' => $text($money['subtotal']),
                'discount' => $text($money['discount']),
                'room_fee' => $text($money['room_fee']),
                'min_spend_topup' => $text($money['min_spend_topup']),
                'service_charge' => $text($money['service_charge']),
                'place_fee' => $text($money['place_fee']),
                'packaging' => $text($money['packaging']),
                // As ShiftReport: whole tiyin, rounded down
                'average_bill' => $bills > 0 ? Money::fromTiyin(intdiv($money['bills_total']->toTiyin(), $bills))->toString() : '0.00',
            ],
            'by_tender' => array_values(array_map(fn (array $row) => ['amount' => $text($row['amount'])] + $row, $tenders)),
            'by_waiter' => array_map(fn (array $row) => ['amount' => $text($row['amount']), 'service_charge' => $text($row['service_charge'])] + $row, $waiters),
            'discounts' => [
                'count' => $discounts['count'],
                'amount' => $text($discounts['amount']),
                'offline' => ['count' => $discounts['offline']['count'], 'amount' => $text($discounts['offline']['amount'])],
                'complimentary' => ['count' => $discounts['complimentary']['count'], 'amount' => $text($discounts['complimentary']['amount'])],
            ],
            'late_payments' => ['count' => $late['count'], 'amount' => $text($late['amount']), 'cash' => $text($late['cash'])]
                + ($late['tips']->isPositive() ? ['tips' => $text($late['tips'])] : []),
            'refunds' => [
                'count' => $refunds['count'],
                'amount' => $text($refunds['amount']),
                'by_method' => array_values(array_map(fn (array $row) => ['amount' => $text($row['amount'])] + $row, $methods)),
                'late' => ['count' => $refunds['late']['count'], 'amount' => $text($refunds['late']['amount']), 'items' => $refunds['late']['items']],
            ],
            'cash' => [
                'purchases' => $text($cash['purchases']),
                'cash_out' => $text($cash['cash_out']),
                'wages' => $text($cash['wages']),
                'total' => $text(Money::sum($cash['purchases'], $cash['cash_out'], $cash['wages'])),
                'by_category' => array_map(fn (array $row) => ['amount' => $text($row['amount'])] + $row, $categories),
                'tills' => count($tills),
                'drawer' => array_map($text, DrawerLedger::ofDay($tills)),
            ],
            'repayments' => $line($apart['repayments']),
            'deposits' => ['taken' => $line($apart['taken']), 'refunded' => $line($apart['refunded'])],
            'batch_writeoffs' => [
                'count' => $writeOffs['count'],
                'items' => array_values(array_map(fn (array $row) => ['quantity' => $row['quantity']->toNumber()] + $row, $writeOffs['items'])),
            ],
            'shifts' => collect($rows),
        ];
    }

    /**
     * The names of the people who opened the shifts and of their terminals: [by user id, by device id].
     *
     * @param  \Illuminate\Support\Collection<int, PosShift>  $shifts
     * @return array{0: \Illuminate\Support\Collection<int, string>, 1: \Illuminate\Support\Collection<int, string>}
     */
    private function names(\Illuminate\Support\Collection $shifts): array
    {
        return [
            User::whereIn('id', $shifts->pluck('opened_by')->filter()->unique()->all())->pluck('name', 'id'),
            DB::table('devices')->whereIn('id', $shifts->pluck('device_id')->filter()->unique()->all())->pluck('name', 'id'),
        ];
    }

    /**
     * The lines voided during the day's shifts, each once. A void is ShiftReport's: a line (a combo as one) of an
     * order of the shift's branch, voided between the shift's opening and its closing (now, while it is open). Two
     * tills of a branch open at the same moment each hold it in their report, so the Z values are not added up: per
     * branch the times of its shifts are merged and the lines voided within them counted in one query.
     *
     * @param  \Illuminate\Support\Collection<int, PosShift>  $shifts
     * @return array{count: int, amount: string}
     */
    private function voids(Store $store, \Illuminate\Support\Collection $shifts): array
    {
        $now = now();
        $windows = [];
        foreach ($shifts->sortBy(fn (PosShift $shift) => $shift->opened_at->getTimestamp()) as $shift) {
            $from = $shift->opened_at;
            $to = $shift->closed_at ?? $now;
            $branchId = (int) $shift->branch_id;
            $last = isset($windows[$branchId]) ? count($windows[$branchId]) - 1 : -1;
            if ($last >= 0 && $from->lessThanOrEqualTo($windows[$branchId][$last][1])) {
                // Overlaps the window before it (or touches it): one window
                if ($to->greaterThan($windows[$branchId][$last][1])) {
                    $windows[$branchId][$last][1] = $to;
                }
            } else {
                $windows[$branchId][] = [$from, $to];
            }
        }
        if ($windows === []) {
            return ['count' => 0, 'amount' => '0.00'];
        }

        $row = DB::table('order_items')
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->where('orders.store_id', $store->id)
            ->whereNotNull('order_items.voided_at')
            ->whereNull('order_items.combo_parent_id')
            // Money review: not a flagged pre-order line the system voided at billing (as the shift report)
            ->where(fn (Builder $query) => $query->whereNull('order_items.unavailable_reason')->orWhereNotNull('order_items.voided_by'))
            ->where(function (Builder $query) use ($windows) {
                foreach ($windows as $branchId => $times) {
                    $query->orWhere(fn (Builder $query) => $query->where('orders.branch_id', $branchId)->where(function (Builder $query) use ($times) {
                        foreach ($times as [$from, $to]) {
                            $query->orWhereBetween('order_items.voided_at', [$from, $to]);
                        }
                    }));
                }
            })
            ->selectRaw('count(*) as count, coalesce(sum(order_items.total_price), 0) as amount')
            ->first();

        return ['count' => (int) ($row->count ?? 0), 'amount' => Money::of($row->amount ?? 0)->toString()];
    }

    /**
     * Money that did not pass the till, by branch (key 0: orders without a branch, in a whole-store report).
     *
     * @param  list<Branch>  $branches
     * @return array<int, array{orders: int, revenue: string}>
     */
    private function online(Store $store, array $branches, string $businessDate, bool $wholeStore): array
    {
        $result = [];
        foreach ($this->onlineScopes($store, $branches, $businessDate, $businessDate, $wholeStore) as $branchId => $scope) {
            $row = $scope(DB::table('orders'))->selectRaw('count(*) as orders, coalesce(sum(orders.total_price), 0) as revenue')->first();
            $result[$branchId] = ['orders' => (int) ($row->orders ?? 0), 'revenue' => Money::of($row->revenue ?? 0)->toString()];
        }

        return $result;
    }

    /**
     * Per branch (0: no branch, in a whole-store report), the WHERE of its online orders of the business days
     * $from..$to: a non-POS channel, delivered, placed within those days (from the branch's day start of $from to its
     * day start after $to; a cash pickup: handed over within them, HandOver), without a payment on any shift. The one definition of the online part: the day report,
     * the hourly sales (HourlySales) and the accounting export all use it. Indexes: orders (branch_id, created_at,
     * id) and (store_id, created_at, id); payments (store_id, order_id) of the payments on a shift (paidOnAShift()).
     *
     * @param  list<Branch>  $branches
     * @return array<int, \Closure(Builder): Builder>
     */
    public function onlineScopes(Store $store, array $branches, string $from, string $to, bool $wholeStore): array
    {
        $branches = $this->own($store, $branches);
        $zone = StoreTimezone::of($store);
        $pos = self::posChannels();

        $scope = function (?int $branchId, string $dayStart) use ($store, $from, $to, $zone, $pos): \Closure {
            $start = self::dayBounds($from, $zone, $dayStart)[0];
            $end = self::dayBounds($to, $zone, $dayStart)[1];

            return fn (Builder $query): Builder => $query
                ->where('orders.store_id', $store->id)
                ->when($branchId !== null, fn (Builder $query) => $query->where('orders.branch_id', $branchId), fn (Builder $query) => $query->whereNull('orders.branch_id'))
                ->whereNull('orders.deleted_at')
                ->tap(fn (Builder $query) => HandOver::within($query, $start, $end))
                ->whereNotIn('orders.channel', $pos)
                ->where('orders.status', OrderStatus::DELIVERED->value)
                ->whereNotExists(self::paidOnAShift((int) $store->id));
        };

        $scopes = [];
        foreach ($branches as $branch) {
            $scopes[(int) $branch->id] = $scope((int) $branch->id, PosSettings::timeOf($branch->getAttribute('business_day_starts_at')));
        }
        if ($wholeStore) {
            $scopes[0] = $scope(null, PosSettings::timeOf(null));
        }

        return $scopes;
    }

    /**
     * @return list<string>
     */
    private static function posChannels(): array
    {
        return array_values(array_map(fn (OrderChannel $channel) => $channel->value, array_filter(OrderChannel::cases(), fn (OrderChannel $channel) => $channel->isPos())));
    }

    /**
     * EXISTS: the order has a payment (paid or refunded) on a shift, so its money is in a shift report. Not when the till
     * gave it all back and voided its bill, so the order is to be paid again (OnlineTillPayment::givenBack): handed over
     * unpaid, it is an online sale.
     *
     * The store is named on `payments` too. It changes no answer: a payment of an order carries that order's store
     * (payments.store_id, kept equal to orders.store_id by the application and by the table's triggers), and every
     * caller asks about the orders of $storeId. But without it PostgreSQL answered "no such payment" for a month of
     * orders by reading the payments of EVERY store (a hash anti join over a sequential scan); with it the partial
     * index payments_shift_store_order_index gives it this store's till payments alone.
     *
     * @return \Closure(Builder): Builder
     */
    private static function paidOnAShift(int $storeId): \Closure
    {
        return fn (Builder $paid): Builder => $paid->selectRaw('1')->from('payments')
            ->whereColumn('payments.order_id', 'orders.id')
            ->where('payments.store_id', $storeId)
            // Written into the statement, not bound: the planner must see that this is the partial index's own
            // condition whatever the mode of the prepared statement
            ->whereRaw("payments.shift_id is not null and payments.status in ('paid', 'refunded')")
            ->whereRaw("(payments.status = 'paid' or not exists (select 1 from order_bills as vb where vb.id = payments.bill_id and vb.status = 'void'))");
    }

    /**
     * Payments taken on a terminal for the day's orders that belong to no shift (docs/H_DESIGN.md 1, finding 3).
     * Not those of an order the online part counts (a delivered order of a non-POS channel without a payment on a
     * shift: onlineScopes()): its whole total is in `online` already, so it would be shown twice.
     * Indexes: orders (branch_id, business_date, ...), payments (order_id).
     *
     * @param  list<Branch>  $branches
     * @return array{count: int, amount: string}
     */
    private function unassignedPayments(Store $store, array $branches, string $businessDate): array
    {
        if ($branches === []) {
            return ['count' => 0, 'amount' => '0.00'];
        }

        $row = DB::table('payments')
            ->join('orders', 'orders.id', '=', 'payments.order_id')
            ->where('orders.store_id', $store->id)
            ->where('payments.store_id', $store->id)
            ->whereIn('orders.branch_id', $this->ids($branches))
            ->where('orders.business_date', $businessDate)
            ->whereNull('payments.shift_id')
            ->whereNotNull('payments.device_id')
            ->whereIn('payments.status', ['paid', 'refunded'])
            // Not an order of the online part: any of its conditions fails
            ->where(fn (Builder $query) => $query
                ->whereIn('orders.channel', self::posChannels())
                ->orWhereNull('orders.channel')
                ->orWhere('orders.status', '!=', OrderStatus::DELIVERED->value)
                ->orWhereNotNull('orders.deleted_at')
                ->orWhereExists(self::paidOnAShift((int) $store->id)))
            ->selectRaw('count(*) as count, coalesce(sum(payments.amount), 0) as amount')
            ->first();

        return ['count' => (int) ($row->count ?? 0), 'amount' => Money::of($row->amount ?? 0)->toString()];
    }

    /**
     * The dishes the paid bills of the day's shifts sold (SoldOnce: a dish split over two days counts on each by its part,
     * one paid again on the day it was sold first) and those of the online orders. By the bill, not by what became of the
     * order since: a closed day's list stays. A combo counts as the combo. A bill that waits only for its receipt counts as
     * a paid one (CoveredOrders), unless an earlier bill of its order was given back: SoldOnce, which says what such a
     * bill repeats, knows the paid bills only, so it joins once it is paid.
     *
     * @param  list<Branch>  $branches
     * @param  list<int>  $shiftIds
     * @return list<array{name: string, quantity: int|float, revenue: string, orders: int}>
     */
    private function topProducts(Store $store, array $branches, string $businessDate, bool $wholeStore, array $shiftIds): array
    {
        $dishes = [];
        if ($shiftIds !== []) {
            $dishes[] = DB::table('order_bill_items as bi')
                ->join('order_bills as b', 'b.id', '=', 'bi.bill_id')
                ->join('pos_shifts as sold_shift', 'sold_shift.id', '=', 'b.shift_id')
                ->join('order_items as oi', 'oi.id', '=', 'bi.order_item_id')
                ->leftJoinSub(SoldOnce::lines((int) $store->id), 'again', 'again.bill_item_id', '=', 'bi.id')
                ->where('b.store_id', $store->id)
                ->whereIn('b.shift_id', $shiftIds)
                ->where(fn (Builder $query) => $query->where('b.status', BillStatus::PAID->value)
                    ->when(RefusedWaysOut::on(), fn (Builder $query) => $query->orWhere(fn (Builder $query) => $query
                        ->where(fn (Builder $query) => CoveredOrders::waiting($query, 'b'))
                        ->whereNotExists(fn (Builder $bills) => $bills->selectRaw('1')->from('order_bills as given')->whereColumn('given.order_id', 'b.order_id')->whereNotNull('given.reopened_at')))))
                ->whereRaw(SoldOnce::SOLD)
                ->whereNull('oi.deleted_at')
                ->whereNull('oi.combo_parent_id')
                // A line voided on the POS keeps its row and its price. L review F2: voided after the shift its bill was
                // paid in was closed, it stays in that closed day
                ->where(fn (Builder $query) => $query->whereNull('oi.voided_at')->orWhere(fn (Builder $query) => $query
                    ->where('sold_shift.status', '!=', \App\Domain\Pos\Shifts\ShiftStatus::OPEN->value)
                    ->whereColumn('sold_shift.closed_at', '<=', 'oi.voided_at')))
                ->selectRaw('oi.product_name as name, ' . SoldOnce::QUANTITY . ' as quantity, ' . SoldOnce::AMOUNT . ' as revenue, b.order_id');
        }
        $online = $this->onlineScopes($store, $branches, $businessDate, $businessDate, $wholeStore);
        if ($online !== []) {
            $dishes[] = DB::table('orders')
                ->join('order_items as oi', 'oi.order_id', '=', 'orders.id')
                ->where(function (Builder $query) use ($online) {
                    foreach ($online as $scope) {
                        $query->orWhere(fn (Builder $query) => $scope($query));
                    }
                })
                ->whereNull('oi.deleted_at')->whereNull('oi.combo_parent_id')->whereNull('oi.voided_at')
                ->selectRaw('oi.product_name as name, oi.quantity, oi.total_price as revenue, orders.id as order_id');
        }
        if ($dishes === []) {
            return [];
        }

        return array_values(DB::query()->fromSub(isset($dishes[1]) ? $dishes[0]->unionAll($dishes[1]) : $dishes[0], 'd')
            ->groupBy('d.name')
            ->selectRaw('d.name, sum(d.quantity) as quantity, sum(d.revenue) as revenue, count(distinct d.order_id) as orders')
            ->orderByRaw('sum(d.quantity) desc')->orderBy('d.name')
            ->limit(self::TOP_LIMIT)
            ->get()
            ->map(fn (object $row) => [
                'name' => (string) $row->name,
                'quantity' => Quantity::of((string) $row->quantity)->toNumber(),
                'revenue' => Money::of($row->revenue)->toString(),
                'orders' => (int) $row->orders,
            ])->all());
    }

    /**
     * Only the store's own branches, whatever was passed (a report never crosses the store).
     *
     * @param  array<mixed>  $branches
     * @return list<Branch>
     */
    private function own(Store $store, array $branches): array
    {
        return array_values(array_filter($branches, fn ($branch) => $branch instanceof Branch && (int) $branch->store_id === (int) $store->id));
    }

    /**
     * @param  list<Branch>  $branches
     * @return list<int>
     */
    private function ids(array $branches): array
    {
        return array_map(fn (Branch $branch) => (int) $branch->id, $branches);
    }

    private static function amount(mixed $value): Money
    {
        return Money::of(is_numeric($value) ? (string) $value : 0);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function rows(mixed $value): array
    {
        return is_array($value) ? array_values(array_filter($value, 'is_array')) : [];
    }
}
