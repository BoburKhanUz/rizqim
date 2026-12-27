<?php

namespace App\Services\Geo;

/**
 * Provider-independent geocoding result: a human readable address and where it is.
 */
final readonly class GeocodedPlace
{
    public function __construct(
        public string $address,
        public float $lat,
        public float $lng,
        // The administrative names the provider gives for the point, null when it names none. The Mini App matches them
        // against GET /locations, so an address is only tagged with a district its pin is really in.
        public ?string $district = null,
        public ?string $region = null,
    ) {}

    /**
     * @param  array<string, mixed>  $data  as produced by toArray()
     */
    public static function fromArray(array $data): ?self
    {
        if (!is_string($data['address'] ?? null) || !is_numeric($data['lat'] ?? null) || !is_numeric($data['lng'] ?? null)) {
            return null;
        }

        return new self(
            $data['address'],
            (float) $data['lat'],
            (float) $data['lng'],
            is_string($data['district'] ?? null) ? $data['district'] : null,
            is_string($data['region'] ?? null) ? $data['region'] : null,
        );
    }

    /**
     * @return array{address: string, lat: float, lng: float, district: string|null, region: string|null}
     */
    public function toArray(): array
    {
        return ['address' => $this->address, 'lat' => $this->lat, 'lng' => $this->lng, 'district' => $this->district, 'region' => $this->region];
    }
}
