<?php

namespace App\Models;

use App\Models\Concerns\BelongsToStore;
use Illuminate\Database\Eloquent\Model;

/**
 * T4 step 16 (T4 design 3): the Mini App funnel counts of a day or an ISO week (migration 2026_12_24_100040).
 * Platform rows have store_id 0 (PLATFORM_STORE), one per `platform` and `campaign_id`; store rows have `platform` 0
 * and `campaign_id` ALL_CAMPAIGNS, at both grains. Read-only for Eloquent: the primary key is (grain, date, store_id,
 * platform, campaign_id), so there is no save() or find(); the reports queue writes with the query builder. Under
 * row-level security (TenantRls::TABLES): a tenant transaction sees its own store's rows and never a platform row.
 *
 * @property \Illuminate\Support\Carbon $date
 * @property int $grain
 * @property int $store_id
 * @property int $platform
 * @property int $campaign_id
 * @property int $sessions
 * @property int $users
 * @property int $store_view_sessions
 * @property int $add_to_cart_sessions
 * @property int $checkout_sessions
 * @property int $order_sessions
 * @property int $confirmed_sessions
 * @property int $delivered_sessions
 * @property int $orders_without_session
 * @property \Illuminate\Support\Carbon $computed_at
 */
class FunnelDaily extends Model
{
    use BelongsToStore;

    public const GRAIN_DAY = 1;

    /** An ISO week: `date` is its Monday */
    public const GRAIN_WEEK = 2;

    /** store_id of the platform's rows (no store has it, so no tenant matches it) */
    public const PLATFORM_STORE = 0;

    /** platform: every platform together */
    public const ALL_PLATFORMS = 0;

    /** campaign_id: sessions that came by no campaign */
    public const NO_CAMPAIGN = 0;

    /**
     * campaign_id: every session, whatever brought it. A row of its own, written by the job for the store rows (their
     * only campaign_id) and for the platform rows too (next to the per-campaign ones): readers take this row and
     * never sum the others.
     */
    public const ALL_CAMPAIGNS = -1;

    protected $table = 'analytics_funnel_daily';

    // (grain, date, store_id, platform, campaign_id): no single key, rows are never saved through Eloquent
    protected $primaryKey = null;

    public $incrementing = false;

    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'date' => 'date',
            'grain' => 'integer',
            'platform' => 'integer',
            'campaign_id' => 'integer',
            'computed_at' => 'datetime',
        ];
    }
}
