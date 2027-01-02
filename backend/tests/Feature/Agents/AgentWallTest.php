<?php

namespace Tests\Feature\Agents;

use App\Domain\Agents\Agents;
use App\Domain\Agents\AgentWall;
use App\Domain\Agents\Http\Middleware\EnterAgents;
use App\Domain\Agents\Models\Agent;
use App\Domain\Agents\Models\AgentPlace;
use App\Domain\Courier\Http\Middleware\CourierEnvelope;
use App\Enums\PlatformRole;
use App\Enums\UserRole;
use App\Http\Middleware\SetApiLocale;
use App\Models\Branch;
use App\Models\Order;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantRls;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route as ARoute;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\Feature\AccessFixtures;
use Tests\Feature\AdminFixtures;
use Tests\Feature\Tenancy\TenantRlsPolicyTest;
use Tests\TestCase;

/**
 * The wall between a RIZQIM field agent and everything else (docs/AGENTS.md): the token opens their own routes and no other, inside
 * those every store is shut until one is named, nobody else's token opens them, and a store has no right on the agents' tables.
 */
class AgentWallTest extends TestCase
{
    use AccessFixtures;
    use AdminFixtures;
    use AgentFixtures;
    use RefreshDatabase;

    /** What the wall opens, all of it. A new line here is a decision about a person who belongs to no store */
    private const OPEN = [
        'GET api/v1/agents/geocode/reverse', 'GET api/v1/agents/me', 'GET api/v1/agents/pay', 'GET api/v1/agents/places', 'GET api/v1/agents/places/{uuid}', 'GET api/v1/agents/places/{uuid}/photo/{kind}',
        'GET api/v1/agents/similar', 'GET api/v1/agents/today',
        'POST api/v1/agents/pay/disputes',
        'POST api/v1/agents/places/{uuid}/checks', 'POST api/v1/agents/places/{uuid}/consent', 'POST api/v1/agents/places/{uuid}/consent/send', 'POST api/v1/agents/places/{uuid}/contacted',
        'POST api/v1/agents/places/{uuid}/give-up', 'POST api/v1/agents/places/{uuid}/open', 'POST api/v1/agents/places/{uuid}/photo', 'POST api/v1/agents/places/{uuid}/pos-wanted',
        'POST api/v1/agents/places/{uuid}/submit', 'POST api/v1/agents/places/{uuid}/test-order', 'POST api/v1/agents/session',
        'POST api/v1/auth/logout',
        'PUT api/v1/agents/places/{uuid}',
    ];

