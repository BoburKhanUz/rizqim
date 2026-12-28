<?php

namespace Tests\Feature\Courier;

use App\Domain\Courier\Http\NotImplemented;
use App\Features\Features;
use App\Http\Middleware\EnsureIdempotency;
use App\Models\Payment;
use App\Models\User;
use App\Services\Auth\TokenService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Laravel\Pennant\Feature;
use Tests\Feature\PosBilling\PosBillingFixtures;
use Tests\Support\CourierContract;
use Tests\TestCase;

/**
 * Phase 7, K2-S0 (docs/PHASE7_K2_PLAN.md 2.2): the couriers' cash at the till, as frozen: exactly these four routes, behind the
 * till's own guards and a flag of their own, in the till's envelope (428 without a key), 501 until K2-S3T. And the till of
 * a store without the courier app is what it was.
 */
class CashTillContractTest extends TestCase
{
    use PosBillingFixtures;
    use RefreshDatabase;

    private const GROUP = ['api', 'auth:sanctum', 'staff.store', 'tenant', 'feature:courier_app', 'throttle:api'];

    private const UUID = '0198c0de-8888-7000-8000-000000000001';

    /** method + uri => [what follows the group's middleware, a well-formed body, malformed ones by field, the fixture of its 200] */
    private const ROUTES = [
        'GET pos/courier-cash' => [['permission:pos.cash_in_out,pos.open_shift,pos.close_shift'], [], [], 'pos.courier_cash'],
        'POST pos/courier-cash/{courier_id}/receive' => [
            ['permission:pos.cash_in_out,pos.open_shift,pos.close_shift', EnsureIdempotency::class . ':pos.courier_cash.receive'],
            ['counted_amount' => '85000.00', 'shift_uuid' => self::UUID],
            ['counted_amount' => ['0', '-5', '0.005', '1e9', null], 'shift_uuid' => [null, '12']], 'pos.courier_cash_receive',
        ],
        'POST pos/courier-cash/{courier_id}/payout' => [
            ['permission:pos.cash_in_out,pos.open_shift,pos.close_shift', EnsureIdempotency::class . ':pos.courier_cash.payout'],
            ['amount' => '15000.00', 'shift_uuid' => self::UUID],
            ['amount' => ['0', '-5', '0.005', '1e9', null], 'shift_uuid' => [null, '12']], 'pos.courier_cash_payout',
        ],
        'GET pos/shifts/{uuid}/courier-cash' => [['permission:pos.close_shift,reports.view'], [], [], 'pos.shift_courier_cash'],
    ];

    /** The routes that still answer 501: K2-S3T empties the list, and the document stops naming their 501 with it */
    private const NOT_BUILT = [
        'GET pos/courier-cash', 'POST pos/courier-cash/{courier_id}/receive', 'POST pos/courier-cash/{courier_id}/payout', 'GET pos/shifts/{uuid}/courier-cash',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPosBilling();
    }

    private function courierApp(bool $on): void
    {
        $on ? Feature::for($this->store)->activate(Features::COURIER_APP) : Feature::for($this->store)->deactivate(Features::COURIER_APP);
    }

    private function call_(string $key, ?User $user, ?array $body = null, bool $withKey = true): TestResponse
    {
        [$method, $uri] = explode(' ', $key);
        $this->app['auth']->forgetGuards();
        if ($user !== null) {
            $this->actingAs($user, 'sanctum');
        }

        return $this->json($method, '/api/v1/' . str_replace(['{uuid}', '{courier_id}'], [self::UUID, (string) $this->courier->id], $uri), $body ?? self::ROUTES[$key][1],
            $withKey ? ['Idempotency-Key' => (string) Str::uuid()] : []);
    }

    public function test_exactly_these_routes_behind_the_tills_guards(): void
    {
        $found = [];
        foreach (Route::getRoutes() as $route) {
            if (preg_match('#^api/v1/(pos/.*courier-cash.*)$#', $route->uri(), $m) === 1) {
                $found[$route->methods()[0] . ' ' . $m[1]] = $route->gatherMiddleware();
                foreach ($route->parameterNames() as $name) {
                    $this->assertArrayHasKey($name, $route->wheres, $m[1]);
                }
            }
        }
        ksort($found);
        $expected = array_map(fn (array $entry) => array_merge(self::GROUP, $entry[0]), self::ROUTES);
        ksort($expected);
        $this->assertSame($expected, $found);
        // The flag is these routes' own: no other route of the till asks for it
        foreach (Route::getRoutes() as $route) {
            if (str_starts_with($route->uri(), 'api/v1/pos/') && !str_contains($route->uri(), 'courier-cash')) {
                $this->assertNotContains('feature:courier_app', $route->gatherMiddleware(), $route->uri());
            }
        }
    }

