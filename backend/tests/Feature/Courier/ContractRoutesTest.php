<?php

namespace Tests\Feature\Courier;

use App\Domain\Courier\Http\Middleware\EnsureCourierAccess;
use App\Domain\Courier\Http\Middleware\RestoreShiftKey;
use App\Domain\Courier\Http\NotImplemented;
use App\Domain\Courier\Http\Requests\CourierDeliveriesRequest;
use App\Enums\UserRole;
use App\Http\Middleware\ConditionalGet;
use App\Models\IdempotencyKey;
use App\Rules\WholeSom;
use App\Services\Auth\TokenService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Support\CourierContract;
use Tests\TestCase;

/**
 * Phase 7, K1-S0 (docs/PHASE7_PLAN.md 7.2, 7.3): the routes of wave K1 as the plan froze them: exactly these routes,
 * each behind its real guards in the real order (sign-in, store, flag, gate or permission, rate limit, Idempotency-Key),
 * a malformed body refused before anything else, and none of them unbuilt any more (K1-S1: /courier/*, K1-S2: /dispatch/*).
 *
 * K2-S0 (docs/PHASE7_K2_PLAN.md 2.2): the couriers' cash and earnings join under the same rules; the ones not built yet
 * answer 501 (NOT_BUILT). The till's routes: CashTillContractTest.
 *
 * K3-S0: POST /courier/locations has guards of its own and is left out here (APART): TrackingContractTest.
 */
class ContractRoutesTest extends TestCase
{
    use RefreshDatabase;
    use HooksFixtures;

    private const UUID = '0198c0de-1111-7000-8000-000000000001';

    // `courier.envelope` first: it also sees the refusals of everything after it. `not-staff-session`: a till's PIN
    // session is no courier's phone and no dispatcher's page (review M5, m21)
    private const COURIER_GROUP = ['api', 'courier.envelope', 'auth:sanctum', 'not-staff-session', 'staff.store', 'tenant', 'feature:courier_app', 'courier.access', 'throttle:courier', 'courier.heard'];

    private const DISPATCH_GROUP = ['api', 'courier.envelope', 'auth:sanctum', 'not-staff-session', 'staff.store', 'tenant', 'feature:courier_app', 'throttle:api'];

