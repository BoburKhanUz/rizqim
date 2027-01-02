<?php

namespace App\Domain\Agents\Pay\Models;

use App\Domain\Agents\Enums\AgentEntryKind;
use App\Domain\Agents\Models\Agent;
use App\Domain\Agents\Models\AgentPlace;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One line of what an agent earned: never changed and never deleted (a trigger), a mistake is put right by an opposite line, and
 * each `op_id` is there once. Only `payout_id` moves: into a list that waits, and out of it when that list is rejected.
 *
 * `facts` is for the office alone, the ids of orders and customers and what is worth a look: it never leaves the server towards an
 * agent, and holds no name, phone or address. Of an opening: App\Domain\Agents\Pay\AgentEntryPresenter says its `marks`.
 *
 * @property int $id
 * @property string $op_id share:{order}:{n}, opening:{place}:{n}, floor:{agent}:{YYYY-MM}:{n}, correction:{…}
 * @property int $agent_id
 * @property int $contract_id
 * @property int|null $place_id
 * @property int|null $order_id of a share; no key, orders is a table under a policy
 * @property AgentEntryKind $kind
 * @property numeric-string $amount whole so'm, + = RIZQIM owes the agent
 * @property string $earned_on the day it is dated, "2027-02-14": its list and its month on the agent's page
 * @property string $counts_to the 1st of the month it belongs to for the floor
 * @property numeric-string|null $percent of a share
 * @property array<string, mixed>|null $facts
 * @property string|null $reason of a correction, read by the agent
 * @property int|null $created_by users.id, of a correction
 * @property int|null $dispute_id
 * @property int|null $payout_id
 * @property \Illuminate\Support\Carbon $created_at
 * @property-read Agent $agent
 * @property-read AgentContract $contract
 * @property-read AgentPlace|null $place
 * @property-read User|null $author
 * @property-read AgentDispute|null $dispute
 * @property-read AgentPayout|null $payout
 */
class AgentEntry extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected $hidden = ['facts'];

    protected function casts(): array
    {
        return [
            'agent_id' => 'integer',
            'contract_id' => 'integer',
            'place_id' => 'integer',
            'order_id' => 'integer',
            'kind' => AgentEntryKind::class,
            'amount' => 'decimal:2',
            'percent' => 'decimal:2',
            'facts' => 'array',
            'created_by' => 'integer',
            'dispute_id' => 'integer',
            'payout_id' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Agent, $this>
     */
    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class);
    }

    /**
     * @return BelongsTo<AgentContract, $this>
     */
    public function contract(): BelongsTo
    {
        return $this->belongsTo(AgentContract::class);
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
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return BelongsTo<AgentDispute, $this>
     */
    public function dispute(): BelongsTo
    {
        return $this->belongsTo(AgentDispute::class, 'dispute_id');
    }

    /**
     * @return BelongsTo<AgentPayout, $this>
     */
    public function payout(): BelongsTo
    {
        return $this->belongsTo(AgentPayout::class, 'payout_id');
    }
}
