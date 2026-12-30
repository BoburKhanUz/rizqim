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

    /**
     * Whether some place is in both: looked for at 32 × 32 points of where they may meet. Neighbours with one border, or over each
     * other by a hair's breadth, do not count. The points keep off round numbers, which borders are drawn on.
     */
    public function overlaps(self $other): bool
    {
        [$a, $b] = [$this->box(), $other->box()];
        [$south, $north] = [max($a['min_lat'], $b['min_lat']), min($a['max_lat'], $b['max_lat'])];
        [$west, $east] = [max($a['min_lng'], $b['min_lng']), min($a['max_lng'], $b['max_lng'])];
        if ($south >= $north || $west >= $east) {
            return false;
        }
        for ($row = 0; $row < 32; $row++) {
            for ($column = 0; $column < 32; $column++) {
                [$lat, $lng] = [$south + ($north - $south) * ($row + M_SQRT1_2) / 33, $west + ($east - $west) * ($column + M_1_PI) / 33];
                if ($this->covers($lat, $lng) && $other->covers($lat, $lng)) {
                    return true;
                }
            }
        }

        return false;
    }

    /** @return array{min_lat: float, max_lat: float, min_lng: float, max_lng: float} */
    private function box(): array
    {
        if ($this->geometry !== null) {
            return Geometry::boundingBox($this->geometry);
        }
        $lat = (int) $this->radius_m / 111195;
        $lng = $lat / cos(deg2rad((float) $this->center_lat));

        return ['min_lat' => $this->center_lat - $lat, 'max_lat' => $this->center_lat + $lat, 'min_lng' => $this->center_lng - $lng, 'max_lng' => $this->center_lng + $lng];
    }
}
