<?php

namespace App\Domain\Analytics\Customers;

use App\Enums\StoreTransactionType;
use App\Services\Finance\LedgerService;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * T4 step 13 (docs/ANALYTICS_PLAN.md A.1 "commission_30d"; T4 design 4): the commission RIZQIM kept of an order, read
 * from the two ledgers by the rules of App\Services\Finance\Billing\CommissionStats, keyed by the order instead of the
 * billing month:
 *
 * - booked: every COMMISSION row of the order — on the debt ledger (store_transactions, `amount`; the legacy
 *   store-charged referral reward, a COMMISSION row with LedgerService::REFERRAL_NOTE, is not commission) and on the
 *   wallet (store_wallet_transactions, `-amount`);
 * - given back: the REFUND rows that return commission (LedgerService::reverseDelivery: a full refund all of it, a
 *   partial one its share) — on the debt ledger those that lower the debt (`amount < 0`), on the wallet those that
 *   credit it (`amount > 0`). A settlement taken back moves the other way and is not commission;
 * - never below zero for an order (CommissionStats' own floor).
 *
 * A settlement that is retried books nothing twice (LedgerService::hasCommission), so the rows are summed as they are.
 *
 * What the figure is and is not (review B 8, 9):
 * - Per ORDER it is exactly what CommissionStats counts for that order. A MONTH's total differs from
 *   CommissionStats::inMonth by definition, not by error: the rollups date the money by the order's `created_at` and
 *   take only delivered telegram / mobile orders (StoreCustomerRollup::CHANNELS); billing dates it by the ledger
 *   row's `created_at` (an order placed on the 31st and settled on the 1st, a refund booked a month later) and takes
 *   every channel. Summed over all time and all orders the two are equal (PlatformCustomerRollupTest).
 * - It is NET of refunds (a partial refund gives its share back), while the rollups' GMV / revenue / LTV next to it
 *   are GROSS: `total_price` of the orders that are `delivered` now, a partial refund not taken off (as
 *   OwnerAnalyticsService), the delivery fee inside, on which no commission is taken since 30.12.2026
 *   (CommissionPolicy::baseOf). So commission / GMV is lower than the store's rate for an order with a delivery fee or
 *   a partial refund: never read a rate out of the two.
 *
 * How it is read (review B 1): one probe per order of each ledger's (order_id, type) index — a LATERAL subquery
 * correlated on the order's id, so the plan is a nested loop of index scans whatever the planner thinks of the
 * number of orders (the first version joined `order_id IN (subquery)` four times and PostgreSQL chose to scan both
 * ledgers whole for every batch). Read by the nightly rollups only (queue and console: the login role, which sees
 * every store's ledger rows); a cache of the ledger for the reports, never an input to money.
 */
final class OrderCommission
{
    /**
     * One row per order of $orderIds that has such ledger rows: `order_id`, `commission` (>= 0). Orders without a row
     * are absent: LEFT JOIN it and COALESCE to 0. $orderIds is read once; every order in it costs two index probes.
     *
     * @param  Builder  $orderIds  a query of one column, the orders' ids (each id once)
     */
    public static function perOrder(Builder $orderIds): Builder
    {
        return DB::query()
            ->fromRaw('(' . $orderIds->toSql() . ') AS commission_orders(order_id)', $orderIds->getBindings())
            ->joinLateral(self::ofOrder('commission_orders.order_id')->havingRaw('COUNT(*) > 0'), 'commission_of_order')
            ->select('commission_orders.order_id', 'commission_of_order.commission');
    }

    /**
     * The same figure for ONE order, as a subquery to join LATERAL to a query of orders:
     * `->joinLateral(OrderCommission::ofOrder('orders.id'), 'c')` adds `c.commission` to every row (0.00 for an order
     * without ledger rows: the aggregate always returns its one row).
     *
     * @param  string  $orderIdColumn  the outer query's column holding the order id (a column name, never user input)
     */
    public static function ofOrder(string $orderIdColumn): Builder
    {
        $commission = StoreTransactionType::COMMISSION->value;
        $refund = StoreTransactionType::REFUND->value;
        // (order_id, type) index: order_id = the outer order, type = ANY (commission, refund)
        $ledger = fn (string $table, string $sign): Builder => DB::table($table)
            ->whereColumn("{$table}.order_id", $orderIdColumn)
            ->whereIn("{$table}.type", [$commission, $refund])
            ->selectRaw("{$sign}{$table}.amount AS amount");

        $movements = $ledger('store_transactions', '')
            ->where(fn (Builder $rows) => $rows
                ->where(fn (Builder $booked) => $booked->where('store_transactions.type', $commission)
                    ->where(fn (Builder $note) => $note->whereNull('store_transactions.notes')->orWhere('store_transactions.notes', 'not like', LedgerService::REFERRAL_NOTE . '%')))
                // Already negative: lowers the sum
                ->orWhere(fn (Builder $returned) => $returned->where('store_transactions.type', $refund)->where('store_transactions.amount', '<', 0)))
            ->unionAll($ledger('store_wallet_transactions', '-')
                ->where(fn (Builder $rows) => $rows
                    ->where('store_wallet_transactions.type', $commission)
                    ->orWhere(fn (Builder $returned) => $returned->where('store_wallet_transactions.type', $refund)->where('store_wallet_transactions.amount', '>', 0))));

        return DB::query()->fromSub($movements, 'commission_movements')
            ->selectRaw('GREATEST(COALESCE(SUM(commission_movements.amount), 0.00), 0.00) AS commission');
    }
}