    /**
     * method + uri => [what follows the group's middleware, a well-formed body, a malformed body (null: the route takes
     * none), the fixture of its 200]
     */
    private const ROUTES = [
        'GET courier/me' => [[RestoreShiftKey::class, 'etag:user'], [], null, 'courier.me'],
        'POST courier/shift/start' => [['courier.ingest-token', 'idempotency.required:courier.shift_start'], ['device_uuid' => self::UUID], ['device_uuid' => 'phone-1'], 'courier.shift_start'],
        'POST courier/shift/end' => [['idempotency.required:courier.shift_end'], [], null, 'courier.shift_end'],
        'GET courier/deliveries' => [['etag:user'], [], ['scope' => 'everything'], 'courier.deliveries.active'],
        'GET courier/deliveries/{uuid}' => [[], [], null, 'courier.delivery'],
        'POST courier/deliveries/{uuid}/accept' => [['idempotency.required:courier.accept'], [], null, 'courier.accept'],
        'POST courier/deliveries/{uuid}/decline' => [['idempotency.required:courier.decline'], ['reason' => 'too_far'], ['reason' => 'rain'], 'courier.decline'],
        'POST courier/sync' => [[], 'courier.sync', ['device_uuid' => self::UUID, 'sent_at' => '2027-01-15T09:45:00Z', 'ops' => []], 'courier.sync'],

        'GET dispatch/couriers/live' => [['permission:orders.assign_courier'], [], null, 'dispatch.couriers_live'],
        'POST dispatch/couriers/{id}/shift/end' => [['permission:orders.assign_courier', 'idempotency.required:dispatch.shift_end'], [], null, 'dispatch.shift_end'],
        'GET dispatch/deliveries' => [['permission:orders.assign_courier'], [], ['state' => 'lost'], 'dispatch.deliveries'],
        'POST dispatch/deliveries/{uuid}/reassign' => [['permission:orders.assign_courier', 'idempotency.required:dispatch.reassign'], ['courier_id' => 42], ['courier_id' => 'sardor'], 'dispatch.reassign'],
        'POST dispatch/deliveries/{uuid}/pickup' => [['permission:orders.assign_courier', 'idempotency.required:dispatch.pickup'], [], ['override_limit' => 'yes please'], 'dispatch.pickup'],
        'POST dispatch/deliveries/{uuid}/release' => [['permission:orders.assign_courier', 'idempotency.required:dispatch.release'], [], ['version' => 'x'], 'dispatch.release'],
        'POST dispatch/deliveries/{uuid}/override-confirm' => [['permission:orders.assign_courier', 'idempotency.required:dispatch.override_confirm'], ['reason' => 'Mijoz kodni topa olmadi'], [], 'dispatch.override_confirm'],
        'POST dispatch/deliveries/{uuid}/returned' => [['permission:orders.assign_courier', 'idempotency.required:dispatch.returned'], ['result' => 'received'], ['result' => 'lost'], 'dispatch.returned'],
        'POST dispatch/deliveries/{uuid}/resolve-failure' => [['permission:orders.assign_courier,orders.cancel', 'idempotency.required:dispatch.resolve_failure'], ['decision' => 'retry'], ['decision' => 'cancel', 'cancel_reason' => 'customer_request'], 'dispatch.resolve_failure'],
        'GET dispatch/issues' => [['permission:orders.cancel'], [], ['resolved' => 'maybe'], 'dispatch.issues'],
        'POST dispatch/issues/{uuid}/resolve' => [['permission:orders.cancel', 'idempotency.required:dispatch.issue_resolve'], ['decision' => 'dismiss'], ['decision' => 'forgive'], 'dispatch.issue_resolve'],
        'GET dispatch/settings' => [['permission:staff.manage'], [], null, 'dispatch.settings'],
        'PUT dispatch/settings' => [['permission:staff.manage', 'idempotency.required:dispatch.settings'], ['fail_wait_s' => 300], ['fail_wait_s' => 30], 'dispatch.settings_update'],

        'GET courier/cash' => [[], [], ['cursor' => ['x']], 'courier.cash'],
        'GET courier/earnings' => [[], [], ['from' => 'yesterday'], 'courier.earnings'],

        'GET dispatch/earnings' => [['permission:courier_cash.manage'], [], ['from' => 'yesterday'], 'dispatch.earnings'],
        'POST dispatch/earnings/{courier_id}/paid' => [['permission:courier_cash.manage', 'idempotency.required:dispatch.earnings_paid'], ['from' => '2027-01-01', 'to' => '2027-01-14', 'amount' => '105000.00'], ['from' => '2027-01-01', 'to' => '2027-01-14'], 'dispatch.earnings_paid'],
        'POST dispatch/earnings/{courier_id}/unpaid' => [['permission:courier_cash.manage', 'idempotency.required:dispatch.earnings_unpaid'], ['paid_at' => '2027-01-14T07:00:00.000000Z', 'amount' => '105000.00', 'reason' => 'Boshqa kuryerniki'], ['paid_at' => '2027-01-14T07:00:00.000000Z', 'amount' => '105000.00'], 'dispatch.earnings_unpaid'],

        'GET dispatch/cash' => [['permission:courier_cash.manage'], [], null, 'dispatch.cash'],
        'GET dispatch/cash/{courier_id}/entries' => [['permission:courier_cash.manage'], [], ['cursor' => ['x']], 'dispatch.cash_entries'],
        'PUT dispatch/cash/{courier_id}/limit' => [['permission:staff.manage', 'idempotency.required:dispatch.cash_limit'], ['cash_limit' => null], [], 'dispatch.cash_limit'],
        'POST dispatch/cash/{courier_id}/receive' => [['permission:courier_cash.manage', 'idempotency.required:dispatch.cash_receive'], ['counted_amount' => '85000.00'], ['counted_amount' => '0'], 'dispatch.cash_receive'],
        'POST dispatch/cash/{courier_id}/payout' => [['permission:courier_cash.manage', 'idempotency.required:dispatch.cash_payout'], ['amount' => '15000.00'], ['amount' => '-1'], 'dispatch.cash_payout'],
        'POST dispatch/cash/{courier_id}/non-cash' => [['permission:courier_cash.manage', 'idempotency.required:dispatch.cash_non_cash'], ['order_uuid' => self::UUID, 'note' => "Kartaga o'tkazgan"], ['order_uuid' => self::UUID], 'dispatch.cash_non_cash'],
        'POST dispatch/cash/{courier_id}/shortage' => [['permission:courier_cash.manage', 'idempotency.required:dispatch.cash_shortage'], ['amount' => '10000.00', 'reason' => 'Kamomad'], ['amount' => '10000.00'], 'dispatch.cash_shortage'],
        'POST dispatch/cash/{courier_id}/charge' => [['permission:courier_cash.manage', 'idempotency.required:dispatch.cash_charge'], ['amount' => '40000.00', 'reason' => "Taom yo'qoldi", 'order_uuid' => self::UUID], ['amount' => '40000.00'], 'dispatch.cash_charge'],
    ];

    /** Routes of the prefixes that take no session: TrackingContractTest */
    private const APART = ['POST courier/locations'];

