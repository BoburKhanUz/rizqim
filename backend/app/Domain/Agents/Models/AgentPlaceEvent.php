<?php

namespace App\Domain\Agents\Models;

use App\Domain\Agents\Enums\AgentPlaceEventKind;
use App\Services\Auth\PhoneOtpService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * What happened to a place, append-only: written by AgentPlace::record(). `agent_id` is who held the place then, and is never
 * rewritten when the place is moved.
 *
 * @property int $id
 * @property int $place_id
 * @property int $agent_id
 * @property int|null $user_id who did it; null: the owner, or the server by itself
 * @property AgentPlaceEventKind $kind
 * @property array<string, mixed>|null $data
 * @property \Illuminate\Support\Carbon $created_at
 */
class AgentPlaceEvent extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'place_id' => 'integer',
            'agent_id' => 'integer',
            'user_id' => 'integer',
            'kind' => AgentPlaceEventKind::class,
            'data' => 'array',
            'created_at' => 'datetime',
        ];
    }

    /**
     * "Bu men emasman" said at this phone: `data.phone` holds a keyed hash of it.
     *
     * @param  Builder<AgentPlaceEvent>  $query
     */
    public function scopeDenied(Builder $query, string $phone): void
    {
        $query->where('kind', AgentPlaceEventKind::DENIED)->whereRaw("data->>'phone' = ?", [PhoneOtpService::phoneKey($phone)]);
    }

    /**
     * @return BelongsTo<AgentPlace, $this>
     */
    public function place(): BelongsTo
    {
        return $this->belongsTo(AgentPlace::class, 'place_id');
    }
}
