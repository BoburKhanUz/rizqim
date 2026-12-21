<?php

namespace App\Models;

use App\Domain\Stores\AvailabilityKind;
use App\Domain\Stores\AvailabilitySource;
use App\Models\Concerns\BelongsToStore;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;

/**
 * Plan step 5 (docs/ANALYTICS_PLAN.md 4.8): the restaurant availability journal. One row each time a store or a
 * branch stops or starts being available on one of three independent tracks:
 *  - TRACK_SWITCH: the owner's switch `stores.is_open` (closed / opened);
 *  - TRACK_STATUS: the store is (`status = active` and `is_active`) or not: suspension, debt lock, moderation
 *    (paused / resumed);
 *  - TRACK_BRANCH: a branch is (`status = active` and `is_active`) or not (paused / resumed), with `branch_id`.
 * Working hours are not journaled (nothing flips on a schedule). Written by App\Domain\Stores\AvailabilityJournal from
 * the Store and Branch model hooks, read by App\Domain\Stores\AvailabilityReport (`closed_minutes` of GET
 * /owner/reports/quality). No customer data. Under row-level security (TenantRls::TABLES).
 *
 * Kept KEEP_MONTHS months: the daily `model:prune` removes older rows, except the newest such row of each (store,
 * branch, track): the state at the oldest day a report may still ask for can always be rebuilt.
 *
 * @property int $id
 * @property int $store_id
 * @property int|null $branch_id
 * @property int $track
 * @property AvailabilityKind $kind
 * @property AvailabilitySource $source
 * @property \Illuminate\Support\Carbon $at
 * @property int|null $actor_id
 */
class StoreAvailabilityEvent extends Model
{
    use BelongsToStore;
    use MassPrunable;

    public const TRACK_SWITCH = 1;

    public const TRACK_STATUS = 2;

    public const TRACK_BRANCH = 3;

    public const KEEP_MONTHS = 13;

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'kind' => AvailabilityKind::class,
            'source' => AvailabilitySource::class,
            'at' => 'datetime',
        ];
    }

    /**
     * Rows older than KEEP_MONTHS that have a newer row, itself older than KEEP_MONTHS, on the same (store, branch,
     * track): the last row before the horizon stays, so the state at the horizon is known.
     *
     * @return Builder<static>
     */
    public function prunable(): Builder
    {
        $cutoff = now()->subMonthsNoOverflow(self::KEEP_MONTHS);
        $table = $this->getTable();

        return static::query()
            ->where("{$table}.at", '<', $cutoff)
            ->whereExists(fn ($newer) => $newer->selectRaw('1')->from("{$table} as newer")
                ->whereColumn('newer.store_id', "{$table}.store_id")
                ->whereColumn('newer.track', "{$table}.track")
                ->whereRaw("newer.branch_id IS NOT DISTINCT FROM {$table}.branch_id")
                ->where('newer.at', '<', $cutoff)
                ->whereRaw("(newer.at, newer.id) > ({$table}.at, {$table}.id)"));
    }
}
