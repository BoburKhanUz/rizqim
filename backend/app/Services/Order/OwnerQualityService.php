<?php

namespace App\Services\Order;

use App\Domain\Stores\AvailabilityReport;
use App\Models\Store;
use App\Services\Admin\Orders\AdminOrderQuery;
use App\Services\Admin\Orders\OrderSla;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Plan step 19 (docs/ANALYTICS_PLAN.md 4.8, point 2): how the restaurant handles its marketplace orders, GET
 * /owner/reports/quality: the rules of the platform's StoreQualityService (P4-14) as the restaurant's own figures, for
 * the owner's period and branch instead of the last 30 days of every store:
 *  - orders: marketplace orders (channels telegram and mobile) of the period that reached the restaurant, not an online
 *    order nobody paid for (payment_timeout) and not one the customer cancelled before the store accepted it;
 *  - acceptance_rate: the share of those the restaurant accepted; cancel_rate: the share cancelled or rejected;
 *  - avg_accept_seconds: checkout -> accepted by staff (orders not paid online: an online one is accepted by the payment);
 *  - avg_prep_seconds: accepted -> ready (NOT the accepted -> preparing time of the branch report's `average_prep_seconds`);
 *  - ratings: the visible ratings (not hidden by moderation) given in the period, their spread and a weekly series.
 *    No comment text or author is returned.
 * BASIS: orders by `orders.created_at` in the store's time zone; ratings by `store_ratings.created_at`.
 * `closed_minutes`: the minutes the restaurant was unavailable during its working hours in the period, from the
 * availability journal of plan step 5 (App\Domain\Stores\AvailabilityReport holds the definition): the owner's switch,
 * suspension and debt lock, and with `branch_id` that branch's pause. `closed_minutes_by` splits them into the
 * restaurant's own (`owner`) and the platform's (`platform`); `closed_minutes_from` is the first day counted when the
 * period starts before the journal does. All three are null for a period that ends before the journal starts.
 */
final class OwnerQualityService
{
    public const CACHE_SECONDS = 60;

    public const SHAPE = 'array{period: array{from: string, to: string, days: int, timezone: string, basis: string}, branch_id: int|null, channels: list<string>, orders: int, accepted: int, acceptance_rate: string|null, canceled: int, cancel_rate: string|null, avg_accept_seconds: int|null, avg_prep_seconds: int|null, ratings: array{basis: string, count: int, average: string|null, distribution: list<int>, series: list<array{date: string, count: int, average: string}>}, closed_minutes: int|null, closed_minutes_from: string|null, closed_minutes_by: array{owner: int, platform: int}|null}';

    public function __construct(
        private readonly OwnerAnalyticsService $analytics,
        private readonly SalesReportService $reports,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function report(Store $store, ?int $branchId, CarbonImmutable $first, CarbonImmutable $last): array
    {
        $key = sprintf('quality-report:%d:%s:%s:%s', $store->id, $branchId ?? 'all', $first->toDateString(), $last->toDateString());

        return Cache::remember($key, self::CACHE_SECONDS, fn () => $this->build($store, $branchId, $first, $last));
    }

    /**
     * @return array<string, mixed>
     */
    private function build(Store $store, ?int $branchId, CarbonImmutable $first, CarbonImmutable $last): array
    {
        $storeId = (int) $store->id;
        $channels = AdminOrderQuery::channels();
        $online = OrderSla::onlineMethods();
        $in = fn (array $values) => implode(', ', array_fill(0, max(1, count($values)), '?'));

        $scope = $this->analytics->ordersBetween($storeId, $branchId, $first, $last)->whereIn('orders.channel', $channels);

        // The same filters and aggregates as StoreQualityService::build()
        $reached = DB::query()->fromSub(
            $scope->selectRaw(
                "orders.id, orders.status, orders.created_at, orders.payment_method, orders.cancel_reason, orders.cancelled_by, orders.store_decides_from,
                CASE WHEN orders.pickup_at IS NOT NULL THEN orders.kitchen_fire_at END AS fire_at,
                (SELECT MIN(h.created_at) FROM order_status_histories h WHERE h.order_id = orders.id AND h.status = 'accepted') AS accepted_at,
                (SELECT MIN(h.created_at) FROM order_status_histories h WHERE h.order_id = orders.id AND h.status = 'accepted' AND h.user_id IS NOT NULL) AS staff_accepted_at,
                (SELECT MIN(h.created_at) FROM order_status_histories h WHERE h.order_id = orders.id AND h.status = 'ready') AS ready_at"
            ),
            'o',
        )->whereRaw("NOT (COALESCE(o.cancel_reason, '') = 'payment_timeout' OR (o.cancel_reason = 'customer_request' AND o.accepted_at IS NULL) OR " . PaymentWindow::sqlMoneyWentBack('o') . ')');

        $row = DB::query()->fromSub($reached, 'r')->selectRaw(
            "COUNT(*) AS orders, COUNT(r.accepted_at) AS accepted,
            COUNT(*) FILTER (WHERE r.status IN ('canceled', 'rejected')) AS canceled,
            AVG(EXTRACT(EPOCH FROM (r.staff_accepted_at - r.created_at))) FILTER (WHERE r.staff_accepted_at IS NOT NULL AND r.payment_method NOT IN ({$in($online)})) AS accept_seconds,
            AVG(EXTRACT(EPOCH FROM (r.ready_at - LEAST(r.ready_at, GREATEST(r.accepted_at, r.fire_at))))) FILTER (WHERE r.ready_at IS NOT NULL AND r.accepted_at IS NOT NULL AND r.ready_at >= r.accepted_at) AS prep_seconds",
            $online !== [] ? $online : [''],
        )->first();

        $closed = app(AvailabilityReport::class)->closedMinutes($store, $branchId, $first, $last);
        $orders = (int) ($row->orders ?? 0);
        $accepted = (int) ($row->accepted ?? 0);
        $canceled = (int) ($row->canceled ?? 0);

        return [
            'period' => $this->reports->period($store, $first, $last),
            'branch_id' => $branchId,
            'channels' => $channels,
            'orders' => $orders,
            'accepted' => $accepted,
            'acceptance_rate' => SalesInsightsService::rate($accepted, $orders),
            'canceled' => $canceled,
            'cancel_rate' => SalesInsightsService::rate($canceled, $orders),
            'avg_accept_seconds' => isset($row->accept_seconds) ? (int) round((float) $row->accept_seconds) : null,
            'avg_prep_seconds' => isset($row->prep_seconds) ? (int) round((float) $row->prep_seconds) : null,
            'ratings' => $this->ratings($storeId, $branchId, $first, $last),
            'closed_minutes' => $closed['minutes'],
            'closed_minutes_from' => $closed['from'],
            'closed_minutes_by' => $closed['by'],
        ];
    }

    /**
     * @return array{basis: string, count: int, average: string|null, distribution: list<int>, series: list<array{date: string, count: int, average: string}>}
     */
    private function ratings(int $storeId, ?int $branchId, CarbonImmutable $first, CarbonImmutable $last): array
    {
        $timezone = $first->getTimezone()->getName();
        $start = $first->startOfDay()->utc()->format('Y-m-d H:i:s');
        $end = $last->addDay()->startOfDay()->utc()->format('Y-m-d H:i:s');

        $base = fn () => DB::table('store_ratings')
            ->where('store_ratings.store_id', $storeId)
            ->whereNull('store_ratings.hidden_at') // as stores.rating: without the reviews hidden on legal grounds
            ->where('store_ratings.created_at', '>=', $start)
            ->where('store_ratings.created_at', '<', $end)
            // A branch's ratings are those of its orders (a rating of no order belongs to the whole store)
            ->when($branchId !== null, fn ($query) => $query
                ->join('orders', 'orders.id', '=', 'store_ratings.order_id')
                ->where('orders.branch_id', $branchId));

        $spread = (clone $base())->groupBy('store_ratings.rating')
            ->selectRaw('store_ratings.rating AS rating, COUNT(*) AS ratings')
            ->pluck('ratings', 'rating');
        $distribution = [];
        for ($star = 1; $star <= 5; $star++) {
            $distribution[] = (int) ($spread[$star] ?? 0);
        }
        $count = array_sum($distribution);
        $sum = 0;
        foreach ($distribution as $index => $number) {
            $sum += $number * ($index + 1);
        }

        $series = $base()
            ->selectRaw(
                "DATE(DATE_TRUNC('week', (store_ratings.created_at AT TIME ZONE 'UTC') AT TIME ZONE ?)) AS bucket, COUNT(*) AS ratings, AVG(store_ratings.rating) AS average",
                [$timezone],
            )
            ->groupByRaw('1')
            ->orderByRaw('1')
            ->get()
            ->map(fn (object $bucket): array => [
                'date' => (string) $bucket->bucket,
                'count' => (int) $bucket->ratings,
                'average' => number_format((float) $bucket->average, 2, '.', ''),
            ])
            ->all();

        return [
            'basis' => 'created_at',
            'count' => $count,
            'average' => $count > 0 ? number_format($sum / $count, 2, '.', '') : null,
            'distribution' => $distribution,
            'series' => $series,
        ];
    }
}
