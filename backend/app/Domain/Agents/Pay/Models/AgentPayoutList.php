<?php

namespace App\Domain\Agents\Pay\Models;

use App\Domain\Agents\Enums\AgentPayoutState;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * What RIZQIM's field agents are paid for one period. Made by one person, approved by another (a check); once decided it never
 * changes (a trigger).
 *
 * @property int $id
 * @property string $period_from "2027-01-01"
 * @property string $period_to the last day of it
 * @property AgentPayoutState $state
 * @property int $created_by users.id
 * @property \Illuminate\Support\Carbon $created_at
 * @property int|null $decided_by users.id: who approved or rejected it
 * @property \Illuminate\Support\Carbon|null $decided_at
 * @property string|null $reject_reason
 * @property-read User $maker
 * @property-read User|null $decider
 */
class AgentPayoutList extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'state' => AgentPayoutState::class,
            'created_by' => 'integer',
            'created_at' => 'datetime',
            'decided_by' => 'integer',
            'decided_at' => 'datetime',
        ];
    }

    /**
     * @return HasMany<AgentPayout, $this>
     */
    public function payouts(): HasMany
    {
        return $this->hasMany(AgentPayout::class, 'list_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function maker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }
}
