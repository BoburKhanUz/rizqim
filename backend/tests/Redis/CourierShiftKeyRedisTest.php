<?php

namespace Tests\Redis;

use App\Domain\Courier\Enums\CourierShiftEndReason;
use App\Domain\Courier\Shifts\CourierShifts;
use App\Domain\Courier\Shifts\ShiftKey;
use App\Domain\Courier\Tracking\GeoStore;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;

/**
 * Phase 7, K3-S5 (docs/PHASE7_PLAN.md "Ruxsat kaliti va deploy"): the permission key of an open shift outlives a flush of the
 * cache: `cache:clear` and `optimize:clear` empty the whole cache database, and every phone would be told 401 and stop.
 */
class CourierShiftKeyRedisTest extends CourierRedisTestCase
{
    private function shiftKeys(): ShiftKey
    {
        return app(ShiftKey::class);
    }

    public function test_a_flush_of_the_cache_leaves_the_keys(): void
    {
        [$shift] = $this->tracked();
        Cache::put('something', 1, 600);
        Artisan::call('cache:clear');
        $this->assertNull(Cache::get('something'), 'the flush is a real one');
        $this->assertSame((int) $shift->device_id, $this->shiftKeys()->get((int) $shift->id)['device_id'] ?? null);
        // The queue's database: `optimize:clear` runs this very command, and nothing flushes that one
        $this->assertGreaterThan(23 * 3600, Cache::store('courier_keys')->getStore()->connection()->ttl(Cache::store('courier_keys')->getStore()->getPrefix() . ShiftKey::name((int) $shift->id)));
        $this->assertSame((int) config('database.redis.default.database'), (int) Cache::store('courier_keys')->getStore()->connection()->client()->getDbNum());
    }

    /** A shift that was open when the new version came: its key is where the old version wrote it. */
    public function test_a_key_of_the_version_before_is_read_moved_and_dropped(): void
    {
        [$shift, , $phone] = $this->tracked();
        $value = $this->shiftKeys()->get((int) $shift->id);
        Cache::store('courier_keys')->forget(ShiftKey::name((int) $shift->id));
        $this->assertNull($this->shiftKeys()->get((int) $shift->id));
        Cache::put(ShiftKey::name((int) $shift->id), $value, 86400);
        $this->assertSame($value, $this->shiftKeys()->get((int) $shift->id), 'no gap');

        // The next question of the phone moves it, a 304 too
        $etag = (string) $this->api($phone, 'GET', 'me')->assertOk()->headers->get('ETag');
        $this->assertNotNull(Cache::store('courier_keys')->get(ShiftKey::name((int) $shift->id)));
        Cache::store('courier_keys')->forget(ShiftKey::name((int) $shift->id));
        $this->api($phone, 'GET', 'me', [], ['If-None-Match' => $etag])->assertStatus(304);
        $this->assertNotNull(Cache::store('courier_keys')->get(ShiftKey::name((int) $shift->id)));

        // An end drops both: the old one would open the route again
        Cache::put(ShiftKey::name((int) $shift->id), $value, 86400);
        app(CourierShifts::class)->end($shift, CourierShiftEndReason::FORCED);
        $this->assertNull($this->shiftKeys()->get((int) $shift->id));
        $this->assertNull(Cache::get(ShiftKey::name((int) $shift->id)));
    }

    /** The shared Redis restarts with its data while a shift ends: the delete is lost, and the key would let the phone go on for a day. */
    public function test_a_key_that_outlived_its_shift_is_dropped_by_the_sweep(): void
    {
        [$shift, $token] = $this->tracked();
        $this->artisan('courier:signals-sweep')->assertSuccessful();
        $value = $this->shiftKeys()->get((int) $shift->id);
        $this->assertNotNull($value, 'an open shift keeps its key');
        app(CourierShifts::class)->end($shift, CourierShiftEndReason::FORCED);
        foreach ([Cache::store('courier_keys'), Cache::store()] as $place) {
            $place->put(ShiftKey::name((int) $shift->id), $value, 86400);
            // The mark of the end is gone after a minute
            app(GeoStore::class)->admit((int) $shift->id, (int) $shift->device_id);
            $this->artisan('courier:signals-sweep')->assertSuccessful();
            $this->assertNull($this->shiftKeys()->get((int) $shift->id));
            $this->app['auth']->forgetGuards();
            $at = now()->utc()->format('Y-m-d\TH:i:s.v\Z');
            $this->withToken($token)->postJson('/api/v1/courier/locations', ['sent_at' => $at, 'points' => [['t' => $at, 'lat' => 41.2995, 'lng' => 69.2401, 'acc' => 10]]])->assertStatus(401);
        }
    }
}
