<?php

namespace App\Domain\Courier\Dispatch;

use App\Domain\Courier\Contracts\CourierNotifier;
use App\Domain\Courier\Deliveries\DeliveryHandBack;
use App\Domain\Courier\Deliveries\DeliveryAdoption;
use App\Domain\Courier\Enums\CourierKind;
use App\Domain\Courier\Enums\DeclineReason;
use App\Domain\Courier\Enums\DeliveryEventType;
use App\Domain\Courier\Enums\DeliveryState;
use App\Domain\Courier\Models\Delivery;
use App\Domain\Courier\Models\DeliveryDecline;
use App\Features\Features;
use App\Models\Order;
use App\Services\Order\OrderStatusService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;

/**
 * Phase 7, K1-S2 (docs/PHASE7_PLAN.md 5.2, move 4): what happens to the offers nobody answers, run every minute
 * (`courier:offers-expire`). At half of an offer's time the courier gets a second push, once. An offer that ran out is
 * a decline (`no_answer`) and goes where a declined order goes. Each order under its own lock, in its own transaction:
 * one that cannot be moved is reported and tried again the next minute.
 */
class DeliveryOffers
{
    public function __construct(
        private readonly OrderStatusService $orders,
        private readonly DeliveryAdoption $adoption,
        private readonly DeliveryHandBack $handBack,
    ) {}

    /**
     * @return array{expired: int, reminded: int}
     */
    public function run(): array
    {
        $done = ['expired' => 0, 'reminded' => 0];
        $this->open()->where('offer_expires_at', '<=', now())->chunkById(200, function ($offers) use (&$done) {
            foreach ($offers as $offer) {
                $done['expired'] += rescue(fn () => $this->expire($offer), false) ? 1 : 0;
            }
        });
        $this->open()->where('offer_expires_at', '>', now())->chunkById(200, function ($offers) use (&$done) {
            foreach ($offers as $offer) {
                $done['reminded'] += rescue(fn () => $this->remind($offer), false) ? 1 : 0;
            }
        });

        return $done;
    }

    private function expire(Delivery $offer): bool
    {
        // Switched off meanwhile: the order stays with its courier and goes on the old way (courier:reconcile)
        if (!Features::enabledFor(Features::COURIER_APP, (int) $offer->store_id)) {
            return false;
        }
        $order = Order::query()->whereKey($offer->order_id)->firstOrFail();

        return $this->orders->locked($order, function (Order $locked) {
            $current = $this->adoption->adopt($locked);
            // Accepted, declined or offered to somebody else since it was read
            if ($current === null || $current->courier_kind !== CourierKind::OWN || $current->state !== DeliveryState::OFFERED || $current->offer_expires_at === null || $current->offer_expires_at->isFuture()) {
                return false;
            }
            DeliveryDecline::record($current, (int) $current->courier_id, DeclineReason::NO_ANSWER);
            $this->handBack->letGo($current, DeliveryEventType::OFFER_EXPIRED, null);

            return true;
        });
    }

    private function remind(Delivery $offer): bool
    {
        if ($offer->assigned_at === null || $offer->offer_expires_at === null || !app()->bound(CourierNotifier::class)) {
            return false;
        }
        $half = $offer->assigned_at->copy()->addSeconds((int) ($offer->assigned_at->diffInSeconds($offer->offer_expires_at) / 2));
        // One reminder per offer: every write of the delivery raises its version, and an open offer is written once
        if ($half->isFuture() || !Features::enabledFor(Features::COURIER_APP, (int) $offer->store_id)
            || !Cache::add("courier:offer-reminder:{$offer->id}:{$offer->version}", true, $offer->offer_expires_at)) {
            return false;
        }
        app(CourierNotifier::class)->offered($offer, reminder: true);

        return true;
    }

    /**
     * @return Builder<Delivery>
     */
    private function open(): Builder
    {
        // RIZQIM's are its own to follow (App\Domain\Fleet\FleetAssignments::tick)
        return Delivery::query()->where('state', DeliveryState::OFFERED->value)->where('courier_kind', CourierKind::OWN->value);
    }
}
