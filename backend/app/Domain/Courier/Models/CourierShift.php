<?php

namespace App\Domain\Courier\Models;

use App\Domain\Courier\Enums\CourierShiftEndReason;
use App\Domain\Courier\Enums\CourierShiftState;
use App\Models\Branch;
use App\Models\Concerns\BelongsToStore;
use App\Models\Device;
use App\Models\RefreshToken;
use App\Models\User;
use App\Traits\HasPublicUuid;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Phase 7, K1 (5.1): a courier's shift. Open while `ended_at` is null; one open shift per courier (partial unique
 * index courier_shifts_open_unique). `needs_reassign`: the courier was blocked or signed out with a delivery on the
 * way, or signed out by nobody of the store with one accepted; the shift ends (signed_out) once those are resolved.
 * `over_hours_at`: found open past its most hours with an order not finished; it ends (max) with the last of them. Under row-level
 * security (TenantRls::TABLES).
 *
 * @property int $id
 * @property string $uuid
 * @property int $store_id
 * @property int|null $branch_id
 * @property int $courier_id
 * @property int|null $device_id
 * @property \Illuminate\Support\Carbon $started_at
 * @property \Illuminate\Support\Carbon|null $ended_at
 * @property CourierShiftEndReason|null $end_reason
 * @property bool $needs_reassign
 * @property \Illuminate\Support\Carbon|null $over_hours_at
 * @property int $deliveries_count
 * @property string $cash_collected
 * @property string $earnings
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 */
class CourierShift extends Model
{
    use BelongsToStore;
    use HasPublicUuid;

    protected $fillable = [
        'uuid', 'store_id', 'branch_id', 'courier_id', 'device_id', 'started_at', 'ended_at', 'end_reason', 'needs_reassign', 'over_hours_at',
        'deliveries_count', 'cash_collected', 'earnings', 'created_at', 'updated_at',
    ];

    protected function casts(): array
    {
        return [
            'store_id' => 'integer',
            'branch_id' => 'integer',
            'courier_id' => 'integer',
            'device_id' => 'integer',
            'started_at' => 'datetime',
            'ended_at' => 'datetime',
            'end_reason' => CourierShiftEndReason::class,
            'needs_reassign' => 'boolean',
            'over_hours_at' => 'datetime',
            'deliveries_count' => 'integer',
            'cash_collected' => 'decimal:2',
            'earnings' => 'decimal:2',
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
     * Open, and the system may give its courier an order: a phone that works, and a shift within its hours.
     *
     * @param  Builder<self>  $query
     */
    public function scopeTakesOrders(Builder $query): void
    {
        $query->whereNull('courier_shifts.ended_at')->where('courier_shifts.needs_reassign', false)->whereNull('courier_shifts.over_hours_at');
    }

    /**
     * The courier is signed in on the shift's phone no more: no refresh token that can still be used, no access token that
     * still opens anything. A refresh spends one pair and adds the next in one commit: a phone that renews its session, or
     * repeats a renewal whose answer was lost, is never seen here.
     *
     * @param  Builder<self>  $query
     */
    public function scopeSignedOut(Builder $query): void
    {
        $query->whereNotNull('device_id')
            ->whereNotExists(RefreshToken::query()->toBase()->selectRaw('1')
                ->whereColumn('refresh_tokens.user_id', 'courier_shifts.courier_id')->whereColumn('refresh_tokens.device_id', 'courier_shifts.device_id')
                ->whereNull('refresh_tokens.used_at')->whereNull('refresh_tokens.revoked_at')->where('refresh_tokens.expires_at', '>', now()))
            ->whereNotExists(PersonalAccessToken::query()->toBase()->selectRaw('1')
                ->where('personal_access_tokens.tokenable_type', (new User)->getMorphClass())
                ->whereColumn('personal_access_tokens.tokenable_id', 'courier_shifts.courier_id')->whereColumn('personal_access_tokens.device_id', 'courier_shifts.device_id')
                ->where(fn ($live) => $live->whereNull('personal_access_tokens.expires_at')->orWhere('personal_access_tokens.expires_at', '>', now())));
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function courier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'courier_id');
    }

    /**
     * @return BelongsTo<Branch, $this>
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /**
     * @return BelongsTo<Device, $this>
     */
    public function device(): BelongsTo
    {
        return $this->belongsTo(Device::class);
    }
}
