<?php

namespace Tests\Feature\AdminOrders;

use App\Domain\Account\Deletion\AccountDeletion;
use App\Enums\CancelReason;
use App\Enums\OrderStatus;
use App\Enums\PlatformRole;
use App\Models\AuditLog;
use App\Models\NotificationLog;
use App\Models\Order;
use App\Models\Payment;
use App\Services\Order\OrderStatusService;
use App\Services\Payment\StoreOwnRefund;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * L review, D4: refunds made by hand long before RIZQIM could write them down come up as owed on the first day: a member
 * marks a checked list of them at once, each with its own audit line, and no customer is written to about old money.
 */
class RefundsSettledEarlierTest extends TestCase
{
    use AdminOrdersFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpLifecycleStore();
        config(['services.telegram.bot_token' => '1:test']);
        Http::fake(['*' => Http::response(['ok' => true, 'result' => ['message_id' => 1]])]);
        $this->customer->forceFill(['telegram_id' => '555001'])->save();
    }

    public function test_the_list_names_every_order_with_the_sum_left_and_who_owes_it(): void
    {
        [$rizqim, $store] = [$this->owed(), $this->owed('STORE')];
        $token = $this->signIn($this->makeMember(PlatformRole::SUPPORT));
        $this->paidPayment($this->makeOrder(OrderStatus::DELIVERED), 'click'); // owes nothing

        $first = $this->adminJson('GET', '/orders/refunds-owed?per_page=1', $token)->assertOk()->assertJsonPath('data.count', 2);
        $this->assertSame([$rizqim->uuid, '50000.00', null], [$first->json('data.data.0.uuid'), $first->json('data.data.0.amount'), $first->json('data.data.0.refund_by')]);
        $this->assertNotNull($first->json('data.data.0.since'));
        $this->assertArrayNotHasKey('customer', $first->json('data.data.0'));
        $second = $this->adminJson('GET', '/orders/refunds-owed?per_page=1&cursor=' . $first->json('data.next_cursor'), $token)->assertOk();
        $this->assertSame([$store->uuid, 'store_own_account', null], [$second->json('data.data.0.uuid'), $second->json('data.data.0.refund_by'), $second->json('data.next_cursor')]);
    }

    public function test_several_are_marked_at_once_with_an_audit_line_each_and_no_message(): void
    {
        $orders = [$this->owed(), $this->owed('STORE'), $this->owed()];
        $member = $this->makeMember();
        $token = $this->confirmedSession($member);
        [$sent, $feed] = [count(Http::recorded()), NotificationLog::count()];

        $key = (string) Str::uuid();
        $answer = $this->settle([$orders[0], $orders[1]], $token, $key)->assertOk()
            ->assertJsonPath('data.skipped', [])->assertJsonPath('data.amount', '100000.00');
        $this->assertSame([$orders[0]->uuid, $orders[1]->uuid], $answer->json('data.marked'));
        $this->assertStringContainsString('Mijozlarga xabar yuborilmadi', $answer->json('message'));

        $this->assertSame([$sent, $feed], [count(Http::recorded()), NotificationLog::count()]);
        foreach ([$orders[0], $orders[1]] as $order) {
            $this->assertFalse(StoreOwnRefund::leftByHand($this->paymentOf($order))->isPositive());
        }
        $this->assertTrue(StoreOwnRefund::leftByHand($this->paymentOf($orders[2]))->isPositive());
        $this->assertSame((int) $orders[2]->id, AccountDeletion::owedOrder((int) $this->customer->id)?->id);

        $lines = AuditLog::where('action', 'admin.orders.store_own_refund.settled_earlier')->orderBy('id')->get();
        $this->assertSame([(int) $orders[0]->id, (int) $orders[1]->id], $lines->pluck('model_id')->map(fn ($id) => (int) $id)->all());
        foreach ($lines as $line) {
            $this->assertSame([(int) $member->id, (int) $this->store->id, '50000.00', 'Mart oyida kabinetdan qaytarilgan', true],
                [(int) $line->user_id, (int) $line->store_id, $line->payload_json['amount'], $line->payload_json['reason'], $line->payload_json['customer_not_told']]);
        }

        // Sent again, with the same key or a new one: nothing twice
        $this->settle([$orders[0], $orders[1]], $token, $key)->assertOk();
        $this->settle([$orders[0]], $token)->assertOk()->assertJsonPath('data.marked', [])->assertJsonPath('data.skipped.0.reason', 'already');
        $this->assertSame(2, AuditLog::where('action', 'like', 'admin.orders.%settled_earlier')->count());
    }

    /** The ordinary mark keeps its message */
    public function test_the_ordinary_mark_still_tells_the_customer(): void
    {
        $order = $this->owed();
        $this->adminJson('POST', "/orders/{$order->uuid}/store-own-refund/returned", $this->confirmedSession($this->makeMember()), ['reason' => 'Qaytardik'])->assertOk();
        $this->assertStringContainsString('RIZQIM pulingizni qaytardi', (string) collect(Http::recorded())->map(fn ($pair) => $pair[0]->data())->where('chat_id', '555001')->pluck('text')->last());
    }

    /** What was owed changed since the list was read (a new share approved), or is not such an order: left as it is */
    public function test_an_order_that_is_not_what_the_member_saw_is_skipped(): void
    {
        $order = $this->owed();
        $delivered = $this->makeOrder(OrderStatus::DELIVERED, ['payment_method' => 'click']);
        $this->paidPayment($delivered, 'click');
        $answer = $this->adminJson('POST', '/orders/refunds-owed/settled-earlier', $this->confirmedSession($this->makeMember()), ['reason' => 'Avval qaytarilgan', 'orders' => [
            ['uuid' => $order->uuid, 'amount' => '20000.00'], ['uuid' => $delivered->uuid, 'amount' => '50000.00'], ['uuid' => (string) Str::uuid(), 'amount' => '1.00'],
        ]])->assertOk();
        $this->assertSame(['amount_changed', 'no_approved_refund', 'not_found'], array_column($answer->json('data.skipped'), 'reason'));
        $this->assertTrue(StoreOwnRefund::leftByHand($this->paymentOf($order))->isPositive());
        $this->assertSame(0, AuditLog::where('action', 'like', '%settled_earlier')->count());
    }

    public function test_it_needs_the_permission_a_step_up_and_a_reason(): void
    {
        $order = $this->owed();
        $this->settle([$order], $this->confirmedSession($this->makeMember(PlatformRole::SUPPORT)))->assertForbidden();
        $this->settle([$order], $this->signIn($this->makeMember()))->assertForbidden();
        $token = $this->confirmedSession($this->makeMember());
        $this->adminJson('POST', '/orders/refunds-owed/settled-earlier', $token, ['orders' => [['uuid' => $order->uuid, 'amount' => '50000.00']]])->assertStatus(422);
        $this->adminJson('POST', '/orders/refunds-owed/settled-earlier', $token, ['reason' => 'Avval', 'orders' => []])->assertStatus(422);
        $this->assertTrue(StoreOwnRefund::leftByHand($this->paymentOf($order))->isPositive());
    }

    /** docs/OPERATIONS.md section 50.1, read from the document: before the deploy it counts what the list shows after it */
    public function test_the_query_of_the_guide_counts_what_the_list_shows(): void
    {
        $this->owed();
        $this->owed();
        $this->owed('STORE');
        // A delivered order with one share of two marked, a mark made before the sum was kept, and nothing owed
        $share = fn (string $amount) => ['amount' => $amount, 'approved_at' => '2026-03-01T09:00:00+05:00'];
        $part = $this->makeOrder(OrderStatus::DELIVERED, ['payment_method' => 'cash']);
        $this->paidPayment($part, 'cash')->forceFill(['payload' => ['manual_refund_approved' => [$share('5000.00'), $share('7000.00')], 'refunded_manually_by' => 1, 'refunded_manually_covers' => 1]])->save();
        $old = $this->makeOrder(OrderStatus::CANCELED, ['payment_method' => 'click', 'payment_owner' => 'STORE']);
        $this->paidPayment($old, 'click')->forceFill(['payload' => ['manual_refund_required' => true, 'refunded_manually_by' => 1, 'refunded_manually_covers' => 0]])->save();
        $this->paidPayment($this->makeOrder(OrderStatus::DELIVERED), 'click');

        $text = (string) file_get_contents(base_path('../docs/OPERATIONS.md'));
        $section = substr($text, (int) strpos($text, "\n## 50.1. "));
        $this->assertSame(1, preg_match('/```sql\n(.*?)```/s', $section, $block));
        $this->assertStringStartsWith("BEGIN READ ONLY;\nSET LOCAL statement_timeout = '60s';\nSET LOCAL row_security = off;\n", $block[1]);
        // The test is inside a transaction already
        $rows = collect(DB::select((string) preg_replace('/^(BEGIN READ ONLY|SET LOCAL [^;]+|COMMIT);$/m', '', $block[1])))
            ->mapWithKeys(fn ($row) => [$row->kim . '/' . $row->provider => [(int) $row->buyurtma, (string) $row->jami]])->all();
        $this->assertEquals(['RIZQIM/click' => [2, '100000.00'], "ovqatxona, o'z hisobidan/click" => [1, '50000.00'], 'ovqatxona, naqd/cash' => [1, '7000.00']], $rows);

        $list = $this->adminJson('GET', '/orders/refunds-owed', $this->signIn($this->makeMember()))->assertOk()->json('data.data');
        $this->assertCount(4, $list);
        $this->assertSame(157000.0, array_sum(array_map('floatval', array_column($list, 'amount'))));
    }

    /** @param  list<Order>  $orders */
    private function settle(array $orders, string $token, ?string $key = null): TestResponse
    {
        return $this->adminJson('POST', '/orders/refunds-owed/settled-earlier', $token, [
            'reason' => 'Mart oyida kabinetdan qaytarilgan', 'orders' => array_map(fn (Order $order) => ['uuid' => $order->uuid, 'amount' => '50000.00'], $orders),
        ], $key === null ? [] : ['Idempotency-Key' => $key]);
    }

    private function owed(string $owner = 'PLATFORM'): Order
    {
        $order = $this->makeOrder(OrderStatus::NEW, ['user_id' => $this->customer->id, 'payment_method' => 'click', 'payment_owner' => $owner]);
        $this->paidPayment($order, 'click');

        return app(OrderStatusService::class)->transition($order->refresh(), OrderStatus::REJECTED, $this->manager, ['cancel_reason' => CancelReason::cases()[0]])->order;
    }

    private function paymentOf(Order $order): Payment
    {
        return Payment::where('order_id', $order->id)->sole();
    }
}
