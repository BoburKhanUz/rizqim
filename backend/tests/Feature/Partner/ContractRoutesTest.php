<?php

namespace Tests\Feature\Partner;

use App\Domain\Partner\Http\PartnerShapes;
use App\Enums\DeviceType;
use App\Enums\UserRole;
use App\Http\Middleware\ConditionalGet;
use App\Http\Middleware\EnsureIdempotency;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Tests\Feature\AccessFixtures;
use Tests\Support\PartnerContract;
use Tests\TestCase;

/**
 * Phase 8, H0-S0, H1-S0 and H2-S0 (docs/PHASE8_PLAN.md 6.2): the routes of waves H0 to H2 as the plan froze them: exactly
 * these, each behind its real guards, a malformed body refused before anything else. What they do: AlertAnswerTest,
 * AlertSettingsTest; H1: AppBootstrapTest, CancelPreviewTest (`expect_status` of an older route: ExpectStatusTest).
 */
class ContractRoutesTest extends TestCase
{
    use AccessFixtures;
    use PartnerFixtures;
    use RefreshDatabase;

    private const ORDER = '5f0c7a52-8d1b-4a53-9a55-1c2f6f1a0001';

    private const DEVICE = ['device_uuid' => '0198c0de-3333-7000-8000-000000000001'];

    private const GROUP = ['api', 'partner.envelope', 'auth:sanctum', 'not-staff-session', 'staff.store', 'tenant', 'feature:partner_app', 'throttle:api'];

    private const POS_GROUP = ['api', 'partner.envelope', 'auth:sanctum', 'staff.store', 'tenant', 'feature:partner_app', 'throttle:api'];

    /**
     * method + uri => [what follows the group's middleware, a well-formed body, malformed bodies (none: the route takes
     * no body), the fixture of its 200]
     */
    private const ROUTES = [
        'GET staff/alerts' => [['permission:orders.manage', 'etag:branch'], [], [['branch_id' => 'all'], ['branch_id' => 0]], 'alerts.list'],
        'POST staff/alerts/{id}/ack' => [['permission:orders.manage'], [], [], 'alerts.ack'],
        'POST staff/alerts/{id}/mute' => [[], self::DEVICE, [[], ['device_uuid' => 'phone-1']], 'alerts.mute'],
        'POST staff/alerts/test' => [['throttle:partner-alert-test'], [], [], 'alerts.test'],
        'POST staff/alerts/test/confirm' => [[], self::DEVICE, [[], ['device_uuid' => 7]], 'alerts.test_confirm'],
        'POST staff/alerts/receipts' => [[], 'alerts.receipts', [[], self::DEVICE, self::DEVICE + ['channel_enabled' => true], self::DEVICE + ['channel_enabled' => true, 'items' => [['alert_id' => 1]]]], 'alerts.receipts'],
        'POST pos/order-alerts/{order_uuid}/ack' => [['permission:orders.manage,kitchen.manage', EnsureIdempotency::class . ':pos.order_alerts.ack,optional'], [], [], 'pos_alerts.ack'],
        'GET me/order-alert-subscriptions' => [[], [], [], 'subscriptions.show'],
        'PUT me/order-alert-subscriptions' => [[], ['subscriptions' => []], [[], ['subscriptions' => [['branch_id' => 1]]], ['subscriptions' => [['mode' => 'ring']]], ['subscriptions' => [['branch_id' => 1, 'mode' => 'loud']]]], 'subscriptions.update'],
        'PUT me/order-alert-away' => [[], ['until' => null], [[], ['until' => 'tomorrow']], 'away.set'],
        // H1
        'GET staff/app/bootstrap' => [[], [], [], 'app.bootstrap'],
        'GET staff/orders/{uuid}/cancel-preview' => [['permission:orders.cancel'], ['status' => 'canceled'], [[], ['status' => 'accepted']], 'orders.cancel_preview'],
        // H2
        'POST owner/branches/{id}/pause' => [
            ['permission:branches.manage'], ['minutes' => 30],
            [[], ['minutes' => 45], ['minutes' => null], ['until_close' => false], ['minutes' => 30, 'until_close' => true]], 'pause.start',
        ],
        'DELETE owner/branches/{id}/pause' => [['permission:branches.manage'], [], [], 'pause.end'],
        'GET partner/today' => [['permission:reports.view'], [], [['branch_id' => 'all'], ['branch_id' => 0]], 'today'],
        'GET partner/alert-settings' => [['permission:orders.manage'], ['branch_id' => 12], [[], ['branch_id' => 0]], 'alert_settings.show'],
        'PUT partner/alert-settings' => [['permission:settings.manage'], ['branch_id' => 12, 'sms_enabled' => true], [[], ['branch_id' => 12], ['sms_enabled' => true], ['branch_id' => 12, 'sms_enabled' => 'maybe']], 'alert_settings.update'],
        'POST partner/alert-settings/sms-phones' => [
            ['permission:settings.manage', 'throttle:otp-send'], 'sms_phones.send',
            [[], ['branch_id' => 12], ['branch_id' => 12, 'phone' => '930000009'], ['branch_id' => 12, 'phone' => '+79300000009'], ['phone' => '+998930000009']], 'sms_phones.send',
        ],
        'POST partner/alert-settings/sms-phones/confirm' => [
            ['permission:settings.manage', 'throttle:otp-verify'], 'sms_phones.confirm',
            [[], ['branch_id' => 12, 'phone' => '+998930000009'], ['branch_id' => 12, 'phone' => '+998930000009', 'code' => '12345'], ['branch_id' => 12, 'phone' => '+998930000009', 'code' => 123456]], 'sms_phones.confirm',
        ],
        'DELETE partner/alert-settings/sms-phones/{n}' => [['permission:settings.manage'], ['branch_id' => 12], [[]], 'sms_phones.remove'],
    ];

