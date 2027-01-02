<?php

namespace Tests\Feature\Fleet;

use App\Domain\Courier\Http\Middleware\CourierEnvelope;
use App\Domain\Courier\Models\Delivery;
use App\Domain\Fleet\FleetAssignments;
use App\Domain\Fleet\FleetDeliveries;
use App\Domain\Fleet\FleetWall;
use App\Domain\Fleet\Http\Middleware\EnterFleet;
use App\Enums\OrderStatus;
use App\Enums\UserRole;
use App\Http\Middleware\SetApiLocale;
use App\Models\Branch;
use App\Models\Order;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantRls;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route as ARoute;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\Feature\Tenancy\TenantRlsPolicyTest;
use Tests\TestCase;

/**
 * Stage 2 of docs/PHASE8_COURIERS_PLAN.md, 9: the wall between a RIZQIM courier and the stores. The token opens their own routes
 * and no other; inside those routes every store is shut until one is named; the platform's tables are shut to a store.
 */
class FleetWallTest extends TestCase
{
    use FleetFixtures;
    use RefreshDatabase;

    /** What the wall opens, all of it. A new line here is a decision about a courier who belongs to no store */
    private const OPEN = [
        'DELETE api/v1/devices/{uuid}/push-token',
        'GET api/v1/fleet/courier/deliveries', 'GET api/v1/fleet/courier/deliveries/{uuid}', 'GET api/v1/fleet/courier/earnings', 'GET api/v1/fleet/courier/me',
        'POST api/v1/auth/logout', 'POST api/v1/auth/logout-all',
        'POST api/v1/fleet/courier/deliveries/{uuid}/accept', 'POST api/v1/fleet/courier/deliveries/{uuid}/decline',
        'POST api/v1/fleet/courier/shift/end', 'POST api/v1/fleet/courier/shift/start', 'POST api/v1/fleet/courier/sync',
        'PUT api/v1/devices/{uuid}/push-token',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpFleet();
    }

    /** With the split roles (CI job tests-app-role) also as PostgreSQL enforces it; else the model scope alone is under test. */
    private function rls(): bool
    {
        if (TenantRlsPolicyTest::tenantRole() === null) {
            return false;
        }
        config(['database.tenant_rls.enabled' => true]);

        return true;
    }

