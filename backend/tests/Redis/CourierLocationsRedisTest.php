<?php

namespace Tests\Redis;

use App\Domain\Courier\Tracking\GeoStore;
use App\Domain\Courier\Tracking\IngestToken;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;

/**
 * Phase 7, K3-S5 (docs/PHASE7_PLAN.md 7.5): POST /courier/locations on a real Redis, as the `geo` pool serves it: no
 * statement of PostgreSQL, not one write into the shared Redis, and nothing left when the shift ends.
 */
class CourierLocationsRedisTest extends CourierRedisTestCase
{
    public function test_a_batch_touches_redis_geo_alone(): void
    {
        [$shift, $token] = $this->tracked();
        $shared = $this->shared();
        DB::enableQueryLog();

        $this->send($token, 41.28433)->assertOk()->assertJsonPath('data.accepted', 1)->assertJsonPath('data.shift', 'open');

        $this->assertSame([], DB::getQueryLog(), 'the geo pool has no PostgreSQL');
        DB::disableQueryLog();
        $this->assertSame($shared, $this->shared(), 'the shared Redis is only read');
        $place = app(GeoStore::class)->read([(int) $this->courier->id])->of((int) $this->courier->id, (int) $shift->id)?->point;
        $this->assertSame(41.28433, $place?->lat);
    }

    public function test_the_end_of_the_shift_wipes_and_kills_the_token(): void
    {
        [$shift, $token, $phone] = $this->tracked();
        $this->send($token, 41.28433)->assertOk();
        $this->assertSame(1, (int) Redis::connection('geo')->exists('courier:pos:' . $this->courier->id));

        $this->api($phone, 'POST', 'shift/end')->assertOk();

        $this->assertSame(0, (int) Redis::connection('geo')->exists('courier:pos:' . $this->courier->id, 'courier:hb:' . $this->courier->id));
        $this->send($token, 41.28434)->assertStatus(401);
        // Signed by us and still in date: the shift's key alone opens the route
        $this->send(IngestToken::issue($shift)['token'], 41.28434)->assertStatus(401)->assertJsonPath('data.reason', 'ingest_invalid');
        $this->assertSame(0, (int) Redis::connection('geo')->exists('courier:pos:' . $this->courier->id, 'courier:hb:' . $this->courier->id));
    }

    private function send(string $token, float $latitude): \Illuminate\Testing\TestResponse
    {
        $this->app['auth']->forgetGuards();
        $now = now()->utc()->format('Y-m-d\TH:i:s.v\Z');

        return $this->withToken($token)->postJson('/api/v1/courier/locations', ['sent_at' => $now, 'points' => [['t' => $now, 'lat' => $latitude, 'lng' => 69.2, 'acc' => 10]]]);
    }

    /** @return array<string, string> every key of the two shared databases and what it holds */
    private function shared(): array
    {
        $all = [];
        foreach (['default', 'cache'] as $connection) {
            $client = Redis::connection($connection)->client();
            foreach ($client->rawCommand('keys', '*') as $key) {
                $all[$connection . ' ' . $key] = md5((string) $client->rawCommand('dump', $key));
            }
        }
        ksort($all);

        return $all;
    }
}
