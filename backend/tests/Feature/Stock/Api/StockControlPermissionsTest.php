<?php

namespace Tests\Feature\Stock\Api;

use App\Domain\Pos\Stock\Control\StockCounts;
use App\Enums\Permission;
use App\Enums\UserRole;
use App\Models\Ingredient;
use App\Models\StockCount;
use App\Models\StockMovement;
use App\Models\StockWriteoff;
use App\Models\User;
use App\Services\Auth\PermissionService;
use App\Services\Auth\RolePermissions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Tests\Feature\AccessFixtures;
use Tests\TestCase;

/**
 * A3 (owner decisions 1 and 4, 23.12.2026): who reaches the stock control pages. stock.count takes a count (any
 * role by the owner's grant); stock.adjust approves it, sends it back, reads the review and the variance and voids a
 * write-off, and is the owner's and a manager's only: the routes carry role:owner,manager ON TOP of the permission,
 * so an override row that should never exist opens nothing. Thresholds and write-offs are stock.manage, the lists
 * and the waste report stock.view. A PIN session of a till never, another store never.
 */
class StockControlPermissionsTest extends TestCase
{
    use RefreshDatabase;
    use AccessFixtures;
    use StockControlApiFixtures;

    private const READ = 'permission:stock.view,stock.manage';

    private const MANAGE = 'permission:stock.manage';

    private const COUNT = 'permission:stock.count,stock.adjust';

    private const APPROVE = 'role:owner,manager|permission:stock.adjust';

    /** Every A3 route with its gate: the permission middleware, behind `role:` where it is an approver's */
    public const ROUTES = [
        'GET api/v1/owner/stock/counts' => self::COUNT,
        'POST api/v1/owner/stock/counts' => self::COUNT,
        'GET api/v1/owner/stock/counts/{uuid}' => self::COUNT,
        'PUT api/v1/owner/stock/counts/{uuid}/lines' => self::COUNT,
        'POST api/v1/owner/stock/counts/{uuid}/submit' => self::COUNT,
        'POST api/v1/owner/stock/counts/{uuid}/cancel' => self::COUNT,
        'POST api/v1/owner/stock/counts/{uuid}/reopen' => self::APPROVE,
        'GET api/v1/owner/stock/counts/{uuid}/review' => self::APPROVE,
        'POST api/v1/owner/stock/counts/{uuid}/post' => self::APPROVE,
        'GET api/v1/owner/stock/counts/{uuid}/variance' => self::APPROVE,
        'GET api/v1/owner/stock/writeoffs' => self::READ,
        'POST api/v1/owner/stock/writeoffs' => self::MANAGE,
        'POST api/v1/owner/stock/writeoffs/{uuid}/void' => self::APPROVE,
        'PUT api/v1/owner/stock/thresholds' => self::MANAGE,
        'GET api/v1/owner/stock/waste' => self::READ,
        'GET api/v1/owner/stock/no-recipe' => 'permission:stock.view,stock.manage,costs.view,costs.manage',
    ];

    private Ingredient $rice;

    private User $author;

    private StockCount $posted;

