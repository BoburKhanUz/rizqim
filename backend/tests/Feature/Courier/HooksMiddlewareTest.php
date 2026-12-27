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

    // ---- review of K0-S, minors 3 and 4 and the missing cases ------------------------------------------------------

    private function token(User $user): string
    {
        return $user->createToken('k0')->plainTextToken;
    }

    public function test_listed_before_auth_the_key_still_protects_the_action(): void
    {
        // A route that lists the middleware in the wrong order: it is sorted after the auth middleware
        Route::middleware(['idempotency.required:k0.early', 'auth:sanctum'])->post('/api/v1/_k0/early', function () {
            HooksMiddlewareTest::$runs++;

            return response()->json(['success' => true, 'message' => '', 'data' => ['run' => HooksMiddlewareTest::$runs]], 201);
        });
        $headers = ['Authorization' => 'Bearer ' . $this->token($this->courier), 'Idempotency-Key' => (string) Str::uuid()];

        $this->postJson('/api/v1/_k0/early', ['a' => 1], $headers)->assertStatus(201)->assertJsonPath('data.run', 1);
        $this->app['auth']->forgetGuards();
        $again = $this->postJson('/api/v1/_k0/early', ['a' => 1], $headers)->assertStatus(201)->assertJsonPath('data.run', 1);

        $this->assertSame(1, self::$runs);
        $this->assertSame('true', $again->headers->get('Idempotent-Replayed'));
    }

    public function test_without_any_caller_the_action_is_refused_instead_of_running_unprotected(): void
    {
        Route::middleware(['api', 'idempotency.required:k0.open'])->post('/api/v1/_k0/open', function () {
            HooksMiddlewareTest::$runs++;

            return response()->json(['success' => true, 'message' => '', 'data' => null], 201);
        });

        $this->postJson('/api/v1/_k0/open', ['a' => 1], ['Idempotency-Key' => (string) Str::uuid()])->assertStatus(401)->assertJsonPath('success', false);

        $this->assertSame(0, self::$runs);
    }

    public function test_an_answer_that_is_not_a_success_releases_the_key(): void
    {
        Route::middleware(['api', 'auth:sanctum', 'idempotency.required:k0.fails'])->post('/api/v1/_k0/fails', function () {
            HooksMiddlewareTest::$runs++;

            return HooksMiddlewareTest::$runs === 1
                ? response()->json(['success' => false, 'message' => 'Buyurtma hali tayyor emas.', 'data' => ['reason' => 'not_ready']], 409)
                : response()->json(['success' => true, 'message' => '', 'data' => ['run' => HooksMiddlewareTest::$runs]], 201);
        });
        $key = (string) Str::uuid();

        $this->actingAs($this->courier, 'sanctum')->postJson('/api/v1/_k0/fails', ['a' => 1], ['Idempotency-Key' => $key])->assertStatus(409);
        $this->assertSame(0, IdempotencyKey::query()->count());
        // Nothing was done under the key: the retry runs, and its answer is the one replayed from then on
        $this->actingAs($this->courier, 'sanctum')->postJson('/api/v1/_k0/fails', ['a' => 1], ['Idempotency-Key' => $key])->assertStatus(201)->assertJsonPath('data.run', 2);
        $this->actingAs($this->courier, 'sanctum')->postJson('/api/v1/_k0/fails', ['a' => 1], ['Idempotency-Key' => $key])->assertStatus(201)->assertJsonPath('data.run', 2);
        $this->assertSame(2, self::$runs);
    }

    public function test_a_terminal_is_a_caller_of_its_own(): void
    {
        Route::middleware(['api', 'auth:device', 'tenant', 'feature:courier_app', 'idempotency.required:k0.device'])->post('/api/v1/_k0/device', function () {
            HooksMiddlewareTest::$runs++;

            return response()->json(['success' => true, 'message' => '', 'data' => ['run' => HooksMiddlewareTest::$runs]], 201);
        });
        $terminal = fn (\App\Models\Store $store) => \App\Models\Device::query()->forceCreate([
            'uuid' => (string) Str::uuid(), 'store_id' => $store->id, 'type' => \App\Enums\DeviceType::POS->value, 'name' => 'Kassa', 'last_seen_at' => now(),
        ]);
        $first = $terminal($this->store);
        $second = $terminal($this->store);
        $foreign = $terminal($this->makeStore('Other Store'));
        $key = (string) Str::uuid();
        $send = fn (\App\Models\Device $device) => $this->actingAs($device, 'device')->postJson('/api/v1/_k0/device', ['a' => 1], ['Idempotency-Key' => $key]);

        // The flag is the terminal's store's
        $send($first)->assertStatus(403)->assertJsonPath('data.reason', 'courier_app_off');
        $this->courierApp(true);
        $send($foreign)->assertStatus(403);

        $send($first)->assertStatus(201)->assertJsonPath('data.run', 1);
        $this->assertSame('true', $send($first)->assertStatus(201)->assertJsonPath('data.run', 1)->headers->get('Idempotent-Replayed'));
        // Another terminal's same key is its own
        $send($second)->assertStatus(201)->assertJsonPath('data.run', 2);
        $this->assertSame(2, self::$runs);
    }

    public function test_a_customer_row_that_still_carries_a_store_id_does_not_pass_the_flag(): void
    {
        // BindTenant binds no store for a customer (BindTenant::storeOf): neither does the flag check
        $this->courierApp(true);
        $former = $this->makeCustomer();
        $former->forceFill(['store_id' => $this->store->id])->save();
        Route::middleware(['api', 'auth:sanctum', 'feature:courier_app'])
            ->get('/api/v1/_k0/flagged-open', fn () => response()->json(['success' => true, 'message' => '', 'data' => ['ok' => true]]));

        $this->actingAs($former, 'sanctum')->getJson('/api/v1/_k0/flagged-open')->assertStatus(403)->assertJsonPath('data.reason', 'courier_app_off');
        $this->actingAs($this->courier, 'sanctum')->getJson('/api/v1/_k0/flagged-open')->assertOk();
    }

    // ---- second review, N1: the key check runs last, behind the flag and the role, in either order ------------------

    public function test_in_the_api_group_the_flag_and_the_role_answer_before_the_key_in_either_order(): void
    {
        $action = function () {
            HooksMiddlewareTest::$runs++;

            return response()->json(['success' => true, 'message' => '', 'data' => ['run' => HooksMiddlewareTest::$runs]], 201);
        };
        Route::middleware(['api', 'auth:sanctum', 'staff.store', 'tenant', 'feature:courier_app', 'role:courier,owner', 'idempotency.required:k0.last'])
            ->post('/api/v1/_k0/last/{order}', $action);
        Route::middleware(['api', 'idempotency.required:k0.first', 'auth:sanctum', 'staff.store', 'tenant', 'feature:courier_app', 'role:courier,owner'])
            ->post('/api/v1/_k0/first/{order}', $action);
        $cook = $this->makeStaff(\App\Enums\UserRole::COOK, $this->branch);

        foreach (['/api/v1/_k0/last/7', '/api/v1/_k0/first/7'] as $url) {
            self::$runs = 0;
            $this->courierApp(false);
            $key = (string) Str::uuid();

            // Flag off: 403 `courier_app_off` with or without a key, never the 400 of the missing key
            $this->actingAs($this->courier, 'sanctum')->postJson($url, ['a' => 1])->assertStatus(403)->assertJsonPath('data.reason', 'courier_app_off');
            $this->actingAs($this->courier, 'sanctum')->postJson($url, ['a' => 1], ['Idempotency-Key' => $key])->assertStatus(403);

            $this->courierApp(true);
            // The role check before the key too
            $this->actingAs($cook, 'sanctum')->postJson($url, ['a' => 1])->assertStatus(403);
            $this->actingAs($this->courier, 'sanctum')->postJson($url, ['a' => 1])->assertStatus(400)->assertJsonPath('data.reason', 'idempotency_key_required');
            $this->assertSame(0, self::$runs, $url);

            $this->actingAs($this->courier, 'sanctum')->postJson($url, ['a' => 1], ['Idempotency-Key' => $key])->assertStatus(201)->assertJsonPath('data.run', 1);
            $again = $this->actingAs($this->courier, 'sanctum')->postJson($url, ['a' => 1], ['Idempotency-Key' => $key])->assertStatus(201)->assertJsonPath('data.run', 1);
            $this->assertSame('true', $again->headers->get('Idempotent-Replayed'), $url);

            // A stored answer is not replayed past the checks: the flag went off, or the caller lost the role
            $this->courierApp(false);
            $this->actingAs($this->courier, 'sanctum')->postJson($url, ['a' => 1], ['Idempotency-Key' => $key])->assertStatus(403)->assertJsonPath('data.reason', 'courier_app_off');
            $this->courierApp(true);
            $this->courier->forceFill(['role' => \App\Enums\UserRole::COOK->value])->save();
            $this->actingAs($this->courier->fresh(), 'sanctum')->postJson($url, ['a' => 1], ['Idempotency-Key' => $key])->assertStatus(403);
            $this->courier->forceFill(['role' => \App\Enums\UserRole::COURIER->value])->save();
            $this->assertSame(1, self::$runs, $url);
        }
    }
}
