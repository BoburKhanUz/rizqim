<?php

namespace App\Models;

use App\Enums\CampaignChannel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * T3 step 4 (docs/ANALYTICS_PLAN.md A.3): a campaign link of RIZQIM (store_id NULL) or of a store (step 21).
 * Never deleted: switched off or ended. `code` and `store_id` never change after it is created. Not a tenant model
 * (no BelongsToStore, no row-level security): the owner API filters by store_id itself (StoreCampaigns).
 *
 * @property int $id
 * @property string $uuid
 * @property string $code
 * @property string $name
 * @property CampaignChannel $channel
 * @property int|null $store_id
 * @property \Illuminate\Support\Carbon $starts_at
 * @property \Illuminate\Support\Carbon|null $ends_at
 * @property bool $is_active
 * @property string|null $cost
 * @property string|null $notes
 * @property int|null $created_by
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 */
class Campaign extends Model
{
    protected $fillable = [
        'uuid', 'code', 'name', 'channel', 'store_id', 'starts_at', 'ends_at', 'is_active', 'cost', 'notes',
        'created_by', 'created_at', 'updated_at',
    ];

    protected $casts = [
        'channel' => CampaignChannel::class,
        'store_id' => 'integer',
        'starts_at' => 'datetime',
        'ends_at' => 'datetime',
        'is_active' => 'boolean',
        'cost' => 'decimal:2',
        'created_by' => 'integer',
    ];

    protected static function booted(): void
    {
        static::creating(function (Campaign $campaign) {
            $campaign->uuid = $campaign->uuid ?: (string) Str::uuid();
        });
    }

    /**
     * @return BelongsTo<Store, $this>
     */
    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    /** Whether the link attributes now: switched on, started and not ended */
    public function isLive(?\DateTimeInterface $at = null): bool
    {
        $at ??= now();

        return $this->is_active && $this->starts_at <= $at && ($this->ends_at === null || $at < $this->ends_at);
    }
}
