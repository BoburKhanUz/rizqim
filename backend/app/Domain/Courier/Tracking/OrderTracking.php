<?php

namespace App\Domain\Courier\Tracking;

use App\Domain\Courier\Deliveries\DeliveryPresenter;
use App\Domain\Courier\Enums\DeliveryEventType;
use App\Domain\Courier\Enums\DeliveryState;
use App\Domain\Courier\Enums\TrackingState;
use App\Domain\Courier\Models\CourierShift;
use App\Domain\Courier\Models\Delivery;
use App\Domain\Courier\Models\DeliveryEvent;
use App\Domain\Delivery\Geometry;
use App\Enums\OrderStatus;
use App\Enums\OrderType;
use App\Models\Order;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Phase 7, K3-S5 (docs/PHASE7_PLAN.md "Mijoz kuryerni qachon ko'radi"): what the customer of an order is shown of its courier.
 * Whose order it is was checked before. Read anew every time and kept nowhere: from the second the order is handed over,
 * given to another courier or cancelled, nothing of the courier is shown.
 *
 * The place is shown to one customer at a time, the one the courier is going to, and to that one only while it says nothing of
 * another customer's door (withheld()): the state stays true, `position` is null.
 */
class OrderTracking
{
    public function __construct(private readonly CourierSignals $signals) {}

    /**
     * @return array{data: array{state: string, courier: array{first_name: string}|null, position: array{lat: float, lng: float, age_s: int, visible_s: int}|null, pickup: array{lat: float, lng: float}|null, eta_minutes: int|null, next_poll_s: int}, etag: string}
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
            return $order->status->isOnTheWay() ? $this->answer($order, TrackingState::UNAVAILABLE) : $this->waiting($order);
        }
        // The order's courier is the one who counts: the delivery may be a step behind
        if (!in_array($delivery->state, [DeliveryState::PICKED_UP, DeliveryState::AT_CUSTOMER], true) || $delivery->handover_pending
            || $delivery->courier_id === null || (int) $order->courier_id !== $delivery->courier_id) {
            return $this->waiting($order);
        }

        $shift = CourierShift::query()->where('courier_id', $delivery->courier_id)->where('store_id', $storeId)->open()->first(['id', 'courier_id']);
        $state = $this->signals->read($storeId, $shift !== null ? [$delivery->courier_id] : []) ?? new GeoState();
        $record = $shift !== null ? $state->of($delivery->courier_id, (int) $shift->id) : null;
        // The pace the phone was told last, not the one asked for now: it hears of a change with its next batch
        $visible = Gps::visibleSeconds($record->pace ?? $state->uploadSeconds());
        $point = $this->shown($record, $delivery, $visible);
        $trip = $this->trip($delivery);
        $others = $trip->filter(fn (Delivery $other) => $other->courier_id === $delivery->courier_id && !$other->handover_pending
            && in_array($other->state, [DeliveryState::PICKED_UP, DeliveryState::AT_CUSTOMER], true));
        $hidden = $point !== null && $this->withheld($point, $order, $delivery, $trip);

        if ($delivery->state === DeliveryState::AT_CUSTOMER) {
            // At two doors at once: the courier is at the one they came to last
            $here = $point !== null && !$others->contains(fn (Delivery $other) => $other->state === DeliveryState::AT_CUSTOMER
                && [$other->arrived_at?->getTimestamp(), $other->id] > [$delivery->arrived_at?->getTimestamp(), $delivery->id]);

            return $this->answer($order, $here ? TrackingState::ARRIVED : TrackingState::NO_SIGNAL, $delivery, $here && !$hidden ? $point : null, null, $state, $visible);
        }
        $ahead = $this->ahead($delivery, $others);
        if ($ahead > 0) {
            return $this->answer($order, TrackingState::DELIVERING_OTHER, $delivery, null, $this->eta($order, $point, $ahead), $state);
        }

        return $point !== null
            ? $this->answer($order, TrackingState::DELIVERING, $delivery, $hidden ? null : $point, $this->eta($order, $point, 0), $state, $visible)
            : $this->answer($order, TrackingState::NO_SIGNAL, $delivery, null, null, $state);
    }

    /**
     * Nothing to show yet. The page asks for as long as the kitchen cooks: it hears of the pressure as well.
     *
     * @return array{data: array{state: string, courier: array{first_name: string}|null, position: array{lat: float, lng: float, age_s: int, visible_s: int}|null, pickup: array{lat: float, lng: float}|null, eta_minutes: int|null, next_poll_s: int}, etag: string}
     */
    private function waiting(Order $order): array
    {
        return $this->answer($order, TrackingState::WAITING, geo: $this->signals->read((int) $order->store_id, []));
    }

    /** The courier's place, if it is one this customer may see: real, fresh ($visible seconds), and of the way with this order. */
    private function shown(?GeoRecord $record, Delivery $delivery, int $visible): ?GeoPoint
    {
        $point = $record?->point;

        return $point !== null && !$record->mock && $point->at > self::since($delivery)
            && $point->ageSeconds((int) now()->getTimestamp()) <= $visible ? $point : null;
    }

    /** Since when the courier has been on the way with this order, milliseconds. */
    private static function since(Delivery $delivery): int
    {
        return max($delivery->picked_up_at?->getTimestampMs() ?? 0, $delivery->assigned_at?->getTimestampMs() ?? 0);
    }

