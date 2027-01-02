<?php

namespace App\Domain\Agents\Pay\Models;

use App\Domain\Agents\Enums\AgentContractKind;
use App\Domain\Agents\Enums\AgentContractState;
use App\Domain\Agents\Models\Agent;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The days RIZQIM pays an agent for (docs/AGENTS.md): on a day no contract covers nothing is earned. Written by
 * App\Domain\Agents\Pay\AgentContracts alone. A table of the platform (TenantRls::PLATFORM_ONLY), as all of the agents' pay: read and
 * written inside App\Domain\Agents\Agents::rows().
 *
 * @property int $id
 * @property int $agent_id
 * @property AgentContractKind $kind
 * @property string $number
 * @property string $starts_on "2027-01-25", a day of Tashkent, covered
 * @property string|null $ends_on the last day covered; null: no end; the day before starts_on: cancelled
 * @property int $created_by users.id
 * @property int|null $start_changed_by users.id; null: starts_on is as it was first typed
 * @property \Illuminate\Support\Carbon|null $start_changed_at
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read Agent $agent
 * @property-read User|null $author null: the account is gone
 * @property-read User|null $startChanger
 */
class AgentContract extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'agent_id' => 'integer',
            'kind' => AgentContractKind::class,
            'created_by' => 'integer',
            'start_changed_by' => 'integer',
            'start_changed_at' => 'datetime',
        ];
    }

    /** @param string $day "2027-01-25" */
    public function covers(string $day): bool
    {
        return $this->starts_on <= $day && ($this->ends_on === null || $day <= $this->ends_on);
    }

    /** @param string $today "2027-01-25", in Tashkent */
    public function state(string $today): AgentContractState
    {
        return match (true) {
            $this->ends_on !== null && $this->ends_on < $this->starts_on => AgentContractState::CANCELLED,
            $today < $this->starts_on => AgentContractState::AHEAD,
            $this->covers($today) => AgentContractState::RUNNING,
            default => AgentContractState::ENDED,
        };
    }

    /**
     * @return BelongsTo<Agent, $this>
     */
    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function startChanger(): BelongsTo
    {
        return $this->belongsTo(User::class, 'start_changed_by');
    }
}
