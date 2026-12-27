<?php

namespace Tests\Feature\PosAuditX4;

use App\Domain\Pos\Billing\BillStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\CashMovement;
use App\Models\Order;
use App\Models\OrderBill;
use App\Models\Payment;
use App\Models\PosRefund;
use App\Models\PosShift;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\PosBilling\PosBillingFixtures;
use Tests\TestCase;

/**
 * Audit au3 M1: a bill paid in part (the guest's card took 20 000 of 130 000 and they left) had no way out: no refund
 * (409 bill_not_fiscalized: no sale receipt), no cancel (has_payments), no void (paid_bill_affected). Now POST
 * /pos/refunds on such a payment reverses it: the whole payment, by its tender (cash from the drawer, card and QR
 * through their provider), with the refund's permission and audit and NO fiscal refund (no sale receipt exists);
 * a bill left without any payment is voided, so the order is billed again, changed or cancelled as usual.
 */
class UnpaidBillReversalTest extends TestCase
{
    use PosBillingFixtures;
    use RefreshDatabase;

    private PosShift $shift;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPosBilling();
        $this->shift = $this->openShift('100000');
    }

    /**
     * @param  array<string, mixed>  $tender
     * @return array{0: Order, 1: OrderBill, 2: Payment}
     */
    private function partlyPaid(array $tender): array
    {
        $order = $this->posOrder([['Osh', '1.5', '120000'], ['Choy', '2', '10000']]);
        $bill = $this->bill($order)->json('data.bills.0.uuid');
        $this->pay($bill, [$tender])->assertOk()->assertJsonPath('data.bill.status', 'open');

        return [$order->refresh(), OrderBill::where('uuid', $bill)->firstOrFail(), Payment::where('order_id', $order->id)->sole()];
    }

    public function test_a_card_payment_on_an_unpaid_bill_is_reversed_without_a_fiscal_refund_and_the_order_is_cancelled(): void
    {
        [$order, $bill, $payment] = $this->partlyPaid(['tender' => 'card', 'amount' => '20000', 'card_type' => 'humo', 'transaction_id' => 'RRN1']);
        $data = ['payment_uuid' => $payment->uuid, 'amount' => '20000', 'reason' => 'Mijoz ketdi'];
        $receipts = count($this->fiscal->documents);

        // The refund's permission: a cashier needs the manager
        $this->pos('POST', '/refunds', $data)->assertForbidden()->assertJsonPath('data.reason', 'approval_required')->assertJsonPath('data.permission', 'pos.refund');
        // Only the whole payment: a part of it would leave a bill half reversed
        $this->pos('POST', '/refunds', ['amount' => '5000'] + $data + ['approval_token' => $this->approval('pos.refund')])
            ->assertStatus(422)->assertJsonPath('data.reason', 'reversal_must_be_full')->assertJsonPath('data.left', '20000.00');

        $this->pos('POST', '/refunds', $data + ['approval_token' => $this->approval('pos.refund')])->assertCreated()
            ->assertJsonPath('data.amount', '20000.00')
            ->assertJsonPath('data.method', 'card')
            ->assertJsonPath('data.approved_by', $this->manager->id)
            ->assertJsonPath('data.fiscal.status', 'not_required')
            ->assertJsonPath('data.fiscal.receipt_uuid', null);

        // No receipt was asked for: there is no sale receipt to refund
        $this->assertCount($receipts, $this->fiscal->documents);
        $this->assertSame(PaymentStatus::REFUNDED, $payment->refresh()->status);
        $this->assertSame(BillStatus::VOID, $bill->refresh()->status);
        $this->assertSame(PaymentStatus::PENDING, $order->refresh()->payment_status);
        $this->assertSame(0, CashMovement::where('type', 'refund')->count());
        $this->assertDatabaseHas('audit_logs', ['action' => 'pos.payment_reversed', 'user_id' => $this->cashier->id, 'model_id' => $order->id]);

        // The shift's report: taken and given back, nothing left; the Z is not held up by a missing receipt
        $x = $this->pos('GET', "/shifts/{$this->shift->uuid}/x-report")->assertOk()->json('data.report');
        $this->assertSame(['received' => '20000.00', 'refunded' => '20000.00', 'net' => '0.00'], array_intersect_key($x['sales'], array_flip(['received', 'refunded', 'net'])));
        $this->assertSame([['method' => 'card', 'count' => 1, 'amount' => '20000.00']], $x['refunds']['by_method']);

        // Cancel works as usual
        $this->pos('POST', "/orders/{$order->uuid}/cancel", ['version' => $order->version, 'reason' => 'Mijoz ketdi', 'approval_token' => $this->approval('orders.cancel')])->assertOk();
        $this->assertSame(OrderStatus::CANCELED, $order->refresh()->status);
        $this->pos('POST', "/shifts/{$this->shift->uuid}/close", ['counted_breakdown' => ['100000' => 1]])->assertOk();
    }

    public function test_a_cash_payment_on_an_unpaid_bill_goes_back_from_the_drawer_and_the_order_is_paid_again(): void
    {
        [$order, , $payment] = $this->partlyPaid(['tender' => 'cash', 'amount' => '30000']);

        $this->posAs($this->manager, 'POST', '/refunds', ['payment_uuid' => $payment->uuid, 'amount' => '30000', 'reason' => 'Karta bilan to\'laydi', 'shift_uuid' => $this->shift->uuid])
            ->assertCreated()->assertJsonPath('data.fiscal.status', 'not_required');

        $this->assertSame('30000.00', CashMovement::where('type', 'refund')->value('amount'));
        $x = $this->pos('GET', "/shifts/{$this->shift->uuid}/x-report")->assertOk()->json('data.report');
        $this->assertSame('100000.00', $x['cash']['expected']);
        $this->assertSame('not_required', PosRefund::sole()->fiscal_status);

        // Billed and paid again, in full: the sale receipt carries the new payment only, the order closes
        $bill = $this->bill($order)->assertCreated()->json('data.bills.0.uuid');
        $this->pay($bill, [['tender' => 'card', 'amount' => '130000', 'card_type' => 'uzcard', 'transaction_id' => 'RRN2']])->assertOk()->assertJsonPath('data.bill.status', 'paid');
        $this->assertNotNull($order->refresh()->closed_at);
        $document = $this->fiscal->document('pos-bill:' . $bill . ':sale');
        $this->assertSame(['130000.00'], array_map(fn ($payment) => $payment->amount->toString(), $document->payments));
    }

    public function test_one_of_two_payments_reversed_leaves_the_bill_for_the_other(): void
    {
        [$order, $bill, $first] = $this->partlyPaid(['tender' => 'card', 'amount' => '20000', 'card_type' => 'humo', 'transaction_id' => 'RRN1']);
        $this->pay($bill->uuid, [['tender' => 'cash', 'amount' => '10000']])->assertOk();

        $this->posAs($this->manager, 'POST', '/refunds', ['payment_uuid' => $first->uuid, 'amount' => '20000', 'reason' => 'Xato karta', 'shift_uuid' => $this->shift->uuid])->assertCreated();

        // The cash payment still stands: the bill stays and takes the rest
        $this->assertSame(BillStatus::OPEN, $bill->refresh()->status);
        $this->pay($bill->uuid, [['tender' => 'cash', 'amount' => '120000']])->assertOk()->assertJsonPath('data.bill.status', 'paid');
        $this->assertNotNull($order->refresh()->closed_at);
    }

    public function test_a_covered_bill_waiting_for_its_receipt_is_still_not_reversed(): void
    {
        $order = $this->posOrder([['Osh', '1.5', '120000'], ['Choy', '2', '10000']]);
        $bill = $this->bill($order)->json('data.bills.0.uuid');
        $this->fiscal->mode = 'pending';
        $this->pay($bill, [['tender' => 'cash', 'amount' => '130000']])->assertOk();
        $payment = Payment::where('order_id', $order->id)->sole();

        // The sale receipt may already be at the provider: the refund waits for it, as before
        $this->posAs($this->manager, 'POST', '/refunds', ['payment_uuid' => $payment->uuid, 'amount' => '130000', 'reason' => 'Mijoz ketdi', 'shift_uuid' => $this->shift->uuid])
            ->assertStatus(409)->assertJsonPath('data.reason', 'bill_not_fiscalized');
    }
}
