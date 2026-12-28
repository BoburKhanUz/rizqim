<?php

namespace Tests\Feature\Stock\Sweep;

use App\Domain\Realtime\RevisionPostgresConnection;
use App\Enums\OrderStatus;
use App\Enums\RecipeTarget;
use App\Enums\UserRole;
use App\Models\Ingredient;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\Store;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantRls;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Tenancy\TenantRlsPolicyTest;
use Tests\TestCase;

/**
 * K2-S6 tenancy: two stores, each with a failed delivery that was cancelled. A sweep of one store writes off that
 * store's food with that store's recipe and touches nothing of the other's, from the queue (the login role) and when
 * asked for inside a tenant transaction (TENANT_RLS=1: as rizqim_tenant, where audit_logs shows its own lines only).
 */
class WastedDeliveryTenancyTest extends TestCase
{
    use RefreshDatabase;
    use WastedDeliveryFixtures;

    private Store $other;

    private Ingredient $flour;

    private OrderItem $mine;

    private OrderItem $theirs;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpWastedDeliveries();

        $this->at('2026-12-10 07:00:00');
        $this->other = $this->makeStore('Other Store');
        $this->courierApp(true, $this->other);
        $branch = $this->makeBranch($this->other, 'Their Branch');
        $boss = $this->makeStaff(UserRole::OWNER, null, $this->other);
        $variant = $this->makeVariant(Product::create(['store_id' => $this->other->id, 'category_id' => $this->product->category_id, 'name' => 'Begona taom', 'slug' => 'begona-' . Str::random(5), 'status' => 'active']), '77000');
        $this->flour = $this->ingredient('Un', 'kg', '8000', 'raw', $this->other);
        $this->recipe(RecipeTarget::VARIANT, $variant->id, [[$this->flour, 500, 'g']], 1, $this->other);
        $this->sweep($this->other);

        $this->at('2026-12-14 12:00:00');
        $order = Order::create(['store_id' => $this->other->id, 'branch_id' => $branch->id, 'user_id' => $this->customer->id, 'status' => OrderStatus::ON_THE_WAY, 'order_type' => 'delivery', 'payment_method' => 'cash', 'total_price' => 77000, 'commission_amount' => 0, 'channel' => 'telegram']);
        $this->theirs = OrderItem::create(['order_id' => $order->id, 'product_variant_id' => $variant->id, 'product_name' => 'Begona taom', 'quantity' => 1, 'unit' => 'piece', 'unit_price' => '77000', 'total_price' => '77000', 'kitchen_status' => 'ready']);
        $this->statuses()->transition($order, OrderStatus::CANCELED, $boss, ['cancel_reason' => 'delivery_failed_refused']);

        $delivery = $this->failedDelivery();
        $this->resolveFailure($delivery)->assertOk();
        $this->mine = $this->lineOf($delivery);
        $this->app['auth']->forgetGuards();
        app(TenantContext::class)->forget();
    }

    public function test_the_worker_writes_off_each_stores_food_into_its_own_ledger(): void
    {
        $this->sweep();
        $this->assertSame([$this->twoBurgers(), []], [$this->waste($this->mine), $this->waste($this->theirs)]);

        $this->sweep($this->other);
        $this->sweep();
        $this->assertSame([$this->twoBurgers(), [$this->flour->id => ['-0.500000', '8000.0000']]], [$this->waste($this->mine), $this->waste($this->theirs)]);
        $this->assertSame([2, 1], [StockMovement::where('store_id', $this->store->id)->count(), StockMovement::where('store_id', $this->other->id)->count()]);
    }

    public function test_a_sweep_inside_a_tenant_transaction_stays_in_its_store(): void
    {
        $switched = RevisionPostgresConnection::$tenantTransactions;
        app(TenantContext::class)->runAs((int) $this->store->id, function () {
            $this->sweep();
            $this->assertSame([(int) $this->store->id], DB::transaction(fn () => DB::table('stock_movements')->distinct()->pluck('store_id')->map(fn ($id) => (int) $id)->all()));
        });

        $this->assertSame([$this->twoBurgers(), []], [$this->waste($this->mine), $this->waste($this->theirs)]);
        if (TenantRls::enabled()) {
            $this->assertGreaterThan($switched, RevisionPostgresConnection::$tenantTransactions, 'the sweep ran as the tenant role');
        }
    }

    public function test_as_the_tenant_role_postgres_itself_shows_only_the_stores_own_waste(): void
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
            // Without any WHERE: neither the other store's rows nor the record of its cancellation
            $this->assertSame([$this->mine->id], DB::table('stock_movements')->distinct()->pluck('source_id')->map(fn ($id) => (int) $id)->all());
            $this->assertSame([$this->mine->order_id], DB::table('audit_logs')->where('action', 'order.cancelled')->pluck('model_id')->map(fn ($id) => (int) $id)->all());
        } finally {
            DB::rollBack();
        }
    }
}
