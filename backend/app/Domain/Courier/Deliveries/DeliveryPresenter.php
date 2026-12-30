<?php

namespace App\Domain\Courier\Deliveries;

use App\Domain\Courier\Cash\CashLines;
use App\Domain\Courier\Contracts\CourierCashBook;
use App\Domain\Courier\Enums\ConfirmationMode;
use App\Domain\Courier\Enums\CourierKind;
use App\Domain\Courier\Enums\DeliveryState;
use App\Domain\Courier\Enums\HandoverRole;
use App\Domain\Courier\Models\CourierSettings;
use App\Domain\Courier\Models\Delivery;
use App\Enums\PaymentStatus;
use App\Models\OrderItem;
use App\Models\User;

/**
 * Phase 7, K1-S1 (docs/PHASE7_PLAN.md 7.1, CourierShapes::DELIVERY): a delivery as an answer. An allowlist: a column added
 * to orders or users later never reaches a courier by itself, and the confirmation code is nowhere in it.
 */
class DeliveryPresenter
{
    /** What a list eager loads */
    public const RELATIONS = ['order.items', 'order.user:id,name,phone', 'order.branch:id,name,address,phone,latitude,longitude', 'courier:id,name,phone'];

    /** @var array<string, CourierSettings> */
    private array $settings = [];

    /**
     * As its courier reads it. The customer: not while it is an offer, not once it is cancelled, and for two hours after
     * the hand-over. The address: with the offer already, then as the customer. Neither in the history, nor for the
     * former courier of a hand-over, nor for a courier whose order went to somebody else while the app was off (the row
     * says so with its next move: DeliveryAdoption). Whoever is still out with another food of an order that was delivered (K2,
     * Delivery::isLeftWith) reads it as a cancelled one whose food is brought back: that is all there is for them to do.
     *
     * @return array<string, mixed>
     */
    public function forCourier(Delivery $delivery, User $viewer, bool $history = false): array
    {
        $delivery->loadMissing(self::RELATIONS);
        $theirs = $delivery->courier_id === (int) $viewer->id;
        $hours = (int) config('courier.privacy.customer_visible_hours');
        $left = !$history && $delivery->isLeftWith((int) $viewer->id);
        // A RIZQIM courier's before the order is: it gets its courier with the acceptance, or once the kitchen has begun
        $waits = $delivery->courier_kind === CourierKind::FLEET && $delivery->order->courier_id === null && $delivery->state->isBeforePickup();
        // Back at the store it is over for a RIZQIM courier, however long the store takes to decide what becomes of the order
        $over = $delivery->ended_at ?? ($delivery->courier_kind === CourierKind::FLEET && $delivery->state === DeliveryState::FAILED ? $delivery->returned_at : null);
        $open = $theirs && !$left && ($waits || (int) $delivery->order->courier_id === (int) $viewer->id) && !$history && $delivery->state !== DeliveryState::CANCELED
            && ($over === null || $over->copy()->addHours($hours)->isFuture());

        $shape = $this->shape($delivery, $open && $delivery->state !== DeliveryState::OFFERED, $open, $this->handover($delivery, $theirs));
        if ($shape['food_lost_at'] !== null) {
            $shape['food_lost_charged'] = $this->lostOnAccountOf($delivery, (int) $viewer->id);
        }

        return match (true) {
            // Also of an order they delivered themselves, with food they had taken before
            $left => array_replace($shape, ['state' => DeliveryState::CANCELED->value, 'flags' => array_replace($shape['flags'], ['return_pending' => true])]),
            $theirs => $shape,
            // Theirs to give away as long as they have it, whatever the new courier has come to
            $delivery->handoverFromId() === (int) $viewer->id => array_replace($shape, ['flags' => array_replace($shape['flags'], ['handover_pending' => true])]),
            default => $shape,
        };
    }

