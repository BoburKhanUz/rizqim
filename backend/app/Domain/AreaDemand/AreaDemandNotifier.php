<?php

namespace App\Domain\AreaDemand;

use App\Domain\Delivery\DeliveryPricing;
use App\Domain\Delivery\DeliveryPricingMode;
use App\Domain\Delivery\ZoneResolver;
use App\Domain\Marketplace\GeoGrid;
use App\Domain\Marketplace\ListedBranches;
use App\Domain\Marketplace\StoreDirectory;
use App\Enums\NotificationChannel;
use App\Enums\NotificationType;
use App\Enums\StoreStatus;
use App\Models\AreaDemandRequest;
use App\Models\Branch;
use App\Models\Store;
use App\Services\Notifications\NotificationMessage;
use App\Services\Notifications\NotificationPreferenceService;
use App\Services\Notifications\NotificationRouter;
use App\Services\Notifications\TelegramContent;
use App\Services\Telegram\TelegramMessenger;
use App\Support\RedisAway\StandIn;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Wave X7: tells the customers who asked ("Do'kon ochilsa xabar bering") that a store now delivers to their point.
 *
 * "Delivers" is the store list's own rule (StoreDirectory: a listed store, a branch whose radius reaches the point),
 * so a customer who opens the Mini App after the message sees the store on the list; and, for a store that prices by
 * delivery zones (DeliveryPricing), checkout's rule too (ZoneResolver: the point is inside an active zone), so the order is not refused
 * as out of zone. forStore() runs after a branch
 * or a store changed (NotifyAreaDemand): only the open requests inside the bounding box of each branch circle are
 * read, then tested exactly. sweep() is the nightly safety net: every open request against the cached area documents.
 *
 * Once per request: the row is claimed (open -> fulfilled) before anything is sent, so a retried job, a second
 * branch or the sweep find it closed. Once per customer and run: someone with several covered requests (a few pins
 * of one neighbourhood) gets one message, and the other requests are closed with it.
 *
 * One store fulfils at most `marketplace.area_demand.max_fulfilled_per_store_per_day` requests a day (the Tashkent
 * day): a branch radius stretched to 100 km would otherwise write to, and close the request of, everybody waiting
 * in a region the store will never serve. What is over stays open for the next run (the nightly sweep at the latest),
 * and reaching the cap is logged once a day per store (Log::critical, ids only). The message goes through NotificationRouter as an order-updates message: a
 * blocked customer, one without a Telegram chat or one who switched the bot's order messages off is not written to
 * (the request is still closed: the area is served now). While the bot is not configured the request waits.
 */
final class AreaDemandNotifier
{
    /** Kilometres per degree of latitude */
    private const KM_PER_DEGREE = 111.0;

    public function __construct(
        private readonly StoreDirectory $directory,
        private readonly ZoneResolver $zones,
        private readonly DeliveryPricing $pricing,
        private readonly TelegramMessenger $telegram,
        private readonly NotificationRouter $router,
        private readonly NotificationPreferenceService $preferences,
    ) {}

    /**
     * @return int requests closed
     */
    public function forStore(int $storeId): int
    {
        $store = Store::query()
            ->whereKey($storeId)
            ->where('is_active', true)
            ->where('status', '!=', StoreStatus::PAYMENT_REQUIRED->value)
            ->first(['id', 'uuid', 'name']);
        if ($store === null) {
            return 0;
        }

        // A store with delivery zones delivers only inside them (checkout's rule, ZoneResolver)
        $zoned = $this->pricing->modeOf((int) $store->id) === DeliveryPricingMode::ZONES;
        $closed = 0;
        /** @var array<int, true> $told customers written to in this run */
        $told = [];
        // The branches the store list goes by: one out of business counts only where the zones decide
        $branches = ListedBranches::reaching(Branch::query(), $zoned ? [(int) $store->id] : [])
            ->where('store_id', $store->id)
            ->whereNotNull('latitude')->whereNotNull('longitude')
            ->where('radius_km', '>', 0)
            ->orderBy('id')
            ->get(['id', 'latitude', 'longitude', 'radius_km']);

        foreach ($branches as $branch) {
            $lat = (float) $branch->latitude;
            $lng = (float) $branch->longitude;
            $radius = (float) $branch->radius_km;
            // A little wider than the circle (the rounding of the stored point); the exact test follows
            $latSpan = $radius / self::KM_PER_DEGREE + 0.002;
            $lngSpan = $radius / (self::KM_PER_DEGREE * max(0.1, cos(deg2rad($lat)))) + 0.002;

            AreaDemandRequest::query()
                ->where('status', AreaDemandRequest::OPEN)
                ->whereBetween('lat', [$lat - $latSpan, $lat + $latSpan])
                ->whereBetween('lng', [$lng - $lngSpan, $lng + $lngSpan])
                ->chunkById(200, function ($requests) use ($lat, $lng, $radius, $store, $zoned, &$closed, &$told) {
                    foreach ($requests as $request) {
                        if ($this->capped((int) $store->id)) {
                            return false; // the rest waits for the next run
                        }
                        if (GeoGrid::distanceKm((float) $request->lat, (float) $request->lng, $lat, $lng) <= $radius
                            && (!$zoned || $this->zones->resolve((int) $store->id, (float) $request->lat, (float) $request->lng) !== null)
                            && $this->fulfil($request, (int) $store->id, (string) $store->name, (string) $store->uuid, $told)) {
                            $closed++;
                        }
                    }

                    return true;
                });
            if ($this->capped((int) $store->id)) {
                break;
            }
        }

        return $closed;
    }

