<?php

namespace App\Domain\Courier\Tracking;

use App\Domain\Courier\Deliveries\DeliveryPresenter;
use App\Domain\Courier\Enums\DeliveryState;
use App\Domain\Courier\Enums\TrackingState;
use App\Domain\Courier\Models\CourierShift;
use App\Domain\Courier\Models\Delivery;
use App\Domain\Delivery\Geometry;
use App\Enums\OrderStatus;
use App\Enums\OrderType;
use App\Models\Order;
use Illuminate\Support\Collection;

/**
 * Phase 7, K3-S5 (docs/PHASE7_PLAN.md "Mijoz kuryerni qachon ko'radi"): what the customer of an order is shown of its courier.
 * Whose order it is was checked before. Read anew every time and kept nowhere: from the second the order is handed over,
 * given to another courier or cancelled, nothing of the courier is shown.
 *
 * The place is shown to one customer at a time, the one the courier is going to: to any other it would show where that
 * one lives.
 */
class OrderTracking
{
    public function __construct(private readonly CourierSignals $signals) {}

    /**
     * @return array{data: array{state: string, courier: array{first_name: string}|null, position: array{lat: float, lng: float, age_s: int}|null, pickup: array{lat: float, lng: float}|null, eta_minutes: int|null, next_poll_s: int}, etag: string}
     */
    public function of(Order $order): array
    {
        $storeId = (int) $order->store_id;
        if ($order->order_type !== OrderType::DELIVERY || !Gps::enabledFor($storeId)) {
            return $this->answer($order, TrackingState::UNAVAILABLE);
        }
        if (in_array($order->status, [OrderStatus::DELIVERED, OrderStatus::CANCELED, OrderStatus::REJECTED, OrderStatus::REFUNDED], true)) {
            return $this->answer($order, TrackingState::FINISHED);
        }
        $delivery = Delivery::query()->with('courier:id,name')->where('order_id', $order->id)->first();
        if ($delivery === null) {
            // On the road without the app there will be nothing to follow; before that a courier may still be given one
            return $this->answer($order, $order->status->isOnTheWay() ? TrackingState::UNAVAILABLE : TrackingState::WAITING);
        }
        // The order's courier is the one who counts: the delivery may be a step behind
        if (!in_array($delivery->state, [DeliveryState::PICKED_UP, DeliveryState::AT_CUSTOMER], true) || $delivery->handover_pending
            || $delivery->courier_id === null || (int) $order->courier_id !== $delivery->courier_id) {
            return $this->answer($order, TrackingState::WAITING);
        }

        $shift = CourierShift::query()->where('courier_id', $delivery->courier_id)->where('store_id', $storeId)->open()->first(['id', 'courier_id']);
        $state = $this->signals->read($storeId, $shift !== null ? [$delivery->courier_id] : []) ?? new GeoState();
        $point = $shift !== null ? $this->shown($state->of($delivery->courier_id, (int) $shift->id), $delivery) : null;
        $others = Delivery::query()->where('store_id', $storeId)->where('courier_id', $delivery->courier_id)->whereKeyNot($delivery->id)->where('handover_pending', false)
            ->whereIn('state', [DeliveryState::PICKED_UP->value, DeliveryState::AT_CUSTOMER->value])->get(['id', 'state', 'sequence', 'arrived_at']);

        if ($delivery->state === DeliveryState::AT_CUSTOMER) {
            // At two doors at once: the courier is at the one they came to last
            $here = $point !== null && !$others->contains(fn (Delivery $other) => $other->state === DeliveryState::AT_CUSTOMER
                && [$other->arrived_at?->getTimestamp(), $other->id] > [$delivery->arrived_at?->getTimestamp(), $delivery->id]);

            return $this->answer($order, $here ? TrackingState::ARRIVED : TrackingState::NO_SIGNAL, $delivery, $here ? $point : null, null, $state);
        }
        $ahead = $this->ahead($delivery, $others);
        if ($ahead > 0) {
            return $this->answer($order, TrackingState::DELIVERING_OTHER, $delivery, null, $this->eta($order, $point, $ahead), $state);
        }

        return $point !== null
            ? $this->answer($order, TrackingState::DELIVERING, $delivery, $point, $this->eta($order, $point, 0), $state)
            : $this->answer($order, TrackingState::NO_SIGNAL, $delivery, null, null, $state);
    }

