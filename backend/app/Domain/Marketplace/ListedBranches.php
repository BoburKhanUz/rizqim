<?php

namespace App\Domain\Marketplace;

use App\Domain\Delivery\DeliveryPricing;
use App\Enums\BranchStatus;
use App\Models\Branch;
use App\Models\DeliveryZone;
use Illuminate\Contracts\Database\Eloquent\Builder;

/**
 * The branches that count for where a store delivers: the ones that are not out of business (switched off or "Faol emas").
 * A paused one, one closed by hand and one outside its hours count: their store stays on the list, closed, and checkout
 * says that they are closed. The store list and its distance, the feed, the "a store opened near you" messages and the
 * refusals of checkout all ask here, so that no store is listed for an address its checkout calls too far.
 *
 * A store that delivers by its zones (byZones) is listed by the circles of all its branches, as it always was: its checkout
 * asks the zones, not a radius, so a branch out of business says nothing of where it delivers. Its card has the others only.
 *
 * Whether a branch takes an order now is WorkingBranches' and BranchHours' question.
 */
final class ListedBranches
{
    public static function has(Branch $branch): bool
    {
        return ($branch->is_active ?? true) && $branch->status !== BranchStatus::INACTIVE;
    }

    /**
     * The same of a query of branches.
     *
     * @template TBuilder of Builder
     *
     * @param  TBuilder  $query
     * @return TBuilder
     */
    public static function only(Builder $query): Builder
    {
        $query->where('status', '!=', BranchStatus::INACTIVE->value)
            ->where(fn ($query) => $query->whereNull('is_active')->orWhere('is_active', true));

        return $query;
    }

    /**
     * The same, and every branch of the stores that deliver by their zones: where the stores are listed.
     *
     * @template TBuilder of Builder
     *
     * @param  TBuilder  $query
     * @param  list<int>  $byZones  byZones()
     * @return TBuilder
     */
    public static function reaching(Builder $query, array $byZones): Builder
    {
        $query->where(fn ($query) => self::only($query)->orWhereIn('store_id', $byZones));

        return $query;
    }

    /**
     * The stores with a branch out of business whose zones are in force. Asked once per list; hardly any store is one.
     *
     * @return list<int>
     */
    public static function byZones(): array
    {
        $stores = Branch::query()->whereNot(fn ($query) => self::only($query))
            ->whereIn('store_id', DeliveryZone::query()->select('store_id')->where('active', true))
            ->distinct()->pluck('store_id')->map(fn ($id) => (int) $id)->values()->all();

        return $stores === [] ? [] : app(DeliveryPricing::class)->byZonesAmong($stores);
    }

    /**
     * Of a query of stores: without those whose every branch is out of business (byZones ones stay). A store that
     * has no branch at all is no such store.
     *
     * @template TBuilder of Builder
     *
     * @param  TBuilder  $stores
     * @param  list<int>  $byZones  byZones()
     * @return TBuilder
     */
    public static function anyOf(Builder $stores, array $byZones): Builder
    {
        $stores->where(fn ($query) => $query->whereDoesntHave('branches')->orWhereHas('branches', fn ($branches) => self::reaching($branches, $byZones)));

        return $stores;
    }
}
