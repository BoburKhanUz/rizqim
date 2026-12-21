<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * T4 step 15 (T4 design 3): one cell of RIZQIM's cohort table (platform_cohort_stats, migration 2026_12_24_100030):
 * the customers of a segment whose first delivered order was in `cohort_month` and who ordered `month_offset` months
 * later, with their orders, GMV and RIZQIM's commission. No personal data, admin only, not under row-level security.
 * Read only, and only for the Excel export (CohortsExport pages it by a synthetic `id`); the rollup writes with the
 * query builder and the screens read the table with it too. No key of its own: never find / save / delete through it.
 *
 * @property string $segment
 * @property \Illuminate\Support\Carbon $cohort_month
 * @property int $month_offset
 * @property int $customers
 * @property int $orders
 * @property string $gmv
 * @property string $commission
 */
class PlatformCohortStat extends Model
{
    protected $table = 'platform_cohort_stats';

    protected $primaryKey = null;

    public $incrementing = false;

    public $timestamps = false;

    protected $guarded = [];
}
