<?php

namespace App\Domain\Courier\Tracking;

use App\Domain\Courier\Deliveries\DeliveryPresenter;
use App\Domain\Courier\Enums\CourierKind;
use App\Domain\Courier\Enums\DeliveryEventType;
use App\Domain\Courier\Enums\DeliveryState;
use App\Domain\Courier\Enums\TrackingState;
use App\Domain\Courier\Models\CourierShift;
use App\Domain\Courier\Models\Delivery;
use App\Domain\Courier\Models\DeliveryEvent;
use App\Domain\Delivery\Geometry;
use App\Domain\Fleet\FleetAssignments;
use App\Domain\Fleet\FleetShifts;
use App\Enums\OrderStatus;
use App\Enums\OrderType;
use App\Models\Order;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantRls;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as Deliveries;
use Illuminate\Support\Carbon;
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
    /** The courier's, and not over */
    private const OPEN = [DeliveryState::OFFERED->value, DeliveryState::ACCEPTED->value, DeliveryState::PICKED_UP->value, DeliveryState::AT_CUSTOMER->value];

    /** The ways an order goes from a courier without their word that they do not have it (the index delivery_events_left_index) */
    private const LEFT = [DeliveryEventType::REASSIGNED->value, DeliveryEventType::RELEASED->value, DeliveryEventType::OFFER_EXPIRED->value];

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
        // The store's own staff carry it: they have no courier app to follow
        if ($delivery->self && $order->status->isOnTheWay() && (int) $order->courier_id === $delivery->courier_id) {
            return $this->answer($order, TrackingState::UNAVAILABLE);
        }
        // The order's courier is the one who counts: the delivery may be a step behind
        if (!in_array($delivery->state, [DeliveryState::PICKED_UP, DeliveryState::AT_CUSTOMER], true) || $delivery->handover_pending
            || $delivery->courier_id === null || (int) $order->courier_id !== $delivery->courier_id) {
            return $this->waiting($order);
        }

        $fleet = $delivery->courier_kind === CourierKind::FLEET;
        // A RIZQIM courier's shift is no store's
        $shift = $fleet ? app(FleetShifts::class)->open($delivery->courier_id)
            : CourierShift::query()->where('courier_id', $delivery->courier_id)->where('store_id', $storeId)->open()->first(['id', 'courier_id', 'started_at']);
        $state = $this->signals->read($storeId, $shift !== null ? [$delivery->courier_id] : []) ?? new GeoState();
        $record = $shift !== null ? $state->of($delivery->courier_id, (int) $shift->id) : null;
        // The pace the phone was told last, not the one asked for now: it hears of a change with its next batch
        $visible = Gps::visibleSeconds($record->pace ?? $state->uploadSeconds());
        $point = $this->shown($record, $delivery, $visible);
        $from = self::from($delivery, $shift?->started_at);
        $trip = $this->trip($delivery, $storeId, $from);
        $others = $trip->filter(fn (Delivery $other) => $other->courier_id === $delivery->courier_id && !$other->handover_pending
            && in_array($other->state, [DeliveryState::PICKED_UP, DeliveryState::AT_CUSTOMER], true));
        $hidden = $point !== null && ($this->withheld($point, $order, $delivery, $trip) || ($fleet && $this->tellsOfAnotherStore($point, $order, $delivery, $from)));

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

    /** From when on what the courier did may still be told by where they are. */
    private static function from(Delivery $delivery, ?Carbon $shiftStarted): Carbon
    {
        return collect([$delivery->picked_up_at, $delivery->assigned_at, $shiftStarted])->filter()->min()?->copy()
            ->subSeconds((int) config('courier.gps.tracking.door_unknown_s')) ?? now();
    }

    /**
     * Every other order of the store $storeId whose door the courier may be at, or have just left. "Picked up" is a tap and may come late, early or hours
     * after the fact, so the taps do not say what is in the bag: whatever is the courier's and not over counts (an offer or an accepted order
     * too: its food may be out already), and so does what was theirs in this shift and is over, or somebody else's by now. The last
     * minutes before the shift count as well (`door_unknown_s`): a shift may end and start again on one doorstep.
     *
     * By index in every branch, whatever the store's history: what was given away is read first, for an OR with a subselect reads
     * all deliveries of the store.
     *
     * @return Deliveries<int, Delivery> `left_at`: when it went to somebody else, if it did
     */
    private function trip(Delivery $delivery, int $storeId, Carbon $from): Deliveries
    {
        $courierId = (int) $delivery->courier_id;
        $theirs = fn (Builder $query) => $query->where('courier_id', $courierId);
        $left = DeliveryEvent::query()->where('courier_id', $courierId)->whereIn('type', self::LEFT)->where('occurred_at', '>=', $from)
            ->orderBy('occurred_at')->toBase()->pluck('occurred_at', 'delivery_id');

        return Delivery::query()->where('store_id', $storeId)->whereKeyNot($delivery->id)
            ->where(fn (Builder $query) => $query
                ->where(fn (Builder $bag) => $bag->where('cash_held_by', $courierId)->where(fn (Builder $out) => $out->whereNull('returned_at')->orWhere('returned_at', '>=', $from)))
                ->orWhere(fn (Builder $open) => $theirs($open)->whereIn('state', self::OPEN))
                ->orWhere(fn (Builder $failed) => $theirs($failed)->where('state', DeliveryState::FAILED->value)->where(fn (Builder $since) => $since->where('failed_at', '>=', $from)->orWhere('returned_at', '>=', $from)))
                ->orWhere(fn (Builder $over) => $theirs($over)->where('ended_at', '>=', $from))
                ->when($left->isNotEmpty(), fn (Builder $given) => $given->orWhereIn('id', $left->keys()->all())))
            ->get(['id', 'order_id', 'courier_id', 'state', 'sequence', 'handover_pending', 'arrived_at', 'arrived_lat', 'arrived_lng', 'done_lat', 'done_lng', 'failed_at', 'returned_at', 'ended_at', 'cash_held_by'])
            ->each(fn (Delivery $other) => $other->setAttribute('left_at', $left->get($other->id)));
    }

    /**
     * Whether the point would tell this customer where another one lives. It is near the door of another order of trip(), open or over
     * (couriers go in any order, whatever the list says), or it was measured before this way began or before another order
     * ended. A `still` makes an old place true anew, and gives it no new meaning. When in doubt no point is shown.
     *
     * @param  Deliveries<int, Delivery>  $trip
     */
    private function withheld(GeoPoint $point, Order $order, Delivery $delivery, Deliveries $trip): bool
    {
        if ($point->measuredAt <= self::since($delivery)) {
            return true;
        }

        return $trip->loadMissing('order:id,user_id,shipping_address')->contains(fn (Delivery $other) => $other->order?->user_id !== $order->user_id && $this->tells($point, $other, $delivery));
    }

    /**
     * The same question of the other stores a RIZQIM courier carries for (docs/PHASE8_COURIERS_PLAN.md, 5.4): their point must not
     * tell this customer of a door of another store's order either. Only the yes or no leaves here: no order, address or name of
     * another store. As the login role (whoever asks may be bound to this order's store), each store's rows read with it bound.
     */
    private function tellsOfAnotherStore(GeoPoint $point, Order $order, Delivery $delivery, Carbon $from): bool
    {
        $stores = app(FleetAssignments::class)->storesSince((int) $delivery->courier_id, $from);

        return TenantRls::asApp(fn () => array_any(array_diff($stores, [(int) $delivery->store_id]), fn (int $storeId) => app(TenantContext::class)
            ->runAs($storeId, fn () => $this->withheld($point, $order, $delivery, $this->trip($delivery, $storeId, $from)))));
    }

    private function tells(GeoPoint $point, Delivery $other, Delivery $delivery): bool
    {
        $address = $other->order?->shipping_address;
        $places = fn (array $of) => array_filter($of, fn (array $door) => is_numeric($door[0]) && is_numeric($door[1]));
        $pin = $places([[$address['latitude'] ?? null, $address['longitude'] ?? null]]);
        // Where it was tapped is the door as a rule, and no more than that: a tap may come before the door, or after it
        $tapped = $places([[$other->arrived_lat, $other->arrived_lng], [$other->done_lat, $other->done_lng]]);
        $ended = max($other->failed_at?->getTimestampMs() ?? 0, $other->ended_at?->getTimestampMs() ?? 0);
        $theirs = $other->courier_id === $delivery->courier_id;
        $left = $theirs || $other->getAttribute('left_at') === null ? $ended : Carbon::parse($other->getAttribute('left_at'))->getTimestampMs();

        if ($pin === []) {
            // A door nobody knows the place of is everywhere: until the order is over, and for as long as the courier may still be there
            if (($theirs && in_array($other->state->value, self::OPEN, true)) || $point->measuredAt <= $left + 1000 * (int) config('courier.gps.tracking.door_unknown_s')) {
                return true;
            }
            // Not even a tap says where: the whole way of whoever has its food, or had it on this way
            if ($tapped === [] && ($left >= self::since($delivery) || ($other->cash_held_by === $delivery->courier_id && $other->returned_at === null))) {
                return true;
            }
        }
        $radius = (int) config('courier.gps.tracking.door_radius_m');

        return $point->measuredAt <= max($left, $ended)
            || array_any([...$pin, ...$tapped], fn (array $door) => $point->metresTo((float) $door[0], (float) $door[1]) <= $radius);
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
