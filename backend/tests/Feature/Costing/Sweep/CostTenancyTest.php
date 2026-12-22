<?php

namespace Tests\Feature\Costing\Sweep;

use App\Domain\Pos\Costing\Reports\ProfitBasis;
use App\Domain\Pos\Costing\Reports\ProfitGroupBy;
use App\Domain\Pos\Costing\Reports\ProfitReport;
use App\Domain\Realtime\RevisionPostgresConnection;
use App\Enums\OrderStatus;
use App\Enums\RecipeTarget;
use App\Enums\UserRole;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderItemCost;
use App\Models\Product;
use App\Models\Store;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantRls;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Tenancy\TenantRlsPolicyTest;
use Tests\TestCase;

/**
 * A1 (F3) tenancy: order_item_costs is tenant data under the `tenant` policy. The sweeper writes it outside any tenant
 * request (a queue worker, the login role) with the store named on every row; a tenant request — the profit report,
 * the accountant's workbook — reads only its own store's rows. Runs in both database roles: with one role, and in the
 * CI job tests-app-role (TENANT_RLS=1), where the request's statements run as rizqim_tenant.
 */
class CostTenancyTest extends TestCase
{
    use RefreshDatabase;
    use SoldLineFixtures;

    private Store $other;

    private OrderItem $mine;

    private OrderItem $theirs;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCostedMenu();

        // Another store with its own recipe and a delivered order, costed by the same worker
        $this->other = $this->makeStore('Other Store');
        $branch = $this->makeBranch($this->other, 'Their Branch');
        $this->at('2026-12-10 07:00:00');
        $variant = $this->makeVariant(Product::create(['store_id' => $this->other->id, 'category_id' => $this->product->category_id, 'name' => 'Begona taom', 'slug' => 'begona-' . Str::random(5), 'status' => 'active']), '77000');
        $this->recipe(RecipeTarget::VARIANT, $variant->id, [[$this->ingredient('Un', 'kg', '8000', 'raw', $this->other), 500, 'g']], 1, $this->other);
        $this->at('2026-12-14 12:00:00');
        $order = Order::create(['store_id' => $this->other->id, 'branch_id' => $branch->id, 'user_id' => $this->customer->id, 'status' => OrderStatus::DELIVERED, 'order_type' => 'delivery', 'payment_method' => 'cash', 'total_price' => 77000, 'commission_amount' => 0, 'channel' => 'telegram']);
        $this->theirs = OrderItem::create(['order_id' => $order->id, 'product_variant_id' => $variant->id, 'product_name' => 'Begona taom', 'quantity' => 1, 'unit' => 'piece', 'unit_price' => '77000', 'total_price' => '77000']);

