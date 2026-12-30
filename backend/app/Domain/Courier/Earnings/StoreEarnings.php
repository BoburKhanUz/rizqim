<?php

namespace App\Domain\Courier\Earnings;

use App\Domain\Courier\Cash\CashPeople;
use App\Domain\Courier\Enums\CourierPayMode;
use App\Domain\Courier\Enums\DeliveryState;
use App\Domain\Courier\Http\CourierRefusal;
use App\Domain\Courier\Models\CourierEarning;
use App\Domain\Courier\Models\Delivery;
use App\Domain\Delivery\SelfDelivery;
use App\Domain\Staff\FormerStaff;
use App\Enums\OrderStatus;
use App\Enums\OrderType;
use App\Enums\UserRole;
use App\Models\Order;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Support\Money;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * What the couriers of a store earned, as its manager reads it: the numbers each courier reads of themselves
 * (CourierEarnings), and which of them the store has paid.
 *
 * Paid is a mark on each earning (`paid_at`), put under the rows' lock on those not marked yet: no earning is paid twice,
 * whoever presses and however often. It moves no money: the store pays by its own way, the till knows nothing of it. The
 * delivery fee a courier keeps (CourierPayMode::DELIVERY_FEE) is settled in their cash account already (`fee_kept`, of a cash
 * order and of one paid online alike): it is part of what they earned and never of what is left to pay.
 *
 * One press is one mark: the earnings with its `paid_at`. A mark put by mistake is taken off again (undoPaid), and what it named is
 * owed as before. No till is asked here either: cash a cashier gave out for it is a movement of their own shift (`wage`), and when it
 * comes back it is a `cash_in` of the shift open then; a closed one's Z never changes.
 */