    public function test_the_wall_opens_these_routes_and_no_other(): void
    {
        $open = [];
        foreach (Route::getRoutes()->getRoutes() as $route) {
            foreach (array_diff($route->methods(), ['HEAD']) as $method) {
                if (FleetWall::opens($route->uri())) {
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
        config(['customer_app.enabled' => true, 'agents.enabled' => true]);
        $answers = [];
        $asked = [];
        foreach (Route::getRoutes()->getRoutes() as $route) {
            $auth = array_filter($route->gatherMiddleware(), fn ($name) => is_string($name) && (str_starts_with($name, 'auth:') || $name === 'auth'));
            if ($auth === [] || FleetWall::opens($route->uri())) {
                continue;
            }
            foreach (array_diff($route->methods(), ['HEAD', 'OPTIONS']) as $method) {
                $asked[] = $route->uri();
                $this->app['auth']->forgetGuards();
                $status = $this->withToken($this->rizqimPhone['token'])->json($method, '/' . $this->address($route), [], ['Idempotency-Key' => (string) Str::uuid()])->getStatusCode();
                if ($status !== 401) {
                    $answers[] = "{$method} {$route->uri()}: {$status}";
                }
            }
        }
        $this->assertGreaterThan(500, count($asked));
        $this->assertContains('api/broadcasting/auth', $asked);
        $this->assertSame([], $answers);
        // Their own answers all the while
        $this->fleet($this->rizqimPhone, 'GET', 'me')->assertOk();
    }

    /** A route anybody may call has nobody there when it is called with the token. */
    public function test_a_public_route_does_not_know_them(): void
    {
        $seen = 'nobody asked';
        Route::middleware('api')->get('api/v1/test-public', function () use (&$seen) {
            $seen = auth('sanctum')->user();

            return response()->json(['ok' => true]);
        });
        $this->app['auth']->forgetGuards();
        $this->withToken($this->rizqimPhone['token'])->getJson('/api/v1/test-public')->assertOk();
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

    /** Nobody else's token opens theirs: a store's courier and owner, a customer. */
    public function test_no_other_account_opens_their_routes(): void
    {
        foreach ([$this->courier, $this->owner, $this->customer] as $user) {
            $phone = ['token' => $user->createToken('t')->plainTextToken];
            foreach ([['GET', 'me'], ['GET', 'deliveries'], ['POST', 'shift/start'], ['POST', 'sync']] as [$method, $path]) {
                $this->fleet($phone, $method, $path)->assertStatus(403)->assertJsonPath('data.reason', 'not_courier');
            }
        }
        $this->app['auth']->forgetGuards();
        $this->flushHeaders()->getJson('/api/v1/fleet/courier/me')->assertStatus(401);
    }

    /** The door is shut before anything of the request is read: the sign-in and the rate limit come after it. */
    public function test_every_store_is_shut_before_the_sign_in(): void
    {
        $router = app('router');
        $found = 0;
        foreach (Route::getRoutes()->getRoutes() as $route) {
            if (!str_starts_with($route->uri(), 'api/v1/fleet/')) {
                continue;
            }
            $found++;
            $sorted = array_map(fn ($name) => is_string($name) ? explode(':', $name, 2)[0] : $name::class, $router->gatherRouteMiddleware($route));
            $this->assertSame([EnterFleet::class, CourierEnvelope::class], array_values(array_slice(array_diff($sorted, [SetApiLocale::class]), 0, 2)), $route->uri());
        }
        $this->assertSame(9, $found);
    }

    /** A handler that forgot to name a store: nothing of any store, by a model or past it. */
    public function test_inside_their_routes_what_names_no_store_finds_nothing(): void
    {
        $rls = $this->rls();
        $order = $this->rizqimOrder();
        $delivery = $this->taken($order);
        $seen = [];
        Route::middleware(['api', 'fleet.enter', 'auth:sanctum', 'fleet.courier'])->get('api/v1/fleet/courier/test-forgotten', function () use (&$seen, $delivery) {
            $tenant = app(TenantContext::class);
            $seen = [
                'context' => [$tenant->isClosed(), $tenant->storeId()],
                'models' => [Order::query()->count(), Delivery::query()->count(), Branch::query()->count()],
                'raw' => [DB::table('orders')->count(), DB::table('deliveries')->count()],
                'in a transaction' => DB::transaction(fn () => DB::table('orders')->count()),
                'role' => (string) DB::scalar('SELECT current_user'),
                'queued' => null,
            ];
            // A queued job of theirs runs as every job: neither shut nor bound
            FleetWallProbe::dispatch();
            $seen['queued'] = FleetWallProbe::$seen;
            // Named: that store and no other
            $seen['named'] = $tenant->runAs((int) $delivery->store_id, fn () => [Order::query()->count(), $tenant->isClosed()]);
            $seen['the other'] = $tenant->runAs($this->other->id, fn () => Order::query()->count());

            return response()->json(['ok' => true]);
        });
        $this->fleet($this->rizqimPhone, 'GET', 'test-forgotten')->assertOk();

        $this->assertSame([[true, null], [0, 0, 0]], [$seen['context'], $seen['models']]);
        $this->assertSame([false, null], $seen['queued']);
        $this->assertSame([[1, true], 0], [$seen['named'], $seen['the other']]);
        if ($rls) {
            $this->assertSame([[0, 0], 0, TenantRls::role()], [$seen['raw'], $seen['in a transaction'], $seen['role']]);
        }
        // Over with the request
        $this->assertSame([false, null], [app(TenantContext::class)->isClosed(), app(TenantContext::class)->storeId()]);
        $this->assertSame(1, Order::query()->count());
    }

    /** The whole way of an order with PostgreSQL's own wall up, in the store that has the app and in the one that does not. */
    public function test_an_order_goes_all_the_way_under_the_policies(): void
    {
        if (!$this->rls()) {
            $this->markTestSkipped('Needs the tenant role (split roles, scripts/db-roles.sh): runs in the CI job tests-app-role.');
        }
        foreach ([false, true] as $elsewhere) {
            $delivery = $this->carried($this->taken($this->rizqimOrder(OrderStatus::PREPARING, $elsewhere)), 'delivered');
            $this->assertSame(['delivered', 'delivered', ['delivered']], [$delivery->state->value, $delivery->order->refresh()->status->value, $this->mirrored($delivery)]);
        }
        $this->fleet($this->rizqimPhone, 'GET', 'deliveries?scope=history')->assertOk()->assertJsonCount(2, 'data.deliveries');
        $foreign = $this->taken(null, $this->phone($this->fleetCourier()));
        $this->fleet($this->rizqimPhone, 'GET', "deliveries/{$foreign->uuid}")->assertNotFound();
        $this->fleet($this->rizqimPhone, 'POST', 'shift/end')->assertOk();
    }

    /** What a store's request may learn of a courier's other work: nothing, PostgreSQL refuses the tables themselves. */
    public function test_a_store_has_no_right_on_the_platforms_tables(): void
    {
        $script = (string) file_get_contents(base_path('../scripts/db-roles.sh'));
        $this->assertSame(2, substr_count($script, "ARRAY['" . implode("', '", TenantRls::PLATFORM_ONLY) . "']"), 'scripts/db-roles.sh names every table of TenantRls::PLATFORM_ONLY');
        $this->assertSame([], array_intersect(TenantRls::PLATFORM_ONLY, TenantRls::TABLES));
        if (!$this->rls()) {
            return;
        }
        foreach (TenantRls::PLATFORM_ONLY as $table) {
            foreach (['bound' => fn (callable $work) => app(TenantContext::class)->runAs($this->store->id, $work), 'shut' => fn (callable $work) => app(TenantContext::class)->closed($work)] as $how => $in) {
                try {
                    $in(fn () => DB::transaction(fn () => DB::table($table)->count()));
                    $this->fail("{$table} was read, {$how}");
                } catch (QueryException $e) {
                    $this->assertSame('42501', (string) $e->getCode(), "{$table}, {$how}");
                }
            }
        }
        $this->assertSame([], TenantRls::setupProblems());
    }

    /** The answers of a store say who carries, and nothing of their other work. */
    public function test_the_store_sees_the_courier_of_its_order_and_no_more(): void
    {
        $delivery = $this->taken();
        $listed = $this->actingAs($this->manager, 'sanctum')->getJson('/api/v1/dispatch/deliveries')->assertOk()->json('data.deliveries.0');
        $this->assertSame([$delivery->uuid, ['id' => (int) $this->rizqim->id, 'name' => 'Sardor Aliyev']], [$listed['uuid'], $listed['courier']]);
        $people = (string) $this->actingAs($this->owner, 'sanctum')->getJson('/api/v1/dispatch/couriers/live')->assertOk()->getContent();
        $this->assertStringNotContainsString('Sardor', $people);
        $this->assertStringNotContainsString('Sardor', (string) $this->actingAs($this->owner, 'sanctum')->getJson('/api/v1/owner/employees')->assertOk()->getContent());
        // Nobody of a store gives an order to them by hand
        $order = $this->deliveryOrder(OrderStatus::READY);
        $this->assertGreaterThanOrEqual(400, $this->actingAs($this->manager, 'sanctum')->postJson("/api/v1/orders/{$order->uuid}/assign-courier", ['courier_id' => $this->rizqim->id])->getStatusCode());
        $this->assertNull($order->refresh()->courier_id);
    }

    /** What the policy lets them do with an order: with the one that is theirs, inside their own routes. */
    public function test_the_policy_knows_them_by_the_order_that_is_theirs(): void
    {
        $delivery = $this->taken($this->rizqimOrder(OrderStatus::READY));
        $order = $delivery->order->refresh();
        $may = fn (string $ability, mixed ...$with) => Gate::forUser($this->rizqim)->allows($ability, [$order, ...$with]);
        $this->assertFalse($may('view'));
        app(TenantContext::class)->closed(function () use ($may, $order) {
            $this->assertFalse($may('view'));
            app(TenantContext::class)->runAs($this->other->id, fn () => $this->assertFalse($may('view')));
            app(TenantContext::class)->runAs((int) $order->store_id, function () use ($may) {
                $this->assertTrue($may('view'));
                $this->assertTrue($may('changeStatus', OrderStatus::ON_THE_WAY));
                foreach ([OrderStatus::CANCELED, OrderStatus::READY, OrderStatus::REFUNDED] as $status) {
                    $this->assertFalse($may('changeStatus', $status), $status->value);
                }
                foreach (['assignCourier', 'update', 'delete', 'refund'] as $ability) {
                    $this->assertFalse($may($ability), $ability);
                }
            });
        });
    }

    /** An account of theirs has no store, no Telegram and no PIN, and never becomes or was somebody of a store. */
    public function test_the_account_belongs_to_nobody(): void
    {
        $this->assertFalse(UserRole::FLEET_COURIER->isStoreStaff());
        foreach ([['store_id' => $this->store->id], ['branch_id' => $this->branch->id], ['telegram_id' => '12345'], ['role' => UserRole::COURIER], ['role' => UserRole::CUSTOMER]] as $change) {
            try {
                User::query()->findOrFail($this->rizqim->id)->forceFill($change)->save();
                $this->fail((string) json_encode($change));
            } catch (\LogicException) {
            }
        }
        $this->expectException(\LogicException::class);
        User::query()->findOrFail($this->courier->id)->forceFill(['role' => UserRole::FLEET_COURIER, 'store_id' => null, 'branch_id' => null, 'telegram_id' => null])->save();
    }

    /** Read past their own routes the store is not known: refused loudly, not answered with everything. */
    public function test_their_readers_need_a_store_that_was_found(): void
    {
        $delivery = $this->taken();
        $this->assertSame($this->store->id, app(FleetAssignments::class)->storeOf((int) $this->rizqim->id, strtoupper($delivery->uuid)));
        $this->assertNull(app(FleetAssignments::class)->storeOf((int) $this->courier->id, $delivery->uuid));
        $this->expectException(\LogicException::class);
        app(FleetDeliveries::class)->readable($this->rizqim, $delivery->uuid);
    }

    /** Nothing of the customer is in the platform's rows or in the audit lines about a courier. */
    public function test_the_platforms_rows_say_nothing_of_the_customer(): void
    {
        $delivery = $this->carried($this->taken(), 'at_customer');
        $this->travel(601)->seconds();
        $this->did($this->rizqimPhone, 'failed', $delivery, ['reason' => 'absent', 'note' => 'Eshik kodi 77']);
        $rows = [];
        foreach (TenantRls::PLATFORM_ONLY as $table) {
            $rows[$table] = DB::table($table)->get()->all();
        }
        $rows['audit'] = DB::table('audit_logs')->where('action', 'like', 'fleet.%')->get()->all();
        $said = (string) json_encode($rows, JSON_UNESCAPED_UNICODE);
        foreach ([$this->customer->phone, $this->customer->name, 'Amir Temur', 'Eshik', $this->rizqim->phone] as $private) {
            $this->assertStringNotContainsString((string) $private, $said);
        }
        $this->assertNotSame([], $rows['audit']);
    }
}

class FleetWallProbe implements ShouldQueue
{
    use Dispatchable;
    use Queueable;

    /** @var array{0: bool, 1: int|null}|null */
    public static ?array $seen = null;

    public function handle(TenantContext $tenant): void
    {
        self::$seen = [$tenant->isClosed(), $tenant->storeId()];
    }
}
