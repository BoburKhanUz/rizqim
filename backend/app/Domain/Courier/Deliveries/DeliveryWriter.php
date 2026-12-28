<?php

namespace App\Domain\Courier\Deliveries;

use App\Domain\Courier\Contracts\CourierCashBook;
use App\Domain\Courier\Enums\CourierPayMode;
use App\Domain\Courier\Enums\DeliveryEventSource;
use App\Domain\Courier\Enums\DeliveryEventType;
use App\Domain\Courier\Models\CourierSettings;
use App\Domain\Courier\Models\Delivery;
use App\Domain\Courier\Models\DeliveryEvent;
use App\Domain\Delivery\Geometry;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\User;
use App\Support\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Phase 7, K1-S1: how a `deliveries` row and its journal are written, for the tracker (moves of the order) and for
 * DeliveryMoves (moves of the delivery alone). Always inside the order's row lock.
 */
class DeliveryWriter
{
    /** K2: the key of a pickup's line that carries the sum of a `per_delivery` rule (EarningsBook pays by it) */
    public const PAY_AMOUNT = 'pay_amount';

    /** @var array<int, string> order id => the sum goodsWith() froze, until the line of that pickup takes it */
    private array $payAmounts = [];

    /**
     * The delivery of a locked order, its row locked too. Not FOR UPDATE: an op of POST /courier/sync that waits for this
     * order's lock already holds the row's key (courier_ops.delivery_id, a foreign key), and the two would wait for each
     * other. Nobody changes a delivery's key.
     */
    public function of(Order $order): ?Delivery
    {
        return Delivery::query()->where('order_id', $order->id)
            ->lock(DB::connection()->getDriverName() === 'pgsql' ? 'for no key update' : true)->first();
    }

    /**
     * Every write raises `version` by one: the app keeps the higher one. The only writer of `cash_held_*`: the courier's cash
     * account hears of every change (K2; asked for here and not in the constructor: the book writes through this class too).
     *
     * @param  array<string, mixed>  $attributes
     */
    public function save(Delivery $delivery, array $attributes): void
    {
        [$from, $held] = [$delivery->cash_held_by, $delivery->cash_held_amount];
        $delivery->fill($attributes);
        $delivery->version = $delivery->exists ? $delivery->version + 1 : 1;
        $delivery->save();
        if ($from !== $delivery->cash_held_by || $held !== $delivery->cash_held_amount) {
            app(CourierCashBook::class)->moved($delivery, $from, $delivery->cash_held_by);
        }
    }

    /**
     * A line of the journal. $payload never holds a code, a coordinate, a phone, an address or the courier's free text.
     * The staff's words about a return go under the key `note` and no other: an account erasure takes that key out
     * (AccountEraser::stripDeliveries).
     *
     * @param  array<string, mixed>  $payload
     * @param  int|null  $courierId  whose line it is when it is not the delivery's courier of now
     */
    public function journal(Delivery $delivery, DeliveryEventType $type, DeliveryEventSource $source, ?int $actorId, ?DeliveryOp $op = null, array $payload = [], ?int $courierId = null): DeliveryEvent
    {
        if ($type === DeliveryEventType::PICKED_UP && isset($this->payAmounts[$delivery->order_id])) {
            $payload[self::PAY_AMOUNT] = $this->payAmounts[$delivery->order_id];
            unset($this->payAmounts[$delivery->order_id]);
        }

        return DeliveryEvent::create([
            'store_id' => $delivery->store_id,
            'delivery_id' => $delivery->id,
            'courier_id' => $courierId ?? $delivery->courier_id,
            'actor_id' => $actorId,
            'type' => $type,
            'source' => $source,
            'occurred_at' => $op !== null ? $op->occurredAt : now(),
            'received_at' => $op !== null ? $op->receivedAt : now(),
            // The step an op skipped is not the op's own line (one line per op: the partial unique index)
            'op_id' => $op !== null && !$op->filled ? $op->opId : null,
            'payload' => $payload + ($op !== null && $op->filled ? ['filled' => true] : []),
        ]);
    }