    private StockWriteoff $writeoff;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpLifecycleStore();
        $this->rice = $this->ingredient('Guruch', 'kg', '12000');
        $this->received($this->receive([[$this->rice, '50', 'kg', '600000']]));
        // Whoever counted: the writers ask no permission, so the matrix below does not depend on this person's
        $this->author = $this->makeStaff(UserRole::HOSTESS, $this->branch);
        $this->posted = $this->state('submitted');
        app(StockCounts::class)->post($this->posted, $this->owner);
        $this->writeoff = $this->writtenOff($this->writeOff([[$this->rice, '1', 'kg']]));
    }

    /** A count of the branch in $state, taken by $by (default: the author). */
    private function state(string $state, ?User $by = null): StockCount
    {
        $by ??= $this->author;
        $counts = app(StockCounts::class);
        $count = $counts->open($this->branch, null, (string) Str::uuid(), $by)['count'];
        $count = $counts->setLines($count, [['ingredient_id' => $this->rice->id, 'quantity' => '48', 'unit' => 'kg']], $by);

        return $state === 'submitted' ? $counts->submit($count, $by) : $count;
    }

    /**
     * Every A3 route with a call the owner succeeds with: [method, uri, body, who it is for, the open count it needs].
     * "approve" is what only an approver does (a submitted count is not the counter's to cancel).
     *
     * @return array<string, array{0: string, 1: string, 2: array<string, mixed>, 3: string, 4: string|null}>
     */
    private function calls(): array
    {
        $branch = "branch_id={$this->branch->id}";
        $line = ['ingredient_id' => $this->rice->id, 'quantity' => '2', 'unit' => 'kg'];

        return [
            'GET api/v1/owner/stock/counts' => ['GET', "/counts?{$branch}", [], 'count', null],
            'POST api/v1/owner/stock/counts' => ['POST', '/counts', ['branch_id' => $this->branch->id, 'idempotency_key' => (string) Str::uuid()], 'count', null],
            'GET api/v1/owner/stock/counts/{uuid}' => ['GET', '/counts/{uuid}', [], 'count', 'submitted'],
            'PUT api/v1/owner/stock/counts/{uuid}/lines' => ['PUT', '/counts/{uuid}/lines', ['lines' => [$line]], 'count', 'draft'],
            'POST api/v1/owner/stock/counts/{uuid}/submit' => ['POST', '/counts/{uuid}/submit', [], 'count', 'draft'],
            'POST api/v1/owner/stock/counts/{uuid}/cancel' => ['POST', '/counts/{uuid}/cancel', ['reason' => 'Sinov'], 'approve', 'submitted'],
            'POST api/v1/owner/stock/counts/{uuid}/reopen' => ['POST', '/counts/{uuid}/reopen', ['reason' => 'Sinov'], 'approve', 'submitted'],
            'GET api/v1/owner/stock/counts/{uuid}/review' => ['GET', '/counts/{uuid}/review', [], 'approve', 'submitted'],
            'POST api/v1/owner/stock/counts/{uuid}/post' => ['POST', '/counts/{uuid}/post', [], 'approve', 'submitted'],
            'GET api/v1/owner/stock/counts/{uuid}/variance' => ['GET', "/counts/{$this->posted->uuid}/variance", [], 'approve', null],
            'GET api/v1/owner/stock/writeoffs' => ['GET', "/writeoffs?{$branch}", [], 'view', null],
            'POST api/v1/owner/stock/writeoffs' => ['POST', '/writeoffs', ['branch_id' => $this->branch->id, 'reason' => 'spoiled', 'idempotency_key' => (string) Str::uuid(), 'lines' => [$line]], 'manage', null],
            'POST api/v1/owner/stock/writeoffs/{uuid}/void' => ['POST', "/writeoffs/{$this->writeoff->uuid}/void", ['reason' => 'Sinov'], 'approve', null],
            'PUT api/v1/owner/stock/thresholds' => ['PUT', '/thresholds', ['branch_id' => $this->branch->id, 'items' => [['ingredient_id' => $this->rice->id, 'min_quantity' => '5', 'unit' => 'kg']]], 'manage', null],
            'GET api/v1/owner/stock/waste' => ['GET', "/waste?{$branch}", [], 'view', null],
            'GET api/v1/owner/stock/no-recipe' => ['GET', "/no-recipe?{$branch}", [], 'view', null],
        ];
    }

    /**
     * What $user (or a bearer token, or nobody) gets from every call, each inside a transaction that is rolled back.
     *
     * @return array<string, int>
     */
    private function statuses(User|string|null $user): array
    {
        $statuses = [];
        foreach ($this->calls() as $key => [$method, $uri, $body, $kind, $state]) {
            DB::beginTransaction();
            try {
                if ($state !== null) {
                    // A counter reaches only the counts they opened; an approver's calls are on somebody else's count
                    $uri = str_replace('{uuid}', (string) $this->state($state, $kind === 'count' && $user instanceof User ? $user : null)->uuid, $uri);
                }
                $this->app['auth']->forgetGuards();
                $this->flushHeaders();
                $request = match (true) {
                    $user === null => $this,
                    is_string($user) => $this->withToken($user),
                    default => $this->actingAs($user, 'sanctum'),
                };
                $statuses[$key] = $request->json($method, "/api/v1/owner/stock{$uri}", $body)->getStatusCode();
            } finally {
                DB::rollBack();
            }
        }

        return $statuses;
    }

    /**
     * 403 everywhere but the kinds of call named.
     *
     * @param  list<string>  $open
     * @return array<string, bool> whether each call is answered
     */
    private function only(array $open): array
    {
        return array_map(fn (array $call) => in_array($call[3], $open, true), $this->calls());
    }

    /**
     * @param  array<string, bool>  $expected
     */
    private function assertMatrix(array $expected, User $user, string $who, ?bool $pastTheGate = null): void
    {
        // Cancelling a submitted count somebody else took: the approver's; for anybody else who holds a count
        // permission (past the route's gate, also when bound to another branch) that count does not exist
        $cancel = 'POST api/v1/owner/stock/counts/{uuid}/cancel';
        $counts = $pastTheGate ?? $expected['GET api/v1/owner/stock/counts'];
        foreach ($this->statuses($user) as $key => $status) {
            $expected[$key]
                ? $this->assertContains($status, [200, 201], "{$who}: {$key}")
                : $this->assertSame($key === $cancel && $counts ? 404 : 403, $status, "{$who}: {$key}");
        }
    }

    public function test_the_calls_cover_every_control_route_and_each_carries_its_gate(): void
    {
        $seen = [];
        foreach (Route::getRoutes()->getRoutes() as $route) {
            if (!str_starts_with($route->uri(), 'api/v1/owner/stock')) {
                continue;
            }
            foreach (array_diff($route->methods(), ['HEAD']) as $method) {
                $key = "{$method} {$route->uri()}";
                if (!isset(self::ROUTES[$key])) {
                    continue;
                }
                $middleware = array_values(array_filter($route->gatherMiddleware(), 'is_string'));
                // A signed-in member of a store's staff, bound to the tenant, never a PIN session of a till
                foreach (['auth:sanctum', 'staff.store', 'tenant', 'not-staff-session'] as $required) {
                    $this->assertContains($required, $middleware, $key);
                }
                // The role gate comes before the permission, and only where the design puts it
                $gate = implode('|', array_values(array_filter($middleware, fn (string $name) => str_starts_with($name, 'role:') || str_starts_with($name, 'permission:'))));
                $this->assertSame(self::ROUTES[$key], $gate, $key);
                foreach ($middleware as $name) {
                    // On every plan, in every format, also while billing is locked
                    $this->assertFalse(str_starts_with($name, 'pos.module') || str_starts_with($name, 'plan.feature') || $name === 'billing.unlocked', "{$key}: {$name}");
                }
                $seen[] = $key;
            }
        }
        $this->assertEqualsCanonicalizing(array_keys(self::ROUTES), $seen);
        $this->assertSame(array_keys(self::ROUTES), array_keys($this->calls()));
        // Every call that needs stock.adjust is behind the role gate (cancel is both a counter's and an approver's)
        foreach ($this->calls() as $key => [, , , $kind]) {
            if ($key !== 'POST api/v1/owner/stock/counts/{uuid}/cancel') {
                $this->assertSame($kind === 'approve', self::ROUTES[$key] === self::APPROVE, $key);
            }
        }
    }

    public function test_the_defaults_give_control_to_the_owner_and_the_manager(): void
    {
        foreach (UserRole::cases() as $role) {
            $has = array_values(array_filter(RolePermissions::for($role), fn (Permission $permission) => in_array($permission, Permission::stockCounters(), true)));
            $this->assertCount(in_array($role, [UserRole::OWNER, UserRole::SUPER_ADMIN, UserRole::MANAGER], true) ? 2 : 0, $has, $role->value);
        }
        $all = $this->only(['count', 'approve', 'view', 'manage']);
        $this->assertMatrix($all, $this->owner, 'owner');
        $this->assertMatrix($all, $this->manager, 'branch manager');
        $this->assertMatrix($all, $this->makeStaff(UserRole::MANAGER), 'store-wide manager');
        // A manager of another branch: not this branch's counts, write-offs or reports
        $this->assertMatrix($this->only([]), $this->makeStaff(UserRole::MANAGER, $this->otherBranch), "another branch's manager", true);
    }

    public function test_every_floor_role_gets_what_the_owner_granted_and_never_approves(): void
    {
        foreach ([UserRole::CASHIER, UserRole::WAITER, UserRole::COOK, UserRole::HOSTESS, UserRole::COURIER] as $role) {
            $bound = $this->makeStaff($role, $this->branch);
            $storeWide = $this->makeStaff($role);
            $elsewhere = $this->makeStaff($role, $this->otherBranch);
            foreach ([$bound, $storeWide, $elsewhere] as $user) {
                $this->assertMatrix($this->only([]), $user, $role->value);
            }

            // stock.count: the count pages and nothing else of the stock
            $this->grant($role, Permission::STOCK_COUNT);
            $this->assertMatrix($this->only(['count']), $bound, "{$role->value} with stock.count");
            $this->assertMatrix($this->only(['count']), $storeWide, "store-wide {$role->value} with stock.count");
            $this->assertMatrix($this->only([]), $elsewhere, "{$role->value} of another branch with stock.count", true);
            foreach (['/balances', '/movements', '/receipts', '/purchases'] as $uri) {
                $this->stock('GET', "{$uri}?branch_id={$this->branch->id}", [], $bound)->assertStatus(403);
            }

            // stock.view on top: the write-off list and the reports, still no write
            $this->grant($role, Permission::STOCK_VIEW);
            $this->assertMatrix($this->only(['count', 'view']), $bound, "{$role->value} with stock.count and stock.view");
            $this->grant($role, Permission::STOCK_COUNT, false);
            $this->assertMatrix($this->only(['view']), $bound, "{$role->value} with stock.view");

            // stock.manage: thresholds and write-offs; a void is the approver's
            $this->grant($role, Permission::STOCK_VIEW, false);
            $this->grant($role, Permission::STOCK_MANAGE);
            $this->assertMatrix($this->only(['view', 'manage']), $bound, "{$role->value} with stock.manage");
            $this->assertMatrix($this->only(['view', 'manage']), $storeWide, "store-wide {$role->value} with stock.manage");
            $this->assertMatrix($this->only([]), $elsewhere, "{$role->value} of another branch with stock.manage");

            // stock.adjust is not the owner's to give to the floor
            try {
                $this->grant($role, Permission::STOCK_ADJUST);
                $this->fail("stock.adjust was granted to {$role->value}");
            } catch (InvalidArgumentException) {
                $this->assertFalse(app(PermissionService::class)->has($bound, Permission::STOCK_ADJUST));
            }

            // An override row that should never have been made (written past the service): the permission is theirs,
            // the role gate still refuses every approver's call, and it opens no count page either (security review
            // S2: stock.adjust counts for the owner and a manager only; the floor is asked for stock.count)
            $this->strayOverride($role, Permission::STOCK_ADJUST);
            $this->assertTrue(app(PermissionService::class)->has($bound, Permission::STOCK_ADJUST), $role->value);
            $before = [StockMovement::count(), StockCount::where('status', 'posted')->count(), $this->writeoff->refresh()->voided_at];
            $this->assertMatrix($this->only(['view', 'manage']), $bound, "{$role->value} with a stray stock.adjust row", true);
            $this->assertMatrix($this->only(['view', 'manage']), $storeWide, "store-wide {$role->value} with a stray stock.adjust row", true);
            $this->grant($role, Permission::STOCK_COUNT);
            $this->assertMatrix($this->only(['count', 'view', 'manage']), $bound, "{$role->value} with stock.count and a stray stock.adjust row");
            $this->grant($role, Permission::STOCK_COUNT, false);
            $this->assertSame($before, [StockMovement::count(), StockCount::where('status', 'posted')->count(), $this->writeoff->refresh()->voided_at]);

            $this->grant($role, Permission::STOCK_MANAGE, false);
            $this->grant($role, Permission::STOCK_ADJUST, false);
            $this->assertMatrix($this->only([]), $bound, "{$role->value} after everything was taken away");
        }
    }

    public function test_a_manager_without_stock_adjust_counts_but_does_not_approve(): void
    {
        $this->grant(UserRole::MANAGER, Permission::STOCK_ADJUST, false);
        $this->assertMatrix($this->only(['count', 'view', 'manage']), $this->manager, 'manager without stock.adjust');
        $this->grant(UserRole::MANAGER, Permission::STOCK_COUNT, false);
        $this->assertMatrix($this->only(['view', 'manage']), $this->manager, 'manager without the count permissions');
        // stock.adjust alone approves, and reads the count pages with it
        $this->grant(UserRole::MANAGER, Permission::STOCK_ADJUST);
        $this->assertMatrix($this->only(['count', 'approve', 'view', 'manage']), $this->manager, 'manager with stock.adjust only');
        $this->grant(UserRole::MANAGER, Permission::STOCK_VIEW, false);
        $this->grant(UserRole::MANAGER, Permission::STOCK_MANAGE, false);
        $this->assertMatrix($this->only(['count', 'approve']), $this->manager, 'manager with stock.adjust and no stock page');
    }

    public function test_a_guest_a_customer_and_a_pin_session_get_nothing(): void
    {
        foreach ($this->statuses(null) as $key => $status) {
            $this->assertSame(401, $status, "guest: {$key}");
        }
        foreach ($this->statuses($this->customer) as $key => $status) {
            $this->assertContains($status, [403, 404], "customer: {$key}");
        }

        // A till: its own token, and a PIN session on it, even the owner's and a granted cook's
        $terminal = $this->pairTerminal($this->owner, $this->branch);
        $cook = $this->makeStaff(UserRole::COOK, $this->branch);
        $this->grant(UserRole::COOK, Permission::STOCK_COUNT);
        $this->grant(UserRole::COOK, Permission::STOCK_MANAGE);
        $session = function (User $user, string $pin) use ($terminal): string {
            $this->givePin($user, $pin);

            return (string) $this->bearerJson('POST', "/api/v1/devices/{$terminal['device']->uuid}/staff-session", $terminal['token'], ['user_id' => $user->id, 'pin' => $pin])->assertOk()->json('data.token');
        };
        $tokens = ['terminal' => $terminal['token'], 'owner PIN' => $session($this->owner, '4831'), 'manager PIN' => $session($this->manager, '5926'), 'cook PIN' => $session($cook, '7153')];
        $before = [StockCount::count(), StockWriteoff::count(), StockMovement::count()];
        foreach ($tokens as $who => $token) {
            foreach ($this->statuses($token) as $key => $status) {
                $this->assertContains($status, [401, 403], "{$who}: {$key}");
            }
        }
        $this->assertSame($before, [StockCount::count(), StockWriteoff::count(), StockMovement::count()]);
    }

    public function test_another_store_reaches_nothing_of_this_one(): void
    {
        $foreign = $this->makeStore('Begona oshxona');
        $foreignBranch = $this->makeBranch($foreign, 'Begona filial');
        $stranger = $this->makeStaff(UserRole::OWNER, null, $foreign);
        $theirs = $this->ingredient('Sabzi', 'kg', null, 'raw', $foreign);

        // This store's branch, counts and write-off do not exist for them
        foreach ($this->statuses($stranger) as $key => $status) {
            $this->assertSame(404, $status, $key);
        }
        $this->assertNull($this->writeoff->refresh()->voided_at);

        // In their own branch: this store's ingredient is refused, and nothing of this store is listed
        $own = (string) $this->openCount($stranger, $foreignBranch)->assertCreated()->json('data.count.uuid');
        $this->typeLines($own, [[$this->rice, '1', 'kg']], $stranger)->assertStatus(422)->assertJsonValidationErrors('lines.0.ingredient_id');
        $this->assertSame([['id' => $theirs->id, 'name' => 'Sabzi', 'base_unit' => 'kg']], $this->stock('GET', "/counts/{$own}", [], $stranger)->assertOk()->json('data.ingredients'));
        $this->writeOff([[$this->rice, '1', 'kg']], 'spoiled', $stranger, [], null, $foreignBranch)->assertStatus(422)->assertJsonValidationErrors('lines.0.ingredient_id');
        $this->stock('PUT', '/thresholds', ['branch_id' => $foreignBranch->id, 'items' => [['ingredient_id' => $this->rice->id, 'min_quantity' => '1', 'unit' => 'kg']]], $stranger)->assertStatus(422)->assertJsonValidationErrors('items.0.ingredient_id');
        $query = "branch_id={$foreignBranch->id}";
        $this->assertSame([$own], array_column($this->stock('GET', "/counts?{$query}", [], $stranger)->assertOk()->json('data.counts'), 'uuid'));
        $this->assertSame([], $this->stock('GET', "/writeoffs?{$query}", [], $stranger)->assertOk()->json('data.writeoffs'));
        $this->assertSame([], $this->stock('GET', "/waste?{$query}", [], $stranger)->assertOk()->json('data.ingredients'));

        // A member of the platform's team is no store's staff
        $admin = User::factory()->create(['role' => UserRole::SUPER_ADMIN, 'store_id' => null]);
        foreach ($this->statuses($admin) as $key => $status) {
            $this->assertContains($status, [403, 404], "super admin: {$key}");
        }
    }
}
