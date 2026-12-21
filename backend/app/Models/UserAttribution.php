<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * T3 step 4 (docs/ANALYTICS_PLAN.md A.1, A.3): the first touch of a customer account. Written once by
 * App\Domain\Analytics\Attribution\AttributionRecorder when the users row is created and never updated; read by the
 * marketing reports. Not a tenant model (TenantRlsInventoryTest PLATFORM).
 *
 * @property int $user_id
 * @property int|null $campaign_id
 * @property int|null $store_id
 * @property int|null $referrer_user_id
 * @property int $start_kind
 * @property int $source
 * @property \Illuminate\Support\Carbon $first_seen_at
 * @property \Illuminate\Support\Carbon $created_at
 */
class UserAttribution extends Model
{
    public $incrementing = false;

    public $timestamps = false;

    protected $primaryKey = 'user_id';

    protected $fillable = [
        'user_id', 'campaign_id', 'store_id', 'referrer_user_id', 'start_kind', 'source', 'first_seen_at', 'created_at',
    ];

    protected $casts = [
        'user_id' => 'integer',
        'campaign_id' => 'integer',
        'store_id' => 'integer',
        'referrer_user_id' => 'integer',
        'start_kind' => 'integer',
        'source' => 'integer',
        'first_seen_at' => 'datetime',
        'created_at' => 'datetime',
    ];
}
