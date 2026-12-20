<?php

namespace App\Domain\Pos\Reports;

use App\Domain\Pos\Setup\PosSettings;
use App\Models\Branch;
use App\Models\Store;
use App\Support\Money;
use App\Support\StoreTimezone;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * H wave (docs/H_DESIGN.md, section 5): sales by the hour of the day over the business days from..to, for one branch or
 * the whole store. Read only: no lock, nothing written, no change to the till.
 *
 * The till part is the money of the payments that belong to the shifts of those business days (`payments.shift_id`,
 * status paid or refunded: the filter of the shift X/Z report, ShiftReport), so the hours add up to the days'
 * `sales.received`. The hour is the moment the money was taken, in the store's time zone: the till's own offline
 * moment (`offline_paid_at`) when the payment came in later. Refunds are not taken off the hours: `totals.refunded`
 * has them. The online part (orders of other channels, delivered, with no payment on a shift) is its own pair of
 * columns, by the hour the order was placed.
 *
 * `bills` of an hour is the number of different bills paid in it; `totals.bills` counts the paid bills of the shifts
 * (the number of the day report), so a bill whose payments fall in two hours counts in both of them, once in the total.
 *
 * Hours come in business-day order: from the branch's day start hour (05, 06 ... 04); a whole-store report uses the
 * common start hour of its branches, 05 when they differ.
 */
final class HourlySales
{
    /** At most this many business days in one report. */
    public const MAX_DAYS = 93;

    public const CACHE_SECONDS = 60;

    /** The day-start hour when the branches of a store do not share one. */
    private const DEFAULT_START_HOUR = 5;

    /** Channels of the till: their orders are paid on a shift, never the online part. */
    private const TILL_CHANNELS = ['pos_hall', 'pos_takeaway'];

    public const SHAPE = 'array{period: array{from: string, to: string, days: int, timezone: string, basis: string}, branch_id: int|null, hours: list<array{hour: int, payments: int, bills: int, revenue: string, online_orders: int, online_revenue: string, average_per_day: string}>, peak: array{hour: int, revenue: string, payments: int}|null, totals: array{received: string, refunded: string, bills: int}}';

    /**
     * The report, kept for a minute per store, branch and period (the panel asks again at every tab change).
     *
     * @return array<string, mixed>
     */
    public function cached(Store $store, ?Branch $branch, string $from, string $to): array
    {
        $key = sprintf('hourly-sales:%d:%s:%s:%s', $store->id, $branch !== null ? $branch->id : 'all', $from, $to);

        return Cache::remember($key, self::CACHE_SECONDS, fn () => $this->build($store, $branch, $from, $to));
    }

