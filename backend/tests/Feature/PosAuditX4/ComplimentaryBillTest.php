<?php

namespace Tests\Feature\PosAuditX4;

use App\Domain\Pos\Billing\BillStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\OrderBill;
use App\Models\Payment;
use App\Models\PosShift;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\PosBilling\PosBillingFixtures;
use Tests\TestCase;

/**
 * Audit au3 M2: an order with a 100% discount (the owner's guest) could not be closed: no payment of 0 is taken, a
 * sale receipt of 0 is invalid, and the order closes only on paid bills. Now its zero bill is settled by the cashier
 * with no tender: no payment, NO fiscal receipt (a zero sale receipt is not a valid fiscal document), the bill is
 * paid, the order closes and the shift's X/Z shows it as a discount (`discounts.complimentary`).
 */
class ComplimentaryBillTest extends TestCase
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
     * @return array{0: Order, 1: string}  an order discounted 100% and its zero bill
     */
    private function freeOrder(): array
    {
        $order = $this->posOrder([['Osh', '1.5', '120000'], ['Choy', '2', '10000']]);
        $this->pos('POST', "/orders/{$order->uuid}/discount", ['version' => $order->version, 'kind' => 'percent', 'value' => '100', 'reason' => 'Ega mehmoni', 'approval_token' => $this->approval('orders.discount')])->assertOk();
        $this->assertSame('0.00', $order->refresh()->total_price);
        $bill = $this->bill($order)->assertCreated()->assertJsonPath('data.bills.0.total', '0.00')->json('data.bills.0.uuid');

        return [$order, $bill];
    }

    public function test_a_zero_bill_is_settled_without_a_payment_or_a_receipt_and_the_order_closes(): void
    {
        [$order, $bill] = $this->freeOrder();
        $receipts = count($this->fiscal->documents);

        $this->pay($bill, [])->assertOk()
            ->assertJsonPath('data.bill.status', 'paid')
            ->assertJsonPath('data.bill.fiscal.status', 'not_required')
            ->assertJsonPath('data.bill.fiscal.receipt_uuid', null);

        // No money, no receipt
        $this->assertSame(0, Payment::where('order_id', $order->id)->count());
        $this->assertCount($receipts, $this->fiscal->documents);
        $stored = OrderBill::where('uuid', $bill)->firstOrFail();
        $this->assertSame(BillStatus::PAID, $stored->status);
        $this->assertSame((int) $this->shift->id, (int) $stored->shift_id);
        $this->assertNotNull($stored->paid_at);

        // The order is closed
        $order->refresh();
        $this->assertNotNull($order->closed_at);
        $this->assertSame(OrderStatus::DELIVERED, $order->status);
        $this->assertSame(PaymentStatus::PAID, $order->payment_status);
        $this->assertDatabaseHas('audit_logs', ['action' => 'pos.bill_complimentary', 'user_id' => $this->cashier->id, 'model_id' => $order->id]);

        // Asked again (another key): the order is closed, as after any payment
        $this->pay($bill, [])->assertStatus(409)->assertJsonPath('data.reason', 'order_closed');

        // X: one bill, nothing received, 130 000 of discount, shown as complimentary
        $x = $this->pos('GET', "/shifts/{$this->shift->uuid}/x-report")->assertOk()->json('data.report');
        $this->assertSame(1, $x['sales']['bills']);
        $this->assertSame('0.00', $x['sales']['received']);
        $this->assertSame('130000.00', $x['sales']['subtotal']);
        $this->assertSame('130000.00', $x['sales']['discount']);
        $this->assertSame(1, $x['discounts']['count']);
        $this->assertSame('130000.00', $x['discounts']['amount']);
        $this->assertSame(['count' => 1, 'amount' => '130000.00'], $x['discounts']['complimentary']);
        $this->assertSame('100000.00', $x['cash']['expected']);

        // Z: nothing pending holds it up, the discount is on it
        $z = $this->pos('POST', "/shifts/{$this->shift->uuid}/close", ['counted_breakdown' => ['100000' => 1]])->assertOk()->json('data.summary');
        $this->assertSame(['count' => 1, 'amount' => '130000.00'], $z['discounts']['complimentary']);
        $this->assertSame(['bills' => [], 'refunds' => []], $z['pending_receipts']);
    }

    public function test_a_bill_with_something_to_pay_still_needs_a_tender_and_a_zero_bill_takes_none(): void
    {
        $order = $this->posOrder([['Osh', '1.5', '120000'], ['Choy', '2', '10000']]);
        $bill = $this->bill($order)->json('data.bills.0.uuid');
        $this->pay($bill, [])->assertStatus(422)->assertJsonPath('data.reason', 'tenders_required');
        $this->assertSame(BillStatus::OPEN, OrderBill::where('uuid', $bill)->firstOrFail()->status);

        [, $free] = $this->freeOrder();
        $this->pay($free, [['tender' => 'cash', 'amount' => '1000']])->assertStatus(422)->assertJsonPath('data.reason', 'nothing_to_pay');
    }

    public function test_a_zero_bill_nobody_settled_is_not_closed_by_a_receipt_retry(): void
    {
        [$order, $bill] = $this->freeOrder();

        $this->pos('POST', "/bills/{$bill}/fiscal-retry")->assertOk()->assertJsonPath('data.bill.status', 'open');
        $this->assertNull($order->refresh()->closed_at);
    }
}
