<?php

namespace App\Domain\Fleet\Chain;

use App\Domain\Courier\Enums\DeliveryState;
use App\Domain\Courier\Models\Delivery;
use App\Domain\Courier\Models\DeliveryDecline;
use App\Domain\Delivery\SelfDelivery;
use App\Domain\Fleet\Enums\FleetOffer;
use App\Domain\Fleet\Fleet;
use App\Domain\Fleet\FleetAssignments;
use App\Domain\Fleet\FleetDelivery;
use App\Domain\Fleet\FleetShifts;
use App\Domain\Fleet\FleetZones;
use App\Models\Order;
use App\Models\Store;
use App\Models\User;

/**
 * RIZQIM's own couriers: those on shift in the zone the order was priced in, one at a time, whoever has waited longest first. Where
 * they are is not known (no GPS yet): the zone is small. Nobody free: nobody is waited for.
 */
final class RizqimCouriers implements DeliveryProvider
{
    /** A shorter offer is no offer: the search is over */
    private const MIN_OFFER_S = 10;

    public function __construct(
        private readonly FleetAssignments $assignments,
        private readonly FleetShifts $shifts,
        private readonly FleetDelivery $fleet,
        private readonly FleetZones $zones,
    ) {}

    public function name(): string
    {
        return self::RIZQIM;
    }

    public function refuses(Order $order): ?ChainReason
    {
        $store = Store::query()->findOrFail($order->store_id);

        return match (true) {
            !Fleet::enabled() => ChainReason::NOBODY,
            // The owner has said "O'zim yetkazaman" or "Faqat olib ketish" since: theirs to say until a courier has accepted
            !$this->fleet->isOn($store) || SelfDelivery::deliveryBy($store) === 'none' => ChainReason::OWN,
            // The fee would be a debt of theirs (docs/PHASE8_COURIERS_PLAN.md 8.2)
            $order->payment_owner !== 'PLATFORM' && $store->is_order_locked => ChainReason::DEBT,
            !$this->zones->isOpen(self::zoneOf($order)) => ChainReason::NOBODY,
            default => null,
        };
    }

    public function seconds(): int
    {
        return (int) config('fleet.search.total_s');
    }

    public function request(Order $order): void
    {
        $chain = app(DeliveryChain::class);
        $tried = [];
        while (true) {
            $delivery = Delivery::query()->where('order_id', $order->id)->first();
            if ($delivery === null || $delivery->current_provider !== self::RIZQIM || $delivery->state !== DeliveryState::RELEASED) {
                return;
            }
            $refused = $this->refuses($order);
            $left = (int) floor(now()->diffInSeconds($delivery->search_ends_at, false));
            $courier = $refused === null && $left >= self::MIN_OFFER_S ? $this->next($order, $delivery, $tried) : null;
            if ($courier === null) {
                $chain->pass($order, $refused ?? ChainReason::NOBODY);

                return;
            }
            $seconds = min($left, (int) config('fleet.search.offer_s'));
            switch ($this->assignments->offer($order, $courier, $seconds)) {
                case FleetOffer::OFFERED:
                    $chain->lookAgain($order, $seconds);

                    return;
                case FleetOffer::COURIER_REFUSED:
                    // Asked for another order meanwhile, or their shift is over
                    $tried[] = (int) $courier->id;
                    break;
                case FleetOffer::ORDER_REFUSED:
                    // Unpaid by now, cancelled, taken by the store, or offered by somebody else who looked at the same moment
                    $chain->pass($order, ChainReason::NOBODY);

                    return;
            }
        }
    }

    public function cancel(Order $order): bool
    {
        return $this->assignments->drop($order);
    }

    /** @param  list<int>  $tried */
    private function next(Order $order, Delivery $delivery, array $tried): ?User
    {
        $declined = DeliveryDecline::query()->where('delivery_id', $delivery->id)->pluck('courier_id')->map(fn ($id) => (int) $id)->all();
        $courierId = $this->shifts->longestWaiting((int) self::zoneOf($order), [...$declined, ...$tried]);

        return $courierId !== null ? User::query()->find($courierId) : null;
    }

    /** The zone whose tariff the customer paid by (DeliveryQuote::breakdown). */
    private static function zoneOf(Order $order): ?int
    {
        $zoneId = $order->delivery_fee_breakdown['fleet_zone_id'] ?? null;

        return is_numeric($zoneId) ? (int) $zoneId : null;
    }
}
