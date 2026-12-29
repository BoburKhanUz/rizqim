<?php

namespace Tests\Feature\Courier;

use App\Domain\Courier\Models\CourierShift;
use App\Domain\Courier\Tracking\GeoPoint;
use App\Domain\Courier\Tracking\GeoRecord;
use App\Domain\Courier\Tracking\Gps;
use App\Domain\Courier\Tracking\IngestToken;
use App\Features\Features;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use Laravel\Pennant\Feature;

/** Phase 7, K3-S5: a tracked store and a phone that says where it is. */
trait TrackingFixtures
{
    use CourierAppFixtures;

    protected function gps(bool $server = true, bool $store = true): void
    {
        config(['courier.gps.enabled' => $server, 'courier.gps.ingest_key' => str_repeat('k', Gps::MIN_KEY_LENGTH)]);
        $store ? Feature::for($this->store)->activate(Features::COURIER_GPS) : Feature::for($this->store)->deactivate(Features::COURIER_GPS);
    }

    /** @return array{device: \App\Models\Device, token: string, user: User} the phone of a courier on shift who lets it track */
    protected function onShift(?User $courier = null, ?bool $located = true): array
    {
        $phone = $this->phone($courier ?? $this->courier);
        $this->startShift($phone, $located === null ? [] : ['location_enabled' => $located])->assertOk();

        return $phone;
    }

    protected function ingest(?User $courier = null): string
    {
        return IngestToken::issue($this->shiftOf($courier ?? $this->courier) ?? $this->fail('no shift'))['token'];
    }

    /** One point of the phone, $ago seconds before now by the server's clock. @return array<string, mixed> */
    protected function at(float $lat, float $lng = 69.2, int $ago = 0, array $more = []): array
    {
        return $more + ['t' => $this->stamp(now()->subSeconds($ago)), 'lat' => $lat, 'lng' => $lng, 'acc' => 10];
    }

    protected function stamp(Carbon|\Carbon\CarbonImmutable $at): string
    {
        return $at->copy()->utc()->format('Y-m-d\TH:i:s.v\Z');
    }

    /** @param list<array<string, mixed>> $points */
    protected function locate(string $token, array $points, array $more = []): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($token)->postJson('/api/v1/courier/locations', $more + ['points' => $points, 'sent_at' => $this->stamp(now())]);
    }

    protected function record(?User $courier = null): ?GeoRecord
    {
        $shift = $this->shiftOf($courier ?? $this->courier);

        return $shift instanceof CourierShift ? $this->geo->read([(int) $shift->courier_id])->of((int) $shift->courier_id, (int) $shift->id) : null;
    }

    protected function point(?User $courier = null): ?GeoPoint
    {
        return $this->record($courier)?->point;
    }
}
