<?php

namespace App\Domain\Partner\Today;

use App\Domain\Partner\Enums\OrderAlertState;
use App\Domain\Partner\Http\PartnerTime;
use App\Domain\Partner\Models\OrderAlert;
use App\Enums\OrderStatus;
use App\Models\Store;
use App\Services\Order\OwnerAnalyticsService;
use App\Support\StoreTimezone;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;

/**
 * Phase 8, H2-S3 (docs/PHASE8_PLAN.md 6.8, "Bugun"): the figures of the store's calendar day, of one branch or of all.
 * The orders and the money are the `summary` of GET /owner/reports/sales of that day, from the same aggregate
 * (OwnerAnalyticsService); the alarm is counted as the pilot counts it (docs/PARTNER_APP.md 5.1).
 */
class TodayFigures
{
    /** An answer after so many seconds counts as missed too */
    private const LATE_AFTER_S = 300;

    public function __construct(private readonly OwnerAnalyticsService $analytics) {}

    /**
     * Kept for `partner.today.cache_s`; `computed_at` says since when.
     *
     * @return array<string, mixed> PartnerShapes::TODAY without `server_time`
     */
    public function of(Store $store, ?int $branchId): array
    {
        $day = CarbonImmutable::now(StoreTimezone::of($store))->startOfDay();
        $key = "partner:today:{$store->id}:" . ($branchId ?? 'all') . ':' . $day->format('Y-m-d.e');

        return Cache::remember($key, (int) config('partner.today.cache_s'), fn () => $this->figures((int) $store->id, $branchId, $day));
    }

    /**
     * @return array<string, mixed>
     */
    private function figures(int $storeId, ?int $branchId, CarbonImmutable $day): array
    {
        $computedAt = PartnerTime::iso(CarbonImmutable::now());
        $totals = $this->analytics->groupTotals($this->analytics->ordersBetween($storeId, $branchId, $day, $day));
        $count = fn (OrderStatus $status): int => $totals['by_status'][$status->value] ?? 0;
        // As SalesReportService::sales has them: the rejected orders are cancelled ones
        $canceled = $count(OrderStatus::CANCELED) + $count(OrderStatus::REJECTED);
        $refunded = $count(OrderStatus::REFUNDED);

        return [
            'date' => $day->toDateString(),
            'branch_id' => $branchId,
            'orders_count' => $totals['orders'],
            'delivered_count' => $totals['delivered'],
            'canceled_count' => $canceled,
            'refunded_count' => $refunded,
            'active_count' => $totals['orders'] - $totals['delivered'] - $canceled - $refunded,
            'revenue' => $totals['revenue']->toString(),
            'average_check' => $this->analytics->average($totals['revenue'], $totals['delivered'])->toString(),
            // The enum is in the order of an order's life
            'by_status' => array_values(array_map(
                fn (OrderStatus $status) => ['status' => $status->value, 'label' => $status->label(), 'count' => $count($status)],
                array_filter(OrderStatus::cases(), fn (OrderStatus $status) => $count($status) > 0),
            )),
            'alarm' => $this->alarm($storeId, $branchId, $day),
            'computed_at' => $computedAt,
        ];
    }

    /**
     * The alarms that began that day. One that rings yet is neither answered nor missed; one the customer called off
     * (`void`) is not counted at all.
     *
     * @return array{answered_count: int, missed_count: int, median_seconds: int|null}
     */
    private function alarm(int $storeId, ?int $branchId, CarbonImmutable $day): array
    {
        $late = 'extract(epoch FROM acked_at - started_at)';
        $row = OrderAlert::query()->toBase()
            ->where('store_id', $storeId)
            ->when($branchId !== null, fn ($query) => $query->where('branch_id', $branchId))
            ->whereIn('state', [OrderAlertState::ACKED->value, OrderAlertState::EXPIRED->value])
            ->where('started_at', '>=', $day->utc()->format('Y-m-d H:i:s'))
            ->where('started_at', '<', $day->addDay()->startOfDay()->utc()->format('Y-m-d H:i:s'))
            ->selectRaw('count(*) FILTER (WHERE state = ?) AS answered', [OrderAlertState::ACKED->value])
            ->selectRaw("count(*) FILTER (WHERE state = ? OR {$late} > ?) AS missed", [OrderAlertState::EXPIRED->value, self::LATE_AFTER_S])
            ->selectRaw("round(percentile_cont(0.5) WITHIN GROUP (ORDER BY {$late})) AS median")
            ->first();

        return [
            'answered_count' => (int) $row?->answered,
            'missed_count' => (int) $row?->missed,
            'median_seconds' => $row?->median !== null ? (int) $row->median : null,
        ];
    }
}
