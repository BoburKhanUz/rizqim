<?php

namespace App\Domain\Fleet\Models;

use App\Domain\Fleet\Enums\FleetCourierState;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Whether a RIZQIM courier may work, and the consent they gave. A table of the platform (TenantRls::PLATFORM_ONLY): read and
 * written by App\Domain\Fleet\FleetCouriers.
 *
 * @property int $id
 * @property int $courier_id users.id
 * @property FleetCourierState $state
 * @property \Illuminate\Support\Carbon|null $consent_at
 * @property string|null $consent_version
 * @property \Illuminate\Support\Carbon|null $approved_at
 * @property int|null $approved_by
 * @property \Illuminate\Support\Carbon|null $blocked_at
 * @property int|null $blocked_by
 * @property int|null $zone_id where the person works; null: nobody has said, and they are offered nothing
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 */
class FleetCourier extends Model
{
    protected $fillable = ['courier_id', 'state', 'consent_at', 'consent_version', 'approved_at', 'approved_by', 'blocked_at', 'blocked_by', 'zone_id'];

    protected function casts(): array
    {
        return [
            'courier_id' => 'integer',
            'state' => FleetCourierState::class,
            'consent_at' => 'datetime',
            'approved_at' => 'datetime',
            'approved_by' => 'integer',
            'blocked_at' => 'datetime',
            'blocked_by' => 'integer',
            'zone_id' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function courier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'courier_id');
    }

    /** The state the team is shown: blocked also when the account is blocked among the customers' (users.blocked_at). */
    public function shown(): FleetCourierState
    {
        return $this->courier?->blocked_at !== null ? FleetCourierState::BLOCKED : $this->state;
    }

    /**
     * Couriers of that shown() state.
     *
     * @param  Builder<FleetCourier>  $query
     */
    public function scopeInState(Builder $query, FleetCourierState $state): void
    {
        $account = fn (Builder $user) => $user->whereNotNull('blocked_at');
        $state === FleetCourierState::BLOCKED
            ? $query->where(fn (Builder $either) => $either->where('state', $state)->orWhereHas('courier', $account))
            : $query->where('state', $state)->whereDoesntHave('courier', $account);
    }
}
