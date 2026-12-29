<?php

namespace Tests\Redis;

use App\Domain\Courier\Tracking\GeoDown;
use App\Domain\Courier\Tracking\GeoStore;
use App\Domain\Courier\Tracking\RedisGeo;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Redis;
use Tests\Support\GeoStoreRules;

/** Phase 7, K3-S5: RedisGeo on a real Redis: the rules every GeoStore keeps, and what only a Redis has (life times, being down). */
class CourierGeoRedisTest extends CourierRedisTestCase
{
    use GeoStoreRules;

    protected function geo(): GeoStore
    {
        return new RedisGeo();
    }

    public function test_everything_runs_out(): void
    {
        $now = time();
        $this->geo()->batch($this->claims(), $now, false, $this->point($now - 50), false);
        $this->geo()->wipe(6, 12);
        $this->geo()->press(60, 900);
        $redis = Redis::connection('geo');
        $this->assertEqualsWithDelta(130, $redis->ttl('courier:pos:5'), 2, '180 s after the point, not after the batch');
        $this->assertEqualsWithDelta(86400, $redis->ttl('courier:hb:5'), 2);
        $this->assertEqualsWithDelta(60, $redis->ttl('courier:over:12'), 2);
        $this->assertEqualsWithDelta(900, $redis->ttl('geo:pressure'), 2);
        $this->geo()->batch($this->claims(), $now, null, null, true);
        $this->assertEqualsWithDelta(180, $redis->ttl('courier:pos:5'), 2);
        // A phone that was slowed down: as long as its point may be shown, and a minute
        $this->geo()->batch($this->claims(), $now, null, null, true, 300);
        $this->assertEqualsWithDelta(720, $redis->ttl('courier:pos:5'), 2);
        $this->geo()->admit(10, 70);
        $this->assertEqualsWithDelta(60, $redis->ttl('courier:over:10'), 2);
        $this->geo()->listeningSince($now, 180);
        foreach ($redis->keys('*') as $key) {
            $this->assertGreaterThan(0, $redis->client()->rawCommand('ttl', $key), $key . ' would stay for ever');
        }
        $vitals = $this->geo()->vitals($now);
        $this->assertGreaterThan(0, $vitals['memory_used_bytes']);
        $this->assertSame(0, $vitals['evicted_keys']);
    }

    public function test_down_is_said_once_without_what_was_asked(): void
    {
        config(['database.redis.geo.port' => 1]);
        $this->freshRedis();
        $logged = [];
        Event::listen(MessageLogged::class, function (MessageLogged $e) use (&$logged) {
            $logged[] = $e->message . json_encode($e->context);
        });
        $now = time();
        foreach ([1, 2, 3] as $_) {
            try {
                $this->geo()->batch($this->claims(), $now, false, $this->point($now), false);
                $this->fail('it does not answer');
            } catch (GeoDown $e) {
                $this->assertNull($e->getPrevious());
                $this->assertStringNotContainsString('41.28', (string) $e);
            }
        }
        $this->assertCount(1, $logged);
        $this->assertStringNotContainsString('41.28', $logged[0]);
        $this->assertStringNotContainsString('courier:', $logged[0]);

        // Back: within the mark's seconds
        config(['database.redis.geo.port' => config('database.redis.default.port')]);
        $this->freshRedis();
        $this->travel(11)->seconds();
        $this->assertSame([], $this->geo()->read([5])->records);
    }

    /** A full Redis that may drop nothing, or a replica: refused is as good as no answer. */
    public function test_a_store_that_refuses_to_write_is_down(): void
    {
        $redis = Redis::connection('geo');
        $before = $redis->config('GET', 'maxmemory');
        try {
            $redis->config('SET', 'maxmemory', '1');
            $this->expectException(GeoDown::class);
            $this->geo()->batch($this->claims(), time(), null, null, false);
        } finally {
            $redis->config('SET', 'maxmemory', (string) ($before['maxmemory'] ?? 0));
        }
    }
}
