<?php

namespace Tests\Feature\Courier;

use App\Features\Features;
use App\Models\IdempotencyKey;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Wave K0 (docs/PHASE7_PLAN.md 4 "Yoqish", 7): the two middleware the courier routes stand behind.
 * `feature:courier_app`: 403 `courier_app_off` unless the caller's store has the flag (Pennant, per store, default off).
 * `idempotency.required`: a writing request without an Idempotency-Key is a 400 `idempotency_key_required`; with one it
 * is the Idempotency-Key handling the other endpoints have (a repeat replays the first answer).
 *
 * The routes here exist for the test only: K0 adds no route (K1-S0 does).
 */
class HooksMiddlewareTest extends TestCase
{
    use RefreshDatabase;
    use HooksFixtures;

    public static int $runs = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpLifecycleStore();
        self::$runs = 0;

        Route::middleware(['api', 'auth:sanctum', 'staff.store', 'tenant', 'feature:courier_app'])
            ->get('/api/v1/_k0/flagged', fn () => response()->json(['success' => true, 'message' => '', 'data' => ['ok' => true]]));
        Route::middleware(['api', 'auth:sanctum', 'staff.store', 'tenant', 'idempotency.required:k0.write'])
            ->post('/api/v1/_k0/write', function () {
                HooksMiddlewareTest::$runs++;

                return response()->json(['success' => true, 'message' => '', 'data' => ['run' => HooksMiddlewareTest::$runs]], 201);
            });
    }

    public function test_the_flag_is_declared_off_by_default(): void
    {
        $this->assertSame('courier_app', Features::COURIER_APP);
        $this->assertContains(Features::COURIER_APP, Features::names());
        $this->assertFalse(Features::defaults()[Features::COURIER_APP]);
        $this->assertFalse(Features::enabledFor(Features::COURIER_APP, $this->store->id));
        // D6: no answer of a store without the app changes, GET /features included (a missing flag reads as off)
        $this->assertArrayNotHasKey(Features::COURIER_APP, Features::forStore($this->store));
        $this->assertArrayNotHasKey(Features::COURIER_APP, Features::forStore(null));
        $this->courierApp(true);
        $this->assertTrue(Features::enabledFor(Features::COURIER_APP, $this->store->id));
        $this->assertTrue(Features::enabledFor(Features::COURIER_APP, $this->store));
        $this->assertArrayNotHasKey(Features::COURIER_APP, $this->actingAs($this->owner, 'sanctum')->getJson('/api/v1/features')->assertOk()->json('data.features'));
    }

    public function test_a_store_without_the_flag_gets_403_courier_app_off(): void
    {
        $this->actingAs($this->courier, 'sanctum')->getJson('/api/v1/_k0/flagged')
            ->assertStatus(403)
            ->assertJsonPath('success', false)
            ->assertJsonPath('data.reason', 'courier_app_off');
    }

    public function test_the_flag_opens_the_route_for_that_store_only(): void
    {
        $other = $this->makeStore('Other Store');
        $otherCourier = $this->makeStaff(\App\Enums\UserRole::COURIER, $this->makeBranch($other, 'Other Branch'), $other);
        $this->courierApp(true);

        $this->actingAs($this->courier, 'sanctum')->getJson('/api/v1/_k0/flagged')->assertOk()->assertJsonPath('data.ok', true);
        $this->actingAs($this->owner, 'sanctum')->getJson('/api/v1/_k0/flagged')->assertOk();
        $this->actingAs($otherCourier, 'sanctum')->getJson('/api/v1/_k0/flagged')->assertStatus(403)->assertJsonPath('data.reason', 'courier_app_off');

        // Switched off again: closed at once
        $this->courierApp(false);
        $this->actingAs($this->courier, 'sanctum')->getJson('/api/v1/_k0/flagged')->assertStatus(403);
    }

    public function test_the_check_reads_only_and_leaves_no_flag_row(): void
    {
        $this->actingAs($this->courier, 'sanctum')->getJson('/api/v1/_k0/flagged')->assertStatus(403);

        $this->assertSame(0, DB::table('features')->count());
    }

    public function test_a_caller_without_a_store_is_refused(): void
    {
        $this->actingAs($this->customer, 'sanctum')->getJson('/api/v1/_k0/flagged')
            ->assertStatus(403)->assertJsonPath('data.reason', 'courier_app_off');
    }

    public function test_a_write_without_a_key_is_a_400(): void
    {
        $this->actingAs($this->courier, 'sanctum')->postJson('/api/v1/_k0/write', ['a' => 1])
            ->assertStatus(400)
            ->assertJsonPath('success', false)
            ->assertJsonPath('data.reason', 'idempotency_key_required');
        $this->actingAs($this->courier, 'sanctum')->postJson('/api/v1/_k0/write', ['a' => 1], ['Idempotency-Key' => ''])
            ->assertStatus(400)->assertJsonPath('data.reason', 'idempotency_key_required');

        $this->assertSame(0, self::$runs);
    }

    public function test_a_write_with_a_key_runs_once_and_a_repeat_replays_it(): void
    {
        $key = (string) Str::uuid();

        $first = $this->actingAs($this->courier, 'sanctum')->postJson('/api/v1/_k0/write', ['a' => 1], ['Idempotency-Key' => $key])->assertStatus(201);
        $again = $this->actingAs($this->courier, 'sanctum')->postJson('/api/v1/_k0/write', ['a' => 1], ['Idempotency-Key' => $key])->assertStatus(201);

        $this->assertSame(1, self::$runs);
        $this->assertSame($first->json('data'), $again->json('data'));
        $this->assertSame('true', $again->headers->get('Idempotent-Replayed'));
        $this->assertSame('k0.write', IdempotencyKey::query()->sole()->scope);

        // The same key with another body is refused, as everywhere
        $this->actingAs($this->courier, 'sanctum')->postJson('/api/v1/_k0/write', ['a' => 2], ['Idempotency-Key' => $key])->assertStatus(409);
        // Another user's same key is their own
        $this->actingAs($this->owner, 'sanctum')->postJson('/api/v1/_k0/write', ['a' => 1], ['Idempotency-Key' => $key])->assertStatus(201);
        $this->assertSame(2, self::$runs);
    }

    public function test_a_malformed_key_is_refused(): void
    {
        $this->actingAs($this->courier, 'sanctum')->postJson('/api/v1/_k0/write', [], ['Idempotency-Key' => 'two words'])->assertStatus(400);

        $this->assertSame(0, self::$runs);
    }

    public function test_the_api_document_marks_the_header_required(): void
    {
        $route = Route::getRoutes()->match(\Illuminate\Http\Request::create('/api/v1/_k0/write', 'POST'));

        $this->assertSame('k0.write', \App\OpenApi\IdempotencyKeyHeader::scopeOf($route));
        $this->assertTrue(\App\OpenApi\IdempotencyKeyHeader::requires($route));
        // The routes of today are read as before
        $orders = Route::getRoutes()->match(\Illuminate\Http\Request::create('/api/v1/orders', 'POST'));
        $this->assertFalse(\App\OpenApi\IdempotencyKeyHeader::requires($orders));
        $this->assertNotFalse(\App\OpenApi\IdempotencyKeyHeader::scopeOf($orders));
    }
}
