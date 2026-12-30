<?php

namespace App\Domain\Fleet\Models;

use App\Domain\Fleet\Enums\FleetPayoutState;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * What RIZQIM's couriers are paid for one week. Written by App\Domain\Fleet\Payouts\FleetPayouts only; once decided it never
 * changes (a trigger refuses it).
 *
 * @property int $id
 * @property string $period_from Monday, "2027-01-25"
 * @property string $period_to Sunday
 * @property FleetPayoutState $state
 * @property int $created_by users.id
 * @property int|null $decided_by who approved or rejected it; an approval is never of the one who made it (a check)
 * @property \Illuminate\Support\Carbon|null $decided_at
 * @property string|null $reject_reason
 * @property \Illuminate\Support\Carbon $created_at
 */
class FleetPayoutList extends Model
{
    protected $fillable = ['period_from', 'period_to', 'state', 'created_by', 'decided_by', 'decided_at', 'reject_reason'];

    protected function casts(): array
    {
        return [
            'state' => FleetPayoutState::class,
            'created_by' => 'integer',
            'decided_by' => 'integer',
            'decided_at' => 'datetime',
        ];
    }

    /**
     * @return HasMany<FleetPayout, $this>
     */
    public function payouts(): HasMany
    {
        return $this->hasMany(FleetPayout::class, 'list_id');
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
