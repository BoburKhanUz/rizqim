<?php

namespace App\Domain\Fleet\Models;

use App\Domain\Courier\Enums\CourierShiftEndReason;
use App\Domain\Courier\Enums\CourierShiftState;
use App\Models\User;
use App\Traits\HasPublicUuid;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The shift of a RIZQIM courier: of no store. Its id is not a courier_shifts id: never a key of ShiftKey or of the positions
 * in Redis. A table of the platform (TenantRls::PLATFORM_ONLY): read and written by App\Domain\Fleet\FleetShifts.
 *
 * @property int $id
 * @property string $uuid
 * @property int $courier_id
 * @property int|null $device_id
 * @property \Illuminate\Support\Carbon $started_at
 * @property \Illuminate\Support\Carbon $seen_at
 * @property \Illuminate\Support\Carbon|null $ended_at
 * @property CourierShiftEndReason|null $end_reason
 * @property int $missed_offers how many offers in a row ran out unanswered
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 */
class FleetShift extends Model
{
    use HasPublicUuid;

    protected $fillable = ['uuid', 'courier_id', 'device_id', 'started_at', 'seen_at', 'ended_at', 'end_reason', 'missed_offers'];

    protected function casts(): array
    {
        return [
            'courier_id' => 'integer',
            'device_id' => 'integer',
            'started_at' => 'datetime',
            'seen_at' => 'datetime',
            'ended_at' => 'datetime',
            'end_reason' => CourierShiftEndReason::class,
            'missed_offers' => 'integer',
        ];
    }

    public function isOpen(): bool
    {
        return $this->ended_at === null;
    }

    public function state(): CourierShiftState
    {
        return $this->isOpen() ? CourierShiftState::OPEN : CourierShiftState::ENDED;
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeOpen(Builder $query): void
    {
        $query->whereNull('ended_at');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function courier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'courier_id');
    }
}
