<?php

namespace App\Domain\Courier\Models;

use App\Domain\Courier\Enums\DeclineReason;
use App\Models\Concerns\BelongsToStore;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Phase 7, K1 (5.2): a courier declined this delivery (once per courier and delivery: the order is never offered to
 * them again). Pruned after 180 days. Under row-level security (TenantRls::TABLES).
 *
 * @property int $id
 * @property int $store_id
 * @property int $delivery_id
 * @property int $courier_id
 * @property DeclineReason $reason
 * @property string|null $note
 * @property int $count
 * @property \Illuminate\Support\Carbon $created_at the first decline
 * @property \Illuminate\Support\Carbon $declined_at the last one (the 180-day prune reads it)
 */
class DeliveryDecline extends Model
{
    use BelongsToStore;

    public const UPDATED_AT = null;

    protected $fillable = ['store_id', 'delivery_id', 'courier_id', 'reason', 'note', 'count', 'created_at', 'declined_at'];

    protected function casts(): array
    {
        return [
            'store_id' => 'integer',
            'delivery_id' => 'integer',
            'courier_id' => 'integer',
            'reason' => DeclineReason::class,
            'count' => 'integer',
            'created_at' => 'datetime',
            'declined_at' => 'datetime',
        ];
    }

    /**
     * The one way a decline is written: one row per courier and delivery, the last reason, note and time, and how
     * many times (a courier assigned again by hand may decline again; an offer left to expire is NO_ANSWER). Call it
     * under the order's row lock (OrderStatusService::locked), as every write of a delivery.
     */
    public static function record(Delivery $delivery, int $courierId, DeclineReason $reason, ?string $note = null): self
    {
        $row = self::query()->firstOrNew(['delivery_id' => $delivery->id, 'courier_id' => $courierId], ['store_id' => $delivery->store_id]);
        $row->fill(['reason' => $reason, 'note' => $note, 'count' => $row->exists ? $row->count + 1 : 1, 'declined_at' => now()])->save();

        return $row;
    }

    /**
     * @return BelongsTo<Delivery, $this>
     */
    public function delivery(): BelongsTo
    {
        return $this->belongsTo(Delivery::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function courier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'courier_id');
    }
}
