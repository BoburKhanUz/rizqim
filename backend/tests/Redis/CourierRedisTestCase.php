<?php

namespace Tests\Redis;

use App\Domain\Courier\Models\CourierShift;
use App\Domain\Courier\Tracking\GeoStore;
use App\Domain\Courier\Tracking\Gps;
use App\Domain\Courier\Tracking\IngestToken;
use App\Domain\Courier\Tracking\RedisGeo;
use App\Features\Features;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Redis;
use Laravel\Pennant\Feature;
use Tests\Feature\Courier\CourierAppFixtures;

/**
 * Phase 7, K3-S5: the courier app on a real Redis. The positions' own Redis (`database.redis.geo`) is a third database of
 * the suite's server (REDIS_TEST_GEO_DB, 13 by default), flushed as the other two are.
 */
abstract class CourierRedisTestCase extends RedisTestCase
{
    use CourierAppFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $database = (int) env('REDIS_TEST_GEO_DB', 13);
        $this->assertNotContains($database, [(int) config('database.redis.default.database'), (int) config('database.redis.cache.database'), 0, 1], 'a database of its own');
        config(['database.redis.geo' => ['database' => $database, 'timeout' => 0.25, 'read_timeout' => 0.25, 'max_retries' => 0]
            + array_diff_key(config('database.redis.default'), ['url' => 1, 'guard' => 1])]);
        $this->freshRedis();
        Redis::connection('geo')->flushdb();
        $this->setUpCourierApp();
        $this->app->bind(GeoStore::class, RedisGeo::class);
        Cache::store('file')->forget('courier-geo-down');
    }

    protected function tearDown(): void
    {
        try {
            Cache::store('file')->forget('courier-geo-down');
            rescue(fn () => Redis::connection('geo')->flushdb(), report: false);
        } finally {
            parent::tearDown();
        }
    }

    /** The Redis manager copies its configuration when it is first asked */
    protected function freshRedis(): void
    {
        foreach (['redis', 'cache'] as $service) {
            $this->app->forgetInstance($service);
            \Illuminate\Support\Facades\Facade::clearResolvedInstance($service);
        }
    }

    protected function gps(): void
    {
        config(['courier.gps.enabled' => true, 'courier.gps.ingest_key' => str_repeat('k', Gps::MIN_KEY_LENGTH)]);
        Feature::for($this->store)->activate(Features::COURIER_GPS);
    }

    /** @return array{0: CourierShift, 1: string, 2: array<string, mixed>} an open shift of a tracked store, its token, the phone */
    protected function tracked(): array
    {
        $this->gps();
        $phone = $this->phone($this->courier);
        $this->startShift($phone, ['location_enabled' => true])->assertOk();
        $shift = $this->shiftOf($this->courier) ?? $this->fail('no shift');

        return [$shift, IngestToken::issue($shift)['token'], $phone];
    }
}
