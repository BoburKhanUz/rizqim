<?php

namespace App\Domain\Ai;

use App\Support\Tenancy\TenantRls;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * The line of photos that wait to be read: one for every feature and every restaurant (the queue `photos`, config/queue.php).
 * It moves while some photo in it is begun; how long one photo waits says nothing about that.
 */
final class PhotoLine
{
    /** Where the photos of each feature lie: `started_at` with an index of its own, set when a worker takes the photo */
    private const TABLES = ['menu_import_photos', 'stock_import_photos'];

    /** When a photo was begun last, whoever's; null: never */
    public static function lastStart(): ?CarbonImmutable
    {
        // The moment alone, never a row of another restaurant
        $starts = TenantRls::asApp(fn () => array_filter(array_map(fn (string $table) => DB::table($table)->max('started_at'), self::TABLES), is_string(...)));

        return $starts === [] ? null : CarbonImmutable::parse(max($starts));
    }
}
