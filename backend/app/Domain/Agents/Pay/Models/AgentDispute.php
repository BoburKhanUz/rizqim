<?php

namespace App\Domain\Agents\Pay\Models;

use App\Domain\Agents\Enums\AgentDisputeKind;
use App\Domain\Agents\Enums\AgentDisputeState;
use App\Domain\Agents\Models\Agent;
use App\Domain\Agents\Models\AgentPlace;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * "Xato haqida yozish": an agent says their pay is wrong, and what the office answered. It stops no payment.
 *
 * @property int $id
 * @property string $uuid made on the phone
 * @property int $agent_id
 * @property int|null $place_id
 * @property string $month the 1st of the month it is about, "2027-02-01"
 * @property AgentDisputeKind $kind
 * @property string|null $text
 * @property \Illuminate\Support\Carbon $created_at
 * @property string|null $answer
 * @property int|null $answered_by users.id
 * @property \Illuminate\Support\Carbon|null $answered_at
 * @property-read Agent $agent
 * @property-read AgentPlace|null $place
 * @property-read User|null $answerer
 */
class AgentDispute extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'agent_id' => 'integer',
            'place_id' => 'integer',
            'kind' => AgentDisputeKind::class,
            'created_at' => 'datetime',
            'answered_by' => 'integer',
            'answered_at' => 'datetime',
        ];
    }

    public function state(): AgentDisputeState
    {
        return $this->answered_at !== null ? AgentDisputeState::ANSWERED : AgentDisputeState::OPEN;
    }

    /**
     * @return BelongsTo<Agent, $this>
     */
    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class);
    }

    /**
     * @return BelongsTo<AgentPlace, $this>
     */
    public function place(): BelongsTo
    {
        return $this->belongsTo(AgentPlace::class, 'place_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function answerer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'answered_by');
    }

    /**
     * @return HasMany<AgentEntry, $this> the corrections written because of it
     */
    public function corrections(): HasMany
    {
        return $this->hasMany(AgentEntry::class, 'dispute_id')->orderBy('id');
    }
}
