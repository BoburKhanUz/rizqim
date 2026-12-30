<?php

namespace App\Domain\Courier\Confirmation;

use App\Domain\Courier\Contracts\CodeCheck;
use App\Domain\Courier\Contracts\DeliveryConfirmation;
use App\Domain\Courier\Deliveries\CourierDeliveryTracker;
use App\Domain\Courier\Deliveries\DeliveryAdoption;
use App\Domain\Courier\Deliveries\DeliveryWriter;
use App\Domain\Courier\Enums\CourierSyncRejectReason;
use App\Domain\Courier\Enums\DeliveryEventSource;
use App\Domain\Courier\Enums\DeliveryEventType;
use App\Domain\Courier\Models\Delivery;
use App\Enums\OrderStatus;
use App\Features\Features;
use App\Models\Order;
use App\Models\User;
use App\Services\Order\OrderStatusService;
use App\Services\Order\OrderTransitionException;
use App\Services\Order\OrderTransitionResult;

/**
 * Phase 7, K1-S1 (docs/PHASE7_PLAN.md Z4): a courier's hand-over with the customer's code. One counter of wrong codes for
 * the app's sync and POST /orders/{uuid}/complete. A refused code COMMITS its counter: the refusal is an answer of the
 * locked work, thrown only after it (a guard() that threw would roll the counter back and leave the guesses free).
 */
class HandoverCode
{
    public function __construct(
        private readonly OrderStatusService $orders,
        private readonly DeliveryConfirmation $confirmation,
        private readonly DeliveryWriter $writer,
        private readonly DeliveryAdoption $adoption,
    ) {}

    /**
     * Inside the order's lock: checks the code, and journals a wrong one. Without the op that brought it: the op's one
     * line in the journal is the `delivered` it may still become (CourierSync::decidesAgain).
     */
    public function check(Delivery $delivery, ?string $code, DeliveryEventSource $source, User $actor): CodeCheck
    {
        $before = $delivery->code_attempts;
        $check = $this->confirmation->verify($delivery, $code);
        if ($delivery->code_attempts > $before) {
            $this->writer->journal($delivery, DeliveryEventType::CODE_REJECTED, $source, $actor->id, null, ['attempts_left' => (int) $check->attemptsLeft]);
        }

        return $check;
    }

    /**
     * For POST /orders/{uuid}/complete (K1-S2): the order's own courier hands it over with $code. Of anybody else, and of
     * a store or a delivery that asks for no code, it is the plain transition.
     *
     * @param  array<string, mixed>  $options  the options of transition()
     *
     * @throws OrderTransitionException 422 `confirmation_required`, `code_invalid` (`data.attempts_left`), `code_locked`;
     *                                  and whatever transition() refuses with
     */
    public function complete(Order $order, User $actor, ?string $code, array $options = []): OrderTransitionResult
    {
        if (!Features::enabledInRequest(Features::COURIER_APP, (int) $order->store_id)) {
            return $this->orders->transition($order, OrderStatus::DELIVERED, $actor, $options);
        }

        $result = $this->orders->locked($order, function (Order $locked) use ($actor, $code, $options) {
            $delivery = (int) $locked->courier_id === (int) $actor->id ? $this->adoption->adopt($locked) : null;
            if ($delivery !== null && !$delivery->state->isFinal()) {
                $check = $this->check($delivery, $code, DeliveryEventSource::LEGACY, $actor);
                if (!$check->ok()) {
                    return $check;
                }
                $options[CourierDeliveryTracker::CODE_OK] = true;
            }

            return $this->orders->transition($locked, OrderStatus::DELIVERED, $actor, $options);
        });

        if ($result instanceof CodeCheck) {
            $reason = $result->reason ?? CourierSyncRejectReason::CONFIRMATION_REQUIRED;

            throw new OrderTransitionException(match ($reason) {
                CourierSyncRejectReason::CODE_INVALID => "Kod noto'g'ri. Yana {$result->attemptsLeft} marta urinish mumkin.",
                CourierSyncRejectReason::CODE_LOCKED => "Kod 5 marta noto'g'ri kiritildi: restoranga qo'ng'iroq qiling.",
                default => 'Mijozdan 4 xonali kodni oling.',
            }, 422, $reason->value, $reason === CourierSyncRejectReason::CODE_INVALID ? ['attempts_left' => (int) $result->attemptsLeft] : []);
        }

        return $result;
    }
}
