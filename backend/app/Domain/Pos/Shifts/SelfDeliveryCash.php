<?php

namespace App\Domain\Pos\Shifts;

use App\Domain\Delivery\SelfDelivery;
use App\Enums\OrderStatus;
use App\Enums\OrderType;
use App\Enums\PaymentStatus;
use App\Models\PosShift;
use App\Support\Money;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Delivery stage 1 (docs/PHASE8_COURIERS_PLAN.md 4.2, "Naqd"): the cash of the branch's orders that staff without a courier
 * account carried themselves (SelfDelivery) and handed over during the shift, by person. The till has no row of it: whoever
 * brings the money back gives it as the store is used to, so it is a line to read and no part of the expected cash. An order
 * refunded since is in it no more. Of the branch, like the voids: two shifts open at once show the same.
 */
final class SelfDeliveryCash
{
    /** @return list<array{user_id: int, name: string|null, count: int, amount: string}> */
    public function forShift(PosShift $shift, Carbon $from, Carbon $to): array
    {
        $rows = DB::table('orders')->join('users', 'users.id', '=', 'orders.courier_id')
            ->where('orders.store_id', $shift->store_id)->where('orders.branch_id', $shift->branch_id)
            ->where('orders.status', OrderStatus::DELIVERED->value)->where('orders.order_type', OrderType::DELIVERY->value)
            ->whereNull('orders.deleted_at')->where('orders.updated_at', '>=', $from)
            ->where('orders.payment_method', 'cash')->where('orders.payment_status', '!=', PaymentStatus::PAID->value)
            ->whereExists(fn (Builder $done) => $done->selectRaw('1')->from('order_status_histories as done')->whereColumn('done.order_id', 'orders.id')
                ->where('done.status', OrderStatus::DELIVERED->value)->whereBetween('done.created_at', [$from, $to]))
            ->tap(SelfDelivery::whereSentByCourier(...))
            ->groupBy('users.id', 'users.name')->orderBy('users.id')
            ->selectRaw('users.id as user_id, users.name as name, count(*) as count, coalesce(sum(orders.total_price), 0) as amount')->get();

        return $rows->map(fn (object $row) => [
            'user_id' => (int) $row->user_id, 'name' => $row->name, 'count' => (int) $row->count, 'amount' => Money::of($row->amount)->toString(),
        ])->values()->all();
    }
}
