<?php

namespace App\Models;

use App\Models\Concerns\BelongsToStore;
use App\Support\Money;
use Illuminate\Database\Eloquent\Model;

/**
 * A branch's delivery prices by the kilometre (App\Domain\Delivery\DistanceFee). A row is never changed (a trigger refuses
 * it): every save is a new `version`, and the last one is in force (App\Domain\Delivery\DistanceTariffs). An order keeps
 * the numbers it was priced with (`orders.delivery_fee_breakdown`).
 *
 * Cast attributes, declared because Larastan does not read casts from the casts() method:
 *
 * @property int $version
 * @property numeric-string $base_fee
 * @property numeric-string $included_km
 * @property numeric-string $per_km_fee
 * @property numeric-string $max_fee the most a delivery costs; how far the branch delivers is its radius_km
 * @property numeric-string|null $free_delivery_from null: never free
 * @property \Illuminate\Support\Carbon $created_at
 */
class BranchDeliveryTariff extends Model
{
    use BelongsToStore;

    public const UPDATED_AT = null;

    public const INCLUDED_KM_MAX = 100;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'base_fee' => 'decimal:2',
            'included_km' => 'decimal:1',
            'per_km_fee' => 'decimal:2',
            'max_fee' => 'decimal:2',
            'free_delivery_from' => 'decimal:2',
            'created_at' => 'datetime',
        ];
    }

    /**
     * What the owner sets, and what a save is compared and audited by.
     *
     * @return array{base_fee: string, included_km: string, per_km_fee: string, max_fee: string, free_delivery_from: string|null}
     */
    public function numbers(): array
    {
        return [
            'base_fee' => $this->base_fee,
            'included_km' => $this->included_km,
            'per_km_fee' => $this->per_km_fee,
            'max_fee' => $this->max_fee,
            'free_delivery_from' => $this->free_delivery_from,
        ];
    }

    /** Whether an order of this subtotal rides free (as DeliveryZone::isFreeFor). */
    public function isFreeFor(Money $subtotal): bool
    {
        return $this->free_delivery_from !== null && $subtotal->isGreaterThanOrEqualTo($this->free_delivery_from);
    }
}
