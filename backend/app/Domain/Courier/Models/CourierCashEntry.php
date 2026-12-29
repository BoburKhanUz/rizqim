<?php

namespace App\Domain\Courier\Models;

use App\Domain\Courier\Enums\CashEntryType;
use App\Models\Concerns\BelongsToStore;
use App\Models\Order;
use App\Models\User;
use App\Traits\HasPublicUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Phase 7, K2 (docs/PHASE7_K2_PLAN.md 2.1): one line of a courier's cash account, numbered without a gap in its account
 * (`seq`). Append only: the database refuses every DELETE and every UPDATE but one that empties `note` (an account
 * erasure). A mistake is put right with another line. Under row-level security (TenantRls::TABLES).
 *
 * @property int $id
 * @property string $uuid
 * @property int $store_id
 * @property int|null $branch_id
 * @property int $courier_id
 * @property int $seq
 * @property CashEntryType $type
 * @property string $amount above zero: the courier owes more
 * @property string $balance_before
 * @property string $balance_after
 * @property int|null $order_id
 * @property int|null $delivery_id
 * @property int|null $handover_id
 * @property int|null $issue_id
 * @property int|null $performed_by
 * @property int|null $food_no which food of the order (Delivery::$food_no)
 * @property int|null $reverses_id the line this one takes back (CashLines)
 * @property string|null $note
 * @property \Illuminate\Support\Carbon $created_at
 */
class CourierCashEntry extends Model
{
    use BelongsToStore;
    use HasPublicUuid;

    public const UPDATED_AT = null;

    protected $fillable = [
        'uuid', 'store_id', 'branch_id', 'courier_id', 'seq', 'type', 'amount', 'balance_before', 'balance_after', 'order_id', 'delivery_id',
        'handover_id', 'issue_id', 'performed_by', 'food_no', 'reverses_id', 'note', 'created_at',
    ];

    protected function casts(): array
    {
        return [
            'store_id' => 'integer',
            'branch_id' => 'integer',
            'courier_id' => 'integer',
            'seq' => 'integer',
            'type' => CashEntryType::class,
            'amount' => 'decimal:2',
            'balance_before' => 'decimal:2',
            'balance_after' => 'decimal:2',
            'order_id' => 'integer',
            'delivery_id' => 'integer',
            'handover_id' => 'integer',
            'issue_id' => 'integer',
            'performed_by' => 'integer',
            'food_no' => 'integer',
            'reverses_id' => 'integer',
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
     * @return BelongsTo<Order, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /**
     * @return BelongsTo<Delivery, $this>
     */
    public function delivery(): BelongsTo
    {
        return $this->belongsTo(Delivery::class);
    }

    /**
     * @return BelongsTo<CourierCashHandover, $this>
     */
    public function handover(): BelongsTo
    {
        return $this->belongsTo(CourierCashHandover::class, 'handover_id');
    }
}
