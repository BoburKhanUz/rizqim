<?php

namespace App\Services\Order;

use App\Enums\CancelActor;
use App\Enums\CancelReason;
use App\Enums\OrderStatus;
use App\Enums\ReportBasis;
use App\Enums\UserRole;
use App\Models\Store;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Plan step 19 (docs/ANALYTICS_PLAN.md 4.8, point 1): the owner's cancellations report, GET /owner/reports/cancellations.
 *
 * BASIS: orders by `orders.created_at` in the store's time zone (as /owner/reports/sales); `canceled_count` is canceled +
 * rejected (A.1), so it equals the sales summary of the same period. `lost_revenue` is the total of those orders; `refunded`
 * orders are not cancellations. The unpaid online orders that expired (reason payment_timeout) are a part of the same
 * count, shown on their own in `unpaid_expired` (they never reached the store), not in addition to it.
 *
 * Who cancelled (CancelActor) is derived, the actor's ROLE first (a POS order's user_id is the staff member who opened
 * it, so a cashier cancelling their own bill is the restaurant, never the customer): a store role the restaurant; a
 * super admin or platform member RIZQIM; otherwise `cancelled_by` = the order's own user the customer; nobody with the payment_timeout reason, or for money the
 * provider gave back before the store decided, the system; anything
 * else (cancellations from before the actor was recorded) unknown. Old rows without a reason are `unspecified`.
 * The approved partial refunds are a separate block on their own basis (`refunds.basis` = `decided_at`, informational,
 * never taken off revenue); `refunds.refunded_orders` is the count of refunded ORDERS placed in the period, so it names
 * its own basis in `refunds.refunded_orders_basis` (`created_at`). No customer data is read or returned.
 */
final class CancellationReportService
{
    public const CACHE_SECONDS = 60;

    public const UNSPECIFIED = 'unspecified';

    public const SHAPE = 'array{period: array{from: string, to: string, days: int, timezone: string, basis: string}, branch_id: int|null, summary: array{orders_count: int, canceled_count: int, cancel_rate: string|null, lost_revenue: string}, by_reason: list<array{reason: string, label: string, count: int, lost_revenue: string}>, by_actor: list<array{actor: string, label: string, count: int, lost_revenue: string}>, unpaid_expired: array{count: int, lost_revenue: string}, refunds: array{basis: string, refunded_orders_basis: string, refunded_orders: int, partial_count: int, partial_amount: string}}';

