<?php

namespace App\Domain\Fleet\Models;

use App\Domain\Delivery\Geometry;
use Illuminate\Database\Eloquent\Model;

/**
 * Where RIZQIM's couriers work: a circle (`center_*`, `radius_m`) or a polygon (`geometry`). Written by
 * App\Domain\Fleet\FleetZones only, which opens no zone without a tariff.
 *
 * @property int $id
 * @property string $name
 * @property float|null $center_lat
 * @property float|null $center_lng
 * @property int|null $radius_m
 * @property array{type: string, coordinates: list<mixed>}|null $geometry GeoJSON, [lng, lat]
 * @property bool $is_open
 * @property int|null $created_by
 */
class FleetZone extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'center_lat' => 'float',
            'center_lng' => 'float',
            'radius_m' => 'integer',
            'geometry' => 'array',
            'is_open' => 'boolean',
        ];
    }

    public function covers(float $lat, float $lng): bool
    {
        if ($this->geometry !== null) {
            return Geometry::contains($this->geometry, $lat, $lng);
        }

        return $this->center_lat !== null && $this->center_lng !== null
            && Geometry::haversineKm($lat, $lng, $this->center_lat, $this->center_lng) * 1000 <= (int) $this->radius_m;
    }
}