    /**
     * The routes that still answer 501: none (K3's two are built too). K1-S1 built courier/*, K1-S2 dispatch/*, K2-S3 the cash, K2-S4 the earnings. The
     * document names a 501 for these alone (ContractSpecTest).
     *
     * @var list<string>
     */
    public const NOT_BUILT = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpLifecycleStore();
    }

    public function test_the_courier_app_has_exactly_these_routes_behind_these_guards(): void
    {
        $found = [];
        foreach ($this->courierRoutes() as $key => $route) {
            $found[$key] = $this->middlewareOf($route);
        }
        ksort($found);

        $expected = [];
        foreach (self::ROUTES as $key => [$own]) {
            $expected[$key] = array_merge(str_contains($key, ' courier/') ? self::COURIER_GROUP : self::DISPATCH_GROUP, $own);
        }
        ksort($expected);

        $this->assertSame(array_keys($expected), array_keys($found), 'The routes of 7.2 and 7.3, no more and no fewer');
        $this->assertSame($expected, $found);
    }

    public function test_every_body_is_a_form_request_and_every_path_parameter_is_constrained(): void
    {
        foreach ($this->courierRoutes() as $key => $route) {
            [, , $malformed] = self::ROUTES[$key];
            $method = new \ReflectionMethod($route->getController(), $route->getActionMethod());
            $types = array_map(fn (\ReflectionParameter $p) => (string) $p->getType(), $method->getParameters());
            $forms = array_filter($types, fn (string $type) => is_subclass_of($type, FormRequest::class));
            if ($malformed !== null) {
                $this->assertCount(1, $forms, "{$key}: its body is described by a FormRequest");
            }
            foreach ($route->parameterNames() as $name) {
                $this->assertArrayHasKey($name, $route->wheres, "{$key}: {{$name}} is not constrained");
            }
            // Scramble: a service is never injected into a controller action (it would be documented as a parameter)
            foreach ($types as $type) {
                $this->assertTrue($type === 'string' || $type === \Illuminate\Http\Request::class || is_subclass_of($type, FormRequest::class), "{$key}: the action takes {$type}");
            }
        }
    }

    public function test_without_a_sign_in_every_route_is_401(): void
    {
        foreach (array_keys(self::ROUTES) as $key) {
            $this->assertSame(CourierContract::response('error.401.unauthenticated'), $this->call_($key, null, [], true)->assertStatus(401)->json(), $key);
        }
    }

    public function test_a_store_without_the_flag_is_refused_on_every_route_before_anything_else(): void
    {
        // Flag off (the default): the owner holds every permission, sends no Idempotency-Key and a malformed body
        foreach (self::ROUTES as $key => [, , $malformed]) {
            $response = $this->call_($key, $this->owner, $malformed ?? [], false)->assertStatus(403);
            $this->assertSame(CourierContract::response('error.403.courier_app_off'), $response->json(), $key);
        }
        $this->assertSame(0, IdempotencyKey::query()->count());
    }

    public function test_the_courier_routes_need_someone_who_may_deliver(): void
    {
        $this->courierApp(true);
        $this->assertSame('not_courier', EnsureCourierAccess::REASON);
        $cashier = $this->makeStaff(UserRole::CASHIER, $this->branch);
        $customer = $this->makeCustomer();

        foreach (array_keys(self::ROUTES) as $key) {
            if (!str_contains($key, ' courier/')) {
                continue;
            }
            $this->assertSame(CourierContract::response('error.403.not_courier'), $this->call_($key, $cashier, [], true)->assertStatus(403)->json(), $key);
            // A customer is no member of any store's staff
            $this->assertContains($this->call_($key, $customer, [], true)->status(), [403], $key);
            // The courier, and an owner or manager standing in (A-M8), get past the gate
            foreach ([$this->courier, $this->manager, $this->owner] as $user) {
                $this->assertNotSame(403, $this->call_($key, $user, [], true)->status(), "{$key}: {$user->role->value}");
            }
        }
    }

    public function test_the_dispatch_routes_need_their_permission(): void
    {
        $this->courierApp(true);

        foreach (array_keys(self::ROUTES) as $key) {
            if (!str_contains($key, ' dispatch/')) {
                continue;
            }
            // A courier holds deliveries.manage only: none of the staff's routes
            $refused = $this->call_($key, $this->courier, [], true)->assertStatus(403);
            $this->assertSame(CourierContract::response('error.403.forbidden'), $refused->json(), $key);
            // m21: an object, never a list, in the text itself (PHP decodes both to an empty array)
            $this->assertStringContainsString('"data":{}', (string) $refused->getContent(), $key);
            $this->assertNotSame(403, $this->call_($key, $this->owner, [], true)->status(), $key);
            // The settings and a courier's limit are the owner's (staff.manage); the rest a branch manager's too: past the gate, a handler answers
            $answer = $this->call_($key, $this->manager, [], true, wellFormed: true)->status();
            in_array('permission:staff.manage', self::ROUTES[$key][0], true)
                ? $this->assertSame(403, $answer, "{$key}: manager")
                : $this->assertContains($answer, in_array($key, self::NOT_BUILT, true) ? [501] : [200, 404], "{$key}: manager");
        }
    }

    public function test_a_write_without_an_idempotency_key_is_400_after_the_gates(): void
    {
        $this->courierApp(true);

        foreach (self::ROUTES as $key => [$own, , $malformed]) {
            $requires = collect($own)->contains(fn (string $m) => str_starts_with($m, 'idempotency.required'));
            $writes = !str_starts_with($key, 'GET ');
            // Every write but sync (an op_id per action instead)
            $this->assertSame($writes && $key !== 'POST courier/sync', $requires, $key);
            if (!$requires) {
                continue;
            }
            // Even a malformed body: the key is asked for first
            $response = $this->call_($key, $this->owner, $malformed ?? [], false)->assertStatus(400);
            $this->assertSame(CourierContract::response('error.400.idempotency_key_required'), $response->json(), $key);
        }
    }

    public function test_a_malformed_body_is_422_in_the_validation_envelope(): void
    {
        $this->courierApp(true);

        foreach (self::ROUTES as $key => [, , $malformed]) {
            if ($malformed === null) {
                continue;
            }
            $response = $this->call_($key, $this->owner, $malformed, true)->assertStatus(422);
            // The envelope of the fixture; the keys of `errors` are the route's own fields
            $fixture = CourierContract::response('error.422.validation');
            $this->assertSame(array_keys($fixture), array_keys($response->json()), $key);
            $this->assertSame(array_keys($fixture['data']), array_keys($response->json('data')), $key);
            $this->assertSame($response->json('errors'), $response->json('data.errors'), $key);
            $this->assertSame('validation', $response->json('data.reason'), $key);
            $this->assertNotSame([], $response->json('errors'), $key);
        }
    }

    public function test_every_route_is_built_but_the_ones_listed(): void
    {
        $this->courierApp(true);
        $this->assertSame([], array_values(array_diff(self::NOT_BUILT, array_keys(self::ROUTES))));

        foreach (array_keys(self::ROUTES) as $key) {
            $response = $this->call_($key, $this->owner, [], true, wellFormed: true);
            if (in_array($key, self::NOT_BUILT, true)) {
                $this->assertSame(CourierContract::response('error.501.not_implemented'), $response->assertStatus(501)->json(), $key);

                continue;
            }
            $this->assertLessThan(500, $response->status(), "{$key}: " . $response->getContent());
            $this->assertNotSame(NotImplemented::REASON, $response->json('data.reason'), $key);
        }
    }

    public function test_every_route_has_the_fixture_of_its_answer_and_the_sample_request_is_well_formed(): void
    {
        $this->courierApp(true);

        foreach (self::ROUTES as $key => [, , , $name]) {
            $fixture = CourierContract::fixture($name);
            $this->assertSame(200, $fixture['status'], $name);
            [$method, $uri] = explode(' ', $key);
            $this->assertSame($method, $fixture['request']['method'], $name);
            $pattern = '#^/api/v1/' . preg_replace('#\\\{[a-z_]+\\\}#', '[0-9a-f-]+', preg_quote($uri, '#')) . '$#';
            $this->assertMatchesRegularExpression($pattern, $fixture['request']['path'], $name);
        }

        // The request of every fixture passes its route's validation: it gets as far as the handler, never a
        // 422. This store has none of the fixtures' rows and the caller's token no device: the handler's own refusals
        $handled = [
            'GET me' => [200, null], 'POST shift/start' => [403, 'device_invalid'], 'POST shift/end' => [404, 'not_found'], 'GET deliveries' => [200, null],
            'GET deliveries/*' => [404, 'not_found'], 'POST deliveries/*' => [404, 'not_found'], 'POST sync' => [403, 'device_invalid'],
            'GET dispatch/couriers/live' => [200, null], 'POST dispatch/couriers/*' => [404, 'not_found'], 'GET dispatch/deliveries' => [200, null],
            'POST dispatch/deliveries/*' => [404, 'not_found'], 'GET dispatch/issues' => [200, null], 'POST dispatch/issues/*' => [404, 'not_found'],
            'GET dispatch/settings' => [200, null], 'PUT dispatch/settings' => [200, null],
            // K2: the courier of the fixtures is nobody of this store
            'GET cash' => [200, null], 'GET earnings' => [200, null], 'GET dispatch/cash' => [200, null], 'GET dispatch/earnings' => [200, null], 'POST dispatch/earnings/*' => [404, 'not_found'],
            'GET dispatch/cash/*' => [404, 'not_found'], 'PUT dispatch/cash/*' => [404, 'not_found'], 'POST dispatch/cash/*' => [404, 'not_found'],
        ];
        foreach (CourierContract::names() as $name) {
            $fixture = CourierContract::fixture($name);
            // error.404.not_found is the answer to a path that is no route's: test_a_malformed_path_is_404_in_the_envelope
            if (!isset($fixture['request']) || in_array($fixture['status'], [400, 401, 422], true) || $name === 'error.404.not_found') {
                continue;
            }
            $request = $fixture['request'];
            // pos.*: CashTillContractTest; order.*: CashCallSitesTest; the positions: TrackingContractTest
            if (preg_match('#^/api/v1/(courier|dispatch)/#', $request['path']) !== 1 || str_ends_with($request['path'], '/courier/locations')) {
                continue;
            }
            $payload = $request['method'] === 'GET' ? array_filter($request['query'] ?? [], fn ($value) => $value !== null) : ($request['body'] ?? []);
            // The samples' couriers (41 to 43) may be ids this run gave its own people: a courier who is nobody
            $path = (string) preg_replace('#/(cash|couriers|earnings)/\d+/#', '/$1/999999999/', $request['path']);
            $response = $this->actingAs($this->owner, 'sanctum')->json($request['method'], $path, $payload, ['Idempotency-Key' => (string) Str::uuid()]);
            $route = preg_match('#^/api/v1/(dispatch/couriers/live|courier/(?:shift/(?:start|end)|[a-z]+)|dispatch/[a-z]+)(/.+)?$#', $request['path'], $m) === 1
                ? $request['method'] . ' ' . preg_replace('#^courier/#', '', $m[1]) . (isset($m[2]) ? '/*' : '') : $request['path'];
            $this->assertArrayHasKey($route, $handled, $name);
            $this->assertSame($handled[$route], [$response->status(), $response->json('data.reason')], "{$name}: " . $response->getContent());
        }
    }

    /**
     * Review M5: an owner's 4-digit PIN session on a shared terminal opens no courier shift and changes no courier
     * setting; the same person's own sign-in does.
     */
    public function test_a_tills_pin_session_is_refused_on_every_route(): void
    {
        $this->courierApp(true);
        $pin = $this->owner->createToken(TokenService::STAFF_SESSION_NAME, [TokenService::STAFF_SESSION_ABILITY])->plainTextToken;
        $own = $this->owner->createToken('app')->plainTextToken;

        foreach (array_keys(self::ROUTES) as $key) {
            $response = $this->withToken($pin)->call_($key, null, [], true)->assertStatus(403);
            $this->assertSame('staff_session_not_allowed', $response->json('data.reason'), $key);
            $this->assertNotSame(403, $this->withToken($own)->call_($key, null, [], true)->status(), $key);
        }
    }

    /**
     * Review m21: `data` of a refusal is an object on these routes, the rate limit's too.
     */
    public function test_too_many_requests_answers_an_empty_object(): void
    {
        $this->courierApp(true);
        config(['courier.rate_limit_per_minute' => 1]);
        $this->call_('GET courier/me', $this->courier, [], false)->assertOk();
        $response = $this->call_('GET courier/me', $this->courier, [], false)->assertStatus(429);
        $this->assertStringContainsString('"data":{}', (string) $response->getContent());
        $this->assertSame(array_keys(CourierContract::response('error.429.too_many_requests')), array_keys($response->json()));
        $response->assertHeader('Retry-After');
    }

    /**
     * Only an empty `data` of a refusal is touched: a success may answer a list (GET /dispatch/couriers/live).
     */
    public function test_the_envelope_leaves_a_success_and_a_filled_refusal_alone(): void
    {
        $through = fn (array $body, int $status) => (new \App\Domain\Courier\Http\Middleware\CourierEnvelope())
            ->handle(\Illuminate\Http\Request::create('/'), fn () => response()->json($body, $status))->getContent();

        $this->assertSame('{"success":true,"data":[]}', $through(['success' => true, 'data' => []], 200));
        $this->assertSame('{"success":false,"data":{}}', $through(['success' => false, 'data' => []], 403));
        $this->assertSame('{"success":false,"data":{"reason":"x","decisions":[]}}', $through(['success' => false, 'data' => ['reason' => 'x', 'decisions' => []]], 422));
        $this->assertSame('{"message":"Unauthenticated."}', $through(['message' => 'Unauthenticated.'], 401));
    }

    /**
     * Review m12, m14: an id that cannot be one (no UUID, a number no bigint holds) is a 404 in the API's envelope,
     * before the handler; elsewhere in the API an unknown path answers what it did.
     */
    public function test_a_malformed_path_is_404_in_the_envelope(): void
    {
        $this->courierApp(true);
        $fixture = CourierContract::fixture('error.404.not_found');
        $this->assertSame(404, $fixture['status']);

        foreach (array_keys(self::ROUTES) as $key) {
            if (!str_contains($key, '{')) {
                continue;
            }
            [$method, $uri] = explode(' ', $key);
            $noId = ['sardor', '-1', '12345678901234567890123', '9999999999999999999'];
            foreach (['{uuid}' => ['12', 'not-a-uuid'], '{id}' => $noId, '{courier_id}' => $noId] as $parameter => $bad) {
                foreach (str_contains($uri, $parameter) ? $bad : [] as $value) {
                    $this->app['auth']->forgetGuards();
                    $response = $this->actingAs($this->owner, 'sanctum')
                        ->json($method, '/api/v1/' . str_replace($parameter, $value, $uri), [], ['Idempotency-Key' => (string) Str::uuid()]);
                    $response->assertStatus(404);
                    $this->assertSame($fixture['response'], $response->json(), "{$key}: {$value}");
                }
            }
        }
        $this->assertArrayNotHasKey('success', $this->getJson('/api/v1/no-such-route')->assertStatus(404)->json());
        $this->assertArrayNotHasKey('success', $this->getJson('/api/v1/couriers/no-such-route')->assertStatus(404)->json());
    }

    /**
     * Review m11: what a well-formed batch is. The phone's clock may be wrong by any amount (the server shifts every
     * time by `sent_at`), so only a time no calendar of a phone gives is refused.
     */
    public function test_a_sync_batch_is_checked_before_any_op_is_applied(): void
    {
        $this->courierApp(true);
        $good = CourierContract::fixture('courier.sync')['request']['body'];
        $send = fn (array $changes) => $this->call_('POST courier/sync', $this->courier, array_replace_recursive($good, $changes), true);

        foreach (['2027-01-15T09:45:00Z', '2027-01-15T09:45:00.123Z', '2027-01-15T09:45:00.123456Z', '2027-01-15T14:45:00.123+05:00', '2012-01-01T00:00:03.000Z', '2031-06-01T00:00:00.000Z'] as $time) {
            // Well formed: the next thing asked is the device of the token (this sign-in has none)
            $this->assertSame('device_invalid', $send(['sent_at' => $time, 'ops' => [['occurred_at' => $time]]])->assertStatus(403)->json('data.reason'), $time);
        }
        foreach ([
            'op_id of another version' => ['ops.0.op_id', ['ops' => [['op_id' => '7b6d1f1e-52a4-4d0e-9f0b-3f5d7c9e1a01']]]],
            'the same op_id twice' => ['ops.0.op_id', ['ops' => [1 => ['op_id' => $good['ops'][0]['op_id']]]]],
            'the same op_id twice, in capitals' => ['ops.0.op_id', ['ops' => [1 => ['op_id' => strtoupper($good['ops'][0]['op_id'])]]]],
            'the same seq twice' => ['ops.0.seq', ['ops' => [1 => ['seq' => $good['ops'][0]['seq']]]]],
            'lat without lng' => ['ops.0.payload.lng', ['ops' => [['payload' => ['lat' => 41.3]]]]],
            'lng without lat' => ['ops.0.payload.lat', ['ops' => [['payload' => ['lng' => 69.2]]]]],
            'the year 9999' => ['ops.0.occurred_at', ['ops' => [['occurred_at' => '9999-01-01T00:00:00.000Z']]]],
            'words' => ['ops.0.occurred_at', ['ops' => [['occurred_at' => 'tomorrow']]]],
            'a day without a time' => ['sent_at', ['sent_at' => '2027-01-15']],
            'a time without a zone' => ['sent_at', ['sent_at' => '2027-01-15T09:45:00']],
        ] as $what => [$field, $changes]) {
            $response = $send($changes)->assertStatus(422);
            $this->assertArrayHasKey($field, $response->json('errors'), "{$what}: " . $response->getContent());
        }
    }

    /**
     * Review m14: money in whole so'm, a reason in words for `other`, no reason of the system's own.
     */
    public function test_the_small_rules_of_the_bodies(): void
    {
        $this->courierApp(true);
        foreach (['0.005', '1e9', '-1', 0.005] as $bad) {
            foreach (['pay_amount', 'cash_limit'] as $field) {
                $this->assertArrayHasKey($field, $this->call_('PUT dispatch/settings', $this->owner, [$field => $bad], true)->assertStatus(422)->json('errors'), "{$field} {$bad}");
            }
        }
        foreach (['7000.50', 7000.5] as $tiyin) {
            foreach (['pay_amount', 'cash_limit'] as $field) {
                $this->assertSame([WholeSom::MESSAGE], $this->call_('PUT dispatch/settings', $this->owner, [$field => $tiyin], true)->assertStatus(422)->json("errors.{$field}"));
            }
        }
        foreach (['7000', '7000.00', 7000, 0] as $fine) {
            $this->assertSame(200, $this->call_('PUT dispatch/settings', $this->owner, ['pay_amount' => $fine, 'cash_limit' => $fine], true)->status(), (string) $fine);
        }

        $decline = 'POST courier/deliveries/{uuid}/decline';
        $this->assertArrayHasKey('note', $this->call_($decline, $this->courier, ['reason' => 'other'], true)->assertStatus(422)->json('errors'));
        // Well formed: the handler is asked, and no such delivery is this courier's
        $this->assertSame('not_found', $this->call_($decline, $this->courier, ['reason' => 'other', 'note' => 'Bolam kasal'], true)->assertStatus(404)->json('data.reason'));
        // no_answer is written by ExpireDeliveryOffers, never picked by a courier (M2)
        $this->assertArrayHasKey('reason', $this->call_($decline, $this->courier, ['reason' => 'no_answer'], true)->assertStatus(422)->json('errors'));

        foreach (['reassign' => ['courier_id' => 42], 'pickup' => [], 'release' => [], 'resolve-failure' => ['decision' => 'retry'], 'override-confirm' => ['reason' => 'Kod yo\'q'], 'returned' => ['result' => 'received']] as $action => $body) {
            $route = "POST dispatch/deliveries/{uuid}/{$action}";
            // Well formed: the handler is asked, and this store has no such delivery
            $this->assertSame('not_found', $this->call_($route, $this->owner, $body + ['version' => 3], true)->assertStatus(404)->json('data.reason'), $action);
            $this->assertArrayHasKey('version', $this->call_($route, $this->owner, $body + ['version' => 0], true)->assertStatus(422)->json('errors'), $action);
        }
    }

    /**
     * K2-S0: the bodies about cash. An amount is above zero in whole so'm; a limit may be 0 or null, but is
     * always said; the days of the earnings are the history's.
     */
    public function test_the_small_rules_of_the_cash_bodies(): void
    {
        $this->courierApp(true);
        $this->travelTo('2027-01-15 09:00:00');
        $bodies = [
            'POST dispatch/cash/{courier_id}/receive' => ['counted_amount', []],
            'POST dispatch/cash/{courier_id}/payout' => ['amount', []],
            'POST dispatch/cash/{courier_id}/shortage' => ['amount', ['reason' => 'Kamomad']],
            'POST dispatch/cash/{courier_id}/charge' => ['amount', ['reason' => 'Kamomad']],
        ];
        foreach ($bodies as $key => [$field, $rest]) {
            foreach (['0', '-5', '0.005', '1e9', 'abc', '10000000000', null] as $bad) {
                $this->assertArrayHasKey($field, $this->call_($key, $this->owner, [$field => $bad] + $rest, true)->assertStatus(422)->json('errors'), "{$key} " . json_encode($bad));
            }
            foreach (['85000.50', 85000.5, '0.01'] as $tiyin) {
                $this->assertSame([WholeSom::MESSAGE], $this->call_($key, $this->owner, [$field => $tiyin] + $rest, true)->assertStatus(422)->json("errors.{$field}"), "{$key} " . json_encode($tiyin));
            }
            foreach (['85000', '85000.00', 85000] as $fine) {
                $this->assertNotSame(422, $this->call_($key, $this->owner, [$field => $fine] + $rest, true)->status(), "{$key} " . json_encode($fine));
            }
        }
        // A charge is for a reason; its order may be left out
        $charge = fn (array $body) => $this->call_('POST dispatch/cash/{courier_id}/charge', $this->owner, $body + ['amount' => '40000.00', 'reason' => 'Kamomad'], true);
        foreach (['reason' => [null, '', str_repeat('a', 256)], 'order_uuid' => ['K7M2QX', 5]] as $field => $wrong) {
            foreach ($wrong as $bad) {
                $this->assertArrayHasKey($field, $charge([$field => $bad])->assertStatus(422)->json('errors'), (string) json_encode($bad));
            }
        }
        $this->assertNotSame(422, $charge(['order_uuid' => null])->status());
        $limit = 'PUT dispatch/cash/{courier_id}/limit';
        foreach ([[], ['cash_limit' => '-1'], ['cash_limit' => '0.005'], ['cash_limit' => '200000.50']] as $bad) {
            $this->assertArrayHasKey('cash_limit', $this->call_($limit, $this->owner, $bad, true)->assertStatus(422)->json('errors'), (string) json_encode($bad));
        }
        foreach ([null, 0, '200000.00'] as $fine) {
            $this->assertNotSame(422, $this->call_($limit, $this->owner, ['cash_limit' => $fine], true)->status(), (string) json_encode($fine));
        }
        $earnings = fn (array $query) => $this->call_('GET courier/earnings', $this->courier, $query, false);
        foreach ([[], ['from' => '2026-10-17', 'to' => '2027-01-15'], ['to' => '2020-01-01']] as $fine) {
            $this->assertNotSame(422, $earnings($fine)->status(), (string) json_encode($fine));
        }
        foreach ([['from' => '2026-10-16', 'to' => '2027-01-15'], ['from' => '2026-01-01'], ['from' => '2027-02-01'], ['from' => '2027-01-02', 'to' => '2027-01-01']] as $bad) {
            $this->assertSame('validation', $earnings($bad)->assertStatus(422)->json('data.reason'), (string) json_encode($bad));
        }
    }

    /**
     * Review m14: the days of the history. Left out: the last 30 days up to today, in the store's time zone; at most
     * 90 days from `from` to `to`.
     */
    public function test_the_history_reads_thirty_days_by_default_and_ninety_at_most(): void
    {
        $this->courierApp(true);
        // 22:30 UTC is already the next day in Tashkent
        $this->travelTo('2027-01-14 22:30:00');
        $range = fn (array $query) => array_map(fn ($day) => $day->format('Y-m-d'), CourierDeliveriesRequest::days($query['from'] ?? null, $query['to'] ?? null, 'Asia/Tashkent'));
        $this->assertSame(['2026-12-17', '2027-01-15'], $range([]));
        $this->assertSame(['2027-01-01', '2027-01-15'], $range(['from' => '2027-01-01']));
        $this->assertSame(['2026-10-11', '2026-11-09'], $range(['to' => '2026-11-09']));
        $this->assertSame(['2026-10-01', '2026-10-05'], $range(['from' => '2026-10-01', 'to' => '2026-10-05']));

        $ask = fn (array $query) => $this->call_('GET courier/deliveries', $this->courier, ['scope' => 'history'] + $query, false);
        foreach ([[], ['from' => '2026-10-01', 'to' => '2026-12-30'], ['to' => '2020-01-01'], ['from' => '2027-01-15']] as $fine) {
            $this->assertSame(['deliveries' => [], 'rev' => null, 'next_cursor' => null], $ask($fine)->assertOk()->json('data'), (string) json_encode($fine));
        }
        foreach ([['from' => '2026-10-01', 'to' => '2026-12-31'], ['from' => '1997-01-01', 'to' => '2027-01-01'], ['from' => '2026-01-01'], ['from' => '2027-02-01'], ['from' => '2027-01-02', 'to' => '2027-01-01']] as $bad) {
            $this->assertSame('validation', $ask($bad)->assertStatus(422)->json('data.reason'), (string) json_encode($bad));
        }
    }

    /**
     * @return array<string, RoutingRoute> "METHOD uri" (uri without api/v1/) => route
     */
    private function courierRoutes(): array
    {
        $routes = [];
        foreach (Route::getRoutes() as $route) {
            if (preg_match('#^api/v1/((courier|dispatch)/.*)$#', $route->uri(), $m) === 1 && !in_array($route->methods()[0] . ' ' . $m[1], self::APART, true)) {
                $routes[$route->methods()[0] . ' ' . $m[1]] = $route;
            }
        }

        return $routes;
    }

    /**
     * The route's middleware as the route files name it (ConditionalGet's class string shortened to etag:<scope>).
     *
     * @return list<string>
     */
    private function middlewareOf(RoutingRoute $route): array
    {
        return array_map(function ($middleware) {
            $this->assertIsString($middleware);
            if (str_starts_with($middleware, ConditionalGet::class)) {
                [, $arguments] = explode(':', $middleware, 2);
                $this->assertSame(ConditionalGet::using(explode(',', $arguments)[0], 120), $middleware);

                return 'etag:' . explode(',', $arguments)[0];
            }

            return $middleware;
        }, $route->gatherMiddleware());
    }

    /**
     * Calls the route named "METHOD uri". $body: sent as it is, or, with $wellFormed, the route's own sample body.
     */
    private function call_(string $key, ?\App\Models\User $user, array $body, bool $withKey, bool $wellFormed = false): TestResponse
    {
        [$method, $uri] = explode(' ', $key);
        // Ids no test run reaches: 41 may be a member of this very store
        $uri = '/api/v1/' . str_replace(['{uuid}', '{id}', '{courier_id}'], [self::UUID, '2000000041', '2000000041'], $uri);
        if ($wellFormed) {
            $sample = self::ROUTES[$key][1];
            $body = is_string($sample) ? CourierContract::fixture($sample)['request']['body'] : $sample;
        }
        // A fresh guard state per call: the loop signs different people in
        $this->app['auth']->forgetGuards();
        if ($user !== null) {
            $this->actingAs($user, 'sanctum');
        }

        return $this->json($method, $uri, $body, $withKey ? ['Idempotency-Key' => (string) Str::uuid()] : []);
    }

    /**
     * Plan section 4 "Majburiy yangilanish": 426 app_outdated is answered by `me` and `shift/start` only. A delivery
     * under way is never stopped by the app's version: no other controller of the courier app or of the dispatch
     * routes names the version or the release registry (PosReleaseRouteInventoryTest lists the two on purpose).
     */
    public function test_only_me_and_shift_start_may_answer_app_outdated(): void
    {
        $offenders = [];
        foreach (glob(app_path('Domain/Courier/Http/Controllers') . '/*.php') ?: [] as $file) {
            if (basename($file) !== 'CourierController.php' && preg_match('/app_outdated|AppVersion|PosAppRelease|426/', (string) file_get_contents($file)) === 1) {
                $offenders[] = basename($file);
            }
        }
        $this->assertSame([], $offenders);

        $source = (string) file_get_contents(app_path('Domain/Courier/Http/Controllers/CourierController.php'));
        $this->assertSame(2, substr_count($source, 'ApiDocResponse(426'), 'me and shift/start, not shift/end');
        $end = substr($source, (int) strpos($source, 'function shiftEnd'));
        $this->assertStringNotContainsString('426', $end);
    }
}
