<?php

namespace App\Domain\Courier\Models;

use App\Domain\Courier\Enums\HandoverDirection;
use App\Domain\Courier\Enums\HandoverSource;
use App\Models\Concerns\BelongsToStore;
use App\Models\User;
use App\Traits\HasPublicUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Phase 7, K2 (docs/PHASE7_K2_PLAN.md 2.1): cash that changed hands between a courier and the store, counted once per
 * `request_key` (the Idempotency-Key of the till or the Mini App, the id of the Telegram button), with one entry of the
 * account each; at a till with one movement of the shift's drawer too, written before it. Append only as the entries are
 * (nothing but `note` can be taken out). Under row-level security (TenantRls::TABLES).
 *
 * @property int $id
 * @property string $uuid
 * @property int $store_id
 * @property int|null $branch_id
 * @property int $courier_id
 * @property HandoverDirection $direction
 * @property string $balance_before
 * @property string $counted_amount
 * @property HandoverSource $source
 * @property int $received_by
 * @property int|null $shift_id
 * @property int|null $cash_movement_id
 * @property string $request_key
 * @property string|null $note
 * @property \Illuminate\Support\Carbon $created_at
 */
class CourierCashHandover extends Model
{
    use BelongsToStore;
    use HasPublicUuid;

    public const UPDATED_AT = null;

    protected $fillable = [
        'uuid', 'store_id', 'branch_id', 'courier_id', 'direction', 'balance_before', 'counted_amount', 'source', 'received_by', 'shift_id',
        'cash_movement_id', 'request_key', 'note', 'created_at',
    ];

    protected function casts(): array
    {
        return [
            'store_id' => 'integer',
            'branch_id' => 'integer',
            'courier_id' => 'integer',
            'direction' => HandoverDirection::class,
            'balance_before' => 'decimal:2',
            'counted_amount' => 'decimal:2',
            'source' => HandoverSource::class,
            'received_by' => 'integer',
            'shift_id' => 'integer',
            'cash_movement_id' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function courier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'courier_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }
}
