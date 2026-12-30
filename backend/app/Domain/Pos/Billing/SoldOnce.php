<?php

namespace App\Domain\Pos\Billing;

use App\Support\Money;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Review G (G3): every part of an order is sold once and given back once, however its bills were split, paid, given back
 * and paid again. The one rule of every report that counts dishes, cost or profit by the bills (ProfitReport,
 * AccountingExport's cost columns, DayReport's best sellers); reports of money count every bill and every refund.
 *
 * A bill given back whole after its shift was closed stays `paid` with `reopened_at` (OnlineTillPayment::givenBack): its day
 * keeps the sale, and the order is billed and paid again. In the order the bills were paid, what the store holds of a line
 * after each of them is what the bills given back by then left plus this one; a bill SELLS only what goes over the most
 * that was held before, and the rest of it repeats a sale of an earlier bill. So two halves given back and paid again as
 * one bill are no sale, and a whole bill after one half was sold is the sale of the other half. It looks back only: what a
 * closed day sold never changes by what happens to the order later.
 *
 * "Paid" is sold (CoveredOrders::sold): with the ways out of a refused receipt on also a bill that waits only for its
 * receipt, from the moment it was made.
 */
final class SoldOnce
{
    /** The moment a sold bill `b` counts from (one that waits for its receipt has no paid_at). */
    private const AT = 'coalesce(b.paid_at, b.created_at)';

    /** SQL for a row of `order_bill_items as bi` with lines() left-joined as `again`: the line's part this bill sold. */
    public const QUANTITY = '(bi.quantity - coalesce(again.quantity, 0))';

    public const AMOUNT = '(bi.amount - coalesce(again.amount, 0))';

    public const DISCOUNT = '(coalesce(bi.discount_amount, 0) - coalesce(again.discount, 0))';

    /** SQL, as above: the bill sold something of the line (one that only repeats is no row of a report). */
    public const SOLD = '(again.bill_item_id is null or ' . self::QUANTITY . ' <> 0 or ' . self::AMOUNT . ' <> 0 or ' . self::DISCOUNT . ' <> 0)';

    /**
     * What the store's sold bills only repeat of their lines: bill_item_id, bill_id, quantity, amount, discount. No row for
     * a line that repeats nothing, so almost always empty (order_bills_reopened_index).
     */
    public static function lines(int $storeId): Builder
    {
        $held = DB::table('order_bills as b')
            ->join('order_bill_items as bi', 'bi.bill_id', '=', 'b.id')
            ->joinLateral(DB::table('order_bills as e')
                ->join('order_bill_items as ei', 'ei.bill_id', '=', 'e.id')
                ->whereColumn('ei.order_item_id', 'bi.order_item_id')
                ->tap(self::heldAt(...))
                ->selectRaw('sum(ei.quantity) as quantity, sum(ei.amount) as amount, sum(coalesce(ei.discount_amount, 0)) as discount'), 'held');
        $columns = ['quantity' => 'bi.quantity', 'amount' => 'bi.amount', 'discount' => 'coalesce(bi.discount_amount, 0)'];

        return self::repeated(self::reopened($held, $storeId), $columns, 'b.order_id, bi.order_item_id', 'bi.id as bill_item_id, b.id as bill_id');
    }

    /**
     * The money of the sold bills of these orders that only repeats a sale (lines less their discounts, and the charges), by
     * bill in the order they were paid.
     *
     * @param  list<int>  $orderIds
     * @return list<object{bill_id: int, order_id: int, shift_id: int|null, at: string, money: Money}>
     */
    public static function bills(int $storeId, array $orderIds): array
    {
        if ($orderIds === []) {
            return [];
        }
        $charges = '(b.total - b.subtotal + b.discount)';
        $held = DB::table('order_bills as b')
            ->joinLateral(DB::table('order_bills as e')->tap(self::heldAt(...))->selectRaw('sum(e.total - e.subtotal + e.discount) as charges'), 'held');
        $chargesAgain = self::repeated(self::reopened($held, $storeId), ['charges' => $charges], 'b.order_id', 'b.id as bill_id');
        $linesAgain = DB::query()->fromSub(self::lines($storeId), 'l')->groupBy('l.bill_id')->selectRaw('l.bill_id, sum(l.amount - l.discount) as amount');

        return array_values(DB::table('order_bills as b')
            ->leftJoinSub($linesAgain, 'lines', 'lines.bill_id', '=', 'b.id')
            ->leftJoinSub($chargesAgain, 'charges', 'charges.bill_id', '=', 'b.id')
            ->where('b.store_id', $storeId)
            ->whereIn('b.order_id', $orderIds)
            ->whereRaw('coalesce(lines.amount, 0) + coalesce(charges.charges, 0) > 0')
            ->orderByRaw(self::AT . ', b.id')
            ->selectRaw('b.id as bill_id, b.order_id, b.shift_id, ' . self::AT . ' as at, coalesce(lines.amount, 0) + coalesce(charges.charges, 0) as money')
            ->get()
            ->map(fn (object $row) => (object) [
                'bill_id' => (int) $row->bill_id,
                'order_id' => (int) $row->order_id,
                'shift_id' => $row->shift_id !== null ? (int) $row->shift_id : null,
                'at' => (string) $row->at,
                'money' => Money::of($row->money),
            ])->all());
    }

    /** The sold bills `b` of the store's orders that had a bill reopened: only those can repeat a sale. */
    private static function reopened(Builder $query, int $storeId): Builder
    {
        return $query->where('b.store_id', $storeId)->tap(fn (Builder $bills) => CoveredOrders::sold($bills, 'b'))
            ->whereIn('b.order_id', fn (Builder $orders) => $orders->select('order_id')->from('order_bills')->where('store_id', $storeId)->whereNotNull('reopened_at'));
    }

    /** The sold bills `e` of the order that were held the moment the bill `b` was paid, `b` itself included. */
    private static function heldAt(Builder $bills): void
    {
        $at = str_replace('b.', 'e.', self::AT);

        $bills->tap(fn (Builder $bills) => CoveredOrders::sold($bills, 'e'))
            ->whereRaw('e.order_id = b.order_id and (' . $at . ', e.id) <= (' . self::AT . ', b.id)'
                . ' and (e.id = b.id or e.reopened_at is null or e.reopened_at > ' . self::AT . ')');
    }

    /**
     * Of each figure of a bill, what does not go over the most that was held (`held.<figure>`) at an earlier bill.
     *
     * @param  array<string, string>  $columns  figure => SQL of the bill's own
     */
    private static function repeated(Builder $held, array $columns, string $of, string $keys): Builder
    {
        $select = [$keys];
        foreach ($columns as $name => $own) {
            $before = "coalesce(max(held.{$name}) over (partition by {$of} order by " . self::AT . ', b.id rows between unbounded preceding and 1 preceding), 0)';
            $select[] = "{$own} - greatest(held.{$name} - {$before}, 0) as {$name}";
        }
        $names = array_keys($columns);

        return DB::query()->fromSub($held->selectRaw(implode(', ', $select)), 'r')
            ->whereRaw(implode(' or ', array_map(fn (string $name) => "r.{$name} <> 0", $names)))
            ->select('r.*');
    }
}