    /**
     * Routes frozen but not built: they would answer 501 `not_implemented` and the document would say so
     * (ContractSpecTest). None: H2-S3 built the last ones. A wave that freezes routes first lists them here.
     *
     * @var list<string>
     */
    public const NOT_BUILT = [];

    /** What the action itself answers to those bodies (an unknown alert or branch, a phone that is not the caller's); the rest 200 */
    private const ANSWERS = [
        'POST staff/alerts/{id}/ack' => [404, 'not_found'],
        'POST staff/alerts/{id}/mute' => [403, 'device_mismatch'],
        'POST staff/alerts/test/confirm' => [403, 'device_mismatch'],
        'POST staff/alerts/receipts' => [403, 'device_mismatch'],
        'POST pos/order-alerts/{order_uuid}/ack' => [404, 'not_found'],
        'GET staff/orders/{uuid}/cancel-preview' => [404, 'not_found'],
        // No such branch: what they do with one is in BranchPauseTest and AlertSmsSettingsTest
        'POST owner/branches/{id}/pause' => [404, 'not_found'],
        'DELETE owner/branches/{id}/pause' => [404, 'not_found'],
        'GET partner/alert-settings' => [404, 'not_found'],
        'PUT partner/alert-settings' => [404, 'not_found'],
        'POST partner/alert-settings/sms-phones' => [404, 'not_found'],
        'POST partner/alert-settings/sms-phones/confirm' => [404, 'not_found'],
        'DELETE partner/alert-settings/sms-phones/{n}' => [404, 'not_found'],
    ];

    /** Routes that are the owner's and the managers' by role, not by a permission: anybody else 403 role_not_supported */
    private const BY_ROLE = ['GET staff/app/bootstrap'];

    protected function setUp(): void
    {
        parent::setUp();
        // The day of the fixtures
        Carbon::setTestNow('2027-01-15T08:00:00Z');
        $this->setUpLifecycleStore();
    }