    /** The courier's place, if it is one this customer may see: real, fresh, and of the way with this order. */
    private function shown(?GeoRecord $record, Delivery $delivery): ?GeoPoint
    {
        $point = $record?->point;
        $since = max($delivery->picked_up_at?->getTimestampMs() ?? 0, $delivery->assigned_at?->getTimestampMs() ?? 0);

        return $point !== null && !$record->mock && $point->at > $since
            && $point->ageSeconds((int) now()->getTimestamp()) <= (int) config('courier.gps.tracking.visible_s') ? $point : null;
    }

    /**
     * How many customers the courier goes to first: whoever's door they are at, and those before this one in their list.
     *
     * @param  Collection<int, Delivery>  $others
     */
    private function ahead(Delivery $delivery, Collection $others): int
    {
        return $others->filter(fn (Delivery $other) => $other->state === DeliveryState::AT_CUSTOMER
            || [$other->sequence, $other->id] < [$delivery->sequence, $delivery->id])->count();
    }

    /** Minutes, rough on purpose: a straight line with a detour, city speed, a few minutes for each customer before, rounded up. */
    private function eta(Order $order, ?GeoPoint $from, int $stops): ?int
    {
        $address = $order->shipping_address;
        if ($from === null || !is_numeric($address['latitude'] ?? null) || !is_numeric($address['longitude'] ?? null)) {
            return null;
        }
        $km = Geometry::haversineKm($from->lat, $from->lng, (float) $address['latitude'], (float) $address['longitude']) * (float) config('courier.eta.detour_factor');
        $minutes = $km / (float) config('courier.eta.speed_kmh') * 60 + $stops * (int) config('courier.gps.tracking.stop_minutes');
        $step = (int) config('courier.eta.round_minutes');

        return max(1, (int) ceil($minutes / $step)) * $step;
    }

    /**
     * The tag names all that is shown but the age and the pace, and the moment of the point: standing still the place stays the
     * same and is true anew, and a page told "nothing changed" would hide it after two minutes.
     *
     * @return array{data: array{state: string, courier: array{first_name: string}|null, position: array{lat: float, lng: float, age_s: int}|null, pickup: array{lat: float, lng: float}|null, eta_minutes: int|null, next_poll_s: int}, etag: string}
     */
    private function answer(Order $order, TrackingState $state, ?Delivery $delivery = null, ?GeoPoint $point = null, ?int $eta = null, ?GeoState $geo = null): array
    {
        $over = $state === TrackingState::FINISHED || $state === TrackingState::UNAVAILABLE;
        $name = $delivery !== null ? $this->name($delivery) : null;
        // Beside a courier who is shown only: the page reads no other answer for its map
        $pickup = $point !== null ? $this->pickup($order) : null;

        return [
            'data' => [
                'state' => $state->value,
                'courier' => $name !== null ? ['first_name' => $name] : null,
                'position' => $point !== null ? ['lat' => $point->lat, 'lng' => $point->lng, 'age_s' => $point->ageSeconds((int) now()->getTimestamp())] : null,
                'pickup' => $pickup,
                'eta_minutes' => $eta,
                'next_poll_s' => (int) config($over || $geo?->pressure !== null ? 'courier.gps.tracking.poll_pressure_s' : 'courier.gps.tracking.poll_s'),
            ],
            'etag' => substr(hash_hmac('sha256', (string) json_encode([$order->uuid, $state->value, $name, $point?->lat, $point?->lng, $point?->at, $pickup, $eta]), (string) config('app.key')), 0, 32),
        ];
    }

    /** The branch the food left from. @return array{lat: float, lng: float}|null */
    private function pickup(Order $order): ?array
    {
        $branch = $order->branch;

        return is_numeric($branch?->latitude) && is_numeric($branch->longitude) ? ['lat' => (float) $branch->latitude, 'lng' => (float) $branch->longitude] : null;
    }

    /** The first name alone; a name that is a phone number is nobody's to see. */
    private function name(Delivery $delivery): string
    {
        $first = DeliveryPresenter::firstName($delivery->courier?->name);

        return $first === null || preg_match('/\d{3}/', $first) === 1 ? 'Kuryer' : $first;
    }
}
