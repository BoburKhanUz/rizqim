<?php

namespace Tests\Feature\Partner;

use App\Enums\OrderStatus;
use App\Enums\Permission;
use App\Enums\UserRole;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use App\Services\Auth\PermissionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Support\PartnerContract;
use Tests\TestCase;

/**
 * Phase 8, H1-S2 (docs/PHASE8_PLAN.md 5.6, 6.2): GET /staff/orders/{uuid}/cancel-preview: who may ask, what the answer
 * looks like, that asking changes nothing. That it tells the truth: CancelPreviewEqualityTest.
 */
class CancelPreviewTest extends TestCase
{
    use CancelMatrix;
    use PartnerFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpLifecycleStore();
        $this->partnerApp(true);
    }

    private function preview(Order $order, ?User $as = null, string $status = 'canceled'): TestResponse
    {
        return $this->actingAs($as ?? $this->manager, 'sanctum')->getJson("/api/v1/staff/orders/{$order->uuid}/cancel-preview?status={$status}");
    }

    public function test_the_answers_are_the_fixtures(): void
    {
        $money = $this->moneyStates();
        $cases = [
            'orders.cancel_preview' => [OrderStatus::ACCEPTED, 'paylov, paid', 'delivery', 'PLATFORM', 'canceled'],
            'orders.cancel_preview.none' => [OrderStatus::NEW, 'cash, not paid', 'delivery', 'STORE', 'rejected'],
            'orders.cancel_preview.manual' => [OrderStatus::READY, 'click, paid', 'pickup', 'PLATFORM', 'canceled'],
            'orders.cancel_preview.store_own' => [OrderStatus::PREPARING, 'click, paid', 'delivery', 'STORE', 'canceled'],
            'orders.cancel_preview.balance' => [OrderStatus::ACCEPTED, 'keshbek', 'delivery', 'STORE', 'canceled'],
            'orders.cancel_preview.mixed' => [OrderStatus::ACCEPTED, 'paylov and click', 'delivery', 'PLATFORM', 'canceled'],
            'orders.cancel_preview.not_allowed' => [OrderStatus::DELIVERED, 'click, paid', 'delivery', 'STORE', 'canceled'],
        ];
        foreach ($cases as $fixture => [$status, $state, $fulfilment, $owner, $to]) {
            $order = $this->orderWithMoney($status, $money[$state], $this->fulfilments()[$fulfilment], $owner);
            $this->assertSame(PartnerContract::response($fixture), $this->preview($order, null, $to)->assertOk()->json(), $fixture);
        }
    }

    public function test_asking_changes_nothing_and_locks_nothing(): void
    {
        $order = $this->orderWithMoney(OrderStatus::ACCEPTED, $this->moneyStates()['paylov and click'], [], 'STORE');
        $state = fn () => [$order->fresh()->getAttributes(), Payment::where('order_id', $order->id)->orderBy('id')->get()->map->getAttributes()->all(), DB::table('order_status_histories')->count(), DB::table('audit_logs')->count(), DB::table('jobs')->count()];
        $before = $state();
        DB::enableQueryLog();
        $this->preview($order)->assertOk()->assertJsonPath('data.refund', 'store_own');
        $statements = array_column(DB::getQueryLog(), 'query');
        DB::disableQueryLog();
        $this->assertNotSame([], preg_grep('/from "payments"/', $statements));
        foreach ($statements as $sql) {
            $this->assertDoesNotMatchRegularExpression('/^\s*(insert|update|delete)\b.*"(orders|payments|users|order_status_histories|audit_logs|jobs|products|product_variants)"|for update/i', $sql);
        }
        $this->assertEquals($before, $state());
    }

    public function test_another_stores_or_branchs_order_is_404(): void
    {
        $missing = PartnerContract::response('orders.cancel_preview.404.not_found');
        $other = $this->makeStore('Other');
        $foreign = $this->makeOrder(OrderStatus::NEW, ['store_id' => $other->id, 'branch_id' => $this->makeBranch($other, 'Far')->id]);
        foreach ([$this->owner, $this->manager] as $person) {
            $this->assertSame($missing, $this->preview($foreign, $person)->assertNotFound()->json());
        }
        $elsewhere = $this->makeOrder(OrderStatus::NEW, ['branch_id' => $this->otherBranch->id]);
        $this->assertSame($missing, $this->preview($elsewhere)->assertNotFound()->json());
        $this->assertSame($missing, $this->preview($this->makeOrder(OrderStatus::NEW, ['branch_id' => null]))->assertNotFound()->json(), 'an order without a branch is the whole store\'s');
        $this->preview($elsewhere, $this->owner)->assertOk();
    }

    public function test_it_needs_the_right_to_cancel(): void
    {
        $order = $this->makeOrder(OrderStatus::NEW);
        foreach ([UserRole::CASHIER, UserRole::WAITER, UserRole::COOK] as $role) {
            $this->assertSame(PartnerContract::response('error.403.forbidden'), $this->preview($order, $this->makeStaff($role, $this->branch))->assertStatus(403)->json(), $role->value);
        }
        // Taken from the managers of this store, given to its cashiers: the preview follows the cancellation itself
        $permissions = app(PermissionService::class);
        $permissions->setOverride($this->store, UserRole::MANAGER, Permission::ORDERS_CANCEL, false);
        $permissions->setOverride($this->store, UserRole::CASHIER, Permission::ORDERS_CANCEL, true);
        $this->preview($order)->assertStatus(403);
        $this->preview($order, $this->makeStaff(UserRole::CASHIER, $this->branch))->assertOk()->assertJsonPath('data.allowed', true);
        // The right to cancel without the right to run orders cancels nothing
        $permissions->setOverride($this->store, UserRole::COOK, Permission::ORDERS_CANCEL, true);
        $cook = $this->makeStaff(UserRole::COOK, $this->branch);
        $this->assertSame(403, $this->preview($order, $cook)->status());
        $this->assertSame(403, $this->actingAs($cook, 'sanctum')->postJson("/api/v1/staff/orders/{$order->uuid}/status", ['status' => 'rejected', 'reason' => 'other'])->status());
    }

    public function test_a_till_order_and_one_that_is_over_say_why_there_is_no_button(): void
    {
        $till = $this->makeOrder(OrderStatus::ACCEPTED, ['channel' => 'pos_hall', 'order_type' => 'dine_in']);
        $gone = $this->makeOrder(OrderStatus::CANCELED);
        $texts = [
            'POS buyurtmasi faqat kassada yopiladi yoki bekor qilinadi.' => $till,
            'Buyurtma allaqachon shu holatda.' => $gone,
        ];
        foreach ($texts as $text => $order) {
            $this->assertSame([false, [], 'none', '0.00', $text], array_values($this->preview($order)->assertOk()->collect('data')->only(['allowed', 'reasons', 'refund', 'paid_amount', 'text'])->sortKeysUsing(
                fn (string $a, string $b) => array_search($a, ['allowed', 'reasons', 'refund', 'paid_amount', 'text']) <=> array_search($b, ['allowed', 'reasons', 'refund', 'paid_amount', 'text']),
            )->all()));
        }
    }

    public function test_every_reason_it_offers_is_taken_and_no_other(): void
    {
        foreach (['delivery', 'pickup'] as $type) {
            foreach ([OrderStatus::NEW, OrderStatus::ACCEPTED] as $status) {
                $offered = array_column($this->preview($this->makeOrder($status, ['order_type' => $type]))->assertOk()->json('data.reasons'), 'value');
                foreach (\App\Enums\CancelReason::cases() as $reason) {
                    $order = $this->makeOrder($status, ['order_type' => $type]);
                    $taken = $this->actingAs($this->manager, 'sanctum')->postJson("/api/v1/staff/orders/{$order->uuid}/status", ['status' => 'canceled', 'reason' => $reason->value])->status() === 200;
                    $this->assertSame(in_array($reason->value, $offered, true), $taken, "{$type} {$status->value} {$reason->value}");
                }
            }
        }
    }
}
