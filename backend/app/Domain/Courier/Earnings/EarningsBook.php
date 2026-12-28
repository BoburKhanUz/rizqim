<?php

namespace App\Domain\Courier\Earnings;

use App\Domain\Courier\Contracts\CourierEarningsBook;
use App\Domain\Courier\Deliveries\DeliveryWriter;
use App\Domain\Courier\Enums\CourierEarningKind;
use App\Domain\Courier\Enums\CourierPayMode;
use App\Domain\Courier\Enums\DeliveryEventType;
use App\Domain\Courier\Models\CourierEarning;
use App\Domain\Courier\Models\CourierSettings;
use App\Domain\Courier\Models\Delivery;
use App\Domain\Courier\Models\DeliveryEvent;
use App\Domain\Courier\Shifts\CourierShifts;
use App\Models\Order;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Phase 7, K2-S4 (docs/PHASE7_PLAN.md 5.5): one `courier_earnings` row per delivery handed over, by the rule of its pickup.
 *
 * The rule: `deliveries.pay_mode`, and for `per_delivery` the sum the journal's line of that pickup carries
 * (DeliveryWriter::journal). A change of the settings is for the pickups after it. A store that pays nothing costs no query.
 */
final class EarningsBook implements CourierEarningsBook
{
    public function delivered(Order $order, Delivery $delivery): ?string
    {
        if ($delivery->pay_mode === null || $delivery->pay_mode === CourierPayMode::NONE) {
            return null;
        }

        try {
            // A savepoint: whatever fails leaves the move's transaction usable
            return DB::transaction(fn () => $this->write($order, $delivery, $delivery->pay_mode));
        } catch (UniqueConstraintViolationException) {
            // courier_earnings_delivery_unique: this delivery is paid already, and counted already
            return null;
        } catch (Throwable $e) {
            report($e);

            return null;
        }
    }

    private function write(Order $order, Delivery $delivery, CourierPayMode $mode): ?string
    {
        $payAmount = $mode === CourierPayMode::PER_DELIVERY ? $this->amountAtPickup($delivery) : null;
        $amount = CourierPay::amount($mode, $payAmount, $order->delivery_price);
        if (!$amount->isPositive() || !CourierPay::paid($delivery)) {
            return null;
        }

        CourierEarning::create([
            'store_id' => $delivery->store_id,
            'branch_id' => $delivery->branch_id,
            'courier_id' => $delivery->courier_id,
            'courier_shift_id' => app(CourierShifts::class)->open((int) $delivery->courier_id, (int) $delivery->store_id)?->id,
            'kind' => CourierEarningKind::DELIVERY,
            'amount' => $amount->toString(),
            'delivery_id' => $delivery->id,
            'rule' => ['pay_mode' => $mode->value, 'pay_amount' => $payAmount],
            // The day of the hand-over, not of its arrival here: a phone may bring it a day later
            'business_date' => ($delivery->completed_at ?? now())->copy()->setTimezone(CourierEarnings::TIMEZONE)->toDateString(),
        ]);

        return $amount->toString();
    }

    /** Without one (food picked up before this wave) the store's sum of now. */
    private function amountAtPickup(Delivery $delivery): string
    {
        $line = DeliveryEvent::query()->where('delivery_id', $delivery->id)->where('type', DeliveryEventType::PICKED_UP->value)
            ->whereNotNull('payload->' . DeliveryWriter::PAY_AMOUNT)->orderByDesc('id')->first();

        return (string) ($line->payload[DeliveryWriter::PAY_AMOUNT] ?? CourierSettings::forStore((int) $delivery->store_id)->pay_amount);
    }
}
