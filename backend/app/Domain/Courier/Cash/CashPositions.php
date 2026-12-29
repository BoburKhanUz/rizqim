<?php

namespace App\Domain\Courier\Cash;

use App\Domain\Courier\Enums\CashBooking;
use App\Domain\Courier\Enums\CourierKind;
use App\Domain\Courier\Enums\DeliveryState;
use App\Domain\Courier\Models\CourierCashAccount;
use App\Domain\Courier\Models\CourierSettings;
use App\Domain\Courier\Models\Delivery;
use App\Models\Order;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;

/**
 * Phase 7, K2-S3 (docs/PHASE7_PLAN.md 5.4): reads the figures of CashPosition. H is never stored: it is summed from the
 * deliveries, so an account's lock must be held where the figure decides about money.
 */
class CashPositions
{
    public function __construct(private readonly CashOfDelivery $cash) {}

    /** @param  CourierCashAccount|null  $account  null: they have none, which is a balance of zero and the store's limit */
    public function of(int $storeId, int $courierId, ?CourierCashAccount $account, ?CourierSettings $settings = null): CashPosition
    {
        return new CashPosition(
            Money::of($account !== null ? $account->balance : 0),
            Money::sum(...array_values($this->held([$courierId], $storeId))),
            $this->limit($storeId, $account, $settings),
        );
    }

    public function limit(int $storeId, ?CourierCashAccount $account, ?CourierSettings $settings = null): Money
    {
        return Money::of($account !== null && $account->cash_limit !== null ? $account->cash_limit : ($settings ?? CourierSettings::forStore($storeId))->cash_limit);
    }

    /**
     * H by courier: the goods in their hands, and what was delivered and is not in the account yet (a failed booking, for ten minutes
     * at the most), as if it still were in hand. A courier with nothing is left out. $courierIds null: everybody of the store.
     *
     * @param  list<int>|null  $courierIds
     * @return array<int, Money>
     */
    public function held(?array $courierIds, int $storeId): array
    {
        $held = $this->inHand($courierIds, $storeId);
        foreach ($this->due($courierIds, $storeId) as $courierId => $sum) {
            $held[$courierId] = $sum->plus($held[$courierId] ?? 0);
        }

        return array_filter($held, fn (Money $sum) => !$sum->isZero());
    }

    /** Whether held() can have anything of this courier: goods in their hands or cash not booked yet. */
    public function any(int $courierId, int $storeId): bool
    {
        return $this->ours($storeId)->where(fn (Builder $query) => $query->where('cash_held_by', $courierId)
            ->orWhere(fn (Builder $due) => $due->where('courier_id', $courierId)->where('cash_booking', CashBooking::DUE->value)))->exists();
    }

    /**
     * The goods in the couriers' hands alone.
     *
     * @param  list<int>|null  $courierIds
     * @return array<int, Money>
     */
    public function inHand(?array $courierIds, int $storeId): array
    {
        $held = [];
        $sums = $this->ours($storeId)->whereNotNull('cash_held_by')->when($courierIds !== null, fn (Builder $query) => $query->whereIn('cash_held_by', $courierIds ?? []))
            ->groupBy('cash_held_by')->selectRaw('cash_held_by, sum(cash_held_amount) as held')->toBase()->get();
        foreach ($sums as $sum) {
            $held[(int) $sum->cash_held_by] = Money::of($sum->held);
        }

        return $held;
    }

    /**
     * What the rows with `cash_booking = due` are still to add to the balances: their cash without the fee the courier keeps.
     *
     * @param  list<int>|null  $courierIds
     * @return array<int, Money>
     */
    public function due(?array $courierIds, int $storeId): array
    {
        $due = [];
        $rows = $this->ours($storeId)->where('cash_booking', CashBooking::DUE->value)->when($courierIds !== null, fn (Builder $query) => $query->whereIn('courier_id', $courierIds ?? []))
            ->with('order')->get();
        foreach ($rows as $delivery) {
            if ($delivery->courier_id !== null && $delivery->order !== null) {
                $due[$delivery->courier_id] = $this->cash->expected($delivery->order, $delivery)->plus($due[$delivery->courier_id] ?? 0);
            }
        }

        return $due;
    }

    /**
     * The deliveries whose food is not counted with its courier yet: accepted, or handed over on the way and not confirmed.
     * An offer is not one of them: it is accepted first and paid for after.
     *
     * @param  int|null  $courierId  null: everybody of the store
     * @return list<array{delivery: Delivery, order: Order, goods: Money}>
     */
    public function awaited(int $storeId, ?int $courierId, ?CourierSettings $settings = null): array
    {
        $rows = $this->ours($storeId)->whereNotNull('courier_id')->when($courierId !== null, fn (Builder $query) => $query->where('courier_id', $courierId))
            ->where(fn (Builder $query) => $query->where('state', DeliveryState::ACCEPTED->value)
                ->orWhere(fn (Builder $handed) => $handed->where('handover_pending', true)
                    ->whereIn('state', [DeliveryState::PICKED_UP->value, DeliveryState::AT_CUSTOMER->value, DeliveryState::FAILED->value])))
            ->where(fn (Builder $query) => $query->whereNull('cash_held_by')->orWhereColumn('cash_held_by', '!=', 'courier_id'))
            ->with('order')->orderBy('sequence')->orderBy('id')->get();
        if ($rows->isEmpty()) {
            return [];
        }
        $mode = ($settings ?? CourierSettings::forStore($storeId))->pay_mode;
        $awaited = [];
        foreach ($rows as $delivery) {
            // An order that ended while the app was off waits for its delivery to follow (DeliveryAdoption)
            if ($delivery->order === null || !$delivery->order->status->isWithCourier()) {
                continue;
            }
            $goods = CashOfDelivery::goods($delivery->order, $mode);
            if ($goods->isPositive()) {
                $awaited[] = ['delivery' => $delivery, 'order' => $delivery->order, 'goods' => $goods];
            }
        }

        return $awaited;
    }

    /**
     * The own couriers' deliveries of a store (7B: a `fleet` courier's are nobody's here).
     *
     * @return Builder<Delivery>
     */
    private function ours(int $storeId): Builder
    {
        return Delivery::query()->where('store_id', $storeId)->where('courier_kind', CourierKind::OWN->value);
    }
}