    /**
     * What else the courier has carried since this order was picked up: on the way yet, their bag's by whatever name, over, or given to
     * somebody else meanwhile (its food handed over, or written off). Not what had come back before, though it is theirs on paper until the
     * staff have looked: it is in no bag.
     *
     * @return Collection<int, Delivery>
     */
    private function trip(Delivery $delivery): Collection
    {
        $from = $delivery->picked_up_at ?? $delivery->assigned_at;
        $theirs = fn (Builder $query) => $query->where('courier_id', $delivery->courier_id);

        return Delivery::query()->with('order:id,user_id,shipping_address')->where('store_id', $delivery->store_id)->whereKeyNot($delivery->id)
            ->where(fn (Builder $query) => $query
                ->where(fn (Builder $bag) => $bag->where('cash_held_by', $delivery->courier_id)->where(fn (Builder $out) => $out->whereNull('returned_at')->orWhere('returned_at', '>=', $from)))
                ->orWhere(fn (Builder $out) => $theirs($out)->whereIn('state', [DeliveryState::PICKED_UP->value, DeliveryState::AT_CUSTOMER->value]))
                ->orWhere(fn (Builder $failed) => $theirs($failed)->where('state', DeliveryState::FAILED->value)->where(fn (Builder $since) => $since->where('failed_at', '>=', $from)->orWhere('returned_at', '>=', $from)))
                ->orWhere(fn (Builder $over) => $theirs($over)->where('ended_at', '>=', $from))
                ->orWhereIn('id', DeliveryEvent::query()->select('delivery_id')->where('courier_id', $delivery->courier_id)
                    ->where('type', DeliveryEventType::REASSIGNED->value)->where('occurred_at', '>=', $from)))
            ->get(['id', 'order_id', 'courier_id', 'state', 'sequence', 'handover_pending', 'arrived_at', 'arrived_lat', 'arrived_lng', 'done_lat', 'done_lng', 'failed_at', 'ended_at']);
    }

    /**
     * Whether the point would tell this customer where another one lives: it is near the door of another order of the trip, on the
     * way or over (couriers go in any order, whatever the list says), or it was measured before this way began or before
     * another order of it ended. A `still` makes an old place true anew, and gives it no new meaning. A door nobody knows
     * the place of is everywhere.
     *
     * @param  Collection<int, Delivery>  $trip
     */
    private function withheld(GeoPoint $point, Order $order, Delivery $delivery, Collection $trip): bool
    {
        if ($point->measuredAt <= self::since($delivery)) {
            return true;
        }
        $radius = (int) config('courier.gps.tracking.door_radius_m');

        return $trip->contains(function (Delivery $other) use ($point, $order, $radius) {
            if ($other->order?->user_id === $order->user_id) {
                return false;
            }
            $address = $other->order?->shipping_address;
            $doors = array_filter([[$address['latitude'] ?? null, $address['longitude'] ?? null], [$other->arrived_lat, $other->arrived_lng], [$other->done_lat, $other->done_lng]],
                fn (array $door) => is_numeric($door[0]) && is_numeric($door[1]));
            $over = max($other->failed_at?->getTimestampMs() ?? 0, $other->ended_at?->getTimestampMs() ?? 0);

            return $doors === [] || $point->measuredAt <= $over
                || array_any($doors, fn (array $door) => $point->metresTo((float) $door[0], (float) $door[1]) <= $radius);
        });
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
     * The tag names all that is shown but the age, the moment of the point (standing still the place stays the same and is true
     * anew, and a page told "nothing changed" would hide it) and the pressure: a page that hears nothing but 304 gets one answer
     * in full when it comes and one when it goes, and with it the pace.
     *
     * @return array{data: array{state: string, courier: array{first_name: string}|null, position: array{lat: float, lng: float, age_s: int, visible_s: int}|null, pickup: array{lat: float, lng: float}|null, eta_minutes: int|null, next_poll_s: int}, etag: string}
     */
    private function answer(Order $order, TrackingState $state, ?Delivery $delivery = null, ?GeoPoint $point = null, ?int $eta = null, ?GeoState $geo = null, int $visible = 0): array
    {
        $over = $state === TrackingState::FINISHED || $state === TrackingState::UNAVAILABLE;
        $name = $delivery !== null ? $this->name($delivery) : null;
        // Beside a courier who is shown only: the page reads no other answer for its map
        $pickup = $point !== null ? $this->pickup($order) : null;

        return [
            'data' => [
                'state' => $state->value,
                'courier' => $name !== null ? ['first_name' => $name] : null,
                'position' => $point !== null ? ['lat' => $point->lat, 'lng' => $point->lng, 'age_s' => $point->ageSeconds((int) now()->getTimestamp()), 'visible_s' => $visible] : null,
                'pickup' => $pickup,
                'eta_minutes' => $eta,
                'next_poll_s' => (int) config($over || $geo?->pressure !== null ? 'courier.gps.tracking.poll_pressure_s' : 'courier.gps.tracking.poll_s'),
            ],
            'etag' => substr(hash_hmac('sha256', (string) json_encode([$order->uuid, $state->value, $name, $point?->lat, $point?->lng, $point?->at, $point !== null ? $visible : null, $pickup, $eta, $over ? null : $geo?->pressure]), (string) config('app.key')), 0, 32),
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
