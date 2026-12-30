<?php

namespace App\Domain\Marketplace;

use App\Domain\Delivery\DeliveryPricing;
use App\Enums\BranchStatus;
use App\Enums\StoreStatus;
use App\Models\Branch;
use App\Models\Store;
use App\Models\User;

/**
 * Wave X7: GET /stores?fulfilment=pickup — the nearest stores a customer can collect an order from, for a pin no store
 * delivers to. No delivery-area filter: a listed store (active, not payment_required) that takes pickup orders
 * (payment_settings.pickup_enabled, the rule CreateOrderAction enforces) with an active branch within the radius,
 * nearest first; only stores accepting orders now (StoreCards: open, not order-locked, reachable).
 *
 * Cache-friendly like the area documents: the candidates of a point (rounded to 0.01 degree, about 1 km) are one
 * cached document keyed by the directory and global revisions, so a store or branch change is seen by the next
 * request (MarketplaceWrites) and anything else within `ttl.area`. One document per cell, whatever radius and limit
 * a client asks for (they are not part of the key: a client cannot make documents by varying them): it is built with
 * the largest radius and limit the endpoint allows, and the radius and limit of the request are applied to it.
 * "Open now", the exact distance and the customer's cash rule are computed per request. The document holds a few
 * times the largest `limit` stores (the nearest ones, picked in SQL), never every store within the radius.
 */
final class PickupDirectory
{
    /** The great-circle distance of GeoGrid::distanceKm in SQL: bindings lat, lng, lat */
    private const DISTANCE_SQL = '(6371 * acos(least(1, greatest(-1, cos(radians(?)) * cos(radians(latitude)) * cos(radians(longitude) - radians(?)) + sin(radians(?)) * sin(radians(latitude))))))';

    /** How many times `limit` candidates are kept: stores closed now or without pickup are dropped from them per request */
    private const SPARE = 6;

    public function __construct(
        private readonly ReadModelCache $cache,
        private readonly MarketplaceRevision $revisions,
        private readonly StoreCards $cards,
    ) {}

    public static function radius(mixed $asked): float
    {
        $default = (float) config('marketplace.pickup.radius_km', 50);
        $max = (float) config('marketplace.pickup.radius_max_km', 100);
        $radius = is_numeric($asked) && (float) $asked > 0 ? (float) $asked : $default;

        return min($max, $radius);
    }

    public static function limit(mixed $asked): int
    {
        $default = (int) config('marketplace.pickup.limit', 5);
        $max = (int) config('marketplace.pickup.limit_max', 20);
        $limit = is_numeric($asked) && (int) $asked > 0 ? (int) $asked : $default;

        return max(1, min($max, $limit));
    }

    /**
     * The store cards (the list's JSON) with `min_distance` (km to the nearest branch open now) and `pickup_branch_id`
     * (that branch), nearest first.
     *
     * @return list<array<string, mixed>>
     */
    public function near(float $lat, float $lng, float $radiusKm, int $limit, ?User $user): array
    {
        $cellLat = round($lat, 2);
        $cellLng = round($lng, 2);
        $family = sprintf('mkt:pickup:%.2f:%.2f', $cellLat, $cellLng);
        // The settings that shape the document are part of its version: a changed maximum is a new document
        $maxRadius = self::radius(PHP_FLOAT_MAX);
        $maxLimit = self::limit(PHP_INT_MAX);
        $version = $this->revisions->directory().':'.$this->revisions->global().':'.(int) ceil($maxRadius).':'.$maxLimit;
        // The cell's corner is at most about 0.8 km from its centre: the candidates are picked a little wider
        $entries = $this->cache->remember($family, $version, 'area', fn () => $this->build($cellLat, $cellLng, $maxRadius + 1.0, $maxLimit * self::SPARE));
        $radiusKm = min($radiusKm, $maxRadius);
        $limit = max(1, min($limit, $maxLimit));

        $cashBanned = StoreCards::cashBanned($user);
        $found = [];
        foreach ($entries as $entry) {
            $nearest = null;
            $branchId = null;
            foreach ($entry['points'] as [$id, $branchLat, $branchLng]) {
                if (!StoreSchedule::isBranchOpen($entry['schedule'], $id)) {
                    continue; // Phase 8 (H2-F): not in its hours: nothing can be collected there now
                }
                $distance = GeoGrid::distanceKm($lat, $lng, $branchLat, $branchLng);
                if ($nearest === null || $distance < $nearest) {
                    $nearest = $distance;
                    $branchId = $id;
                }
            }
            if ($nearest === null || $nearest > $radiusKm) {
                continue;
            }

            $card = $this->cards->present($entry['card'], $entry['schedule'], $entry['offline_minutes'], $cashBanned);
            if (!($card['accepting_orders'] ?? false)) {
                continue;
            }
            $card['min_distance'] = round($nearest, 2);
            $card['pickup_branch_id'] = $branchId;
            $found[] = $card;
        }

        usort($found, fn (array $a, array $b) => [$a['min_distance'], $a['id']] <=> [$b['min_distance'], $b['id']]);

        return array_slice($found, 0, $limit);
    }