    public function test_the_waves_have_exactly_these_routes_behind_these_guards(): void
    {
        $found = array_map(fn (RoutingRoute $route) => $this->middlewareOf($route), $this->partnerRoutes());
        $expected = [];
        foreach (self::ROUTES as $key => [$own]) {
            $expected[$key] = array_merge(str_contains($key, ' pos/') ? self::POS_GROUP : self::GROUP, $own);
        }
        ksort($found);
        ksort($expected);
        $this->assertSame($expected, $found);
        // Nothing of an answer is kept anywhere: each may simply be sent twice. Only the till's route takes the
        // (optional) key, as every /pos change does (ApiDocsSpecTest)
        $this->assertSame(['POST pos/order-alerts/{order_uuid}/ack'], array_keys(array_filter($found, fn (array $middleware) => preg_grep('/idempoten/i', $middleware) !== [])));
    }

    public function test_every_body_is_a_form_request_and_every_path_parameter_is_constrained(): void
    {
        foreach ($this->partnerRoutes() as $key => $route) {
            $method = new \ReflectionMethod($route->getController(), $route->getActionMethod());
            $types = array_map(fn (\ReflectionParameter $p) => (string) $p->getType(), $method->getParameters());
            $forms = array_filter($types, fn (string $type) => is_subclass_of($type, FormRequest::class));
            $this->assertCount(self::ROUTES[$key][2] === [] ? 0 : 1, $forms, "{$key}: its body is described by a FormRequest");
            foreach ($route->parameterNames() as $name) {
                $this->assertArrayHasKey($name, $route->wheres, "{$key}: {{$name}} is not constrained");
            }
            // Scramble: a service is never injected into a controller action (it would be documented as a parameter)
            foreach ($types as $type) {
                $this->assertTrue($type === 'string' || $type === \Illuminate\Http\Request::class || is_subclass_of($type, FormRequest::class), "{$key}: the action takes {$type}");
            }
        }
        $this->partnerApp(true);
        $this->actingAs($this->owner, 'sanctum');
        foreach (['/staff/alerts/test-1/ack', '/staff/alerts/1234567890123456789012/mute', '/pos/order-alerts/12/ack'] as $path) {
            $this->postJson("/api/v1{$path}", self::DEVICE)->assertNotFound();
        }
    }

    public function test_without_a_sign_in_every_route_is_401(): void
    {
        foreach (array_keys(self::ROUTES) as $key) {
            $this->assertSame(PartnerContract::response('error.401.unauthenticated'), $this->send($key, null)->assertStatus(401)->json(), $key);
        }
    }

    public function test_a_store_without_the_flag_is_refused_on_every_route_before_anything_else(): void
    {
        // Flag off (the default): the owner holds every permission and sends a malformed body
        foreach (self::ROUTES as $key => [, , $malformed]) {
            $response = $this->send($key, $this->owner, $malformed[0] ?? [])->assertStatus(403);
            $this->assertSame(PartnerContract::response('error.403.partner_app_off'), $response->json(), $key);
        }
    }

    public function test_who_may_call(): void
    {
        $this->partnerApp(true);
        config(['partner.alerts.test.per_hour' => 100]);
        $may = function (string $key, User $user) {
            $this->freshLimits($key);

            return $this->reached($key, $this->send($key, $user));
        };
        $cook = $this->makeStaff(UserRole::COOK, $this->branch);
        $customer = $this->makeCustomer();

        foreach (self::ROUTES as $key => [$own]) {
            $this->assertTrue($may($key, $this->owner), "{$key}: owner");
            // The store's settings (whose phones get SMS) are the owner's
            $this->assertSame(!in_array('permission:settings.manage', $own, true), $may($key, $this->manager), "{$key}: manager");
            // A customer is no member of any store's staff
            $this->freshLimits($key);
            $this->send($key, $customer)->assertStatus(403);
            if (in_array($key, self::BY_ROLE, true)) {
                foreach ([$this->courier, $cook] as $other) {
                    $this->assertSame(PartnerContract::response('app.bootstrap.403.role_not_supported'), $this->send($key, $other)->assertStatus(403)->json(), $key);
                }

                continue;
            }
            // A courier holds neither permission, a cook kitchen.manage: the kitchen display's "seen"
            $guarded = preg_grep('/^permission:/', $own) !== [];
            $this->assertSame(!$guarded, $may($key, $this->courier), "{$key}: courier");
            $this->assertSame(!$guarded || str_contains($key, ' pos/'), $may($key, $cook), "{$key}: cook");
            if ($guarded) {
                $this->freshLimits($key);
                $refusal = $this->send($key, $this->courier)->assertStatus(403);
                $this->assertSame(PartnerContract::response('error.403.forbidden'), $refusal->json(), $key);
                $this->assertStringContainsString('"data":{}', (string) $refusal->getContent(), "{$key}: an empty object, never a list");
            }
        }
    }

