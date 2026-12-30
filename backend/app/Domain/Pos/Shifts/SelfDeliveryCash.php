<?php

namespace App\Domain\Pos\Shifts;

use App\Domain\Delivery\SelfDelivery;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\PosShift;
use App\Support\Money;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Delivery stage 1 (docs/PHASE8_COURIERS_PLAN.md 4.2, "Naqd"): the cash that staff who carried an order themselves
 * (SelfDelivery) were given at the door, by person. The till has no row of it: whoever brings the money back gives it as the
 * store is used to, so it is a line to read and no part of the expected cash.
 *
 * The sum is written on the order as it is delivered (`self_cash`) and stays: a refund later is the refund's business. Each
 * stands in one Z, never in two: with an own shift of today's business day open in the branch it waits for that one, else for
 * the Z that closes first in the branch (`self_cash_shift_id`); until then every open shift's X shows it. A shift forgotten open
 * so takes nothing from today's. What was brought more than BEFORE_DAYS before a shift opened is not its: a till nobody used
 * for months would show all of them.
 */
final class SelfDeliveryCash
{
    private const BEFORE_DAYS = 3;

    /**
     * What the order's delivery writes with its status; asked under the order's lock, before the write. Nothing in a branch that
     * has never opened a till: no Z will ever ask, and a first one would find months of it.
     *
     * @return array{self_cash?: string}
     */
    public function brought(Order $order): array
    {
        return SelfDelivery::isCarried($order) && $order->payment_method === 'cash' && $order->payment_status !== PaymentStatus::PAID
            && PosShift::query()->where('store_id', $order->store_id)->where('branch_id', $order->branch_id)->exists()
            ? ['self_cash' => Money::of($order->total_price)->toString()] : [];
    }

    /**
     * An open shift: what would go into its Z now. A closed one: what did.
     *
     * @return list<array{user_id: int, name: string|null, count: int, amount: string}>
     */
    public function forShift(PosShift $shift): array
    {
        $rows = ($shift->closed_at === null ? $this->waiting($shift) : $this->orders($shift)->where('orders.self_cash_shift_id', $shift->id))
            ->leftJoin('users', 'users.id', '=', 'orders.self_by')
            ->groupBy('orders.self_by', 'users.name')->orderBy('orders.self_by')
            ->selectRaw('orders.self_by as user_id, users.name as name, count(*) as count, sum(orders.self_cash) as amount')->get();

        return $rows->map(fn (object $row) => [
            'user_id' => (int) $row->user_id, 'name' => $row->name, 'count' => (int) $row->count, 'amount' => Money::of($row->amount)->toString(),
        ])->values()->all();
    }

    /**
     * The Z takes what waits for its shift, in the transaction of the close, one close of a branch at a time (ShiftService). An
     * order delivered at this very moment is not seen and goes into the next Z.
     */
    public function claim(PosShift $shift): void
    {
        $ids = $this->waiting($shift)->pluck('orders.id')->all();
        if ($ids !== []) {
            // The query builder: nothing about the order changed for the screens that read it by `updated_at`
            DB::table('orders')->whereIn('id', $ids)->whereNull('self_cash_shift_id')->update(['self_cash_shift_id' => $shift->id]);
        }
    }

    private function waiting(PosShift $shift): Builder
    {
        // Those who have a shift of their own today, on another till: theirs waits for it
        $elsewhere = PosShift::query()->where('store_id', $shift->store_id)->where('branch_id', $shift->branch_id)->where('status', ShiftStatus::OPEN->value)
            ->where('business_date', BusinessDay::of($shift->branch()->firstOrFail()))->pluck('opened_by', 'id')->map(fn ($id) => (int) $id);
        if ($elsewhere->has($shift->id)) {
            $elsewhere = $elsewhere->reject(fn (int $opener) => $opener === (int) $shift->opened_by);
        }

        return $this->orders($shift)->whereNull('orders.self_cash_shift_id')->whereNotIn('orders.self_by', $elsewhere->unique()->values()->all())
            ->whereExists(fn (Builder $done) => $done->selectRaw('1')->from('order_status_histories as done')->whereColumn('done.order_id', 'orders.id')
                ->where('done.status', OrderStatus::DELIVERED->value)->where('done.created_at', '>=', $shift->opened_at->copy()->subDays(self::BEFORE_DAYS)));
    }

    private function orders(PosShift $shift): Builder
    {
        return DB::table('orders')->where('orders.store_id', $shift->store_id)->where('orders.branch_id', $shift->branch_id)->whereNotNull('orders.self_cash');
    }
}