    public function __construct(
        private readonly OwnerAnalyticsService $analytics,
        private readonly SalesReportService $reports,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function report(Store $store, ?int $branchId, CarbonImmutable $first, CarbonImmutable $last): array
    {
        $key = sprintf('cancellations-report:%d:%s:%s:%s', $store->id, $branchId ?? 'all', $first->toDateString(), $last->toDateString());

        return Cache::remember($key, self::CACHE_SECONDS, fn () => $this->build($store, $branchId, $first, $last));
    }

    /**
     * @return array<string, mixed>
     */
    private function build(Store $store, ?int $branchId, CarbonImmutable $first, CarbonImmutable $last): array
    {
        $storeId = (int) $store->id;
        $canceledStatuses = [OrderStatus::CANCELED->value, OrderStatus::REJECTED->value];

        $totals = $this->analytics->groupTotals($this->analytics->ordersBetween($storeId, $branchId, $first, $last));
        $refundedOrders = $totals['by_status'][OrderStatus::REFUNDED->value] ?? 0;

        // Who cancelled: the staff roles come from the enums, so a new role cannot silently become "unknown"
        $platformRoles = [UserRole::SUPER_ADMIN->value, UserRole::PLATFORM->value];
        $storeRoles = array_map(fn (UserRole $role) => $role->value, UserRole::storeRoles());
        $in = fn (array $values) => implode(', ', array_fill(0, count($values), '?'));

        $rows = $this->analytics->ordersBetween($storeId, $branchId, $first, $last)
            ->whereIn('orders.status', $canceledStatuses)
            ->leftJoin('users AS actors', 'actors.id', '=', 'orders.cancelled_by')
            ->groupByRaw('1, 2')
            ->selectRaw(
                "orders.cancel_reason AS reason, CASE
                    WHEN orders.cancelled_by IS NULL THEN CASE WHEN orders.cancel_reason = ? OR " . PaymentWindow::sqlMoneyWentBack('orders') . " THEN ? ELSE ? END
                    WHEN actors.role IN ({$in($platformRoles)}) THEN ?
                    WHEN actors.role IN ({$in($storeRoles)}) THEN ?
                    WHEN orders.cancelled_by = orders.user_id THEN ?
                    ELSE ? END AS actor, COUNT(*) AS orders, COALESCE(SUM(orders.total_price), 0) AS lost",
                [
                    CancelReason::PAYMENT_TIMEOUT->value, CancelActor::SYSTEM->value, CancelActor::UNKNOWN->value,
                    ...$platformRoles, CancelActor::PLATFORM->value,
                    ...$storeRoles, CancelActor::STORE->value,
                    CancelActor::CUSTOMER->value,
                    CancelActor::UNKNOWN->value,
                ],
            )
            ->get();

        $byReason = [];
        $byActor = [];
        $canceled = 0;
        $lost = Money::zero();
        $unpaid = ['count' => 0, 'lost_revenue' => Money::zero()];
        foreach ($rows as $row) {
            $reason = $row->reason !== null && CancelReason::tryFrom((string) $row->reason) !== null ? (string) $row->reason : self::UNSPECIFIED;
            $count = (int) $row->orders;
            $amount = Money::of($row->lost);

            $byReason[$reason] ??= ['count' => 0, 'lost' => Money::zero()];
            $byReason[$reason]['count'] += $count;
            $byReason[$reason]['lost'] = $byReason[$reason]['lost']->plus($amount);
            $byActor[(string) $row->actor] ??= ['count' => 0, 'lost' => Money::zero()];
            $byActor[(string) $row->actor]['count'] += $count;
            $byActor[(string) $row->actor]['lost'] = $byActor[(string) $row->actor]['lost']->plus($amount);

            $canceled += $count;
            $lost = $lost->plus($amount);
            if ($reason === CancelReason::PAYMENT_TIMEOUT->value) {
                $unpaid['count'] += $count;
                $unpaid['lost_revenue'] = $unpaid['lost_revenue']->plus($amount);
            }
        }

        $reasons = [];
        foreach ($byReason as $reason => $figures) {
            $reasons[] = [
                'reason' => $reason,
                'label' => CancelReason::tryFrom($reason)?->label() ?? "Sabab ko'rsatilmagan",
                'count' => $figures['count'],
                'lost_revenue' => $figures['lost']->toString(),
            ];
        }
        usort($reasons, fn (array $a, array $b) => $b['count'] <=> $a['count'] ?: strcmp($a['reason'], $b['reason']));

        $actors = [];
        foreach (CancelActor::cases() as $actor) {
            $actors[] = [
                'actor' => $actor->value,
                'label' => $actor->label(),
                'count' => $byActor[$actor->value]['count'] ?? 0,
                'lost_revenue' => ($byActor[$actor->value]['lost'] ?? Money::zero())->toString(),
            ];
        }

        return [
            'period' => $this->reports->period($store, $first, $last),
            'branch_id' => $branchId,
            'summary' => [
                'orders_count' => $totals['orders'],
                'canceled_count' => $canceled,
                'cancel_rate' => SalesInsightsService::rate($canceled, $totals['orders']),
                'lost_revenue' => $lost->toString(),
            ],
            'by_reason' => $reasons,
            'by_actor' => $actors,
            'unpaid_expired' => ['count' => $unpaid['count'], 'lost_revenue' => $unpaid['lost_revenue']->toString()],
            'refunds' => ['basis' => ReportBasis::DecidedAt->value] + $this->refunds($storeId, $branchId, $first, $last) + ['refunded_orders_basis' => ReportBasis::CreatedAt->value, 'refunded_orders' => $refundedOrders],
        ];
    }

    /**
     * Approved partial refunds (order_refund_requests) decided in the period, for the store's (branch's) orders:
     * informational, never subtracted from revenue (A.1 `partially_refunded`).
     *
     * @return array{partial_count: int, partial_amount: string}
     */
    private function refunds(int $storeId, ?int $branchId, CarbonImmutable $first, CarbonImmutable $last): array
    {
        $start = $first->startOfDay()->utc()->format('Y-m-d H:i:s');
        $end = $last->addDay()->startOfDay()->utc()->format('Y-m-d H:i:s');

        $row = DB::table('order_refund_requests AS r')
            ->join('orders', 'orders.id', '=', 'r.order_id')
            ->where('r.store_id', $storeId)
            ->where('orders.store_id', $storeId)
            ->whereNull('orders.deleted_at')
            ->when($branchId !== null, fn ($query) => $query->where('orders.branch_id', $branchId))
            ->where('r.status', 'approved')
            ->where('r.decided_at', '>=', $start)
            ->where('r.decided_at', '<', $end)
            ->selectRaw('COUNT(*) AS refunds, COALESCE(SUM(r.amount), 0) AS amount')
            ->first();

        return ['partial_count' => (int) ($row->refunds ?? 0), 'partial_amount' => Money::of($row->amount ?? null)->toString()];
    }
}
