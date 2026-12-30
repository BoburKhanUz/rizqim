<?php

namespace App\Domain\Marketplace;

use App\Enums\BranchStatus;
use App\Models\Branch;
use Illuminate\Contracts\Database\Eloquent\Builder;

/**
 * The branches that count for where a store delivers: the ones that are not out of business (switched off or "Faol emas").
 * A paused one, one closed by hand and one outside its hours count: their store stays on the list, closed, and checkout
 * says that they are closed. The store list and its distance, the feed, the "a store opened near you" messages and the
 * refusals of checkout all ask here, so that no store is listed for an address its checkout calls too far.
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
     * Of a query of stores: without those whose every branch is out of business. A store that has no branch at all is no
     * such store.
     *
     * @template TBuilder of Builder
     *
     * @param  TBuilder  $stores
     * @return TBuilder
     */
    public static function anyOf(Builder $stores): Builder
    {
        $stores->where(fn ($query) => $query->whereDoesntHave('branches')->orWhereHas('branches', fn ($branches) => self::only($branches)));

        return $stores;
    }
}
