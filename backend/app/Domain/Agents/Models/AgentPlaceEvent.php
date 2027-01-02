<?php

namespace App\Domain\Agents\Models;

use App\Domain\Agents\Enums\AgentPlaceEventKind;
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
     * @return BelongsTo<AgentPlace, $this>
     */
    public function place(): BelongsTo
    {
        return $this->belongsTo(AgentPlace::class, 'place_id');
    }
}
