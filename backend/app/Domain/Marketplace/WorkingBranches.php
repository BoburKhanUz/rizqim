<?php

namespace App\Domain\Marketplace;

use App\Enums\BranchStatus;
use App\Models\Store;
use Illuminate\Database\Eloquent\Builder;

/**
 * Phase 8, H2 (docs/PHASE8_PLAN.md 6.8, "Mijoz", "Ish vaqti"): the branches of a store that work (active and switched on: a
 * paused one is not) with their own working hours, so that its card can say whether one of them would take an order at a
 * moment (StoreSchedule, BranchHours): checkout refuses the order otherwise. Without one the store is closed for the
 * customer; why, and until when a pause runs, is not told. Only the lists that ask (mark) know of it: the till, the panel
 * and the store's own is_open do not.
 *
 * One more column of a query that is made anyway, never a query of its own.
 */
final class WorkingBranches
{
    /** The column, on a Store loaded through mark(); never in its JSON (Store::INTERNAL_ATTRIBUTES) */
    public const COLUMN = 'marketplace_branches';

    /**
     * @param  Builder<Store>  $query
     * @return Builder<Store>
     */
    public static function mark(Builder $query): Builder
    {
        if ($query->getQuery()->columns === null) {
            $query->select('stores.*');
        }

        return $query->selectRaw(
            '(SELECT json_object_agg(working.id, CASE WHEN working.open_time IS NULL OR working.close_time IS NULL THEN NULL'
            . ' ELSE json_build_array(working.open_time::text, working.close_time::text) END) FROM branches working'
            . " WHERE working.store_id = stores.id AND COALESCE(working.is_active, true) AND working.status = '" . BranchStatus::ACTIVE->value . "') AS " . self::COLUMN,
        );
    }

    /**
     * The working branches' own hours (BranchHours::window) by branch id; null for a store not loaded through mark().
     *
     * @return array<int, array{0: string, 1: string}|null>|null
     */
    public static function of(Store $store): ?array
    {
        $attributes = $store->getAttributes();
        if (!array_key_exists(self::COLUMN, $attributes)) {
            return null;
        }

        $branches = [];
        foreach ((array) json_decode((string) ($attributes[self::COLUMN] ?? '{}'), true) as $id => $hours) {
            $branches[(int) $id] = BranchHours::window($hours[0] ?? null, $hours[1] ?? null);
        }
        ksort($branches);

        return $branches;
    }
}