    /**
     * The nearest listed stores with an active branch within the radius that take pickup orders, each with its card,
     * raw schedule and active branch points.
     *
     * @return list<array{id: int, card: array<string, mixed>, schedule: array{flag: bool, hours: array{0: string, 1: string}|null, tz: string, branches: array<int, array{0: string, 1: string}|null>|null}, offline_minutes: int|null, points: list<array{0: int, 1: float, 2: float}>}>
     */
    private function build(float $lat, float $lng, float $radiusKm, int $take): array
    {
        // A bounding box first (plain comparisons), then the exact distance
        $latSpan = $radiusKm / 111.0;
        $lngSpan = $radiusKm / (111.0 * max(0.1, cos(deg2rad($lat))));
        $active = fn ($query) => $query
            ->whereNotNull('latitude')->whereNotNull('longitude')
            ->where('is_active', true)
            ->where('status', BranchStatus::ACTIVE->value);

        $nearest = $active(Branch::query())
            ->selectRaw('store_id, min('.self::DISTANCE_SQL.') as distance', [$lat, $lng, $lat])
            ->whereBetween('latitude', [$lat - $latSpan, $lat + $latSpan])
            ->whereBetween('longitude', [$lng - $lngSpan, $lng + $lngSpan])
            ->whereRaw(self::DISTANCE_SQL.' <= ?', [$lat, $lng, $lat, $radiusKm])
            ->whereHas('store', fn ($query) => $query->where('is_active', true)->where('status', '!=', StoreStatus::PAYMENT_REQUIRED->value))
            ->groupBy('store_id')
            ->orderBy('distance')
            ->orderBy('store_id')
            ->limit(max(1, $take))
            ->toBase()
            ->pluck('distance', 'store_id');

        if ($nearest->isEmpty()) {
            return [];
        }

        $stores = WorkingBranches::mark(Store::query()
            ->select([...StoreDirectory::CARD_COLUMNS, ...StoreDirectory::READ_COLUMNS])
            ->whereIn('id', $nearest->keys()->all())
            ->where('is_active', true)
            ->where('status', '!=', StoreStatus::PAYMENT_REQUIRED->value)
            ->with(['branches' => fn ($query) => $active($query->select(StoreDirectory::BRANCH_COLUMNS))->orderBy('id')]))
            ->get()
            ->keyBy('id');

        $deliveryFrom = app(DeliveryPricing::class)->fromPrices($stores);
        $entries = [];
        foreach ($nearest->keys() as $id) {
            $store = $stores->get($id);
            if (!$store instanceof Store || $store->branches->isEmpty()) {
                continue;
            }
            // The switch checkout reads (CreateOrderAction): a store without the key takes pickup orders
            $settings = $store->payment_settings;
            if (!(bool) ((is_array($settings) ? $settings : [])['pickup_enabled'] ?? true)) {
                continue;
            }

            $points = [];
            foreach ($store->branches as $branch) {
                $points[] = [(int) $branch->id, (float) $branch->latitude, (float) $branch->longitude];
            }
            $offline = $store->getAttribute('marketplace_offline_minutes');
            $card = $store->toArray();
            $card = array_diff_key($card, array_flip(StoreDirectory::READ_COLUMNS));

            $entries[] = [
                'id' => (int) $store->id,
                'card' => DeliveryPricing::withFrom($card, $deliveryFrom[(int) $store->id] ?? null),
                'schedule' => StoreSchedule::of($store),
                'offline_minutes' => $offline !== null ? (int) $offline : null,
                'points' => $points,
            ];
        }

        return $entries;
    }
}
