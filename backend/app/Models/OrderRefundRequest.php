<?php

namespace App\Models;

use App\Models\Concerns\BelongsToStore;
use App\Support\Money;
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
 * @property string|null $fault FAULT_COURIER, or null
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

    /** A RIZQIM courier's fault: RIZQIM bears the whole of it, the store nothing (App\Domain\Fleet\FleetCarriage) */
    public const FAULT_COURIER = 'courier';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'execution' => 'array',
            'decided_at' => 'datetime',
        ];
    }

    public function isCourierFault(): bool
    {
        return $this->fault === self::FAULT_COURIER;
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
     * Every request of the same order, this one included.
     *
     * @return \Illuminate\Database\Eloquent\Relations\HasMany<self, $this>
     */
    public function orderRequests(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(self::class, 'order_id', 'order_id');
    }

    /**
     * Whether the money is surely for the food alone while the order has a delivery fee: a `goods` request that, with
     * what was given back before it and not for the fee, stays within the food (one for everything takes the fee with it).
     */
    public function isFoodOnly(): bool
    {
        if ($this->kind !== self::KIND_GOODS || !$this->order) {
            return false;
        }
        $fee = \App\Services\Finance\Billing\CommissionPolicy::feeOf($this->order);
        $food = $this->orderRequests->filter(fn (self $request) => $request->id < $this->id && $request->status === self::APPROVED && $request->kind !== self::KIND_DELIVERY_FEE)
            ->reduce(fn (Money $sum, self $request) => $sum->plus($request->amount), Money::of($this->amount));

        return $fee->isPositive() && $food->isLessThanOrEqualTo(Money::of($this->order->total_price)->minus($fee));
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
