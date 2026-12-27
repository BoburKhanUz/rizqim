<?php

namespace Tests\Feature\PosSync;

use App\Domain\Pos\Shifts\ShiftService;
use App\Enums\OrderStatus;
use App\Models\AuditLog;
use App\Models\CashMovement;
use App\Models\Order;
use App\Models\OrderBill;
use App\Models\Payment;
use App\Models\PosRefund;
use App\Models\PosSyncOperation;
use App\Support\Money;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Wave X (au3 H1): money a till took offline that could not go onto its bill (`payment_unallocated`) no longer leaves
 * the order open for good: a manager puts it onto a bill of the order (receipt and close follow) or gives it back, and
 * an order whose only money was given back can be cancelled. Money that reaches the server after its shift was closed
 * lands in the till's next shift.
 */
class PosSyncUnallocatedPaymentTest extends TestCase
{
    use PosSyncFixtures;
    use RefreshDatabase;

    private string $managerToken;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPosSync();
        // The manager's own PIN session, on the branch's second till (one staff session per till)
        $this->managerToken = $this->pinSession($this->pairTerminal($this->owner, $this->branch), $this->manager, self::MANAGER_PIN);
    }

    /**
     * An offline sale whose bill.create never reached the server: the order is open, its cash unallocated.
     *
     * @return array{order: Order, payment: Payment, op: string}
     */
    private function unallocatedSale(string $cash = '41000'): array
    {
        $sale = $this->walkInSale('K1-001', $cash);
        $this->sync([$sale['ops'][0]])->assertOk()->assertJsonPath('data.results.0.status', 'applied');
        $this->sync([$sale['ops'][2]])->assertOk()->assertJsonPath('data.results.0.status', 'conflict')->assertJsonPath('data.results.0.reason', 'payment_unallocated');
        $order = Order::where('external_id', $sale['order'])->firstOrFail();

        return ['order' => $order, 'payment' => Payment::where('order_id', $order->id)->sole(), 'op' => (string) $sale['ops'][2]['op_id']];
    }

    private function manager(string $uri, array $data = [], ?string $key = null): TestResponse
    {
        $this->withBearer($this->managerToken)->withHeader('Idempotency-Key', $key ?? (string) Str::uuid());

        return $this->json('POST', '/api/v1' . $uri, $data);
    }

    public function test_a_manager_attaches_the_payment_to_a_bill_and_the_order_closes(): void
    {
        ['order' => $order, 'payment' => $payment, 'op' => $op] = $this->unallocatedSale();
        $this->assertNull($payment->bill_id);

        $this->tillAs('GET', '/pos/sync/errors')->assertOk()
            ->assertJsonPath('data.errors.0.unallocated_payments.0.uuid', $payment->uuid)
            ->assertJsonPath('data.errors.0.unallocated_payments.0.allocated', false)
            ->assertJsonPath('data.errors.0.unallocated_payments.0.amount', '41000.00');

        $key = (string) Str::uuid();
        $first = $this->manager("/pos/sync/payments/{$payment->uuid}/attach", [], $key)->assertOk()
            ->assertJsonPath('data.payment.allocated', true)
            ->assertJsonPath('data.bill.status', 'paid')
            ->assertJsonPath('data.order.status', 'delivered')
            ->assertJsonPath('data.remainder', null);

        $bill = OrderBill::where('order_id', $order->id)->sole();
        $this->assertSame($bill->id, $payment->refresh()->bill_id);
        $this->assertSame('paid', $bill->status->value);
        $this->assertNotNull($bill->getAttribute('fiscal_receipt_uuid'));
        $this->assertSame($this->shift->id, $bill->shift_id);
        $this->assertNotNull($order->refresh()->closed_at);
        $this->assertSame(OrderStatus::DELIVERED, $order->status);
        // The drawer already held the cash: nothing is counted twice
        $this->assertSame(1, CashMovement::where('payment_id', $payment->id)->count());
        // The sync error is settled with it, and the action audited
        $this->assertSame('resolved', PosSyncOperation::where('op_id', $op)->sole()->resolution);
        $this->assertSame(1, AuditLog::where('action', 'pos.unallocated_payment_attached')->count());

        // The same key replays; another request for a payment already on its bill changes nothing
        $this->manager("/pos/sync/payments/{$payment->uuid}/attach", [], $key)->assertOk()->assertJsonPath('data.bill.uuid', $first->json('data.bill.uuid'));
        $this->manager("/pos/sync/payments/{$payment->uuid}/attach")->assertOk()->assertJsonPath('data.bill.uuid', $first->json('data.bill.uuid'));
        $this->assertSame(1, AuditLog::where('action', 'pos.unallocated_payment_attached')->count());
        $this->assertSame(1, Payment::where('order_id', $order->id)->count());
    }

    public function test_a_smaller_payment_leaves_the_bill_open_for_the_rest(): void
    {
        ['order' => $order, 'payment' => $payment] = $this->unallocatedSale('30000');

        $this->manager("/pos/sync/payments/{$payment->uuid}/attach")->assertOk()
            ->assertJsonPath('data.bill.status', 'open')
            ->assertJsonPath('data.bill.due', '11000.00');

        $bill = OrderBill::where('order_id', $order->id)->sole();
        $this->tillAs('POST', "/pos/bills/{$bill->uuid}/payments", ['tenders' => [['tender' => 'cash', 'amount' => '11000']]])->assertSuccessful();
        $this->assertSame('paid', $bill->refresh()->status->value);
        $this->assertNotNull($order->refresh()->closed_at);
    }

    public function test_a_larger_payment_is_split_and_the_rest_stays_to_be_given_back(): void
    {
        ['order' => $order, 'payment' => $payment] = $this->unallocatedSale('50000');

        $response = $this->manager("/pos/sync/payments/{$payment->uuid}/attach")->assertOk()
            ->assertJsonPath('data.payment.amount', '41000.00')
            ->assertJsonPath('data.bill.status', 'paid')
            ->assertJsonPath('data.remainder.amount', '9000.00')
            ->assertJsonPath('data.remainder.allocated', false);

        $rest = Payment::where('uuid', $response->json('data.remainder.uuid'))->sole();
        $this->assertNull($rest->bill_id);
        $this->assertSame($this->shift->id, $rest->shift_id);
        // The drawer's cash is the same 50 000, now in two rows
        $this->assertSame('50000.00', Money::sum(...CashMovement::whereIn('payment_id', [$payment->id, $rest->id])->pluck('amount')->all())->toString());
        $this->assertNotNull($order->refresh()->closed_at);

        // ...and the rest goes back to the guest from the drawer
        $this->manager("/pos/sync/payments/{$rest->uuid}/refund", ['reason' => 'Ortiqcha olingan'])->assertCreated()->assertJsonPath('data.refund.amount', '9000.00');
        $this->assertSame('refunded', $rest->refresh()->status->value);
    }

    public function test_the_errors_list_still_shows_the_remainder_split_off_a_payment(): void
    {
        ['payment' => $payment] = $this->unallocatedSale('50000');
        $rest = $this->manager("/pos/sync/payments/{$payment->uuid}/attach")->assertOk()->json('data.remainder.uuid');

        // A restarted till knows the remainder only from this list: it must still be offered for the refund
        $listed = collect($this->tillAs('GET', '/pos/sync/errors')->assertOk()->json('data.errors.0.unallocated_payments'));
        $this->assertSame([$payment->uuid, $rest], $listed->pluck('uuid')->all());
        $this->assertSame([true, false], $listed->pluck('allocated')->all());
        $this->assertSame('9000.00', $listed->firstWhere('uuid', $rest)['amount']);
    }

    /**
     * Round 2 review: a remainder split again pointed at the first remainder, so the errors list and the error's
     * closing lost it: the error closed with money still outside a bill.
     */
    public function test_a_remainder_split_a_second_time_stays_with_its_sync_error(): void
    {
        ['order' => $order, 'payment' => $payment, 'op' => $op] = $this->unallocatedSale('50000');
        $this->tillAs('POST', "/pos/orders/{$order->uuid}/bills", ['mode' => 'equal', 'parts' => 2, 'version' => $order->refresh()->version])->assertCreated();
        [$first, $second] = OrderBill::where('order_id', $order->id)->orderBy('number')->get()->all();

        $rest = $this->manager("/pos/sync/payments/{$payment->uuid}/attach", ['bill_uuid' => $first->uuid])->assertOk()
            ->assertJsonPath('data.remainder.remainder', true)->json('data.remainder.uuid');
        $last = $this->manager("/pos/sync/payments/{$rest}/attach", ['bill_uuid' => $second->uuid])->assertOk()
            ->assertJsonPath('data.remainder.amount', '9000.00')->json('data.remainder.uuid');
        $this->assertSame((string) $payment->uuid, Payment::where('uuid', $last)->sole()->payload['split_from']);

        // Both bills are paid, 9 000 is still outside a bill: the error stays and names it
        $error = PosSyncOperation::where('op_id', $op)->sole();
        $this->assertNull($error->resolved_at);
        $listed = collect($this->tillAs('GET', '/pos/sync/errors')->assertOk()->json('data.errors.0.unallocated_payments'));
        $this->assertSame([$payment->uuid, $rest, $last], $listed->pluck('uuid')->all());
        $this->assertSame([false, true, true], $listed->pluck('remainder')->all());
        $this->assertSame([true, true, false], $listed->pluck('allocated')->all());

        $this->manager("/pos/sync/payments/{$last}/refund", ['reason' => 'Ortiqcha olingan'])->assertCreated();
        $this->assertNotNull($error->refresh()->resolved_at);
    }

    /**
     * Round 2 review: money of a shift that was closed meanwhile, put on a bill now. The closed shift's Z is frozen,
     * so a bill stamped with it was in no report: the bill is the sales of the till's open shift.
     */
    public function test_a_bill_paid_by_money_of_a_closed_shift_is_a_bill_of_the_open_shift(): void
    {
        ['order' => $order, 'payment' => $payment] = $this->unallocatedSale();
        app(ShiftService::class)->close($this->manager, $this->shift, [], true, 'Buyurtma ochiq qoldi', null, $this->till['device']);
        $next = app(ShiftService::class)->open($this->cashier, $this->till['device'], Money::of('100000'));

        $this->manager("/pos/sync/payments/{$payment->uuid}/attach")->assertOk()->assertJsonPath('data.bill.status', 'paid');
        $bill = OrderBill::where('order_id', $order->id)->sole();
        $this->assertSame($next->id, $bill->shift_id);
        // The money stays where it was counted
        $this->assertSame($this->shift->id, $payment->refresh()->shift_id);
        $report = app(\App\Domain\Pos\Shifts\ShiftReport::class)->build($next);
        $this->assertSame(1, $report['sales']['bills']);
        $this->assertSame('0.00', $report['sales']['received']);
        $this->assertSame('100000.00', $report['cash']['expected']);
    }

    public function test_with_no_shift_open_such_a_bill_waits_for_the_tills_next_shift(): void
    {
        ['order' => $order, 'payment' => $payment] = $this->unallocatedSale();
        app(ShiftService::class)->close($this->manager, $this->shift, [], true, 'Buyurtma ochiq qoldi', null, $this->till['device']);

        $this->manager("/pos/sync/payments/{$payment->uuid}/attach")->assertOk()->assertJsonPath('data.bill.status', 'paid');
        $bill = OrderBill::where('order_id', $order->id)->sole();
        $this->assertNull($bill->shift_id);

        $next = app(ShiftService::class)->open($this->cashier, $this->till['device'], Money::of('100000'));
        $this->assertSame($next->id, $bill->refresh()->shift_id);
        $this->assertSame(1, app(\App\Domain\Pos\Shifts\ShiftReport::class)->build($next)['sales']['bills']);
        // ...once: the shift after it does not take it again
        app(ShiftService::class)->close($this->manager, $next, ['100000' => 1], true, 'Sinov', null, $this->till['device']);
        $third = app(ShiftService::class)->open($this->cashier, $this->till['device'], Money::of('100000'));
        $this->assertSame($next->id, $bill->refresh()->shift_id);
        $this->assertSame(0, app(\App\Domain\Pos\Shifts\ShiftReport::class)->build($third)['sales']['bills']);
    }

    public function test_a_manager_gives_the_money_back_and_the_order_can_be_cancelled(): void
    {
        ['order' => $order, 'payment' => $payment, 'op' => $op] = $this->unallocatedSale();
        $before = app(\App\Domain\Pos\Shifts\ShiftReport::class)->expectedCash($this->shift);

        $key = (string) Str::uuid();
        $first = $this->manager("/pos/sync/payments/{$payment->uuid}/refund", ['reason' => 'Mijoz ketdi'], $key)->assertCreated()
            ->assertJsonPath('data.refund.amount', '41000.00')
            ->assertJsonPath('data.refund.method', 'cash')
            ->assertJsonPath('data.payment.status', 'refunded');

        $refund = PosRefund::where('payment_id', $payment->id)->sole();
        $this->assertNull($refund->bill_id);
        $this->assertSame($this->shift->id, $refund->shift_id);
        $this->assertSame('refunded', $payment->refresh()->status->value);
        $this->assertSame(1, CashMovement::where('payment_id', $payment->id)->where('type', 'refund')->count());
        $this->assertSame('resolved', PosSyncOperation::where('op_id', $op)->sole()->resolution);
        $this->assertSame(1, AuditLog::where('action', 'pos.unallocated_payment_refunded')->count());
        $this->assertSame($before->minus('41000')->toString(), app(\App\Domain\Pos\Shifts\ShiftReport::class)->expectedCash($this->shift)->toString());

        // Asked again: the same refund, nothing leaves the drawer twice
        $this->manager("/pos/sync/payments/{$payment->uuid}/refund", ['reason' => 'Mijoz ketdi'], $key)->assertCreated();
        $this->manager("/pos/sync/payments/{$payment->uuid}/refund", ['reason' => 'Mijoz ketdi'])->assertCreated()->assertJsonPath('data.refund.uuid', $first->json('data.refund.uuid'));
        $this->assertSame(1, PosRefund::where('payment_id', $payment->id)->count());

        $approval = (string) $this->tillAs('POST', '/pos/approvals', ['permission' => 'orders.cancel', 'user_id' => $this->manager->id, 'pin' => self::MANAGER_PIN])->assertCreated()->json('data.token');
        $this->tillAs('POST', "/pos/orders/{$order->uuid}/cancel", ['version' => $order->refresh()->version, 'reason' => 'Mijoz ketdi', 'approval_token' => $approval])->assertOk();
        $this->assertSame(OrderStatus::CANCELED, $order->refresh()->status);
    }

    /**
     * Money review: a refund of unallocated money has no bill and no sale receipt, so it is due no refund receipt
     * (`not_required`); with no fiscal status the Z took it for a pending receipt and refused to close.
     */
    public function test_the_shift_closes_normally_after_unallocated_money_was_given_back(): void
    {
        ['order' => $order, 'payment' => $payment] = $this->unallocatedSale();
        $this->manager("/pos/sync/payments/{$payment->uuid}/refund", ['reason' => 'Mijoz ketdi'])->assertCreated();
        $refund = PosRefund::where('payment_id', $payment->id)->sole();
        $this->assertSame('not_required', $refund->getAttribute('fiscal_status'));

        // A row written before the fix (no fiscal status, no bill) does not hold the Z up either
        PosRefund::whereKey($refund->id)->update(['fiscal_status' => null]);
        $this->assertSame(['bills' => [], 'refunds' => []], app(ShiftService::class)->pendingReceipts($this->shift));
        $this->assertSame('not_required', $refund->refresh()->getAttribute('fiscal_status'));

        $approval = (string) $this->tillAs('POST', '/pos/approvals', ['permission' => 'orders.cancel', 'user_id' => $this->manager->id, 'pin' => self::MANAGER_PIN])->assertCreated()->json('data.token');
        $this->tillAs('POST', "/pos/orders/{$order->uuid}/cancel", ['version' => $order->refresh()->version, 'reason' => 'Mijoz ketdi', 'approval_token' => $approval])->assertOk();
        $closed = app(ShiftService::class)->close($this->manager, $this->shift->refresh(), ['50000' => 2], false, null, null, $this->till['device']);
        $this->assertFalse($closed->isOpen());
        $this->assertSame(['bills' => [], 'refunds' => []], $closed->summary['pending_receipts']);
    }

    public function test_money_synced_after_its_shift_was_closed_lands_in_the_tills_next_shift(): void
    {
        $sale = $this->walkInSale();
        // The manager force-closes the shift while the till's queue is still on the till
        app(ShiftService::class)->close($this->manager, $this->shift, [], true, "Internet yo'q, kun tugadi", null, $this->till['device']);

        $results = $this->sync($sale['ops'])->assertOk()->json('data.results');
        $this->assertSame('conflict', $results[2]['status']);
        $this->assertContains('late_sync', array_column($results[2]['refs']['flags'], 'flag'));
        $order = Order::where('external_id', $sale['order'])->firstOrFail();
        $payment = Payment::where('order_id', $order->id)->sole();
        $this->assertSame('41000.00', (string) $payment->amount);
        $this->assertNull($payment->shift_id);
        $this->assertTrue((bool) ($payment->payload['late_sync']['pending'] ?? false));

        // The next shift of that till takes it, marked. Round 2: with no drawer row and outside the takings — the
        // cash was taken during the closed shift, so it is the X/Z's own line (PosSyncLatePaymentTest)
        $next = app(ShiftService::class)->open($this->cashier, $this->till['device'], Money::of('100000'));
        $this->assertSame($next->id, $payment->refresh()->shift_id);
        $this->assertFalse((bool) $payment->payload['late_sync']['pending']);
        $this->assertSame(0, CashMovement::where('payment_id', $payment->id)->count());
        $report = app(\App\Domain\Pos\Shifts\ShiftReport::class)->build($next);
        $this->assertSame('0.00', $report['cash']['sales']);
        $this->assertSame('100000.00', $report['cash']['expected']);
        $this->assertSame('0.00', collect($report['by_tender'])->firstWhere('tender', 'cash')['amount']);
        $this->assertSame(['count' => 1, 'amount' => '41000.00', 'cash' => '41000.00'], $report['late_payments']);

        // ...and the manager puts it onto the order's bill: receipt, close, the bill in that shift's sales
        $this->manager("/pos/sync/payments/{$payment->uuid}/attach")->assertOk()->assertJsonPath('data.bill.status', 'paid');
        $this->assertSame($next->id, OrderBill::where('order_id', $order->id)->where('status', 'paid')->sole()->shift_id);
        $this->assertNotNull($order->refresh()->closed_at);
    }

    public function test_a_bill_paid_before_the_next_shift_opened_joins_that_shift(): void
    {
        $sale = $this->walkInSale();
        app(ShiftService::class)->close($this->manager, $this->shift, [], true, "Internet yo'q, kun tugadi", null, $this->till['device']);
        $this->sync($sale['ops'])->assertOk();
        $order = Order::where('external_id', $sale['order'])->firstOrFail();
        $payment = Payment::where('order_id', $order->id)->sole();

        $this->manager("/pos/sync/payments/{$payment->uuid}/attach")->assertOk()->assertJsonPath('data.bill.status', 'paid');
        $bill = OrderBill::where('order_id', $order->id)->where('status', 'paid')->sole();
        $this->assertNull($bill->shift_id);
        $this->assertNotNull($order->refresh()->closed_at);

        $next = app(ShiftService::class)->open($this->cashier, $this->till['device'], Money::of('0'));
        $this->assertSame($next->id, $payment->refresh()->shift_id);
        $this->assertSame($next->id, $bill->refresh()->shift_id);
    }

    public function test_only_a_manager_of_the_store_and_only_with_a_key(): void
    {
        ['payment' => $payment] = $this->unallocatedSale();

        // A cashier's session
        $this->tillAs('POST', "/pos/sync/payments/{$payment->uuid}/attach")->assertForbidden();
        $this->tillAs('POST', "/pos/sync/payments/{$payment->uuid}/refund", ['reason' => 'Mijoz ketdi'])->assertForbidden();
        // No Idempotency-Key
        $this->withBearer($this->managerToken)->json('POST', "/api/v1/pos/sync/payments/{$payment->uuid}/attach")->assertStatus(428);
        $this->withBearer($this->managerToken)->json('POST', "/api/v1/pos/sync/payments/{$payment->uuid}/refund", ['reason' => 'Mijoz ketdi'])->assertStatus(428);
        // Another store's owner
        $store = $this->makeStore('Boshqa choyxona');
        $this->makeBranch($store, 'Asosiy');
        $other = $this->makeStaff(\App\Enums\UserRole::OWNER, null, $store);
        $this->app['auth']->forgetGuards();
        $this->flushHeaders();
        $this->actingAs($other, 'sanctum')->withHeader('Idempotency-Key', (string) Str::uuid())->postJson("/api/v1/pos/sync/payments/{$payment->uuid}/attach")->assertNotFound();
        $this->actingAs($other, 'sanctum')->withHeader('Idempotency-Key', (string) Str::uuid())->postJson("/api/v1/pos/sync/payments/{$payment->uuid}/refund", ['reason' => 'Mijoz ketdi'])->assertNotFound();
        $this->assertNull($payment->refresh()->bill_id);
        $this->assertSame('paid', $payment->status->value);
        $this->assertSame(0, PosRefund::count());
    }

    public function test_a_payment_on_a_bill_is_refunded_the_usual_way_and_a_cancelled_orders_money_only_goes_back(): void
    {
        // A cancelled order: nothing to bill, the money goes back
        ['order' => $order, 'payment' => $payment] = $this->unallocatedSale();
        Order::whereKey($order->id)->update(['status' => OrderStatus::CANCELED->value]);
        $this->manager("/pos/sync/payments/{$payment->uuid}/attach")->assertStatus(409)->assertJsonPath('data.reason', 'order_closed');
        $this->manager("/pos/sync/payments/{$payment->uuid}/refund", ['reason' => 'Bekor qilingan buyurtma'])->assertCreated();

        // A payment that is on a bill is not this endpoint's
        $sale = $this->walkInSale('K1-002');
        $this->sync($sale['ops'])->assertOk();
        $paid = Payment::where('order_id', Order::where('external_id', $sale['order'])->value('id'))->sole();
        $this->manager("/pos/sync/payments/{$paid->uuid}/refund", ['reason' => 'Xato'])->assertStatus(422)->assertJsonPath('data.reason', 'payment_allocated');
    }
}
