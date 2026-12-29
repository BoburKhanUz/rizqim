<?php

namespace Tests\Feature\Courier;

use App\Services\Admin\Monitoring\MonitoringStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Phase 7, K3-S5: what whoever runs the server sees of the positions' store and does with it (docs/OPERATIONS.md 49.6). */
class GeoOperationsTest extends TestCase
{
    use RefreshDatabase;
    use TrackingFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCourierApp();
    }

    public function test_monitoring_says_off_ok_and_fail(): void
    {
        $status = app(MonitoringStatus::class);
        $this->assertSame('off', $status->snapshot()['courier_geo']['status']);
        $this->assertSame(0, $this->geo->asked);
        $this->gps();
        $this->onShift();
        $this->freezeSecond();
        foreach (range(1, 10) as $_) {
            $this->locate($this->ingest(), [$this->at(41.28433)])->assertOk();
        }
        $this->travel(1)->minutes();
        $geo = $status->snapshot()['courier_geo'];
        $this->assertSame(['ok', 2.0, 30, false], [$geo['status'], $geo['batches_per_minute'], $geo['upload_seconds'], $geo['pressure']]);
        $this->assertStringNotContainsString('41.28', (string) json_encode($geo));
        $this->geo->down = true;
        $snapshot = $status->snapshot();
        $this->assertSame('fail', $snapshot['courier_geo']['status']);
        $this->assertNotSame('ok', $snapshot['status']);
    }

    public function test_the_pressure_is_put_on_and_runs_out_by_itself(): void
    {
        $this->gps();
        $this->onShift();
        $pace = fn () => $this->locate($this->ingest(), [])->assertOk()->json('data.upload_s');
        $this->artisan('courier:geo-pressure', ['pace' => '120', '--minutes' => 10])->assertSuccessful();
        $this->assertSame(120, $pace());
        $this->travel(601)->seconds();
        $this->assertSame(30, $pace());
        $this->artisan('courier:geo-pressure', ['pace' => '60'])->assertSuccessful();
        $this->artisan('courier:geo-pressure', ['pace' => 'off'])->assertSuccessful();
        $this->assertSame(30, $pace());
        foreach ([['pace' => '30'], ['pace' => '45'], ['pace' => 'x'], ['pace' => '60', '--minutes' => 0], ['pace' => '60', '--minutes' => 'x']] as $bad) {
            $this->artisan('courier:geo-pressure', $bad)->assertExitCode(2);
        }
        $this->artisan('courier:geo-status')->expectsOutputToContain('status: ok')->assertSuccessful();
        $this->geo->down = true;
        $this->artisan('courier:geo-pressure', ['pace' => '60'])->assertExitCode(1);
        $this->artisan('courier:geo-status')->assertExitCode(1);
    }

    /** Whatever is wrong with the positions, the application starts. */
    public function test_the_production_check_warns_and_never_refuses(): void
    {
        config(['app.env' => 'staging', 'app.debug' => false, 'telegram.allow_mock_auth' => false, 'services.telegram.webhook_secret' => 'valid_secret-1',
            'services.telegram.webapp_url' => 'https://staging.rizqim.example/', 'app.key' => 'base64:' . base64_encode(str_repeat('k', 32)),
            'database.redis.geo.host' => 'redis-geo', 'database.redis.default.host' => 'redis']);
        $quiet = fn () => $this->artisan('app:check-production')->doesntExpectOutputToContain('COURIER_INGEST_KEY')->doesntExpectOutputToContain('redis-geo')->assertSuccessful();
        $says = fn (string $what) => $this->artisan('app:check-production')->expectsOutputToContain($what)->assertSuccessful();
        $quiet();
        $this->gps();
        $quiet();
        $this->geo->down = true;
        $says('redis-geo javob bermayapti');
        $this->geo->down = false;
        config(['database.redis.geo.host' => 'redis']);
        $says('REDIS_GEO_HOST');
        config(['database.redis.geo.host' => 'redis-geo', 'courier.confirmation.code_key' => config('courier.gps.ingest_key')]);
        $says('COURIER_INGEST_KEY boshqa kalit');
        config(['courier.gps.ingest_key' => '']);
        $says("COURIER_INGEST_KEY yo'q");
    }
}
