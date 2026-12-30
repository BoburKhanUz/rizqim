<?php

namespace App\Models;

use App\Models\Concerns\BelongsToStore;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * P4-14: a request to give money back for a marketplace order, made in the Boshqaruv markazi and approved (or
 * rejected) by another team member (App\Services\Admin\Orders\RefundRequestService).
 *
 * @property numeric-string $amount
 * @property string $status pending | approved | rejected
 * @property string|null $kind goods | delivery_fee; null: a share of the whole order (requests made before the kind
 *                             existed, and those of an order that was not delivered)
 * @property array<string, mixed>|null $execution
 * @property \Illuminate\Support\Carbon|null $decided_at
 */
class OrderRefundRequest extends Model
{
    use BelongsToStore;
    use \App\Traits\HasPublicUuid;

    public const PENDING = 'pending';

    public const APPROVED = 'approved';

    public const REJECTED = 'rejected';

    /** For the food (everything but the delivery fee); of the whole of what is left: the fee with it */
    public const KIND_GOODS = 'goods';

    /** For the delivery fee alone: RIZQIM's commission is not taken from it, so none of it goes back */
    public const KIND_DELIVERY_FEE = 'delivery_fee';

    public const KINDS = [self::KIND_GOODS, self::KIND_DELIVERY_FEE];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'execution' => 'array',
            'decided_at' => 'datetime',
        ];
    }

    public function isPending(): bool
    {
        return $this->status === self::PENDING;
    }

    /**
     * @return BelongsTo<Order, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /**
     * @return BelongsTo<Store, $this>
     */
    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }
}