class StoreEarnings
{
    public function __construct(
        private readonly CashPeople $people,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * The couriers of the store, and whoever else delivered on the days $first..$last, earned something then, or has anything not paid
     * from any day, by name; former couriers too, as this store knew them. The number of queries does not grow with the couriers.
     *
     * Somebody who delivered and earned nothing is not left out: `without_pay` of their `deliveries` brought no pay (none was set then, it
     * was free, or an owner or a manager delivered it), and `app_off` more were delivered while the store had no `courier_app`, where no
     * pay is ever written.
     *
     * @return list<array{courier: array{id: int, name: string, active: bool}, deliveries: int, total: string, in_cash_account: string, paid: string, unpaid: string, unpaid_all: string, without_pay: int, app_off: int, payments: list<array{paid_at: string, paid_by: string|null, amount: string, deliveries: int, from: string, to: string}>}>
     */
    public function between(int $storeId, Carbon $first, Carbon $last): array
    {
        [$from, $to] = [$first->toDateString(), $last->toDateString()];
        $inCash = "rule->>'pay_mode' = '" . CourierPayMode::DELIVERY_FEE->value . "'";
        $earned = $this->earnings($storeId)->whereBetween('business_date', [$from, $to])
            ->selectRaw("courier_id, SUM(amount) AS total, COALESCE(SUM(amount) FILTER (WHERE {$inCash}), 0) AS in_cash, COALESCE(SUM(amount) FILTER (WHERE paid_at IS NOT NULL), 0) AS paid")
            ->groupBy('courier_id')->get()->keyBy('courier_id');
        $unpaid = $this->unpaidOf($storeId)->selectRaw('courier_id, SUM(amount) AS amount')->groupBy('courier_id')->pluck('amount', 'courier_id');

        $midnight = fn (string $day) => Carbon::parse($day, CourierEarnings::TIMEZONE)->startOfDay();
        [$start, $end] = [$midnight($from)->utc(), $midnight($to)->addDay()->utc()];
        $delivered = Delivery::query()->toBase()->where('store_id', $storeId)->whereNotNull('courier_id')->where('state', DeliveryState::DELIVERED->value)
            // What staff carried themselves is unpaid by the rule, not by mistake
            ->where('self', false)->where('ended_at', '>=', $start)->where('ended_at', '<', $end)
            ->selectRaw('courier_id, COUNT(*) AS deliveries, COUNT(*) FILTER (WHERE NOT EXISTS (SELECT 1 FROM courier_earnings e WHERE e.delivery_id = deliveries.id)) AS without_pay')
            ->groupBy('courier_id')->get()->keyBy('courier_id');
        $appOff = $this->withoutTheApp($storeId, $start, $end);
        $staff = $this->people->working($storeId);
        $working = $staff->modelKeys();
        $ids = $earned->keys()->merge($unpaid->keys())->merge($delivered->keys())->merge($appOff->keys())
            ->merge($staff->where('role', UserRole::COURIER)->modelKeys())->map(fn ($id) => (int) $id)->unique();
        $payments = $this->payments($storeId, $from, $to);
        $workers = FormerStaff::workers($storeId, $ids->merge($payments->pluck('paid_by')));

        return array_values($ids->map(function (int $id) use ($earned, $unpaid, $delivered, $appOff, $working, $workers, $payments) {
            $row = $earned->get($id);
            $total = Money::of($row->total ?? 0);
            $inCash = Money::of($row->in_cash ?? 0);
            $paid = Money::of($row->paid ?? 0);

            return [
                'courier' => ['id' => $id, 'name' => $workers[$id]->name ?? '', 'active' => in_array($id, $working, true)],
                'deliveries' => (int) ($delivered->get($id)->deliveries ?? 0),
                'total' => $total->toString(),
                'in_cash_account' => $inCash->toString(),
                'paid' => $paid->toString(),
                'unpaid' => $total->minus($inCash)->minus($paid)->toString(),
                'unpaid_all' => Money::of($unpaid[$id] ?? 0)->toString(),
                'without_pay' => (int) ($delivered->get($id)->without_pay ?? 0),
                'app_off' => (int) ($appOff[$id] ?? 0),
                'payments' => array_values($payments->where('courier_id', $id)->map(fn (object $one) => [
                    'paid_at' => (string) Carbon::parse($one->paid_at)->toJSON(),
                    'paid_by' => isset($workers[$one->paid_by]) ? $workers[$one->paid_by]->name : null,
                    'amount' => Money::of($one->amount)->toString(),
                    'deliveries' => (int) $one->deliveries,
                    'from' => $one->first_day,
                    'to' => $one->last_day,
                ])->all()),
            ];
        })->sortBy([['courier.name', 'asc'], ['courier.id', 'asc']])->all());
    }

    /**
     * Orders delivered from $start to before $end that no delivery of the app says so of: the store had it switched off. By courier.
     *
     * @return Collection<int|string, mixed>
     */
    private function withoutTheApp(int $storeId, Carbon $start, Carbon $end): Collection
    {
        return Order::query()->toBase()->where('orders.store_id', $storeId)->where('orders.order_type', OrderType::DELIVERY->value)->whereNotNull('orders.courier_id')
            ->whereIn('orders.status', [OrderStatus::DELIVERED->value, OrderStatus::REFUNDED->value])
            // For the index alone: no order is on its way for a month
            ->where('orders.created_at', '>=', $start->copy()->subDays(31))->where('orders.created_at', '<', $end)
            ->whereExists(fn (Builder $said) => $said->selectRaw('1')->from('order_status_histories as h')->whereColumn('h.order_id', 'orders.id')
                ->where('h.status', OrderStatus::DELIVERED->value)->where('h.created_at', '>=', $start)->where('h.created_at', '<', $end))
            ->tap(SelfDelivery::whereByCourier(...))
            ->whereNotExists(fn (Builder $by) => $by->selectRaw('1')->from('deliveries as d')->whereColumn('d.order_id', 'orders.id')->where('d.state', DeliveryState::DELIVERED->value))
            ->selectRaw('orders.courier_id, COUNT(*) AS deliveries')->groupBy('orders.courier_id')->pluck('deliveries', 'courier_id');
    }

    /** What is not paid to one of them, of any day. */
    public function unpaid(int $storeId, int $courierId): Money
    {
        return Money::of($this->unpaidOf($storeId)->where('courier_id', $courierId)->sum('amount'));
    }

    /**
     * "To'landi": every earning of the days that is not marked yet. $amount is what the person saw as unpaid and handed over:
     * anything else now (paid by somebody else, one more delivery) marks nothing. $commit runs in the same transaction (the
     * request's key).
     *
     * @param  (\Closure(): void)|null  $commit
     *
     * @throws CourierRefusal 404 not_found; 422 self_pay; 409 already_paid, earnings_changed (`unpaid`)
     */
    public function markPaid(int $storeId, int $courierId, Carbon $first, Carbon $last, Money $amount, User $staff, ?\Closure $commit = null): Money
    {
        if (!$this->earnings($storeId)->where('courier_id', $courierId)->exists()) {
            throw CashPeople::notFound();
        }
        if ((int) $staff->id === $courierId) {
            throw new CourierRefusal("O'z haqingizni o'zingiz to'langan deb belgilay olmaysiz.", 422, 'self_pay');
        }

        return DB::transaction(function () use ($storeId, $courierId, $first, $last, $amount, $staff, $commit) {
            $days = [$first->toDateString(), $last->toDateString()];
            // Another press waits here, and then finds none of them left
            $rows = $this->unpaidOf($storeId)->where('courier_id', $courierId)->whereBetween('business_date', $days)->orderBy('id')->lockForUpdate()->get(['id', 'amount']);
            $unpaid = Money::sum('0', ...$rows->pluck('amount')->all());
            if ($unpaid->isZero()) {
                throw new CourierRefusal('Bu kunlar haqi allaqachon to\'langan.', 409, 'already_paid');
            }
            if (!$unpaid->equals($amount)) {
                throw new CourierRefusal("To'lanmagan haq o'zgardi: ro'yxatni yangilab, qayta tekshiring.", 409, 'earnings_changed', ['unpaid' => $unpaid->toString()]);
            }
            CourierEarning::query()->whereKey($rows->pluck('id')->all())->update(['paid_at' => now(), 'paid_by' => $staff->id]);
            $this->audit->record('courier_earnings.paid', User::query()->find($courierId), ['unpaid' => $unpaid->toString()], ['unpaid' => '0.00'],
                ['courier_id' => $courierId, 'amount' => $unpaid->toString(), 'from' => $days[0], 'to' => $days[1], 'deliveries' => $rows->count()],
                // Of this store, wherever the courier works now
                ['actor' => $staff, 'store_id' => $storeId]);
            if ($commit !== null) {
                $commit();
            }

            return $unpaid;
        });
    }

    /**
     * "To'landi" was a mistake: the earnings of the mark put at $paidAt are not paid again, and may be marked once more. $amount is
     * its sum as the person saw it. $commit: as markPaid().
     *
     * @param  (\Closure(): void)|null  $commit
     *
     * @throws CourierRefusal 404 not_found; 422 self_pay; 409 not_paid, earnings_changed (`paid`)
     */
    public function undoPaid(int $storeId, int $courierId, Carbon $paidAt, Money $amount, string $reason, User $staff, ?\Closure $commit = null): Money
    {
        if (!$this->earnings($storeId)->where('courier_id', $courierId)->exists()) {
            throw CashPeople::notFound();
        }
        if ((int) $staff->id === $courierId) {
            throw new CourierRefusal("O'z haqingizning belgisini o'zingiz bekor qila olmaysiz.", 422, 'self_pay');
        }

        return DB::transaction(function () use ($storeId, $courierId, $paidAt, $amount, $reason, $staff, $commit) {
            // Another press waits here, and then finds the mark gone
            $rows = $this->earnings($storeId)->where('courier_id', $courierId)->where('paid_at', $paidAt->copy()->utc()->toDateTimeString())
                ->orderBy('id')->lockForUpdate()->get(['id', 'amount', 'paid_by', 'business_date']);
            if ($rows->isEmpty()) {
                throw new CourierRefusal("Bu belgi bekor qilib bo'lingan.", 409, 'not_paid');
            }
            $paid = Money::sum(...$rows->pluck('amount')->all());
            if (!$paid->equals($amount)) {
                throw new CourierRefusal("Belgilangan summa boshqacha: ro'yxatni yangilab, qayta tekshiring.", 409, 'earnings_changed', ['paid' => $paid->toString()]);
            }
            CourierEarning::query()->whereKey($rows->pluck('id')->all())->update(['paid_at' => null, 'paid_by' => null]);
            $this->audit->record('courier_earnings.paid_undone', User::query()->find($courierId), ['unpaid' => '0.00'], ['unpaid' => $paid->toString()],
                ['courier_id' => $courierId, 'amount' => $paid->toString(), 'from' => $rows->min('business_date'), 'to' => $rows->max('business_date'), 'deliveries' => $rows->count(),
                    'paid_at' => $paidAt->toJSON(), 'paid_by' => $rows->first()->paid_by, 'reason' => $reason],
                ['actor' => $staff, 'store_id' => $storeId]);
            if ($commit !== null) {
                $commit();
            }

            return $paid;
        });
    }

    /**
     * The marks with an earning on the days, each whole, the newest first.
     *
     * @return Collection<int, \stdClass>
     */
    private function payments(int $storeId, string $from, string $to): Collection
    {
        $marks = $this->earnings($storeId)->whereBetween('business_date', [$from, $to])->whereNotNull('paid_at')->select(['courier_id', 'paid_at'])->distinct();

        return $this->earnings($storeId)->joinSub($marks, 'marks', fn ($join) => $join->on('marks.courier_id', '=', 'courier_earnings.courier_id')->on('marks.paid_at', '=', 'courier_earnings.paid_at'))
            ->selectRaw('courier_earnings.courier_id, courier_earnings.paid_at, MIN(paid_by) AS paid_by, SUM(amount) AS amount, COUNT(*) AS deliveries, MIN(business_date) AS first_day, MAX(business_date) AS last_day')
            ->groupBy('courier_earnings.courier_id', 'courier_earnings.paid_at')->orderByDesc('courier_earnings.paid_at')->get();
    }

    private function earnings(int $storeId): Builder
    {
        return CourierEarning::query()->toBase()->where('store_id', $storeId);
    }

    private function unpaidOf(int $storeId): Builder
    {
        return $this->earnings($storeId)->whereNull('paid_at')->whereRaw("rule->>'pay_mode' IS DISTINCT FROM ?", [CourierPayMode::DELIVERY_FEE->value]);
    }
}
