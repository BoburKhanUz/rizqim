<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;

/**
 * T3 step 4 (docs/ANALYTICS_PLAN.md A.3): a campaign or store link opened in the bot by a Telegram account without a
 * users row yet (AttributionRecorder::park), consumed when the account is created. Expired rows are pruned daily
 * (`model:prune`).
 *
 * @property string $telegram_id
 * @property int|null $campaign_id
 * @property int|null $store_id
 * @property \Illuminate\Support\Carbon $created_at
 * @property \Illuminate\Support\Carbon $expires_at
 */
class PendingAttribution extends Model
{
    use MassPrunable;

    public $incrementing = false;

    public $timestamps = false;

    protected $primaryKey = 'telegram_id';

    protected $keyType = 'string';

    protected $fillable = ['telegram_id', 'campaign_id', 'store_id', 'created_at', 'expires_at'];

    protected $casts = [
        'campaign_id' => 'integer',
        'store_id' => 'integer',
        'created_at' => 'datetime',
        'expires_at' => 'datetime',
    ];

    /**
     * @return Builder<PendingAttribution>
     */
    public function prunable(): Builder
    {
        return self::query()->where('expires_at', '<', now());
    }
}
