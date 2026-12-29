<?php

namespace Tests\Feature\Courier;

use App\Domain\Courier\Enums\IngestShift;
use App\Domain\Courier\Enums\TrackingState;
use App\Domain\Courier\Http\NotImplemented;
use App\Domain\Courier\Models\CourierSettings;
use App\Domain\Courier\Models\CourierShift;
use App\Domain\Courier\Shifts\ShiftKey;
use App\Domain\Courier\Tracking\Gps;
use App\Domain\Courier\Tracking\IngestToken;
use App\Enums\OrderStatus;
use App\Features\Features;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Laravel\Pennant\Feature;
use Tests\Support\CourierContract;
use Tests\TestCase;

/**
 * Phase 7, K3-S0 (docs/PHASE7_PLAN.md "K3-S0 da aniqlangan"): the frozen contract of where the couriers are: the two new
 * routes with their guards (POST /courier/locations with its ingest token, GET /orders/{uuid}/tracking), the switch, the
 * numbers and the fixtures. With tracking off nothing of waves K1 and K2 changes. K3-S5 builds both and empties NOT_BUILT.
 */
class TrackingContractTest extends TestCase
{
    use CourierAppFixtures;
    use RefreshDatabase;

    /** The routes that still answer 501 behind their guards. The document names a 501 for these alone */
    public const NOT_BUILT = [];