    private Agent $agent;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpAgents();
        $this->agent = $this->makeAgent();
        $this->token = $this->agentToken($this->agent);
    }

    private function asToken(?string $token, string $method, string $uri): \Illuminate\Testing\TestResponse
    {
        $this->app['auth']->forgetGuards();
        $this->flushHeaders();

        return $this->json($method, $uri, [], array_filter(['Idempotency-Key' => (string) Str::uuid(), 'Authorization' => $token !== null ? "Bearer {$token}" : null]));
    }

    public function test_the_wall_opens_these_routes_and_no_other(): void
    {
        $open = [];
        foreach (Route::getRoutes()->getRoutes() as $route) {
            foreach (array_diff($route->methods(), ['HEAD']) as $method) {
                if (AgentWall::opens($route->uri())) {
                    $open[] = "{$method} {$route->uri()}";
                }
            }
        }
        sort($open);
        $this->assertSame(self::OPEN, $open);
    }

    /** Every route that asks who is there, called with the token: nobody (401), the broadcast channels and every guard included. */
    public function test_the_token_is_refused_by_every_other_route(): void
    {
        config(['customer_app.enabled' => true, 'fleet.enabled' => true]);
        $answers = [];
        $asked = [];
        foreach (Route::getRoutes()->getRoutes() as $route) {
            $auth = array_filter($route->gatherMiddleware(), fn ($name) => is_string($name) && (str_starts_with($name, 'auth:') || $name === 'auth'));
            if ($auth === [] || AgentWall::opens($route->uri())) {
                continue;
            }
            foreach (array_diff($route->methods(), ['HEAD', 'OPTIONS']) as $method) {
                $asked[] = $route->uri();
                $status = $this->asToken($this->token, $method, '/' . $this->address($route))->getStatusCode();
                if ($status !== 401) {
                    $answers[] = "{$method} {$route->uri()}: {$status}";
                }
            }
        }
        $this->assertGreaterThan(500, count($asked));
        foreach (['api/broadcasting/auth', 'api/v1/admin/agents', 'api/v1/fleet/courier/me'] as $known) {
            $this->assertContains($known, $asked);
        }
        $this->assertSame([], $answers);
        // Their own answers all the while, and the sign-out ends it
        $this->asToken($this->token, 'GET', '/api/v1/agents/me')->assertOk();
        $this->asToken($this->token, 'POST', '/api/v1/auth/logout')->assertOk();
        $this->asToken($this->token, 'GET', '/api/v1/agents/me')->assertStatus(401);
    }

    /** A route anybody may call has nobody there when it is called with the token. */
    public function test_a_public_route_does_not_know_them(): void
    {
        $seen = 'nobody asked';
        Route::middleware('api')->get('api/v1/test-public', function () use (&$seen) {
            $seen = auth('sanctum')->user();

            return response()->json(['ok' => true]);
        });
        $this->asToken($this->token, 'GET', '/api/v1/test-public')->assertOk();
        $this->assertNull($seen);
    }

    /** The route's address with values its own rules take (a 404 of the router would prove nothing). */
    private function address(ARoute $route): string
    {
        return (string) preg_replace_callback('/\{(\w+)\??\}/', function (array $match) use ($route) {
            $rule = $route->wheres[$match[1]] ?? '.+';
            foreach (['1', (string) Str::uuid(), 'ABCD-EFGH-JKLM', 'some_key', str_repeat('A', 22), explode('|', $rule)[0]] as $value) {
                if (preg_match('#^(?:' . $rule . ')$#', $value) === 1) {
                    return $value;
                }
            }

            return $this->fail("{$route->uri()}: no value for {$match[1]} ({$rule})");
        }, $route->uri());
    }

    /** @return list<array{string, string}> every route of the agents that needs the sign-in */
    private function theirRoutes(): array
    {
        $routes = [];
        foreach (Route::getRoutes()->getRoutes() as $route) {
            if (in_array('agents.agent', $route->gatherMiddleware(), true)) {
                $routes[] = [$route->methods()[0], '/' . $this->address($route)];
            }
        }
        $this->assertCount(20, $routes);

        return $routes;
    }

    /** Nobody else's token opens theirs: a customer, a store's people, a RIZQIM courier, the control centre. */
    public function test_no_other_account_opens_their_routes(): void
    {
        $store = $this->makeStore('Sinov');
        $tokens = array_map(fn ($user) => $user->createToken('t')->plainTextToken, [
            'customer' => $this->makeCustomer(), 'owner' => $this->makeStaff(UserRole::OWNER, store: $store), 'courier' => $this->makeStaff(UserRole::COURIER, $this->makeBranch($store, 'Asosiy'), $store),
        ]);
        foreach ($this->theirRoutes() as [$method, $uri]) {
            foreach ($tokens as $who => $token) {
                $this->assertSame([403, 'not_agent'], [($answer = $this->asToken($token, $method, $uri))->getStatusCode(), $answer->json('data.reason')], "{$who}: {$method} {$uri}");
            }
            $this->asToken(null, $method, $uri)->assertStatus(401);
        }
        $member = $this->signIn($this->makeMember(PlatformRole::SUPERADMIN));
        $this->assertContains($this->asToken($member, 'GET', '/api/v1/agents/me')->getStatusCode(), [401, 403]);
    }

    /** The state is asked at each request: blocked, or sent a new invitation, the token is worth nothing at once. */
    public function test_an_agent_who_may_not_work_is_nobody(): void
    {
        $this->asToken($this->token, 'GET', '/api/v1/agents/me')->assertOk();
        $this->agent->update(['blocked_at' => now(), 'blocked_by' => $this->office->id]);
        foreach ($this->theirRoutes() as [$method, $uri]) {
            $this->asToken($this->token, $method, $uri)->assertStatus(401);
        }
        $this->agent->update(['blocked_at' => null, 'blocked_by' => null, 'joined_at' => null]);
        $this->asToken($this->token, 'GET', '/api/v1/agents/me')->assertStatus(401);
        $this->agent->update(['joined_at' => now()]);
        $this->asToken($this->token, 'GET', '/api/v1/agents/me')->assertOk();
    }

    /** The door is shut before anything of the request is read: the sign-in and the rate limit come after it. */
    public function test_every_store_is_shut_before_the_sign_in(): void
    {
        $router = app('router');
        $found = 0;
        foreach (Route::getRoutes()->getRoutes() as $route) {
            $bot = $route->uri() === 'api/v1/telegram/agents/webhook';
            if (!str_starts_with($route->uri(), 'api/v1/agents/') && !$bot) {
                continue;
            }
            $found++;
            $sorted = array_map(fn ($name) => is_string($name) ? explode(':', $name, 2)[0] : $name::class, $router->gatherRouteMiddleware($route));
            $first = array_values(array_slice(array_diff($sorted, [SetApiLocale::class]), 0, 2));
            $this->assertSame($bot ? EnterAgents::class : [EnterAgents::class, CourierEnvelope::class], $bot ? $first[0] : $first, $route->uri());
        }
        $this->assertSame(22, $found);
    }

    /** A handler that forgot to name a store finds nothing of any, by a model or past it; their own rows have one door. */
    public function test_inside_their_routes_what_names_no_store_finds_nothing(): void
    {
        $rls = TenantRlsPolicyTest::tenantRole() !== null;
        config(['database.tenant_rls.enabled' => $rls]);
        $store = $this->makeStore('Sinov');
        $this->makeBranch($store, 'Asosiy');
        $this->makePlace($this->agent);
        $seen = [];
        Route::middleware(['api', 'agents.enter', 'auth:sanctum', 'agents.agent'])->get('api/v1/agents/test-forgotten', function () use (&$seen, $store) {
            $tenant = app(TenantContext::class);
            $seen = [
                'context' => [$tenant->isClosed(), $tenant->storeId()],
                'models' => [Order::query()->count(), Branch::query()->count()],
                'named' => $tenant->runAs((int) $store->id, fn () => Branch::query()->count()),
                'rows' => Agents::rows(fn () => AgentPlace::query()->count()),
                'rows in a transaction' => Agents::rows(fn () => DB::transaction(fn () => AgentPlace::query()->lockForUpdate()->get()->count())),
                'the door opens no store' => Agents::rows(fn () => Branch::query()->count()),
                'past the door' => null,
            ];
            try {
                $seen['past the door'] = DB::transaction(fn () => DB::table('agent_places')->count());
            } catch (\Illuminate\Database\QueryException $e) {
                $seen['past the door'] = (string) $e->getCode();
            }

            return response()->json(['ok' => true]);
        });
        $this->asToken($this->token, 'GET', '/api/v1/agents/test-forgotten')->assertOk();
        $this->assertSame([
            'context' => [true, null], 'models' => [0, 0], 'named' => 1, 'rows' => 1, 'rows in a transaction' => 1, 'the door opens no store' => 0, 'past the door' => $rls ? '42501' : 1,
        ], $seen);
        $this->assertFalse(app(TenantContext::class)->isClosed());
    }

    /** FleetWallTest proves it for every table of the constant; that theirs are in it is said here. */
    public function test_their_tables_are_the_platforms_alone(): void
    {
        $this->assertSame([], array_diff(['agents', 'agent_places', 'agent_place_events', 'agent_contracts', 'agent_pay_terms', 'agent_payout_lists', 'agent_payouts', 'agent_disputes', 'agent_entries'], TenantRls::PLATFORM_ONLY));
    }
}