        [, [$this->mine]] = $this->sold($this->shiftOn('2026-12-14'), [['Cheeseburger', '2', '100000', $this->variant->id]], '2026-12-14 08:00:00');
    }

    public function test_the_worker_costs_each_store_into_its_own_rows(): void
    {
        $switched = RevisionPostgresConnection::$tenantTransactions;

        // No tenant is bound (a queue worker): each sweep names its store
        $this->assertNull(app(TenantContext::class)->storeId());
        $this->assertSame(1, $this->sweep()['costed']);
        $this->assertSame(1, $this->sweep($this->other)['costed']);

        $this->assertSame([$this->store->id, '34000.00'], [OrderItemCost::findOrFail($this->mine->id)->store_id, OrderItemCost::findOrFail($this->mine->id)->cost_total]);
        $this->assertSame([$this->other->id, '4000.00'], [OrderItemCost::findOrFail($this->theirs->id)->store_id, OrderItemCost::findOrFail($this->theirs->id)->cost_total]);
        // The worker never took the tenant role: it is the login role's job
        $this->assertSame($switched, RevisionPostgresConnection::$tenantTransactions);

        // A sweep asked for from inside a tenant request (not a path of the product, but it must not cross stores)
        OrderItemCost::query()->delete();
        app(TenantContext::class)->runAs((int) $this->store->id, function () {
            $this->assertSame(1, $this->sweep()['costed']);
            $this->assertSame([$this->mine->id], OrderItemCost::pluck('order_item_id')->all());
        });
        $this->assertSame([$this->mine->id], OrderItemCost::pluck('order_item_id')->all());
    }

    public function test_a_tenant_request_reads_only_its_own_stores_costs(): void
    {
        $this->sweep();
        $this->sweep($this->other);
        $switched = RevisionPostgresConnection::$tenantTransactions;

        app(TenantContext::class)->runAs((int) $this->store->id, function () {
            // The store scope
            $this->assertSame([$this->mine->id], OrderItemCost::pluck('order_item_id')->all());
            $this->assertNull(OrderItemCost::find($this->theirs->id));
            $report = app(ProfitReport::class)->build($this->store, null, '2026-12-14', '2026-12-14', ProfitGroupBy::DISH, ProfitBasis::RECORDED);
            $this->assertSame(['100000.00', '34000.00', '100.0'], [$report['totals']['revenue'], $report['totals']['cost'], $report['totals']['coverage_percent']]);
        });

        // Over HTTP each owner gets their own figures (the request is bound by BindTenant)
        $theirOwner = $this->makeStaff(UserRole::OWNER, null, $this->other);
        $mine = $this->ask($this->owner, '/owner/reports/profit?from=2026-12-14&to=2026-12-14')->assertOk()->json('data.totals');
        $theirs = $this->ask($theirOwner, '/owner/reports/profit?from=2026-12-14&to=2026-12-14')->assertOk()->json('data.totals');
        $this->assertSame(['100000.00', '34000.00'], [$mine['revenue'], $mine['cost']]);
        $this->assertSame(['77000.00', '4000.00'], [$theirs['revenue'], $theirs['cost']]);
        // Naming another store's branch is not a way in
        $this->ask($this->owner, '/owner/reports/profit?from=2026-12-14&to=2026-12-14&branch_id=' . Order::findOrFail($this->theirs->order_id)->branch_id)->assertNotFound();

        // The report only reads: its statements take the tenant role where reads mode is on (TENANT_RLS_READS)
        if (TenantRls::enabled() && config('database.tenant_rls.reads')) {
            $this->assertGreaterThan($switched, RevisionPostgresConnection::$tenantTransactions, 'the requests ran as the tenant role');
        }
    }

    public function test_as_the_tenant_role_postgres_itself_keeps_the_stores_apart(): void
    {
        $role = TenantRlsPolicyTest::tenantRole();
        if ($role === null) {
            $this->markTestSkipped('Needs the tenant role (split roles, scripts/db-roles.sh): runs in the CI job tests-app-role.');
        }
        $this->sweep();
        $this->sweep($this->other);

        DB::beginTransaction();
        try {
            DB::unprepared("SET LOCAL ROLE \"{$role}\"; SELECT set_config('app.store_id', '{$this->store->id}', true)");

            // Without any WHERE: only this store's row is there
            $this->assertSame([$this->mine->id], DB::table('order_item_costs')->pluck('order_item_id')->all());
            $this->assertSame(0, DB::table('order_item_costs')->where('order_item_id', $this->theirs->id)->update(['cost_total' => '1']));
            $this->assertSame(0, DB::table('order_item_costs')->where('store_id', $this->other->id)->delete());

            // A row naming another store is refused by the policy
            DB::beginTransaction();
            try {
                DB::table('order_item_costs')->insert(['order_item_id' => 999999001, 'order_id' => $this->theirs->order_id, 'store_id' => $this->other->id, 'sold_at' => now(), 'quantity' => 1, 'status' => 'no_recipe', 'computed_at' => now()]);
                $this->fail('the tenant role wrote a cost row of another store');
            } catch (QueryException $e) {
                $this->assertSame('42501', $e->getCode());
                $this->assertStringContainsString('row-level security', $e->getMessage());
            } finally {
                DB::rollBack();
            }
        } finally {
            DB::rollBack();
        }

        $this->assertSame('4000.00', OrderItemCost::findOrFail($this->theirs->id)->cost_total);
    }
}
