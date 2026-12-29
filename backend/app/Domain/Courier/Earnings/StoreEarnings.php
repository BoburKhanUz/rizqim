<?php

namespace App\Domain\Courier\Earnings;

use App\Domain\Courier\Cash\CashPeople;
use App\Domain\Courier\Enums\CourierPayMode;
use App\Domain\Courier\Enums\DeliveryState;
use App\Domain\Courier\Http\CourierRefusal;
use App\Domain\Courier\Models\CourierEarning;
use App\Domain\Courier\Models\Delivery;
use App\Domain\Staff\FormerStaff;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Support\Money;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * What the couriers of a store earned, as its manager reads it: the numbers each courier reads of themselves
 * (CourierEarnings), and which of them the store has paid.
 *
 * Paid is a mark on each earning (`paid_at`), put under the rows' lock on those not marked yet: no earning is paid twice,
 * whoever presses and however often. It moves no money: the store pays by its own way, the till knows nothing of it. The
 * delivery fee a courier keeps (CourierPayMode::DELIVERY_FEE) is settled in their cash account already (`fee_kept`, of a cash
 * order and of one paid online alike): it is part of what they earned and never of what is left to pay.
 */
class StoreEarnings
{
    public function __construct(
        private readonly CashPeople $people,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * Whoever earned something on the days $first..$last, or has anything not paid from any day, by name; former couriers too, as
     * this store knew them. The number of queries does not grow with the couriers.
     *
     * @return list<array{courier: array{id: int, name: string, active: bool}, deliveries: int, total: string, in_cash_account: string, paid: string, unpaid: string, unpaid_all: string}>
     */
    public function between(int $storeId, Carbon $first, Carbon $last): array
    {
        [$from, $to] = [$first->toDateString(), $last->toDateString()];
        $inCash = "rule->>'pay_mode' = '" . CourierPayMode::DELIVERY_FEE->value . "'";
        $earned = $this->earnings($storeId)->whereBetween('business_date', [$from, $to])
            ->selectRaw("courier_id, SUM(amount) AS total, COALESCE(SUM(amount) FILTER (WHERE {$inCash}), 0) AS in_cash, COALESCE(SUM(amount) FILTER (WHERE paid_at IS NOT NULL), 0) AS paid")
            ->groupBy('courier_id')->get()->keyBy('courier_id');
        $unpaid = $this->unpaidOf($storeId)->selectRaw('courier_id, SUM(amount) AS amount')->groupBy('courier_id')->pluck('amount', 'courier_id');
        $ids = $earned->keys()->merge($unpaid->keys())->map(fn ($id) => (int) $id)->unique();

        $midnight = fn (string $day) => Carbon::parse($day, CourierEarnings::TIMEZONE)->startOfDay();
        $deliveries = Delivery::query()->toBase()->where('store_id', $storeId)->whereIn('courier_id', $ids)->where('state', DeliveryState::DELIVERED->value)
            ->where('ended_at', '>=', $midnight($from)->utc())->where('ended_at', '<', $midnight($to)->addDay()->utc())
            ->selectRaw('courier_id, COUNT(*) AS deliveries')->groupBy('courier_id')->pluck('deliveries', 'courier_id');
        $working = $this->people->working($storeId)->modelKeys();
        $workers = FormerStaff::workers($storeId, $ids);

        return array_values($ids->map(function (int $id) use ($earned, $unpaid, $deliveries, $working, $workers) {
            $row = $earned->get($id);
            $total = Money::of($row->total ?? 0);
            $inCash = Money::of($row->in_cash ?? 0);
            $paid = Money::of($row->paid ?? 0);

            return [
                'courier' => ['id' => $id, 'name' => $workers[$id]->name ?? '', 'active' => in_array($id, $working, true)],
                'deliveries' => (int) ($deliveries[$id] ?? 0),
                'total' => $total->toString(),
                'in_cash_account' => $inCash->toString(),
                'paid' => $paid->toString(),
                'unpaid' => $total->minus($inCash)->minus($paid)->toString(),
                'unpaid_all' => Money::of($unpaid[$id] ?? 0)->toString(),
            ];
        })->sortBy([['courier.name', 'asc'], ['courier.id', 'asc']])->all());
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

    private function earnings(int $storeId): Builder
    {
        return CourierEarning::query()->toBase()->where('store_id', $storeId);
    }

    private function unpaidOf(int $storeId): Builder
    {
        return $this->earnings($storeId)->whereNull('paid_at')->whereRaw("rule->>'pay_mode' IS DISTINCT FROM ?", [CourierPayMode::DELIVERY_FEE->value]);
    }
}
