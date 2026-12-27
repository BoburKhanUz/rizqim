<?php

namespace App\Domain\AreaDemand;

use App\Domain\Delivery\ZoneResolver;
use App\Domain\Marketplace\GeoGrid;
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

/**
 * Wave X7: tells the customers who asked ("Do'kon ochilsa xabar bering") that a store now delivers to their point.
 *
 * "Delivers" is the store list's own rule (StoreDirectory: a listed store, a branch whose radius reaches the point),
 * so a customer who opens the Mini App after the message sees the store on the list; and, for a store that drew
 * delivery zones, checkout's rule too (ZoneResolver: the point is inside an active zone), so the order is not refused
 * as out of zone. forStore() runs after a branch
 * or a store changed (NotifyAreaDemand): only the open requests inside the bounding box of each branch circle are
 * read, then tested exactly. sweep() is the nightly safety net: every open request against the cached area documents.
 *
 * Once per request: the row is claimed (open -> fulfilled) before anything is sent, so a retried job, a second
 * branch or the sweep find it closed. The message goes through NotificationRouter as an order-updates message: a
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

        // A store that drew delivery zones delivers only inside them (checkout's rule, ZoneResolver)
        $zoned = $this->zones->hasZones((int) $store->id);
        $closed = 0;
        $branches = Branch::query()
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
                ->chunkById(200, function ($requests) use ($lat, $lng, $radius, $store, $zoned, &$closed) {
                    foreach ($requests as $request) {
                        if (GeoGrid::distanceKm((float) $request->lat, (float) $request->lng, $lat, $lng) <= $radius
                            && (!$zoned || $this->zones->resolve((int) $store->id, (float) $request->lat, (float) $request->lng) !== null)
                            && $this->fulfil($request, (string) $store->name, (string) $store->uuid)) {
                            $closed++;
                        }
                    }
                });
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
        /** @var array<int, bool> $zoned store id => whether it has active zones */
        $zoned = [];
        AreaDemandRequest::query()
            ->where('status', AreaDemandRequest::OPEN)
            ->chunkById(200, function ($requests) use (&$closed, &$zoned) {
                foreach ($requests as $request) {
                    $lat = (float) $request->lat;
                    $lng = (float) $request->lng;
                    foreach ($this->directory->stores($this->directory->areaOf($lat, $lng, null, null)) as $entry) {
                        $storeId = (int) $entry['id'];
                        $zoned[$storeId] ??= $this->zones->hasZones($storeId);
                        if ($zoned[$storeId] && $this->zones->resolve($storeId, $lat, $lng) === null) {
                            continue;
                        }
                        if ($this->fulfil($request, (string) ($entry['card']['name'] ?? ''), (string) ($entry['card']['uuid'] ?? ''))) {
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

    private function fulfil(AreaDemandRequest $request, string $storeName, string $storeUuid): bool
    {
        if (!$this->telegram->isConfigured()) {
            return false; // nobody could be told: the request waits for the bot
        }

        $customer = $request->user;
        $tell = $customer !== null && !$customer->isBlocked() && $customer->hasTelegram()
            && $this->preferences->allows($customer, NotificationType::ORDER_UPDATES, NotificationChannel::TELEGRAM);

        // The claim: whoever closes the row sends the message
        $claimed = AreaDemandRequest::query()
            ->whereKey($request->id)
            ->where('status', AreaDemandRequest::OPEN)
            ->update(['status' => AreaDemandRequest::FULFILLED, 'closed_at' => now(), 'notified_at' => $tell ? now() : null]);
        if ($claimed !== 1) {
            return false;
        }
        if (!$tell) {
            return true;
        }

        $options = [];
        $button = $this->telegram->webAppButton("🏪 Do'konni ochish", $storeUuid !== '' ? '/store/'.$storeUuid : '');
        if ($button !== null) {
            $options['reply_markup'] = ['inline_keyboard' => [[$button]]];
        }

        // Plain text (no parse mode): a store's name is shown as it is written
        $this->router->send($customer, new NotificationMessage(
            NotificationType::ORDER_UPDATES,
            telegram: new TelegramContent("Hududingizda yangi do'kon ochildi: {$storeName}. Buyurtma berish uchun bosing.", $options),
        ));

        return true;
    }
}