    /**
     * @return array<string, mixed>
     */
    public function build(Store $store, ?Branch $branch, string $from, string $to): array
    {
        $zone = StoreTimezone::of($store);
        $days = (int) CarbonImmutable::parse($from)->diffInDays(CarbonImmutable::parse($to)) + 1;

        $branches = Branch::query()->where('store_id', $store->id)
            ->when($branch !== null, fn ($query) => $query->where('id', $branch?->id))
            ->get();

        $shiftIds = $branches->isEmpty() ? [] : DB::table('pos_shifts')
            ->where('store_id', $store->id)
            ->whereIn('branch_id', $branches->pluck('id')->all())
            ->whereBetween('business_date', [$from, $to])
            ->pluck('id')->map(fn ($id) => (int) $id)->all();

        /** @var array<int, array{payments: int, bills: int, revenue: Money}> $till */
        $till = [];
        $received = Money::zero();
        $refunded = Money::zero();
        $billsTotal = 0;
        if ($shiftIds !== []) {
            $stamp = 'coalesce(payments.offline_paid_at, payments.paid_at, payments.created_at)';
            $rows = DB::table('payments')
                ->where('payments.store_id', $store->id)
                ->whereIn('payments.shift_id', $shiftIds)
                ->whereIn('payments.status', ['paid', 'refunded'])
                ->selectRaw("extract(hour from (({$stamp} at time zone 'UTC') at time zone ?))::int as hour, count(*) as payments, count(distinct payments.bill_id) as bills, coalesce(sum(payments.amount), 0) as revenue", [$zone])
                ->groupByRaw('1')
                ->get();
            foreach ($rows as $row) {
                $till[(int) $row->hour] = ['payments' => (int) $row->payments, 'bills' => (int) $row->bills, 'revenue' => Money::of($row->revenue)];
                $received = $received->plus($row->revenue);
            }

            $refunded = Money::of(DB::table('pos_refunds')->whereIn('shift_id', $shiftIds)->sum('amount'));
            $billsTotal = (int) DB::table('order_bills')->whereIn('shift_id', $shiftIds)->where('status', 'paid')->count();
        }

        $online = $this->online($store, $branches->all(), $from, $to, $zone);

        $startHour = $this->startHour($branches->all());
        $hours = [];
        $peak = null;
        $peakTiyin = 0;
        for ($i = 0; $i < 24; $i++) {
            $hour = ($startHour + $i) % 24;
            $revenue = ($till[$hour]['revenue'] ?? Money::zero());
            $onlineRevenue = ($online[$hour]['revenue'] ?? Money::zero());

            $hours[] = [
                'hour' => $hour,
                'payments' => $till[$hour]['payments'] ?? 0,
                'bills' => $till[$hour]['bills'] ?? 0,
                'revenue' => $revenue->toString(),
                'online_orders' => $online[$hour]['orders'] ?? 0,
                'online_revenue' => $onlineRevenue->toString(),
                // Whole tiyin: the money of the period over its days, rounded down
                'average_per_day' => Money::fromTiyin(intdiv($revenue->toTiyin(), $days))->toString(),
            ];

            if ($revenue->toTiyin() > $peakTiyin) {
                $peakTiyin = $revenue->toTiyin();
                $peak = ['hour' => $hour, 'revenue' => $revenue->toString(), 'payments' => $till[$hour]['payments'] ?? 0];
            }
        }

        return [
            'period' => ['from' => $from, 'to' => $to, 'days' => $days, 'timezone' => $zone, 'basis' => 'paid_at'],
            'branch_id' => $branch !== null ? (int) $branch->id : null,
            'hours' => $hours,
            'peak' => $peak,
            'totals' => ['received' => $received->toString(), 'refunded' => $refunded->toString(), 'bills' => $billsTotal],
        ];
    }

    /**
     * Orders that did not pass the till (not a POS channel, delivered, no payment on a shift), placed in the business
     * days of each branch, by the local hour they were placed.
     *
     * @param  list<Branch>  $branches
     * @return array<int, array{orders: int, revenue: Money}>
     */
    private function online(Store $store, array $branches, string $from, string $to, string $zone): array
    {
        $hours = [];
        foreach ($branches as $branch) {
            $dayStart = PosSettings::timeOf($branch->getAttribute('business_day_starts_at'));
            // created_at is stored in UTC: the local day start is compared as its UTC moment
            $start = CarbonImmutable::parse("{$from} {$dayStart}", $zone)->utc();
            $end = CarbonImmutable::parse("{$to} {$dayStart}", $zone)->addDay()->utc();

            $rows = DB::table('orders')
                ->where('orders.store_id', $store->id)
                ->where('orders.branch_id', $branch->id)
                ->whereNull('orders.deleted_at')
                ->where('orders.status', 'delivered')
                ->whereNotIn('orders.channel', self::TILL_CHANNELS)
                ->where('orders.created_at', '>=', $start->format('Y-m-d H:i:s'))
                ->where('orders.created_at', '<', $end->format('Y-m-d H:i:s'))
                ->whereNotExists(fn ($query) => $query->select(DB::raw(1))->from('payments')
                    ->whereColumn('payments.order_id', 'orders.id')
                    ->whereNotNull('payments.shift_id'))
                ->selectRaw("extract(hour from ((orders.created_at at time zone 'UTC') at time zone ?))::int as hour, count(*) as orders, coalesce(sum(orders.total_price), 0) as revenue", [$zone])
                ->groupByRaw('1')
                ->get();

            foreach ($rows as $row) {
                $hour = (int) $row->hour;
                $hours[$hour] = [
                    'orders' => ($hours[$hour]['orders'] ?? 0) + (int) $row->orders,
                    'revenue' => ($hours[$hour]['revenue'] ?? Money::zero())->plus($row->revenue),
                ];
            }
        }

        return $hours;
    }

    /**
     * The hour the business day starts at: the branch's, or the one all the branches share, else 05.
     *
     * @param  list<Branch>  $branches
     */
    private function startHour(array $branches): int
    {
        $hours = [];
        foreach ($branches as $branch) {
            $hours[(int) explode(':', PosSettings::timeOf($branch->getAttribute('business_day_starts_at')))[0]] = true;
        }

        return count($hours) === 1 ? (int) array_key_first($hours) : self::DEFAULT_START_HOUR;
    }
}
