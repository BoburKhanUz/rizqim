<?php

namespace App\Domain\Courier\Cash;

use App\Domain\Courier\Contracts\CourierCashBook;
use App\Domain\Courier\Deliveries\DeliveryWriter;
use App\Domain\Courier\Enums\CashBooking;
use App\Domain\Courier\Models\Delivery;
use App\Features\Features;
use App\Models\Order;
use App\Services\Order\OrderStatusService;
use Illuminate\Database\Eloquent\Builder;

/**
 * Phase 7, K2 (docs/PHASE7_K2_PLAN.md 2.4): books the cash of the delivered orders whose booking failed inside the move
 * (`deliveries.cash_booking = due`, index deliveries_cash_due_index), each in a transaction of its own with the locks of
 * CourierCashBook. Never `review`: a person decides those. Runs every 10 minutes (routes/console.php, courier:cash-retry),
 * and for one courier before their cash is counted (CashDesk, CashOffice).
 *
 * A store that switched the app off gets no new line from here: its balances are frozen, its open rows stay `due`, counted with the
 * balance by CourierCashBook::outstanding, and are booked once it is on again. A move that was in flight when the app went off is still
 * booked by itself (CourierCash::delivered never asks for the flag): the courier has that money.
 */
class RetryCourierCashBookings
{
    public function __construct(
        private readonly CourierCashBook $cash,
        private readonly CashAccounts $accounts,
        private readonly CashOfDelivery $deliveries,
        private readonly OrderStatusService $orders,
        private readonly DeliveryWriter $writer,
    ) {}

    /** @return int how many were booked */
    public function run(): int
    {
        return $this->book(Delivery::query());
    }

    /** @return int how many of this courier's were booked; one that fails again is reported and stays due */
    public function ofCourier(int $storeId, int $courierId): int
    {
        return $this->book(Delivery::query()->where('store_id', $storeId)->where('courier_id', $courierId));
    }

    /**
     * @param  Builder<Delivery>  $deliveries
     */
    private function book(Builder $deliveries): int
    {
        if (!$this->cash->active()) {
            return 0;
        }
        $booked = 0;
        $deliveries->where('cash_booking', CashBooking::DUE->value)->chunkById(200, function ($due) use (&$booked) {
            foreach ($due as $delivery) {
                $booked += rescue(fn () => $this->bookOne($delivery), false) ? 1 : 0;
            }
        });

        return $booked;
    }

    private function bookOne(Delivery $due): bool
    {
        if (!Features::enabledFor(Features::COURIER_APP, (int) $due->store_id)) {
            return false;
        }
        $order = Order::query()->whereKey($due->order_id)->firstOrFail();

        return $this->orders->locked($order, function (Order $order) {
            $delivery = $this->writer->of($order);
            // Booked since it was read
            if ($delivery === null || $delivery->cash_booking !== CashBooking::DUE) {
                return false;
            }
            $changed = $this->accounts->quickly(fn () => $this->deliveries->book($order, $delivery, null, $this->deliveries->then($delivery)));
            foreach ($changed as $courierId) {
                $this->accounts->changed((int) $delivery->store_id, $courierId);
            }

            return $changed !== [];
        });
    }
}
