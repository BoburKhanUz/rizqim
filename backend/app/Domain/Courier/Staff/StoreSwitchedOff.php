<?php

namespace App\Domain\Courier\Staff;

use App\Domain\Courier\Deliveries\DeliveryAdoption;
use App\Domain\Courier\Enums\CourierShiftEndReason;
use App\Domain\Courier\Enums\DeliveryState;
use App\Domain\Courier\Models\CourierShift;
use App\Domain\Courier\Models\Delivery;
use App\Domain\Courier\Shifts\CourierShifts;
use App\Models\Order;
use App\Services\Order\OrderStatusService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Phase 7, K1-S2 (docs/PHASE7_PLAN.md, K1 "Jonli yetkazishlar bilan o'chirish"): what the courier app left behind in a
 * store whose flag went off while couriers were out. The orders are never touched: they stay with their couriers and
 * finish the old way. A delivery row only follows its order (DeliveryAdoption: delivered, canceled, released, or with
 * whoever has the order now), and no shift stays open.
 */
class StoreSwitchedOff
{
    public function __construct(
        private readonly OrderStatusService $orders,
        private readonly DeliveryAdoption $adoption,
        private readonly CourierShifts $shifts,
    ) {}

    /**
     * What the control centre shows next to the switch. `live_deliveries`: not over, or cancelled while the food is still
     * with the courier (`return_pending`). `open_shifts`: switching off ends every shift but one with food on the way (picked
     * up, at the customer, failed and not brought back); that one is only marked (`needs_reassign`), and with the app off
     * nothing ends it by itself: a sign-out of the courier does, or `courier:reconcile --apply`. `cash_outstanding` (K2): the
     * couriers whose cash is not settled (OpenCash::inStore); while it is not 0 the switch goes off by force only, and after
     * that the sums stay as they are.
     *
     * @param  list<int>  $storeIds
     * @return array<int, array{live_deliveries: int, open_shifts: int, cash_outstanding: int}>
     */
    public static function counts(array $storeIds): array
    {
        $by = fn (Builder $query) => $query->whereIn('store_id', $storeIds)->groupBy('store_id')->selectRaw('store_id, count(*) as total')->pluck('total', 'store_id');
        $deliveries = $by(Delivery::query()->active());
        $shifts = $by(CourierShift::query()->open());
        $cash = app(OpenCash::class)->counts($storeIds);

        $counts = [];
        foreach ($storeIds as $id) {
            $counts[$id] = ['live_deliveries' => (int) ($deliveries[$id] ?? 0), 'open_shifts' => (int) ($shifts[$id] ?? 0), 'cash_outstanding' => $cash[$id] ?? 0];
        }

        return $counts;
    }

    /**
     * The rows that no longer say what their order says, as they would be: tried and rolled back unless $apply. No balance is
     * touched: goods that were in a courier's hands when their order ended out of the app's sight become a `cash_unsettled`
     * issue (CourierCashBook::closedUnseen), and a person decides once the app is on again.
     *
     * @return array{changes: list<array{order: string, from: string, to: string}>, shifts: int}
     */
    public function reconcile(int $storeId, bool $apply): array
    {
        $changes = [];
        $this->eachUnfinished($storeId, function (int $orderId) use (&$changes, $apply) {
            $change = $this->follow($orderId, $apply);
            if ($change !== null) {
                $changes[] = $change;
            }
        });

        $open = CourierShift::query()->where('store_id', $storeId)->open()->count();
        if ($apply) {
            // Drops the keys; a shift with food on the way it only marks
            $this->shifts->signOutStore($storeId);
            foreach (CourierShift::query()->where('store_id', $storeId)->open()->pluck('id') as $id) {
                DB::transaction(function () use ($id) {
                    $shift = CourierShift::query()->whereKey($id)->lockForUpdate()->first();
                    if ($shift !== null && $shift->isOpen()) {
                        $shift->update(['ended_at' => now(), 'end_reason' => CourierShiftEndReason::SIGNED_OUT, 'needs_reassign' => false]);
                    }
                });
            }
        }

        return ['changes' => $changes, 'shifts' => $open];
    }

    /**
     * The app goes on again (I-12): the deliveries catch up with what their orders did meanwhile, before anybody looks at them.
     * The shifts are alive and are left alone, and so are the balances. A row that fails is reported and catches up with its
     * order's next move (DeliveryAdoption); it does not keep the app off.
     */
    public function switchedOn(int $storeId): void
    {
        $this->eachUnfinished($storeId, fn (int $orderId) => rescue(fn () => $this->follow($orderId, true)));
    }

    /**
     * The food one courier still holds on paper, in a store with the app off: each such delivery catches up with its order, as
     * reconcile() would. Not inside a transaction: every order is locked in one of its own. A row that fails is reported and stays.
     */
    public function catchUp(int $storeId, int $courierId): void
    {
        $orders = Delivery::query()->where('store_id', $storeId)->where('cash_held_by', $courierId)
            ->whereNotIn('state', [DeliveryState::DELIVERED->value, DeliveryState::CANCELED->value])->orderBy('id')->pluck('order_id');
        foreach ($orders as $orderId) {
            rescue(fn () => $this->follow((int) $orderId, true));
        }
    }

    /**
     * Every row that is not over, a released one too: its order may have gone on with somebody since.
     *
     * @param  callable(int): mixed  $each  gets the order's id
     */
    private function eachUnfinished(int $storeId, callable $each): void
    {
        Delivery::query()->whereNotIn('state', [DeliveryState::DELIVERED->value, DeliveryState::CANCELED->value])->where('store_id', $storeId)->select(['id', 'order_id'])->chunkById(200, function ($deliveries) use ($each) {
            foreach ($deliveries as $delivery) {
                $each((int) $delivery->order_id);
            }
        });
    }

    /**
     * @return array{order: string, from: string, to: string}|null
     */
    private function follow(int $orderId, bool $apply): ?array
    {
        $order = Order::query()->find($orderId);
        if ($order === null) {
            return null;
        }
        $says = fn (?Delivery $delivery) => $delivery === null ? '-' : $delivery->state->value . ($delivery->courier_id !== null ? " (kuryer {$delivery->courier_id})" : '');
        DB::beginTransaction();
        try {
            $change = $this->orders->locked($order, function (Order $locked) use ($says) {
                $before = $says(Delivery::query()->where('order_id', $locked->id)->first());
                $after = $says($this->adoption->adopt($locked));

                return $before === $after ? null : ['order' => (string) $locked->short_code, 'from' => $before, 'to' => $after];
            });
        } catch (\Throwable $e) {
            DB::rollBack();

            throw $e;
        }
        $apply ? DB::commit() : DB::rollBack();

        return $change;
    }
}