    public function test_a_staff_pin_session_on_a_terminal_has_the_pos_route_only(): void
    {
        $this->partnerApp(true);
        $terminal = $this->pairTerminal($this->owner, $this->branch, DeviceType::KDS);
        $cook = $this->givePin($this->makeStaff(UserRole::COOK, $this->branch));
        $session = $this->bearerJson('POST', "/api/v1/devices/{$terminal['device']->uuid}/staff-session", $terminal['token'], ['user_id' => $cook->id, 'pin' => '4831'])->assertSuccessful()->json('data.token');
        $this->assertIsString($session);

        foreach (self::ROUTES as $key => $_) {
            [$method, $uri] = $this->target($key);
            $response = $this->bearerJson($method, $uri, $session, $this->body($key));
            if (str_contains($key, ' pos/')) {
                $this->assertTrue($this->reached($key, $response), (string) $response->getContent());
            } else {
                $this->assertSame(PartnerContract::response('error.403.staff_session_not_allowed'), $response->assertStatus(403)->json(), $key);
            }
        }
    }

    public function test_a_malformed_body_is_422_in_the_validation_envelope(): void
    {
        $this->partnerApp(true);
        $this->assertSame(PartnerContract::response('error.422.validation'), $this->send('POST staff/alerts/test/confirm', $this->owner, [])->assertStatus(422)->json());

        foreach (self::ROUTES as $key => [, , $malformed]) {
            foreach ($malformed as $body) {
                $this->freshLimits($key);
                $response = $this->send($key, $this->owner, $body)->assertStatus(422);
                $this->assertSame(['success', 'message', 'errors', 'data'], array_keys($response->json()), $key);
                $this->assertSame('validation', $response->json('data.reason'), $key);
                $this->assertSame($response->json('errors'), $response->json('data.errors'), $key);
            }
        }
    }

    public function test_the_receipts_take_what_the_phone_really_sends(): void
    {
        $this->partnerApp(true);
        $sample = ['device_uuid' => $this->phone($this->owner)->uuid] + PartnerContract::fixture('alerts.receipts')['request']['body'];
        $send = fn (array $over) => $this->send('POST staff/alerts/receipts', $this->owner, $over + $sample)->status();
        $item = fn (array $over) => ['items' => [$over + $sample['items'][0]]];

        $this->assertSame(200, $send(['items' => []]), 'an empty list reports channel_enabled alone');
        $this->assertSame(200, $send(['items' => array_fill(0, 50, $sample['items'][0])]), 'the same receipt twice is no error');
        $this->assertSame(422, $send(['items' => array_fill(0, 51, $sample['items'][0])]));
        $this->assertSame(200, $send($item(['received_at' => '2027-01-15T13:01:00+05:00'])));
        $this->assertSame(422, $send($item(['received_at' => '2027-01-15T08:01:00.412'])), 'a time without a zone');
        $this->assertSame(422, $send($item(['received_at' => '2027-13-45T08:01:00Z'])));
        foreach (['alert_id' => 'test', 'seq' => 0, 'clock' => 'server', 'shown' => 'yes', 'priority' => 'urgent', 'dnd' => null] as $field => $value) {
            $this->assertSame(422, $send($item([$field => $value])), $field);
        }
    }

