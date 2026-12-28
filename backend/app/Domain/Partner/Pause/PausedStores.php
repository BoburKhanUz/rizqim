<?php

namespace App\Domain\Partner\Pause;

use App\Enums\BranchStatus;
use App\Models\Store;
use Illuminate\Database\Eloquent\Builder;

/**
 * Phase 8, H2-S3 (docs/PHASE8_PLAN.md 6.8, "Mijoz"): a store with an open pause and not one branch left that works is
 * closed for the customer: on its card, in its menu and in the feed. Whether another branch is in its hours is not
 * asked: without a pause a card does not look at the branches at all, and that stays so. The customer is told neither
 * the reason nor until when.
 *
 * One more column of a query that is made anyway, never a query of its own.
 */
final class PausedStores
{
    /** The column, on a Store loaded through mark(); never in its JSON (Store::INTERNAL_ATTRIBUTES) */
    public const COLUMN = 'marketplace_paused';

    /**
     * @param  Builder<Store>  $query
     * @return Builder<Store>
     */
    public static function mark(Builder $query): Builder
    {
        if ($query->getQuery()->columns === null) {
            $query->select('stores.*');
        }

        return $query->selectRaw('(' . self::sql() . ') AS ' . self::COLUMN);
    }

    public static function is(Store $store): bool
    {
        return (bool) ($store->getAttributes()[self::COLUMN] ?? false);
    }

    /** The rule about the row of `stores` at hand. */
    public static function sql(): string
    {
        return 'EXISTS (SELECT 1 FROM branch_pauses paused WHERE paused.store_id = stores.id AND paused.ended_at IS NULL)'
            . ' AND NOT EXISTS (SELECT 1 FROM branches working WHERE working.store_id = stores.id AND COALESCE(working.is_active, true)'
            . " AND working.status = '" . BranchStatus::ACTIVE->value . "')";
    }
}
