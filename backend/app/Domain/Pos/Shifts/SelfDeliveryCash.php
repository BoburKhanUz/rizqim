<?php

namespace App\Domain\Pos\Shifts;

use App\Domain\Delivery\SelfDelivery;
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
 * stands in exactly one Z: until a Z has it (`self_cash_shift_id`) it is shown by, and goes into the Z of, the carrier's own
 * open shift in the branch, else the branch's shift that was opened first; with none open it waits for the next one.
 */
final class SelfDeliveryCash
{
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
        /** @var list<int> $openers in the order their shifts were opened */
        $openers = PosShift::query()->where('store_id', $shift->store_id)->where('branch_id', $shift->branch_id)->where('status', ShiftStatus::OPEN->value)
            ->orderBy('opened_at')->orderBy('id')->pluck('opened_by', 'id')->map(fn ($id) => (int) $id)->all();
        $orders = $this->orders($shift)->whereNull('orders.self_cash_shift_id');
        $own = (int) $shift->opened_by;
        $isOwn = array_search($own, $openers, true) === (int) $shift->id;

        return array_key_first($openers) === (int) $shift->id
            ? $orders->where(fn (Builder $mine) => $mine->whereNotIn('orders.self_by', array_values(array_unique($openers)))->when($isOwn, fn (Builder $mine) => $mine->orWhere('orders.self_by', $own)))
            : ($isOwn ? $orders->where('orders.self_by', $own) : $orders->whereRaw('1 = 0'));
    }

    private function orders(PosShift $shift): Builder
    {
        return DB::table('orders')->where('orders.store_id', $shift->store_id)->where('orders.branch_id', $shift->branch_id)->whereNotNull('orders.self_cash');
    }
}
