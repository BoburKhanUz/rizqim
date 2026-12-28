<?php

namespace App\Domain\Courier\Earnings;

use App\Domain\Courier\Deliveries\DeliveryWriter;
use App\Domain\Courier\Enums\DeliveryEventType;
use App\Domain\Courier\Events\DeliveryUpdated;
use App\Domain\Courier\Models\CourierShift;
use App\Domain\Courier\Models\DeliveryEvent;
use App\Features\Features;
use App\Models\Order;
use App\Services\Order\OrderStatusService;
use App\Support\Money;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Phase 7, K2-J: writes the earnings that failed inside the move (EarningsBook::DUE), each in a transaction of its own: the row by the
 * rule of the pickup, `deliveries.earning_amount`, and the sum of the shift it was handed over in while that shift is open. Whether
 * the delivery had any cash to book does not matter. Part of courier:cash-retry (every 10 minutes); one that fails again is
 * reported and tried the next time.
 *
 * The sum of a shift that is over stays as the courier saw it at its end, and the row names no shift: a shift's sum is the sum of
 * its rows. The app shows the earning on the delivery and in its day (GET /courier/earnings).
 *
 * As with the cash, a store that switched the app off gets nothing new until it is on again.
 */
class RetryCourierEarnings
{
    /** How far back the journal is read, by the index of `received_at` */
    public const DAYS = 35;

    public function __construct(
        private readonly EarningsBook $earnings,
        private readonly OrderStatusService $orders,
        private readonly DeliveryWriter $writer,
    ) {}

    /** @return int how many were written */
    public function run(): int
    {
        $written = 0;
        $lines = DeliveryEvent::query()->where('received_at', '>=', now()->subDays(self::DAYS))->where('type', DeliveryEventType::DELIVERED->value)
            ->whereNotNull('payload->' . EarningsBook::DUE)->orderBy('id')->with('delivery')->get();
        foreach ($lines as $line) {
            $written += rescue(fn () => $this->writeOne($line), false) ? 1 : 0;
        }

        return $written;
    }

    private function writeOne(DeliveryEvent $line): bool
    {
        if ($line->delivery === null || !Features::enabledFor(Features::COURIER_APP, (int) $line->store_id)) {
            return false;
        }
        $order = Order::query()->whereKey($line->delivery->order_id)->firstOrFail();

        return $this->orders->locked($order, function (Order $order) use ($line) {
            $delivery = $this->writer->of($order);
            $line = $line->refresh();
            $due = $line->payload[EarningsBook::DUE] ?? null;
            // Written since it was read
            if ($delivery === null || !is_array($due)) {
                return false;
            }
            $shift = isset($due['shift']) ? CourierShift::query()->whereKey($due['shift'])->open()->lockForUpdate()->first() : null;
            try {
                $amount = DB::transaction(fn () => $this->earnings->late($order, $delivery, $shift?->id, isset($due['paid']) ? (bool) $due['paid'] : null));
            } catch (UniqueConstraintViolationException) {
                $amount = null;
            }
            if ($amount !== null) {
                $delivery->update(['earning_amount' => $amount]);
                $shift?->update(['earnings' => Money::of($shift->earnings)->plus($amount)->toString()]);
                event(new DeliveryUpdated($delivery));
            }
            $line->update(['payload' => array_diff_key($line->payload, [EarningsBook::DUE => true])]);

            return $amount !== null;
        });
    }
}
