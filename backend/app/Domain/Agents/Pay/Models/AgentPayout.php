<?php

namespace App\Domain\Agents\Pay\Models;

use App\Domain\Agents\Enums\AgentPayWay;
use App\Domain\Agents\Models\Agent;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * What one agent gets by a list under one contract: the sums of the entries in it, with the taxes of that day. Nothing of it ever
 * changes but that it was paid, once, in an approved list (a trigger). The sums of a rejected list stay, its entries are free.
 *
 * @property int $id
 * @property int $list_id
 * @property int $agent_id
 * @property int $contract_id
 * @property int $openings places opened; one taken back counts one less
 * @property numeric-string $opening_sum
 * @property numeric-string $share_sum
 * @property numeric-string $floor_sum
 * @property numeric-string $correction_sum
 * @property numeric-string $gross the four together, above zero
 * @property numeric-string|null $tax_percent income tax; null: the contract has none
 * @property numeric-string $tax
 * @property numeric-string $net what is sent to the agent
 * @property numeric-string|null $social_percent social tax, on top of the gross
 * @property numeric-string $social
 * @property \Illuminate\Support\Carbon|null $paid_at
 * @property int|null $paid_by users.id
 * @property AgentPayWay|null $way
 * @property string|null $ref the number of the transfer at the bank
 * @property-read AgentPayoutList $list
 * @property-read Agent $agent
 * @property-read AgentContract $contract
 * @property-read User|null $payer
 */
class AgentPayout extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'list_id' => 'integer',
            'agent_id' => 'integer',
            'contract_id' => 'integer',
            'openings' => 'integer',
            'opening_sum' => 'decimal:2',
            'share_sum' => 'decimal:2',
            'floor_sum' => 'decimal:2',
            'correction_sum' => 'decimal:2',
            'gross' => 'decimal:2',
            'tax_percent' => 'decimal:2',
            'tax' => 'decimal:2',
            'net' => 'decimal:2',
            'social_percent' => 'decimal:2',
            'social' => 'decimal:2',
            'paid_at' => 'datetime',
            'paid_by' => 'integer',
            'way' => AgentPayWay::class,
        ];
    }

    /**
     * @return BelongsTo<AgentPayoutList, $this>
     */
    public function list(): BelongsTo
    {
        return $this->belongsTo(AgentPayoutList::class, 'list_id');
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
     * @return BelongsTo<User, $this>
     */
    public function payer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'paid_by');
    }

    /**
     * @return HasMany<AgentEntry, $this>
     */
    public function entries(): HasMany
    {
        return $this->hasMany(AgentEntry::class, 'payout_id')->orderBy('id');
    }
}