    /**
     * The shape itself, for the staff's answers as well (K1-S2 adds `courier` and `last_contact_s`). `food_lost_charged` is the courier's own to read
     * (forCourier).
     *
     * @param  array{role: string, name: string, phone: string|null}|null  $handover
     * @return array<string, mixed>
     */
    public function shape(Delivery $delivery, bool $customer, bool $dropoff, ?array $handover): array
    {
        $delivery->loadMissing(self::RELATIONS);
        $order = $delivery->order;
        $settings = $this->settings[$delivery->store_id . $delivery->courier_kind->value] ??= CourierSettings::forDelivery($delivery);
        $branch = $order->branch;
        $address = is_array($order->shipping_address) ? $order->shipping_address : [];
        $offered = $delivery->state === DeliveryState::OFFERED;

        return [
            'uuid' => (string) $delivery->uuid,
            'order_uuid' => (string) $order->uuid,
            'order_code' => (string) $order->short_code,
            'state' => $delivery->state->value,
            'version' => (int) $delivery->version,
            'sequence' => (int) $delivery->sequence,
            'offer_expires_at' => $offered ? $delivery->offer_expires_at?->toJSON() : null,
            'pickup' => [
                'branch_name' => (string) $branch?->name,
                'address' => $branch?->address,
                'phone' => $branch?->phone,
                'lat' => self::number($branch?->latitude),
                'lng' => self::number($branch?->longitude),
            ],
            'dropoff' => $dropoff ? [
                'address' => self::text($address['address'] ?? null),
                'entrance' => self::text($address['entrance'] ?? null),
                'floor' => self::text($address['floor'] ?? null),
                'apartment' => self::text($address['apartment'] ?? null),
                'note' => self::text($order->notes),
                'lat' => self::number($address['latitude'] ?? null),
                'lng' => self::number($address['longitude'] ?? null),
            ] : null,
            'customer' => $customer ? [
                'first_name' => self::firstName($order->user?->name),
                'phone' => $order->user?->phone,
            ] : null,
            // A line voided at the till is not in the bag. The note is the customer's own words: read with the customer only
            'items' => $order->items->filter(fn (OrderItem $item) => $item->voided_at === null)->map(fn (OrderItem $item) => [
                'name' => $item->product_name . ($item->variant_name !== null && $item->variant_name !== '' ? " ({$item->variant_name})" : ''),
                'quantity' => (int) $item->quantity,
                'note' => $customer ? $item->note : null,
            ])->values()->all(),
            'payment' => [
                'method' => (string) $order->payment_method,
                'paid' => $order->payment_status === PaymentStatus::PAID,
                // Delivered: what there was to collect at the door, also when the order was marked paid since
                'cash_to_collect' => $delivery->state === DeliveryState::DELIVERED ? (string) $delivery->cash_to_collect : DeliveryWriter::cashToCollect($order)->toString(),
                'total' => (string) $order->total_price,
                'delivery_fee' => (string) ($order->delivery_price ?? '0.00'),
                // K2 (the cash limit): what the courier pays in before they get the food
                'due_at_pickup' => $delivery->courier_id !== null && ($delivery->state->isBeforePickup() || $delivery->handover_pending)
                    ? app(CourierCashBook::class)->dueAtPickup($order, $delivery, $delivery->courier_id) : '0.00',
            ],
            'confirmation' => $delivery->confirm_mode->value,
            'code_attempts_left' => $delivery->confirm_mode === ConfirmationMode::CODE
                ? max(0, (int) config('courier.confirmation.max_attempts') - (int) $delivery->code_attempts)
                : null,
            'earning' => $delivery->earning_amount,
            'flags' => [
                'disputed' => (bool) $delivery->disputed,
                'far_from_dropoff' => $delivery->arrived_far || ($delivery->dropoff_distance_m !== null && $delivery->dropoff_distance_m > $settings->arrival_radius_m),
                'handover_pending' => (bool) $delivery->handover_pending,
                'return_pending' => (bool) $delivery->return_pending,
                'unpaid_online' => (bool) $delivery->unpaid_online,
            ],
            'fail' => $delivery->fail_reason !== null && $delivery->failed_at !== null && in_array($delivery->state, [DeliveryState::FAILED, DeliveryState::CANCELED], true) ? [
                'reason' => $delivery->fail_reason->value,
                'note' => $delivery->fail_note,
                'failed_at' => $delivery->failed_at->toJSON(),
                'can_return_at' => $delivery->failed_at->copy()->addSeconds($settings->fail_return_after_s)->toJSON(),
            ] : null,
            'handover' => $handover,
            'times' => [
                'assigned_at' => $delivery->assigned_at?->toJSON(),
                'accepted_at' => $delivery->accepted_at?->toJSON(),
                'picked_up_at' => $delivery->picked_up_at?->toJSON(),
                'arrived_at' => $delivery->arrived_at?->toJSON(),
                'completed_at' => $delivery->completed_at?->toJSON(),
                'returned_at' => $delivery->returned_at?->toJSON(),
                'ended_at' => $delivery->ended_at?->toJSON(),
            ],
            'food_lost_at' => $delivery->foodLostAt()?->toJSON(),
            'food_lost_charged' => null,
        ];
    }

    /** What the lost food put on this courier's cash account: null where it was another's, was paid online, or the charge was taken back. */
    private function lostOnAccountOf(Delivery $delivery, int $courierId): ?string
    {
        $lines = CashLines::of($delivery);
        $loss = $lines->loss(DeliveryFoods::last($delivery));

        return $loss !== null && $loss->courier_id === $courierId && $lines->holds($loss) ? (string) $loss->amount : null;
    }

    /**
     * For the staff, who write down what became of the food: whoever has it on paper, if it is not the delivery's courier; also of an order
     * that is over.
     *
     * @return array{role: string, name: string, phone: string|null}|null
     */
    public function heldBy(Delivery $delivery): ?array
    {
        $holder = $delivery->state->isFinal() && $delivery->cash_held_by !== $delivery->courier_id ? $delivery->cash_held_by : null;
        $other = $holder !== null ? User::query()->find($holder, ['id', 'name', 'phone']) : null;

        return $other === null ? $this->handover($delivery) : ['role' => HandoverRole::FROM->value, 'name' => (string) $other->name, 'phone' => $other->phone];
    }

    /**
     * The other courier of a hand-over nobody confirmed yet: the one to take the food from ($fromNew), or the one to give it to.
     *
     * @return array{role: string, name: string, phone: string|null}|null
     */
    public function handover(Delivery $delivery, bool $fromNew = true): ?array
    {
        $holder = $delivery->handoverFromId();
        if ($holder === null) {
            return null;
        }
        $other = $fromNew ? User::query()->find($holder, ['id', 'name', 'phone']) : $delivery->courier;

        return $other === null ? null : [
            'role' => ($fromNew ? HandoverRole::FROM : HandoverRole::TO)->value,
            'name' => (string) $other->name,
            'phone' => $other->phone,
        ];
    }

    public static function firstName(?string $name): ?string
    {
        $first = strtok(trim((string) $name), " \t");

        return $first === false ? null : $first;
    }

    private static function text(mixed $value): ?string
    {
        return is_scalar($value) && trim((string) $value) !== '' ? (string) $value : null;
    }

    private static function number(mixed $value): ?float
    {
        return is_numeric($value) ? (float) $value : null;
    }
}