    /**
     * What a pickup writes: who holds the food and what it is worth in cash (S of 5.4: the cash to collect, without the
     * delivery fee where the fee is the courier's), and the pay rule of the moment. K2 reads them. The sum of a `per_delivery`
     * rule has no column: the pickup's line of the journal, written next, carries it.
     *
     * @return array<string, mixed>
     */
    public function goodsWith(Order $order, int $courierId): array
    {
        $settings = CourierSettings::forStore((int) $order->store_id);
        $payMode = $settings->pay_mode;
        unset($this->payAmounts[$order->id]);
        if ($payMode === CourierPayMode::PER_DELIVERY) {
            $this->payAmounts[$order->id] = Money::of($settings->pay_amount)->toString();
        }
        $held = self::cashToCollect($order);
        if ($payMode === CourierPayMode::DELIVERY_FEE && $held->isPositive()) {
            $held = Money::max($held->minus($order->delivery_price), 0);
        }

        return ['cash_held_by' => $courierId, 'cash_held_amount' => $held->toString(), 'pay_mode' => $payMode, 'cash_to_collect' => self::cashToCollect($order)->toString()];
    }

    /**
     * 5.3: the whole sum of a cash order nobody has paid yet, nothing of any other: one paid in cash at the store is paid.
     * Ask it before the order is delivered; what a delivered one was collected for is the row's `cash_to_collect`.
     */
    public static function cashToCollect(Order $order): Money
    {
        return $order->payment_method === 'cash' && $order->payment_status !== PaymentStatus::PAID ? Money::of($order->total_price) : Money::zero();
    }

    public static function unpaidOnline(Order $order): bool
    {
        return $order->payment_method !== 'cash' && $order->payment_status !== PaymentStatus::PAID;
    }

    /**
     * Metres from a point of the phone to the order's address; null when either is missing.
     *
     * @param  array{lat: float, lng: float}|null  $point
     */
    public static function metresFromDropoff(Order $order, ?array $point): ?int
    {
        $address = $order->shipping_address;
        if ($point === null || !is_array($address) || !is_numeric($address['latitude'] ?? null) || !is_numeric($address['longitude'] ?? null)) {
            return null;
        }

        return (int) round(Geometry::haversineKm($point['lat'], $point['lng'], (float) $address['latitude'], (float) $address['longitude']) * 1000);
    }

    /**
     * The point of the hand-over (or of the failure): `done_*`.
     *
     * @return array<string, mixed>
     */
    public static function donePoint(Order $order, DeliveryOp $op): array
    {
        $point = $op->point();
        if ($point === null) {
            return [];
        }

        return [
            'done_lat' => $point['lat'],
            'done_lng' => $point['lng'],
            'done_accuracy_m' => is_numeric($op->payload['acc'] ?? null) ? (int) round((float) $op->payload['acc']) : null,
            'dropoff_distance_m' => self::metresFromDropoff($order, $point),
        ];
    }

    /** The next place in the courier's list: the order they accept in. */
    public function nextSequence(int $courierId): int
    {
        return 1 + (int) Delivery::query()->where('courier_id', $courierId)->active()->max('sequence');
    }

    /** Whether the delivery ever was this courier's (the journal says so): their late op is answered, not hidden. */
    public static function wasTheirs(Delivery $delivery, User $courier): bool
    {
        return DeliveryEvent::query()->where('delivery_id', $delivery->id)->where('courier_id', $courier->id)->exists();
    }

    /** $at no earlier than the assignment (a phone's clock says anything) and no later than now. */
    public static function clamp(Carbon $at, ?Carbon $assignedAt, Carbon $now): Carbon
    {
        $at = $at->gt($now) ? $now : $at;

        return $assignedAt !== null && $at->lt($assignedAt) ? $assignedAt->copy() : $at->copy();
    }
}
