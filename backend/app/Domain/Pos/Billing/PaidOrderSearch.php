<?php

namespace App\Domain\Pos\Billing;

use App\Domain\Fiscal\FiscalReceiptType;
use App\Domain\Pos\Shifts\BusinessDay;
use App\Models\Branch;
use App\Models\Order;
use App\Models\OrderBill;
use App\Services\Order\OrderCodeSearch;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Review L (LH 4): a paid order found by the number on the guest's receipt, whatever day it was: a guest comes back
 * after the shift was closed, and the till holds only today's orders (GET /pos/orders?scope=by_number).
 */
final class PaidOrderSearch
{
    /** How far back a queue number is looked for: it starts again every day. */
    private const QUEUE_DAYS = 60;

    /**
     * @param  Builder<Order>  $query  the branch's orders
     */
    public static function narrow(Builder $query, Branch $branch, string $typed): void
    {
        $typed = self::code($typed);
        // A paid bill is the whole condition: whatever the order's channel, status or day (the till may take the money of an
        // online pickup too: such an order has no business day of its own and may have been cancelled since)
        $query->whereExists(fn ($bills) => $bills->selectRaw('1')->from('order_bills')->whereColumn('order_bills.order_id', 'orders.id')->where('order_bills.status', BillStatus::PAID->value))
            ->where(function (Builder $any) use ($branch, $typed) {
                $whole = OrderCodeSearch::whole($typed);
                $any->when($whole !== null, fn (Builder $q) => $q->where('orders.short_code', $whole))
                    ->when(strlen($typed) >= 3, fn (Builder $q) => $q->orWhere(fn (Builder $start) => OrderCodeSearch::narrow($start, $typed)))
                    ->orWhereIn('orders.id', OrderBill::query()->select('order_bills.order_id')
                        ->join('fiscal_receipts', 'fiscal_receipts.uuid', '=', 'order_bills.fiscal_receipt_uuid')
                        ->where('order_bills.store_id', $branch->store_id)
                        ->where('fiscal_receipts.store_id', $branch->store_id)
                        ->where('fiscal_receipts.type', FiscalReceiptType::SALE->value)
                        ->where('fiscal_receipts.receipt_number', $typed));
                if (preg_match('/^\d{1,5}$/D', $typed) === 1) {
                    $since = CarbonImmutable::parse(BusinessDay::of($branch))->subDays(self::QUEUE_DAYS)->toDateString();
                    $any->orWhere(fn (Builder $q) => $q->where('orders.queue_number', (int) $typed)
                        ->where(fn (Builder $day) => $day->where('orders.business_date', '>=', $since)
                            ->orWhere(fn (Builder $online) => $online->whereNull('orders.business_date')->where('orders.created_at', '>=', $since))));
                }
            })
            ->orderByRaw('orders.closed_at desc nulls last')->orderByDesc('orders.id');
    }

    /** The name of the other branch of the store whose paid order the whole number is, if it is one. */
    public static function otherBranch(Branch $branch, string $typed): ?string
    {
        $whole = OrderCodeSearch::whole(self::code($typed));
        $id = $whole === null ? null : Order::where('store_id', $branch->store_id)->where('short_code', $whole)->where('branch_id', '<>', $branch->id)->value('branch_id');

        return $id === null ? null : (string) Branch::where('store_id', $branch->store_id)->whereKey($id)->value('name');
    }

    /** `#POSAB12CD-1` as the receipt has it: the order's number without the sign and the bill's own number. */
    private static function code(string $typed): string
    {
        $typed = strtoupper(ltrim(trim($typed), '#'));

        return (string) preg_replace('/^((?:ORD-|POS)?[A-Z0-9]{6,9})-\d{1,3}$/D', '$1', $typed);
    }
}
