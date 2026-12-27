<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Wave X7: a customer's "tell me when a store opens here" for a pin nobody delivers to (App\Domain\AreaDemand).
 *
 * Privacy: the point is the pin rounded to 0.001 degree (about 100 m), never the pin itself; `region` and `district`
 * are names of rows of the regions / districts reference data (App\Domain\AreaDemand\PlaceNames), never a text the
 * customer or the geocoder wrote. A fulfilled or cancelled row is deleted 90 days after it closed by the daily
 * `model:prune`; an open one stays until a store covers it or the customer cancels it. The table is platform-level
 * (no store_id, no row-level security); the row goes with the account (ON DELETE CASCADE).
 *
 * @property int $id
 * @property int $user_id
 * @property string $lat
 * @property string $lng
 * @property string|null $region
 * @property string|null $district
 * @property string $status
 * @property \Illuminate\Support\Carbon|null $notified_at
 * @property \Illuminate\Support\Carbon|null $closed_at
 * @property \Illuminate\Support\Carbon|null $created_at
 */
class AreaDemandRequest extends Model
{
    use MassPrunable;

    public const OPEN = 'open';

    public const FULFILLED = 'fulfilled';

    public const CANCELLED = 'cancelled';

    /** Days a closed request is kept (config marketplace.area_demand.keep_days) */
    public const KEEP_DAYS = 90;

    protected $fillable = ['user_id', 'lat', 'lng', 'region', 'district', 'status', 'notified_at', 'closed_at'];

    protected $casts = [
        'user_id' => 'integer',
        'lat' => 'decimal:3',
        'lng' => 'decimal:3',
        'notified_at' => 'datetime',
        'closed_at' => 'datetime',
    ];

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Closed (fulfilled or cancelled) longer ago than the keeping time. Open requests are never pruned.
     *
     * @return Builder<AreaDemandRequest>
     */
    public function prunable(): Builder
    {
        $days = max(1, (int) config('marketplace.area_demand.keep_days', self::KEEP_DAYS));

        return self::query()->where('status', '!=', self::OPEN)->where('closed_at', '<', now()->subDays($days));
    }
}
