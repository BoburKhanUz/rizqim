<?php

namespace Tests\Feature\Fiscal\Ofd;

use App\Actions\Order\CreateOrderAction;
use App\Domain\Fiscal\FiscalReceiptLock;
use App\Domain\Fiscal\FiscalReceiptStatus;
use App\Domain\Fiscal\Ofd\IssueOfdMarketplaceRefund;
use App\Domain\Fiscal\Ofd\MarketplaceFiscalRoute;
use App\Domain\Fiscal\Ofd\OfdMarketplace;
use App\Domain\Fiscal\Ofd\OfdMarketplaceOrders;
use App\Enums\OrderStatus;
use App\Models\Category;
use App\Models\FiscalReceipt;
use App\Models\OfdMarketplaceReceipt;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\Admin\Orders\RefundRequestService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Tenancy\TenantRlsPolicyTest;
use Tests\TestCase;

/**
 * Wave F step C1, tenancy: two restaurants, each with an order RIZQIM receipts itself. Every receipt, journal row and
 * payment state carries its own store and names its own restaurant as komitent; a refund in one never writes anything
 * for the other; a receipt can never move the state of another store's payment; and as the tenant role PostgreSQL
 * itself shows a store only its own receipts and journal rows.
 */
class OfdRouteTenancyTest extends TestCase
{
    use OfdFlowFixtures;
    use RefreshDatabase;

    private ProductVariant $foreignVariant;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpOfdFlow();

