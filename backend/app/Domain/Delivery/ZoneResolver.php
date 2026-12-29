<?php

namespace App\Domain\Delivery;

use App\Domain\Marketplace\BranchHours;
use App\Enums\BranchStatus;
use App\Models\Branch;
use App\Models\DeliveryZone;
use App\Models\Store;
use App\Support\StoreTimezone;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Which delivery zone a map point falls in, and which branch serves it. Deterministic: the same data and the same point
 * always give the same answer (zones tie-break on priority, then area, then id; branches on distance, then id).
 *
 * Checkout prices delivery orders through it (DeliveryQuoter, CreateOrderAction; docs/ZONES.md).
 */
class ZoneResolver
{
    public const DEFAULT_TIMEZONE = 'Asia/Tashkent';

    /**
     * The active zone of the store that covers the point: highest priority first, then the smallest, then the oldest.
     * The indexed bounding box narrows the candidates in SQL; the exact test (ray casting, holes and edges handled) runs in PHP.
     *
     * With $branchId (checkout with a branch the customer chose, P1-32): only the zones that branch may serve, i.e. the
     * zones bound to it and the zones bound to no branch; the same order applies among them. Without it the zone of a branch
     * that is out of business (switched off or "Faol emas") catches nobody: the zone under it does, or none. A paused branch, one
     * closed by hand and one outside its hours keep theirs: the customer reads that it is closed now.
     */
    public function resolve(Store|int $store, float $lat, float $lng, ?int $branchId = null): ?DeliveryZone
    {
        $zones = DeliveryZone::query()
            ->where('store_id', $store instanceof Store ? $store->id : $store)
            ->where('active', true)
            ->when($branchId !== null, fn ($query) => $query->where(fn ($query) => $query->whereNull('branch_id')->orWhere('branch_id', $branchId)))
            ->when($branchId === null, fn ($query) => $query->where(fn ($query) => $query->whereNull('branch_id')->orWhereIn('branch_id', Branch::query()->select('id')
                ->where('store_id', $store instanceof Store ? $store->id : $store)
                ->where('status', '!=', BranchStatus::INACTIVE->value)
                ->where(fn ($query) => $query->whereNull('is_active')->orWhere('is_active', true)))))
            ->where('min_lat', '<=', $lat)->where('max_lat', '>=', $lat)
            ->where('min_lng', '<=', $lng)->where('max_lng', '>=', $lng)
            ->orderByDesc('priority')
            ->orderBy('area_km2')
            ->orderBy('id')
            ->cursor();

        foreach ($zones as $zone) {
            if ($zone->contains($lat, $lng)) {
                return $zone;
            }
        }

        return null;
    }

    /**
     * Whether the store has any active zone at all (a store without zones has not set up zone delivery).
     */
    public function hasZones(Store|int $store): bool
    {
        return DeliveryZone::query()->where('store_id', $store instanceof Store ? $store->id : $store)->where('active', true)->exists();
    }

    /**
     * The closest branch of the store that can take an order at $at: active, with coordinates, inside its opening hours.
     */
    public function nearestOpenBranch(Store $store, float $lat, float $lng, ?CarbonInterface $at = null): ?NearestBranch
    {
        $at ??= CarbonImmutable::now();
        $best = null;

        $branches = Branch::query()->where('store_id', $store->id)->orderBy('id')->get();
        foreach ($branches as $branch) {
            if (!$this->isBranchOpen($branch, $at, $store) || $branch->latitude === null || $branch->longitude === null) {
                continue;
            }

            $distance = Geometry::haversineKm($lat, $lng, $branch->latitude, $branch->longitude);
            // Branches come in id order, so a tie keeps the lower id
            if ($best === null || $distance < $best->distanceKm) {
                $best = new NearestBranch($branch, $distance);
            }
        }

        return $best;
    }

    /**
     * Active branch whose opening hours cover $at (in the store's timezone): BranchHours. Without hours of its own it
     * works by those of its $store (Phase 8, H2-F).
     */
    public function isBranchOpen(Branch $branch, CarbonInterface $at, ?Store $store = null): bool
    {
        return BranchHours::works($branch) && BranchHours::cover(BranchHours::own($branch), BranchHours::ofStore($store), StoreTimezone::of($store), $at);
    }

    /** None of the store's branches works (switched off, "Faol emas", closed by hand, paused): BranchHours::works. */
    public function isEveryBranchOff(Store $store): bool
    {
        $branches = Branch::query()->where('store_id', $store->id)->get();

        return $branches->isNotEmpty() && $branches->every(fn (Branch $branch) => !BranchHours::works($branch));
    }

    /**
     * The hours to tell a customer whom no branch of the store serves now: "09:00–18:00" when every working one has the
     * same ones, null when they differ or no branch works.
     */
    public function hoursOfClosed(Store $store, CarbonInterface $at): ?string
    {
        $hours = Branch::query()->where('store_id', $store->id)->get()
            ->filter(fn (Branch $branch) => BranchHours::works($branch))
            ->map(fn (Branch $branch) => BranchHours::whenClosed($branch, $store, $at))
            ->unique();

        return $hours->count() === 1 ? $hours->first() : null;
    }
}
