<?php

namespace App\Services\Finance\Reports\Statement;

use App\Enums\OrderStatus;
use App\Models\OrderRefundRequest;
use App\Models\Store;
use App\Services\Order\OwnerAnalyticsService;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * T2: the statement's "Ma'lumot uchun — aktga kirmaydi" block. NOT money of the statement: figures of the orders
 * placed in the period (by orders.created_at, the definitions of OwnerAnalyticsService / docs/ANALYTICS_PLAN.md A.1),
 * while the statement itself goes by the day the money moved on the ledger. It never enters a balance or a check.
 *
 * Things the ledger has no row for (owner decision Q1) live only here: the promo discounts (always the store's: they
 * lower the order's total), the delivery fees, and what was paid with keshbek.
 */
class StatementInfoBlock
{
    public const SHAPE = 'array{delivered_count: int, revenue: string, platform_collected: string, store_collected: string, by_method: list<array{method: string, collected_by: string, count: int, amount: string}>, discounts: string, delivery_fees: string, partially_refunded: string}';

    public function __construct(
        private readonly OwnerAnalyticsService $analytics,
    ) {}

    /**
     * @param  CarbonImmutable  $first  the period's first day, in the store's timezone
     * @param  CarbonImmutable  $last  its last day
     * @return array{delivered_count: int, revenue: string, platform_collected: string, store_collected: string, by_method: list<array{method: string, collected_by: string, count: int, amount: string}>, discounts: string, delivery_fees: string, partially_refunded: string}
     */
    public function build(Store $store, CarbonImmutable $first, CarbonImmutable $last): array
    {
        $groups = $this->analytics->ordersBetween((int) $store->id, null, $first, $last)
            ->where('orders.status', OrderStatus::DELIVERED->value)
            ->selectRaw("(orders.payment_owner = 'PLATFORM') AS by_platform, COALESCE(orders.payment_method, '') AS method, COUNT(*) AS n, "
                . 'SUM(orders.total_price)::text AS total, SUM(orders.discount)::text AS discounts, SUM(orders.delivery_price)::text AS delivery')
            ->groupByRaw("(orders.payment_owner = 'PLATFORM'), COALESCE(orders.payment_method, '')")
            ->orderByRaw('1 DESC, 2 ASC')
            ->get();

        $count = 0;
        $sums = ['revenue' => Money::zero(), 'platform' => Money::zero(), 'store' => Money::zero(), 'discounts' => Money::zero(), 'delivery' => Money::zero()];
        $byMethod = [];
        foreach ($groups as $group) {
            $total = Money::of((string) $group->total);
            $byPlatform = (bool) $group->by_platform;
            $count += (int) $group->n;
            $sums['revenue'] = $sums['revenue']->plus($total);
            $sums[$byPlatform ? 'platform' : 'store'] = $sums[$byPlatform ? 'platform' : 'store']->plus($total);
            $sums['discounts'] = $sums['discounts']->plus((string) $group->discounts);
            $sums['delivery'] = $sums['delivery']->plus((string) $group->delivery);
            $byMethod[] = [
                'method' => (string) $group->method,
                'collected_by' => $byPlatform ? 'platform' : 'store',
                'count' => (int) $group->n,
                'amount' => $total->toString(),
            ];
        }

        // A.1 `partially_refunded`: approved refund requests decided in the period (never subtracted from revenue)
        $refunded = DB::table('order_refund_requests')
            ->where('store_id', $store->id)
            ->where('status', OrderRefundRequest::APPROVED)
            ->where('decided_at', '>=', StatementQuery::timestamp($first->startOfDay()))
            ->where('decided_at', '<', StatementQuery::timestamp($last->addDay()->startOfDay()))
            ->selectRaw('COALESCE(SUM(amount), 0)::text AS total')
            ->value('total');

        return [
            'delivered_count' => $count,
            'revenue' => $sums['revenue']->toString(),
            'platform_collected' => $sums['platform']->toString(),
            'store_collected' => $sums['store']->toString(),
            'by_method' => $byMethod,
            'discounts' => $sums['discounts']->toString(),
            'delivery_fees' => $sums['delivery']->toString(),
            'partially_refunded' => Money::of((string) $refunded)->toString(),
        ];
    }
}