        $this->foreignStore->forceFill(['payment_settings' => $this->store->payment_settings])->save();
        $this->switchStoreOn($this->foreignStore, '309876543');
        $category = Category::create(['name' => 'Grill', 'slug' => 'grill-' . Str::random(5), 'is_active' => true]);
        $product = Product::create([
            'store_id' => $this->foreignStore->id, 'category_id' => $category->id, 'name' => 'Shashlik', 'slug' => 'shashlik-' . Str::random(5),
            'status' => 'active', 'mxik_code' => '10202001001000002', 'package_code' => '1503986',
        ]);
        $this->foreignVariant = ProductVariant::create(['product_id' => $product->id, 'name' => 'Qo\'y', 'price' => 30000, 'stock' => 10, 'is_active' => true, 'uuid' => (string) Str::uuid()]);
    }

    private function foreignOrder(): Order
    {
        $order = app(CreateOrderAction::class)->execute($this->makeCustomer(), [['variant_id' => $this->foreignVariant->uuid, 'quantity' => 1]], [
            'store_id' => $this->foreignStore->id, 'type' => 'pickup', 'payment_method' => 'click', 'branch_id' => $this->foreignBranch->id,
        ]);
        $this->assertSame(MarketplaceFiscalRoute::OFD_MARKETPLACE, $order->fresh()->fiscal_route);

        return $order;
    }

    /**
     * Both stores' orders, paid: A's is receipt 1, B's receipt 2 of the platform's one VFM.
     *
     * @return array{0: Order, 1: Order}
     */
    private function bothPaid(): array
    {
        $a = $this->ofdOrder('click');
        $b = $this->foreignOrder();
        $this->completeClick($a, '1946296773')->assertJsonPath('error', 0);
        $this->completeClick($b, '1946296774')->assertJsonPath('error', 0);

        return [$a, $b];
    }

    public function test_each_stores_receipt_journal_row_and_komitent_are_its_own(): void
    {
        [$a, $b] = $this->bothPaid();

        foreach ([[$a, $this->store, '305123456', 1, '100000.00'], [$b, $this->foreignStore, '309876543', 2, '30000.00']] as [$order, $store, $tin, $seq, $total]) {
            $receipt = $this->receiptsOf($order)->sole();
            $this->assertSame([$store->id, FiscalReceiptStatus::ISSUED, $total, (string) $seq], [$receipt->store_id, $receipt->status, $receipt->total, $receipt->receipt_number]);
            $row = OfdMarketplaceReceipt::where('fiscal_receipt_uuid', $receipt->uuid)->sole();
            $this->assertSame([$store->id, $seq], [$row->store_id, (int) $row->receipt_seq]);
            $info = $this->registered($seq);
            $this->assertSame([['TIN' => $tin]], array_values(array_unique(array_column($info['Items'], 'CommissionInfo'), SORT_REGULAR)));
            $this->assertSame($receipt->uuid, Payment::where('order_id', $order->id)->where('status', 'paid')->sole()->payload['fiscal']['receipt_uuid']);
        }
        $this->assertSame([$this->store->id, $this->foreignStore->id], DB::table('fiscal_receipt_keys')->where('idempotency_key', 'like', 'ofd:%')->orderBy('receipt_id')->pluck('store_id')->all());
    }

    public function test_a_refund_in_one_store_writes_nothing_for_the_other(): void
    {
        [$a, $b] = $this->bothPaid();
        $before = [
            FiscalReceipt::where('store_id', $this->foreignStore->id)->get()->toArray(),
            OfdMarketplaceReceipt::where('store_id', $this->foreignStore->id)->get()->makeVisible('request_json')->toArray(),
            Payment::where('store_id', $this->foreignStore->id)->get()->toArray(),
        ];

        DB::table('orders')->where('id', $a->id)->update(['status' => OrderStatus::CANCELED->value]);
        $service = app(RefundRequestService::class);
        $service->approve($service->request($a->refresh(), $this->platformMember('Asker'), '40000', 'Qisman'), $this->platformMember('Approver'), null);
        // B's order is asked for refunds too (a stray trigger): it gave nothing back, so nothing is written
        IssueOfdMarketplaceRefund::dispatchSync((int) $b->id);

        $refund = $this->receiptsOf($a, 'refund')->sole();
        $this->assertSame([$this->store->id, '40000.00', FiscalReceiptStatus::ISSUED], [$refund->store_id, $refund->total, $refund->status]);
        $this->assertSame($this->store->id, OfdMarketplaceReceipt::where('fiscal_receipt_uuid', $refund->uuid)->sole()->store_id);
        $this->assertSame($before, [
            FiscalReceipt::where('store_id', $this->foreignStore->id)->get()->toArray(),
            OfdMarketplaceReceipt::where('store_id', $this->foreignStore->id)->get()->makeVisible('request_json')->toArray(),
            Payment::where('store_id', $this->foreignStore->id)->get()->toArray(),
        ]);
        $this->assertSame(3, $this->registeredAtOfd());
    }

    public function test_a_receipt_never_moves_the_state_of_another_stores_payment_or_order(): void
    {
        [$a, $b] = $this->bothPaid();
        $foreignPayment = Payment::where('order_id', $b->id)->where('status', 'paid')->sole();
        $before = $foreignPayment->payload;

        // A receipt of store A whose key and subject name B's payment and order (a forged or corrupted row)
        $forged = FiscalReceiptLock::outsideIssuerForTests(fn () => FiscalReceipt::create([
            'store_id' => $this->store->id,
            'type' => 'sale',
            'payment_form' => 'card',
            'status' => FiscalReceiptStatus::FAILED->value,
            'driver' => OfdMarketplace::DRIVER,
            'idempotency_key' => "ofd:{$foreignPayment->id}:sale:r1",
            'subject_type' => 'order',
            'subject_id' => $b->id,
            'total' => '30000.00',
            'vat_total' => '0.00',
            'lines' => [],
            'payments' => [],
        ]));
        app(OfdMarketplaceOrders::class)->syncPayment($forged->fresh());

        $this->assertSame($before, $foreignPayment->fresh()->payload);

        // And the customer of B is never shown it, nor is B's order asked to refund against it
        $this->assertSame([], app(OfdMarketplaceOrders::class)->issueRefunds($b->fresh()));
        $this->assertCount(1, $this->receiptsOf($b)->where('store_id', $this->foreignStore->id));
    }

    public function test_the_checkout_request_itself_decides_the_route_inside_the_stores_transaction(): void
    {
        // The real endpoint: under TENANT_RLS the checkout runs as the tenant role, which must still be able to read
        // the platform's VFM (ofd_terminals has no store) to decide the route
        $response = $this->actingAs($this->customer, 'sanctum')->postJson('/api/v1/orders', [
            'store_id' => $this->store->id,
            'type' => 'pickup',
            'branch_id' => $this->branch->id,
            'payment_method' => 'click',
            'items' => [['variant_id' => $this->variant->uuid, 'quantity' => 1]],
        ])->assertSuccessful();

        $this->assertStringNotContainsString('fiscal_route', $response->getContent());
        $order = Order::where('store_id', $this->store->id)->latest('id')->firstOrFail();
        $this->assertSame(MarketplaceFiscalRoute::OFD_MARKETPLACE, $order->fiscal_route);
    }

    public function test_as_the_tenant_role_postgres_shows_a_store_only_its_own_receipts_and_journal(): void
    {
        $role = TenantRlsPolicyTest::tenantRole();
        if ($role === null) {
            $this->markTestSkipped('Needs the tenant role (split roles, scripts/db-roles.sh): runs in the CI job tests-app-role.');
        }
        [$a, $b] = $this->bothPaid();
        $own = (int) $this->foreignStore->id;
        $other = (int) $this->store->id;

        DB::beginTransaction();
        try {
            DB::unprepared("SET LOCAL ROLE \"{$role}\"; SELECT set_config('app.store_id', '{$own}', true)");
            foreach (['ofd_marketplace_receipts', 'fiscal_receipts', 'payments', 'orders'] as $table) {
                $this->assertSame(0, (int) DB::scalar("SELECT count(*) FROM {$table} WHERE store_id = ?", [$other]), "{$table}: B sees a row of A");
                $this->assertGreaterThan(0, (int) DB::scalar("SELECT count(*) FROM {$table} WHERE store_id = ?", [$own]), "{$table}: B does not see its own row");
            }
            // B cannot touch A's journal row or put one in A's name
            $this->assertSame(0, DB::table('ofd_marketplace_receipts')->where('store_id', $other)->update(['sends' => 99]));
        } finally {
            DB::rollBack();
        }
        $this->assertSame(1, (int) OfdMarketplaceReceipt::where('store_id', $other)->sole()->sends);
    }
}