    public function test_the_guards_answer_in_their_order(): void
    {
        foreach (array_keys(self::ROUTES) as $key) {
            $this->call_($key, null)->assertStatus(401);
            // Off, whoever asks and whatever they send
            $this->assertSame(CourierContract::response('error.403.courier_app_off'), $this->call_($key, $this->owner, [], false)->assertStatus(403)->json(), $key);
        }
        $this->courierApp(true);
        foreach (self::ROUTES as $key => [, , $malformed]) {
            // A courier holds nothing of the till
            $this->assertArrayNotHasKey('reason', (array) $this->call_($key, $this->courier)->assertStatus(403)->json('data'), $key);
            foreach ([$this->cashier, $this->manager, $this->owner] as $user) {
                $this->assertNotSame(403, $this->call_($key, $user)->status(), "{$key}: {$user->role->value}");
            }
            if (str_starts_with($key, 'POST ')) {
                $this->assertSame('idempotency_key_required', $this->call_($key, $this->cashier, null, false)->assertStatus(428)->json('data.reason'), $key);
            }
            foreach ($malformed as $field => $values) {
                foreach ($values as $value) {
                    $answer = $this->call_($key, $this->cashier, [$field => $value] + self::ROUTES[$key][1])->assertStatus(422);
                    $this->assertArrayHasKey($field, $answer->json('errors'), "{$key}: {$field} " . json_encode($value));
                }
            }
        }
        // The till's own PIN session is how a cashier works
        $pin = $this->cashier->createToken(TokenService::STAFF_SESSION_NAME, [TokenService::STAFF_SESSION_ABILITY])->plainTextToken;
        $this->app['auth']->forgetGuards();
        $this->assertNotSame(403, $this->withToken($pin)->getJson('/api/v1/pos/courier-cash')->status());
    }

    public function test_the_fixtures_are_the_routes_and_the_unbuilt_ones_say_so(): void
    {
        $this->courierApp(true);
        $spec = json_decode((string) file_get_contents(dirname(base_path()) . '/packages/api-spec/openapi.json'), true, 512, JSON_THROW_ON_ERROR);
        foreach (self::ROUTES as $key => [, , , $name]) {
            [$method, $uri] = explode(' ', $key);
            $fixture = CourierContract::fixture($name);
            $this->assertSame([200, $method], [$fixture['status'], $fixture['request']['method']], $name);
            $notBuilt = in_array($key, self::NOT_BUILT, true);
            $this->assertSame($notBuilt, isset($spec['paths']["/v1/{$uri}"][strtolower($method)]['responses']['501']), "{$key}: 501 in the document");
            if ($notBuilt) {
                $this->assertSame(CourierContract::response('error.501.not_implemented'), $this->call_($key, $this->cashier)->assertStatus(501)->json(), $key);
            }
        }
        // Every request of a fixture passes the validation, a refusal's too
        foreach (array_filter(CourierContract::names(), fn (string $name) => str_starts_with($name, 'pos.')) as $name) {
            $request = CourierContract::fixture($name)['request'];
            $this->app['auth']->forgetGuards();
            $answer = $this->actingAs($this->cashier, 'sanctum')->json($request['method'], $request['path'], $request['body'] ?? [], ['Idempotency-Key' => (string) Str::uuid()]);
            if (self::NOT_BUILT !== []) {
                $this->assertSame(NotImplemented::REASON, $answer->json('data.reason'), $name);
            }
        }
    }

    public function test_the_till_learns_from_its_bootstrap_whether_the_store_has_couriers_cash(): void
    {
        $bootstrap = fn () => $this->actingAs($this->cashier, 'sanctum')->getJson('/api/v1/pos/bootstrap')->assertOk()->json('data');
        $this->app->forgetScopedInstances();
        DB::enableQueryLog();
        $off = $bootstrap();
        $courier = array_filter(DB::getQueryLog(), fn (array $query) => in_array(Features::COURIER_APP, $query['bindings'], true) || preg_match('/(from|into|update|join) "(courier_|deliver)/', $query['query']) === 1);
        DB::disableQueryLog();
        // What a store without the courier app pays for it: one read of its flag
        $this->assertCount(1, $courier);
        $this->assertStringContainsString('from "features"', (string) reset($courier)['query']);
        $this->assertSame(['courier_app' => false], $off['features']);
        $this->courierApp(true);
        $this->app->forgetScopedInstances();
        $on = $bootstrap();
        $this->assertSame(['courier_app' => true], $on['features']);
        $this->assertSame(array_keys($off), array_keys($on));
    }

    /**
     * Owner's rule: nothing of the couriers' cash can hold up a till. In a store with the app on, a shift opens, is
     * paid, refunds, takes cash in, reports and closes without a look at a courier's table.
     */
    public function test_a_shift_never_reads_the_couriers_tables(): void
    {
        $this->courierApp(true);
        $asked = [];
        DB::listen(function ($query) use (&$asked) {
            if (preg_match('/(?:from|into|update|join) "(courier_\w+|deliver\w+)"/', $query->sql, $m) === 1) {
                $asked[] = $m[1];
            }
        });
        $shift = $this->openShift();
        $bill = $this->bill($this->posOrder())->assertCreated()->json('data.bills.0');
        $this->pay($bill['uuid'], [['tender' => 'cash', 'amount' => $bill['total']]])->assertOk();
        $payment = Payment::query()->firstOrFail();
        $this->posAs($this->manager, 'POST', '/refunds', ['payment_uuid' => $payment->uuid, 'amount' => '1000', 'reason' => 'Xato', 'shift_uuid' => $shift->uuid])->assertCreated();
        $this->posAs($this->manager, 'POST', "/shifts/{$shift->uuid}/cash-movements", ['type' => 'cash_in', 'category' => 'other', 'amount' => '5000', 'note' => 'Maydalash'])->assertCreated();
        $this->posAs($this->manager, 'GET', "/shifts/{$shift->uuid}/x-report")->assertOk();
        $this->posAs($this->manager, 'POST', "/shifts/{$shift->uuid}/close", ['counted_breakdown' => ['1000' => 234]])->assertOk();
        $this->assertSame([], array_values(array_unique($asked)));
    }
}