    /**
     * Every open request against the store list of its point (the cached area document of its cell).
     *
     * @return int requests closed
     */
    public function sweep(): int
    {
        $closed = 0;
        /** @var array<int, bool> $zoned store id => whether it delivers by zones */
        $zoned = [];
        /** @var array<int, true> $told customers written to in this run */
        $told = [];
        AreaDemandRequest::query()
            ->where('status', AreaDemandRequest::OPEN)
            ->chunkById(200, function ($requests) use (&$closed, &$zoned, &$told) {
                foreach ($requests as $request) {
                    $lat = (float) $request->lat;
                    $lng = (float) $request->lng;
                    foreach ($this->directory->stores($this->directory->areaOf($lat, $lng, null, null)) as $entry) {
                        $storeId = (int) $entry['id'];
                        $zoned[$storeId] ??= $this->pricing->modeOf($storeId) === DeliveryPricingMode::ZONES;
                        if ($zoned[$storeId] && $this->zones->resolve($storeId, $lat, $lng) === null) {
                            continue;
                        }
                        // A store at its cap for today: another store that covers the point may still answer
                        if ($this->capped($storeId)) {
                            continue;
                        }
                        if ($this->fulfil($request, $storeId, (string) ($entry['card']['name'] ?? ''), (string) ($entry['card']['uuid'] ?? ''), $told)) {
                            $closed++;
                        }
                        break;
                    }
                }
            });

        // The hooks' "somebody waits" flag, from the table itself (a flushed cache gets it back here)
        AreaDemandServiceProvider::waiting(AreaDemandRequest::query()->where('status', AreaDemandRequest::OPEN)->exists());

        return $closed;
    }

    /**
     * @param  array<int, true>  $told  customers written to in this run (by reference: this one is added)
     */
    private function fulfil(AreaDemandRequest $request, int $storeId, string $storeName, string $storeUuid, array &$told): bool
    {
        if (!$this->telegram->isConfigured()) {
            return false; // nobody could be told: the request waits for the bot
        }

        $customer = $request->user;
        $reachable = $customer !== null && !$customer->isBlocked() && $customer->hasTelegram()
            && $this->preferences->allows($customer, NotificationType::ORDER_UPDATES, NotificationChannel::TELEGRAM);
        // One message per customer and run: a further covered request of theirs is closed with the first one's message
        $already = $customer !== null && isset($told[(int) $customer->id]);
        $tell = $reachable && !$already;

        // The claim: whoever closes the row sends the message
        $claimed = AreaDemandRequest::query()
            ->whereKey($request->id)
            ->where('status', AreaDemandRequest::OPEN)
            ->update(['status' => AreaDemandRequest::FULFILLED, 'closed_at' => now(), 'notified_at' => $reachable ? now() : null]);
        if ($claimed !== 1) {
            return false;
        }
        $this->count($storeId);
        if (!$tell) {
            return true;
        }
        $told[(int) $customer->id] = true;

        $options = [];
        $button = $this->telegram->webAppButton("🏪 Restoranni ochish", $storeUuid !== '' ? '/store/'.$storeUuid : '');
        if ($button !== null) {
            $options['reply_markup'] = ['inline_keyboard' => [[$button]]];
        }

        // Plain text (no parse mode): a store's name is shown as it is written
        $this->router->send($customer, new NotificationMessage(
            NotificationType::ORDER_UPDATES,
            telegram: new TelegramContent("Hududingizda yangi restoran ochildi: {$storeName}. Buyurtma berish uchun bosing.", $options),
        ));

        return true;
    }

    /** Requests one store may fulfil in a day when the setting is missing */
    private const DAILY_CAP = 200;

    private function cap(): int
    {
        return max(1, (int) config('marketplace.area_demand.max_fulfilled_per_store_per_day', self::DAILY_CAP));
    }

    private function counter(int $storeId): string
    {
        return 'area_demand:fulfilled:' . $storeId . ':' . now('Asia/Tashkent')->format('Ymd');
    }

    /**
     * Whether the store has fulfilled its requests for today. Reaching the cap is logged once a day per store.
     */
    private function capped(int $storeId): bool
    {
        $cap = $this->cap();
        if ((int) StandIn::memory()->get($this->counter($storeId), 0) < $cap) {
            return false;
        }

        // Cache::add is the "once": only the first caller of the day writes the line
        if (StandIn::memory()->add($this->counter($storeId) . ':alerted', 1, now()->addDays(2))) {
            Log::critical('area demand: a store reached its daily cap of fulfilled requests; the rest stay open (a branch radius far wider than the area it serves?)', [
                'store_id' => $storeId,
                'cap' => $cap,
            ]);
        }

        return true;
    }

    private function count(int $storeId): void
    {
        $key = $this->counter($storeId);
        StandIn::memory()->add($key, 0, now()->addDays(2));
        StandIn::memory()->increment($key);
    }
}