    public function test_the_subscriptions_name_a_branch_once_and_away_ends_within_seven_days(): void
    {
        $this->partnerApp(true);
        $put = fn (array $rows) => $this->send('PUT me/order-alert-subscriptions', $this->owner, ['subscriptions' => $rows]);
        $this->assertSame(200, $put([])->status());
        $put([['branch_id' => 1, 'mode' => 'ring'], ['branch_id' => 1, 'mode' => 'off']])->assertStatus(422);
        $put([['branch_id' => null, 'mode' => 'ring'], ['branch_id' => 1, 'mode' => 'off'], ['branch_id' => null, 'mode' => 'off']])
            ->assertStatus(422)->assertJsonPath('data.reason', 'validation')->assertJsonStructure(['errors' => ['subscriptions.2.branch_id']]);

        $away = fn (?string $until) => $this->send('PUT me/order-alert-away', $this->owner, ['until' => $until])->status();
        $this->assertSame(200, $away(null));
        $this->assertSame(200, $away('2027-01-22T08:00:00.000Z'));
        $this->assertSame(200, $away('2027-01-15T15:00:00.000+05:00'));
        $this->assertSame(422, $away('2027-01-22T08:30:00.000Z'), 'more than seven days');
        $this->assertSame(422, $away('2027-01-15T07:59:00.000Z'), 'in the past');
        $this->assertSame(422, $away('2027-01-15T12:00:00'), 'without a zone');
        // Or so many minutes: the server's clock counts, a phone whose clock is wrong too
        $body = fn (array $body) => $this->send('PUT me/order-alert-away', $this->owner, $body)->status();
        $this->assertSame(200, $body(['minutes' => 120]));
        $this->assertSame(200, $body(['minutes' => 7 * 24 * 60]));
        foreach ([['minutes' => 0], ['minutes' => 7 * 24 * 60 + 1], ['minutes' => 'two'], ['minutes' => null], ['minutes' => 120, 'until' => null], ['minutes' => 120, 'until' => '2027-01-15T12:00:00Z']] as $bad) {
            $this->assertSame(422, $body($bad), json_encode($bad));
        }
    }

    public function test_six_test_alarms_an_hour_per_person(): void
    {
        $this->partnerApp(true);
        for ($i = 0; $i < 6; $i++) {
            $this->assertSame(200, $this->send('POST staff/alerts/test', $this->owner)->status());
        }
        $refused = $this->send('POST staff/alerts/test', $this->owner)->assertStatus(429);
        $this->assertSame(PartnerContract::response('error.429.too_many_requests'), $refused->json());
        $this->assertStringContainsString('"data":{}', (string) $refused->getContent());
        $this->assertGreaterThan(0, (int) $refused->headers->get('Retry-After'));
        $this->assertSame(200, $this->send('POST staff/alerts/test', $this->manager)->status(), 'another person has their own six');
    }

    public function test_every_fixture_names_its_route_and_its_request_is_well_formed(): void
    {
        $this->partnerApp(true);
        foreach (self::ROUTES as $key => [, , , $name]) {
            $fixture = PartnerContract::fixture($name);
            [$method, $uri] = explode(' ', $key);
            $this->assertSame([200, $method], [$fixture['status'], $fixture['request']['method']], $name);
            $this->assertMatchesRegularExpression('#^/api/v1/' . preg_replace('#\\\{[a-z_]+\\\}#', '[0-9a-f-]+', preg_quote($uri, '#')) . '$#', $fixture['request']['path'], $name);
        }
        // The branches the fixtures name
        foreach ([12, 13, 14] as $id) {
            \App\Models\Branch::forceCreate(['id' => $id] + $this->branch->only(['store_id', 'name', 'latitude', 'longitude', 'radius_km', 'status']));
        }
        foreach (PartnerContract::names() as $name) {
            $fixture = PartnerContract::fixture($name);
            if (!isset($fixture['request']) || in_array($fixture['status'], [401, 422], true) && !str_contains($name, 'decision_required')) {
                continue;
            }
            $request = $fixture['request'];
            $this->freshLimits($request['path']);
            $response = $this->actingAs($this->owner, 'sanctum')->json($request['method'], $request['path'], $request['query'] ?? $request['body'] ?? []);
            // The fixtures' orders are nobody's here: 404 where the answer is about one. The state of a branch may be
            // another than the fixture's (closed already, no code asked for): a refusal of the action's own, never of
            // the request
            $this->assertContains($response->status(), str_contains($name, 'pause.') || str_starts_with($name, 'sms_phones.') ? [200, 403, 404, 409, 422] : [200, 403, 404], "{$name}: " . $response->getContent());
            $this->assertNotSame('validation', $response->json('data.reason'), $name);
        }
    }

