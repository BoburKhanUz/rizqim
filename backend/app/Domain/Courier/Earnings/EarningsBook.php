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
 *
 * What fails is marked on the journal's line of the hand-over (DUE), and RetryCourierEarnings writes it later. A mark, not the
 * missing row: a delivery from before the earnings, one that ended while the app was off and one that pays nothing have no row either.
 */
final class EarningsBook implements CourierEarningsBook
{
    /**
     * The key of the `delivered` line whose earning could not be written: `{shift: id|null, paid: true}`, the shift it was handed
     * over in, and that its courier was one the store pays (left out where even that could not be read)
     */
    public const DUE = 'earning_due';

    public function delivered(Order $order, Delivery $delivery): ?string
    {
        if ($delivery->pay_mode === null || $delivery->pay_mode === CourierPayMode::NONE) {
            return null;
        }

        try {
            // A savepoint: whatever fails leaves the move's transaction usable
            return DB::transaction(fn () => $this->write($order, $delivery, fn () => $this->openShift($delivery)));
        } catch (UniqueConstraintViolationException) {
            // courier_earnings_delivery_unique: this delivery is paid already, and counted already
            return null;
        } catch (Throwable $e) {
            report($e);
            $this->markDue($delivery);

            return null;
        }
    }

    /**
     * delivered() for an earning that failed then: by the same rule, for the same day. $shiftId: the shift that counts it in its sum;
     * null: none does. $paid: whether the store paid this courier then (they may be a manager by now, who earns nothing); null: not
     * known, asked now. Throws what fails; the unique key says it is there already.
     */
    public function late(Order $order, Delivery $delivery, ?int $shiftId, ?bool $paid = null): ?string
    {
        return $this->write($order, $delivery, fn () => $shiftId, $paid);
    }

    /**
     * @param  \Closure(): (int|null)  $shift
     */
    private function write(Order $order, Delivery $delivery, \Closure $shift, ?bool $paid = null): ?string
    {
        $mode = $delivery->pay_mode;
        if ($mode === null) {
            return null;
        }
        $payAmount = $mode === CourierPayMode::PER_DELIVERY ? $this->amountAtPickup($delivery) : null;
        $amount = CourierPay::amount($mode, $payAmount, $order->delivery_price);
        if (!$amount->isPositive() || !($paid ?? CourierPay::paid($delivery))) {
            return null;
        }

        CourierEarning::create([
            'store_id' => $delivery->store_id,
            'branch_id' => $delivery->branch_id,
            'courier_id' => $delivery->courier_id,
            'courier_shift_id' => $shift(),
            'kind' => CourierEarningKind::DELIVERY,
            'amount' => $amount->toString(),
            'delivery_id' => $delivery->id,
            'rule' => ['pay_mode' => $mode->value, 'pay_amount' => $payAmount],
            // The day of the hand-over, not of its arrival here: a phone may bring it a day later
            'business_date' => ($delivery->completed_at ?? now())->copy()->setTimezone(CourierEarnings::TIMEZONE)->toDateString(),
        ]);

        return $amount->toString();
    }

    /** In savepoints of their own: the delivery goes on, whatever fails here too. */
    private function markDue(Delivery $delivery): void
    {
        $paid = rescue(fn () => DB::transaction(fn () => CourierPay::paid($delivery)));
        if ($paid === false) {
            // Nothing is owed to them, now or later
            return;
        }
        rescue(fn () => DB::transaction(function () use ($delivery, $paid) {
            $line = DeliveryEvent::query()->where('delivery_id', $delivery->id)->where('type', DeliveryEventType::DELIVERED->value)->orderByDesc('id')->first();
            $line?->update(['payload' => [self::DUE => ['shift' => $this->openShift($delivery)] + ($paid !== null ? ['paid' => $paid] : [])] + $line->payload]);
        }));
    }

    private function openShift(Delivery $delivery): ?int
    {
        return app(CourierShifts::class)->open((int) $delivery->courier_id, (int) $delivery->store_id)?->id;
    }

    /** Without one (food picked up before this wave) the store's sum of now. */
    private function amountAtPickup(Delivery $delivery): string
    {
        $line = DeliveryEvent::query()->where('delivery_id', $delivery->id)->where('type', DeliveryEventType::PICKED_UP->value)
            ->whereNotNull('payload->' . DeliveryWriter::PAY_AMOUNT)->orderByDesc('id')->first();

        return (string) ($line->payload[DeliveryWriter::PAY_AMOUNT] ?? CourierSettings::forStore((int) $delivery->store_id)->pay_amount);
    }
}
