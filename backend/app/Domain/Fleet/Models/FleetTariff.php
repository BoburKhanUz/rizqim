<?php

namespace App\Domain\Fleet\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;

/**
 * The prices of a zone of RIZQIM's couriers, counted by the same App\Domain\Delivery\DistanceFee as a branch's own. A row is
 * never changed (a trigger refuses it): every save is a new `version`, the last one is in force (App\Domain\Fleet\FleetZones).
 * An order keeps the numbers it was priced with, the courier's share too (`orders.delivery_fee_breakdown`).
 *
 * @property int $id
 * @property int $zone_id
 * @property int $version
 * @property numeric-string $base_fee
 * @property numeric-string $included_km
 * @property numeric-string $per_km_fee
 * @property numeric-string $max_fee
 * @property numeric-string $busy_factor how much dearer a busy hour is
 * @property list<array{from: string, to: string}>|null $busy_hours when that is, in Tashkent; one that ends before it begins goes over midnight
 * @property numeric-string $courier_share percent of the fee
 */
class FleetTariff extends Model
{
    public const UPDATED_AT = null;

    /** The clock the busy hours are written by */
    public const TIMEZONE = 'Asia/Tashkent';

    /** Percent of the fee, where the owner says nothing else (their decision of 30.12.2026) */
    public const COURIER_SHARE = '85';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'zone_id' => 'integer',
            'version' => 'integer',
            'base_fee' => 'decimal:2',
            'included_km' => 'decimal:1',
            'per_km_fee' => 'decimal:2',
            'max_fee' => 'decimal:2',
            'busy_factor' => 'decimal:2',
            'busy_hours' => 'array',
            'courier_share' => 'decimal:2',
            'created_at' => 'datetime',
        ];
    }

    /** The factor of that moment, for DistanceFee: "1" outside the busy hours. */
    public function factorAt(CarbonInterface $at): string
    {
        $time = $at->toImmutable()->setTimezone(self::TIMEZONE)->format('H:i');
        foreach ($this->busy_hours ?? [] as ['from' => $from, 'to' => $to]) {
            if ($from < $to ? $time >= $from && $time < $to : $time >= $from || $time < $to) {
                return $this->busy_factor;
            }
        }

        return '1';
    }

    /**
     * What a save is compared and audited by.
     *
     * @return array{base_fee: string, included_km: string, per_km_fee: string, max_fee: string, busy_factor: string, busy_hours: list<array{from: string, to: string}>, courier_share: string}
     */
    public function numbers(): array
    {
        return [
            'base_fee' => $this->base_fee,
            'included_km' => $this->included_km,
            'per_km_fee' => $this->per_km_fee,
            'max_fee' => $this->max_fee,
            'busy_factor' => $this->busy_factor,
            // jsonb keeps the keys in an order of its own
            'busy_hours' => array_map(fn (array $hours) => ['from' => $hours['from'], 'to' => $hours['to']], $this->busy_hours ?? []),
            'courier_share' => $this->courier_share,
        ];
    }
}