    public function test_every_route_is_built(): void
    {
        $this->partnerApp(true);
        $this->assertSame([], self::NOT_BUILT);
        foreach (array_keys(self::ROUTES) as $key) {
            $this->freshLimits($key);
            $this->assertLessThan(500, $this->send($key, $this->owner)->status(), $key);
        }
    }

    public function test_one_code_a_minute_per_person_whatever_the_number(): void
    {
        $this->partnerApp(true);
        $key = 'POST partner/alert-settings/sms-phones';
        $codeTo = fn (int $n) => $this->send($key, $this->owner, ['branch_id' => 12, 'phone' => '+99893000000' . $n]);

        $this->assertNotSame(429, $codeTo(1)->status());
        $refused = $codeTo(2)->assertStatus(429);
        $this->assertStringContainsString('"data":{}', (string) $refused->getContent());
        $this->assertGreaterThan(0, (int) $refused->headers->get('Retry-After'));
        $this->travel(61)->seconds();
        $this->assertNotSame(429, $codeTo(3)->status());
    }

    public function test_the_shapes_have_no_optional_key(): void
    {
        foreach ((new \ReflectionClass(PartnerShapes::class))->getConstants() as $name => $shape) {
            $this->assertStringNotContainsString('?:', $shape, $name);
        }
    }

    /**
     * @return array<string, RoutingRoute> "METHOD uri" (uri without api/v1/) => route
     */
    private function partnerRoutes(): array
    {
        $routes = [];
        foreach (Route::getRoutes() as $route) {
            if (preg_match('#^api/v1/((staff/alerts|staff/app|pos/order-alerts|me/order-alert|partner/|owner/branches/\{id\}/pause).*)$#', $route->uri(), $m) === 1
                || str_starts_with((string) $route->getActionName(), 'App\\Domain\\Partner\\')) {
                $routes[$route->methods()[0] . ' ' . substr($route->uri(), strlen('api/v1/'))] = $route;
            }
        }

        return $routes;
    }

    /**
     * The route's middleware as the route file names it (ConditionalGet's class string shortened to etag:<scope>).
     *
     * @return list<string>
     */
    private function middlewareOf(RoutingRoute $route): array
    {
        return array_map(fn ($middleware) => $middleware === ConditionalGet::using('branch', 120) ? 'etag:branch' : $middleware, $route->gatherMiddleware());
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function target(string $key): array
    {
        [$method, $uri] = explode(' ', $key);

        return [$method, '/api/v1/' . str_replace(['{order_uuid}', '{uuid}', '{id}', '{n}'], [self::ORDER, self::ORDER, '41', '1'], $uri)];
    }

    /**
     * @return array<string, mixed> the route's own well-formed body
     */
    private function body(string $key): array
    {
        $sample = self::ROUTES[$key][1];

        return is_string($sample) ? PartnerContract::fixture($sample)['request']['body'] : $sample;
    }

    /** Past the guards and the body's validation, into the action. */
    private function reached(string $key, TestResponse $response): bool
    {
        [$status, $reason] = self::ANSWERS[$key] ?? [200, null];

        return [$response->status(), $response->json('data.reason')] === [$status, $reason];
    }

    /** One code a minute per person is no matter of the other tests. */
    private function freshLimits(string $key): void
    {
        if (str_contains($key, 'sms-phones')) {
            \Illuminate\Support\Facades\Cache::flush();
        }
    }

    private function send(string $key, ?User $user, ?array $body = null): TestResponse
    {
        [$method, $uri] = $this->target($key);
        // A fresh guard state per call: the loops sign different people in
        $this->app['auth']->forgetGuards();
        if ($user !== null) {
            $this->actingAs($user, 'sanctum');
        }

        return $this->json($method, $uri, $body ?? $this->body($key));
    }
}