    private const LOCATIONS = '/api/v1/courier/locations';

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCourierApp();
    }

    private function gps(bool $server = true, bool $store = true): void
    {
        config(['courier.gps.enabled' => $server, 'courier.gps.ingest_key' => str_repeat('k', Gps::MIN_KEY_LENGTH)]);
        $store ? Feature::for($this->store)->activate(Features::COURIER_GPS) : Feature::for($this->store)->deactivate(Features::COURIER_GPS);
    }

    /** An open shift with tracking on, and its token. @return array{0: CourierShift, 1: string} */
    private function tracked(): array
    {
        $this->gps();
        $this->startShift($this->phone($this->courier))->assertOk();
        $shift = $this->shiftOf($this->courier) ?? $this->fail('no shift');

        return [$shift, IngestToken::issue($shift)['token']];
    }

    /** @param array<string, mixed>|string $body  an array is sent as JSON, a string as it is */
    private function send(?string $token, array|string $body, array $headers = []): TestResponse
    {
        $this->app['auth']->forgetGuards();
        $server = ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'] + $headers;
        if ($token !== null) {
            $server['HTTP_AUTHORIZATION'] = "Bearer {$token}";
        }

        return $this->call('POST', self::LOCATIONS, [], [], [], $server, is_string($body) ? $body : (string) json_encode($body));
    }

    /** @return array<string, mixed> */
    private function batch(): array
    {
        return CourierContract::fixture('courier.locations')['request']['body'];
    }

    private function assertNotBuilt(TestResponse $answer, string $route): void
    {
        if (in_array($route, self::NOT_BUILT, true)) {
            $this->assertSame(501, $answer->status(), (string) $answer->getContent());
            $this->assertSame(NotImplemented::REASON, $answer->json('data.reason'));
        } else {
            $this->assertLessThan(500, $answer->status(), (string) $answer->getContent());
        }
    }

    public function test_the_two_routes_have_exactly_their_guards(): void
    {
        $found = [];
        foreach (Route::getRoutes() as $route) {
            if (in_array($route->uri(), ['api/v1/courier/locations', 'api/v1/orders/{uuid}/tracking'], true)) {
                $found[$route->methods()[0] . ' ' . substr($route->uri(), 7)] = $route;
            }
        }
        $this->assertSame(['api', 'courier.envelope', 'courier.ingest', 'courier.locations-body'], $found['POST courier/locations']->gatherMiddleware(),
            'no session, tenant, flag or throttle: each of them reads PostgreSQL or writes the shared Redis');
        $tracking = $found['GET orders/{uuid}/tracking'];
        $this->assertContains('auth:sanctum', $tracking->gatherMiddleware());
        $this->assertContains('throttle:order-tracking', $tracking->gatherMiddleware());
        $this->assertNotContains('tenant', $tracking->gatherMiddleware());
        $this->assertArrayHasKey('uuid', $tracking->wheres);
        $this->assertCount(2, $found);
    }

    public function test_only_the_token_of_an_open_shift_opens_the_positions(): void
    {
        [$shift, $token] = $this->tracked();
        $this->assertNotBuilt($this->send($token, $this->batch()), 'POST courier/locations');

        $parts = explode('.', $token);
        $changed = fn (int $i, string $value) => implode('.', array_replace($parts, [$i => $value]));
        $session = $this->phone($this->courier)['token'];
        $bad = [
            'none' => null, 'a session' => $session, 'garbage' => 'v1.x', 'empty signature' => $changed(6, ''),
            'another shift' => $changed(1, '999'), 'another courier' => $changed(2, '999'), 'another store' => $changed(3, '999'),
            'another phone' => $changed(4, '999'), 'a longer life' => $changed(5, (string) ((int) $parts[5] + 1)), 'a tail' => $token . 'x', 'a new line' => $token . "\n",
        ];
        $refusal = CourierContract::response('courier.locations.401.ingest_invalid');
        foreach ($bad as $name => $value) {
            // Before the body is looked at: a malformed one is the same 401
            $this->assertSame($refusal, $this->send($value, $name === 'garbage' ? '{' : $this->batch())->assertStatus(401)->json(), $name);
        }

        // Signed by us, but the shift is another phone's now
        $key = app(ShiftKey::class);
        $moved = (clone $shift)->forceFill(['device_id' => $shift->device_id + 1]);
        $key->put($moved);
        $this->send($token, $this->batch())->assertStatus(401);
        $key->put($shift);
        $this->assertNotSame(401, $this->send($token, $this->batch())->status());

        // Another key (rotated), the server's switch, a key too short to be one
        foreach ([['courier.gps.ingest_key' => str_repeat('z', 32)], ['courier.gps.enabled' => false], ['courier.gps.ingest_key' => 'short'], ['courier.gps.ingest_key' => null]] as $config) {
            $before = config('courier.gps');
            config($config);
            $this->assertSame($refusal, $this->send($token, $this->batch())->assertStatus(401)->json(), (string) json_encode(array_keys($config)));
            config(['courier.gps' => $before]);
        }

        // The end of the shift ends it at once, long before the token's own time
        $this->api($this->phoneOf($shift), 'POST', 'shift/end')->assertOk();
        $this->send($token, $this->batch())->assertStatus(401);
    }

    public function test_the_token_dies_with_its_time(): void
    {
        [$shift, $token] = $this->tracked();
        $claims = IngestToken::read($token) ?? $this->fail('not read');
        $this->assertSame([(int) $shift->id, (int) $shift->courier_id, (int) $shift->store_id, (int) $shift->device_id],
            [$claims->shiftId, $claims->courierId, $claims->storeId, $claims->deviceId]);
        $this->assertSame(now()->addHours(24)->getTimestamp(), $claims->expiresAt);
        $this->travel(24 * 3600 + 1)->seconds();
        $this->assertNull(IngestToken::read($token));
    }

    public function test_the_positions_open_no_database_connection(): void
    {
        [, $token] = $this->tracked();
        $queries = [];
        DB::listen(function ($query) use (&$queries) {
            $queries[] = $query->sql;
        });
        $this->send($token, $this->batch());
        $this->send($token, ['points' => 'x']);
        $this->send('v1.x', $this->batch());
        $this->assertSame([], $queries, 'the geo workers are not in the sum of PostgreSQL connections (docker/pools.sh)');
    }

    public function test_a_redis_that_does_not_answer_never_stops_a_phone(): void
    {
        [, $token] = $this->tracked();
        $this->app->instance(ShiftKey::class, new class extends ShiftKey
        {
            public function get(int $shiftId): ?array
            {
                throw new \RedisException('Connection refused');
            }
        });
        $this->assertSame(CourierContract::response('courier.locations.503.geo_unavailable'), $this->send($token, $this->batch())->assertStatus(503)->json());
    }

    public function test_the_body_is_read_packed_or_plain_and_never_past_its_cap(): void
    {
        [, $token] = $this->tracked();
        $gzip = ['HTTP_CONTENT_ENCODING' => 'gzip'];
        foreach (['courier.locations', 'courier.locations.empty', 'courier.locations.still', 'courier.locations.dropped', 'courier.locations.pressure'] as $name) {
            $body = CourierContract::fixture($name)['request']['body'];
            $this->assertNotBuilt($this->send($token, $body), 'POST courier/locations');
            $this->assertNotBuilt($this->send($token, (string) gzencode((string) json_encode($body)), $gzip), 'POST courier/locations');
        }

        $tooLarge = CourierContract::response('courier.locations.413.payload_too_large');
        $this->assertSame($tooLarge, $this->send($token, str_repeat(' ', 16385))->assertStatus(413)->json());
        // 10 MB of zeros in 10 KB: refused at the cap, not after unpacking it
        $bomb = (string) gzencode(str_repeat('0', 10 * 1024 * 1024), 9);
        $this->assertLessThan(16384, strlen($bomb));
        memory_reset_peak_usage();
        $before = memory_get_usage();
        $this->assertSame($tooLarge, $this->send($token, $bomb, $gzip)->assertStatus(413)->json());
        $this->assertLessThan(4 * 1024 * 1024, memory_get_peak_usage() - $before);

        foreach ([['not gzip', $gzip], ['', $gzip], [(string) json_encode($this->batch()), ['HTTP_CONTENT_ENCODING' => 'br']], ['{', []], ['[]', []], ['"x"', []]] as [$body, $headers]) {
            $this->assertSame('validation', $this->send($token, $body, $headers)->assertStatus(422)->json('data.reason'), $body);
        }
    }

    public function test_a_malformed_batch_is_refused_without_repeating_a_place(): void
    {
        [, $token] = $this->tracked();
        $logged = [];
        Event::listen(MessageLogged::class, function (MessageLogged $e) use (&$logged) {
            $logged[] = $e->message . json_encode($e->context);
        });
        $point = ['t' => '2027-01-15T09:44:35.000Z', 'lat' => 41.28512, 'lng' => 69.20344, 'acc' => 12.5];
        $cases = [
            'points' => [null, 'x', array_fill(0, 51, $point)],
            'points.0.t' => ['yesterday', null], 'points.0.lat' => [91.28512, null, 'x'], 'points.0.lng' => [181.20344, null], 'points.0.acc' => [null, -1],
            'points.0.spd' => [-1], 'points.0.hdg' => [361], 'points.0.bat' => [101, 'x'], 'points.0.mock' => ['perhaps'], 'still' => ['perhaps'], 'sent_at' => [null, 'x'],
        ];
        foreach ($cases as $field => $values) {
            foreach ($values as $value) {
                $body = ['points' => [$point], 'sent_at' => '2027-01-15T09:45:00.000Z'];
                data_set($body, $field, $value);
                $answer = $this->send($token, $body)->assertStatus(422);
                $this->assertArrayHasKey($field, $answer->json('errors'), $field);
                foreach (['41.28', '69.20', '91.28', '181.2'] as $place) {
                    $this->assertStringNotContainsString($place, (string) $answer->getContent(), $field);
                    $this->assertStringNotContainsString($place, implode("\n", $logged), $field);
                }
            }
        }
        // Clean of anything optional it is taken
        $this->assertNotSame(422, $this->send($token, ['points' => [$point], 'sent_at' => '2027-01-15T09:45:00.000Z'])->status());
    }

    public function test_a_customer_follows_their_own_order_only(): void
    {
        $this->gps();
        $order = $this->deliveryOrder(OrderStatus::READY);
        $url = "/api/v1/orders/{$order->uuid}/tracking";
        $this->getJson($url)->assertStatus(401);

        $notFound = CourierContract::response('order.tracking.404.not_found');
        // The store's own people have the dispatch screen; the courier has the app
        foreach ([$this->manager, $this->courier] as $user) {
            $this->app['auth']->forgetGuards();
            $this->assertSame($notFound, $this->actingAs($user, 'sanctum')->getJson($url)->assertStatus(404)->json());
        }
        $this->app['auth']->forgetGuards();
        $this->actingAs($this->customer, 'sanctum');
        $this->assertSame($notFound, $this->getJson('/api/v1/orders/' . Str::uuid() . '/tracking')->assertStatus(404)->json());
        $this->getJson('/api/v1/orders/12/tracking')->assertStatus(404);
        $this->assertNotBuilt($this->getJson($url), 'GET orders/{uuid}/tracking');

        // Per customer
        config(['courier.gps.tracking.rate_per_minute' => 6]);
        foreach (range(1, 6) as $_) {
            $last = $this->getJson($url)->status();
        }
        $this->assertSame(429, $this->getJson($url)->status());
    }

    public function test_tracking_needs_the_servers_switch_and_the_stores(): void
    {
        $this->assertFalse(config('courier.gps.enabled'), 'off unless the server says so');
        $this->assertFalse(Features::FLAGS[Features::COURIER_GPS]['default']);
        $this->assertFalse(Features::FLAGS[Features::COURIER_GPS]['client']);
        $on = fn () => Gps::enabledFor((int) $this->store->id);
        $this->assertFalse($on());
        foreach ([[true, true, true], [true, false, false], [false, true, false]] as [$server, $store, $expected]) {
            $this->gps($server, $store);
            Feature::flushCache();
            $this->app->forgetScopedInstances();
            $this->assertSame($expected, $on(), (string) json_encode([$server, $store]));
        }
        $this->gps();
        config(['courier.gps.ingest_key' => 'short']);
        $this->assertFalse($on());
        // Without the courier app there is nobody to track
        $this->gps();
        $this->courierApp(false);
        Feature::flushCache();
        $this->app->forgetScopedInstances();
        $this->assertFalse($on());
    }

    /** What the app and the panel see without tracking is what they saw before K3-S0. */
    public function test_without_tracking_nothing_changes(): void
    {
        $phone = $this->phone($this->courier);
        // An app of K3 against a store without tracking: what it says about its permission refuses nothing
        $start = $this->startShift($phone, ['location_enabled' => false])->assertOk();
        CourierContract::assertMatches('courier.shift_start', $start->json());
        $this->assertNull($start->json('data.ingest'));
        $this->assertNull($start->json('data.gps'));
        $me = $this->api($phone, 'GET', 'me')->assertOk();
        $this->assertNull($me->json('data.ingest'));
        $this->assertNull($me->json('data.gps'));
        $this->app['auth']->forgetGuards();
        $live = $this->actingAs($this->manager, 'sanctum')->getJson('/api/v1/dispatch/couriers/live')->assertOk();
        $row = collect($live->json('data'))->firstWhere('courier.id', $this->courier->id);
        $this->assertSame([true, null, null, false], [$row['online'], $row['position'], $row['last_seen_s'], array_key_exists('mock_location', $row)]);
        $this->startShift($phone, ['location_enabled' => 'perhaps'])->assertStatus(422);
    }

    public function test_the_numbers_are_the_plans_and_the_fixtures(): void
    {
        $settings = CourierSettings::forStore((int) $this->store->id);
        $rules = Gps::rules($settings->forceFill(['track_idle' => true]));
        $this->assertSame(CourierContract::response('courier.me.tracking')['data']['gps'], $rules);
        $this->assertSame(CourierContract::response('courier.shift_start.tracking')['data']['gps'], Gps::rules($settings->forceFill(['track_idle' => false])));

        $gps = config('courier.gps');
        $this->assertSame([100, 150, 60], [$gps['max_accuracy_m'], $gps['max_speed_kmh'], $gps['future_tolerance_s']]);
        // Each clock leaves room for the one before it: two lost batches do not make a courier offline
        $this->assertGreaterThan($gps['paused']['sample_s'] + $gps['active']['upload_s'], $gps['tracking']['visible_s']);
        $this->assertGreaterThan($gps['tracking']['visible_s'], $gps['position_ttl_s']);
        $this->assertGreaterThan(2 * $gps['paused']['sample_s'], $gps['online']['on_delivery_s']);
        $this->assertGreaterThan($gps['online']['on_delivery_s'], $gps['lost']['on_delivery_s']);
        // Android lets a sleeping phone's alarm through once in nine minutes
        $this->assertGreaterThan(9 * 60, $gps['online']['waiting_s']);
        $this->assertGreaterThan(2 * $gps['paused']['heartbeat_s'], $gps['online']['waiting_s']);
        $this->assertGreaterThan($gps['online']['waiting_s'], $gps['lost']['waiting_s']);
        $this->assertGreaterThan($gps['lost']['staff_after_s'], $gps['stale_after_s']);
        $this->assertGreaterThan($gps['stale_after_s'], $gps['signal_ttl_hours'] * 3600);
        $this->assertGreaterThan(60 / $gps['tracking']['poll_s'], $gps['tracking']['rate_per_minute']);
        $this->assertSame($gps['active']['upload_s'], $gps['pressure_upload_s'][0]);
        // How long a point is shown follows the pace: two batches and a poll of the page, at every step of the pressure
        $this->assertSame([120, 180, 300, 660], array_map(fn (int $pace) => Gps::visibleSeconds($pace), $gps['pressure_upload_s']));
        foreach ($gps['pressure_upload_s'] as $pace) {
            $this->assertGreaterThanOrEqual($pace + $gps['active']['sample_s'] + $gps['tracking']['poll_pressure_s'], Gps::visibleSeconds($pace));
            $this->assertGreaterThan(Gps::visibleSeconds($pace), Gps::keepSeconds($pace));
        }
        // The positions never share the keys nobody may drop
        $this->assertNotSame('default', $gps['connection']);
        $this->assertNotSame('cache', $gps['connection']);
        $this->assertSame(0.25, config("database.redis.{$gps['connection']}.timeout"));
    }

    public function test_every_state_of_the_order_has_its_fixture_and_shows_no_more_than_it_may(): void
    {
        $states = [];
        foreach (CourierContract::names() as $name) {
            if (!str_starts_with($name, 'order.tracking.') || CourierContract::fixture($name)['status'] !== 200) {
                continue;
            }
            $data = CourierContract::response($name)['data'];
            $this->assertSame(['state', 'courier', 'position', 'pickup', 'eta_minutes', 'next_poll_s'], array_keys($data), $name);
            $state = TrackingState::from($data['state']);
            $states[$state->value] = true;
            // Near somebody else's door the state is said, and the place is not
            $withheld = str_ends_with($name, '.withheld');
            $this->assertSame(!$withheld && in_array($state, [TrackingState::DELIVERING, TrackingState::ARRIVED], true), $data['position'] !== null, $name);
            $this->assertSame(!in_array($state, [TrackingState::UNAVAILABLE, TrackingState::WAITING, TrackingState::FINISHED], true), $data['courier'] !== null, $name);
            if ($data['courier'] !== null) {
                $this->assertSame(['first_name'], array_keys($data['courier']), $name);
                $this->assertStringNotContainsString(' ', $data['courier']['first_name'], 'no surname');
            }
            if ($data['position'] !== null) {
                $this->assertSame(['lat', 'lng', 'age_s', 'visible_s'], array_keys($data['position']), $name);
                $this->assertLessThanOrEqual($data['position']['visible_s'], $data['position']['age_s']);
                $this->assertContains($data['position']['visible_s'], array_map(fn (int $pace) => Gps::visibleSeconds($pace), config('courier.gps.pressure_upload_s')), $name);
            }
            $this->assertSame($data['position'] !== null, $data['pickup'] !== null, "{$name}: the store's place comes with the courier's");
            if ($data['pickup'] !== null) {
                $this->assertSame(['lat', 'lng'], array_keys($data['pickup']), $name);
            }
            if ($data['eta_minutes'] !== null) {
                $this->assertSame(0, $data['eta_minutes'] % config('courier.eta.round_minutes'), $name);
            }
            $this->assertContains($data['next_poll_s'], [config('courier.gps.tracking.poll_s'), config('courier.gps.tracking.poll_pressure_s')], $name);
        }
        $this->assertEqualsCanonicalizing(array_column(TrackingState::cases(), 'value'), array_keys($states));
    }

    public function test_the_answers_of_the_positions_are_whole(): void
    {
        foreach (CourierContract::names() as $name) {
            $fixture = CourierContract::fixture($name);
            if (!str_starts_with($name, 'courier.locations')) {
                continue;
            }
            $this->assertSame(['Authorization'], array_keys($fixture['request']['headers']), "{$name}: no Idempotency-Key");
            if ($fixture['status'] !== 200) {
                continue;
            }
            $data = $fixture['response']['data'];
            $this->assertSame(['accepted', 'upload_s', 'sample_s', 'rev', 'shift'], array_keys($data), $name);
            $this->assertSame(IngestShift::OPEN, IngestShift::from($data['shift']));
            $this->assertLessThanOrEqual(count($fixture['request']['body']['points']), $data['accepted'], $name);
            $this->assertContains($data['upload_s'], config('courier.gps.pressure_upload_s'), $name);
        }
        $this->assertSame(['open', 'ended'], array_column(IngestShift::cases(), 'value'));
    }

    /** @return array{device: \App\Models\Device, token: string, user: \App\Models\User} */
    private function phoneOf(CourierShift $shift): array
    {
        $device = \App\Models\Device::query()->findOrFail($shift->device_id);

        return ['device' => $device, 'user' => $this->courier,
            'token' => app(\App\Services\Auth\TokenService::class)->createDeviceToken($this->courier, $device, \App\Services\Auth\TokenService::ACCESS_TOKEN_NAME, ['*'], now()->addDay())->plainTextToken];
    }
}
