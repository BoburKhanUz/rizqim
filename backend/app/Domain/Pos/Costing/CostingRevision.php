<?php

namespace App\Domain\Pos\Costing;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * A1: a per-store counter that moves on every price or recipe write. A cached costing figure (the menu table, cached
 * for a minute) puts of($storeId) into its cache key, so a write shows at once without anybody clearing a cache by name.
 */
final class CostingRevision
{
    public static function key(int $storeId): string
    {
        return "costing:revision:{$storeId}";
    }

    public static function of(int $storeId): int
    {
        return (int) Cache::get(self::key($storeId), 0);
    }

    /** Moves the counter once the surrounding transaction has committed (at once outside a transaction). */
    public static function bump(int $storeId): void
    {
        DB::afterCommit(static function () use ($storeId): void {
            Cache::add(self::key($storeId), 0);
            Cache::increment(self::key($storeId));
        });
    }
}
