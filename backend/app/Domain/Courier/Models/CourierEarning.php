<?php

namespace App\Domain\Courier\Models;

use App\Domain\Courier\Enums\CourierEarningKind;
use App\Models\Concerns\BelongsToStore;
use App\Models\User;
use App\Traits\HasPublicUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Phase 7, K2 (docs/PHASE7_PLAN.md 5.5): what a courier earned, one `delivery` row per delivery at most. `rule`: the pay
 * rule it was worked out by (codes and figures only). `business_date`: Asia/Tashkent. Under row-level security
 * (TenantRls::TABLES).
 *
 * @property int $id
 * @property string $uuid
 * @property int $store_id
 * @property int|null $branch_id
 * @property int $courier_id
 * @property int|null $courier_shift_id
 * @property CourierEarningKind $kind
 * @property string $amount
 * @property int|null $delivery_id
 * @property array<string, mixed> $rule
 * @property \Illuminate\Support\Carbon $business_date
 * @property \Illuminate\Support\Carbon $created_at
 * @property \Illuminate\Support\Carbon|null $paid_at  when the store said it had paid it (StoreEarnings); null: not paid, or kept from the cash
 * @property int|null $paid_by
 */
class CourierEarning extends Model
{
    use BelongsToStore;
    use HasPublicUuid;

    public const UPDATED_AT = null;

    protected $fillable = [
        'uuid', 'store_id', 'branch_id', 'courier_id', 'courier_shift_id', 'kind', 'amount', 'delivery_id', 'rule', 'business_date', 'created_at', 'paid_at', 'paid_by',
    ];

    protected $attributes = ['rule' => '{}'];

    protected function casts(): array
    {
        return [
            'store_id' => 'integer',
            'branch_id' => 'integer',
            'courier_id' => 'integer',
            'courier_shift_id' => 'integer',
            'kind' => CourierEarningKind::class,
            'amount' => 'decimal:2',
            'delivery_id' => 'integer',
            'rule' => 'array',
            'business_date' => 'date:Y-m-d',
            'paid_at' => 'datetime',
            'paid_by' => 'integer',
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
     * @return BelongsTo<Delivery, $this>
     */
    public function delivery(): BelongsTo
    {
        return $this->belongsTo(Delivery::class);
    }
}
