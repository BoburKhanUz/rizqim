<?php

namespace Tests\Feature\PosBilling;

use App\Domain\Fiscal\FiscalIssuer;
use App\Domain\Fiscal\FiscalLineBuilder;
use App\Domain\Fiscal\FiscalPaymentForm;
use App\Domain\Pos\Contracts\PosTender;
use App\Domain\Pos\Shifts\ShiftOwnerSummary;
use App\Domain\Pos\Shifts\ShiftReport;
use App\Domain\Pos\TerminalFlow\ShiftCardTotals;
use App\Domain\Pos\Tips\TipMode;
use App\Models\AuditLog;
use App\Models\CashMovement;
use App\Models\FiscalReceipt;
use App\Models\Order;
use App\Models\OrderBill;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\PosQrPayment;
use App\Models\PosShift;
use App\Models\PosTip;
use App\Models\StockMovement;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Feature\PosTips\PosTipsFixtures;
use Tests\TestCase;

/**
 * Review L (LH 3), owner's decision: "cash" was pressed, the guest paid by card. The payment is moved to the right type
 * while its shift is open; nothing of the sale is touched, every report of the shift follows, and the receipt that was
 * already registered is marked for the accountant.
 */
class PosPaymentTenderTest extends TestCase
{
    use PosTipsFixtures;
    use RefreshDatabase;

    private const CARD = ['card_type' => 'uzcard', 'transaction_id' => '402100000001', 'card_last4' => '4821'];

    private PosShift $shift;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpTips();
        $this->shift = $this->openShift('100000');
    }

    /**
     * @param  list<array<string, mixed>>  $tenders
     */
    private function sold(array $tenders = [['tender' => 'cash', 'amount' => '130000', 'tendered_amount' => '150000']]): Order
    {
        $order = $this->posOrder([['Osh', '1.5', '120000'], ['Choy', '2', '10000']], ['waiter_id' => $this->waiter->id]);
        $this->pay((string) $this->bill($order)->json('data.bills.0.uuid'), $tenders)->assertOk()->assertJsonPath('data.bill.status', 'paid');

        return $order->refresh();
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function change(Payment $payment, string $from, string $to, array $extra = [], ?string $key = null, bool $approved = true): TestResponse
    {
        return $this->pos('POST', "/payments/{$payment->uuid}/tender", $extra + ['from' => $from, 'to' => $to, 'reason' => 'Karta edi', 'approval_token' => $approved ? $this->approval('pos.refund') : null], null, $key);
    }

    /**
     * @return array<string, mixed>
     */
    private function x(): array
    {
        return app(ShiftReport::class)->build($this->shift->refresh());
    }

    /**
     * @param  array<string, mixed>  $x
     */
    private function tender(array $x, string $tender): string
    {
        return (string) Arr::first($x['by_tender'], fn (array $row) => $row['tender'] === $tender)['amount'];
    }

    public function test_cash_that_was_a_card_moves_in_every_report_of_the_shift_and_nothing_of_the_sale_changes(): void
    {
        $order = $this->sold();
        $payment = Payment::sole();
        $sale = fn () => [$order->fresh()->getAttributes(), OrderItem::orderBy('id')->get()->map->getAttributes()->all(), OrderBill::sole()->getAttributes(), StockMovement::count()];
        $before = $sale();
        $xBefore = $this->x();

        $this->change($payment, 'cash', 'card', self::CARD, approved: false)->assertForbidden()->assertJsonPath('data.reason', 'approval_required');
        $this->change($payment, 'cash', 'card')->assertUnprocessable()->assertJsonPath('data.reason', 'card_type_required');
        $key = (string) Str::uuid();
        $body = self::CARD + ['approval_token' => $this->approval('pos.refund')];
        $this->change($payment, 'cash', 'card', $body, $key, false)->assertOk()
            ->assertJsonPath('data.bill.payments.0.tender', 'card')
            ->assertJsonPath('data.bill.payments.0.card_type', 'uzcard')
            ->assertJsonPath('data.bill.payments.0.change_amount', null)
            ->assertJsonPath('data.bill.payments.0.registered_tender', 'cash');
        // The answer was lost: once more, nothing twice
        $this->change($payment, 'cash', 'card', $body, $key, false)->assertOk();

        $this->assertSame($before, $sale());
        $x = $this->x();
        $this->assertSame(['0.00', '130000.00'], [$this->tender($x, 'cash'), $this->tender($x, 'card')]);
        $this->assertSame([['card_type' => 'uzcard', 'count' => 1, 'amount' => '130000.00']], $x['cards']);
        $this->assertSame(['0.00', '100000.00'], [$x['cash']['sales'], $x['cash']['expected']]);
        $this->assertSame(['count' => 1, 'amount' => '130000.00'], $x['tender_changes']);
        $this->assertSame($xBefore['sales'], $x['sales']);
        $this->assertSame('130000.00', app(ShiftCardTotals::class)->of($this->shift)['total']->toString());
        $this->assertStringContainsString("To'lov turi o'zgartirilgan: 1 ta, 130 000 so'm", app(ShiftOwnerSummary::class)->text($this->shift, $x));

        $log = AuditLog::where('action', 'pos.payment_tender_changed')->sole();
        $told = (array) $log->payload_json;
        $this->assertSame([$this->cashier->id, ['tender' => 'cash'], ['tender' => 'card']], [(int) $log->user_id, (array) $log->before, (array) $log->after]);
        $this->assertSame(['130000.00', $this->manager->id, 'Karta edi'], [$told['amount'], $told['approved_by'], $told['reason']]);

        // The drawer holds the opening cash: Z without a difference, and the Z says the same
        $this->posAs($this->manager, 'POST', "/shifts/{$this->shift->uuid}/close", ['counted_breakdown' => ['50000' => 2]])->assertOk()->assertJsonPath('data.difference', '0.00');
        $this->assertSame('130000.00', $this->tender($this->shift->refresh()->summary, 'card'));
        // From now on nothing moves
        $this->shift = $this->openShift('0');
        $this->change($payment, 'card', 'cash')->assertConflict()->assertJsonPath('data.reason', 'tender_change_shift_closed');
    }

    public function test_one_part_of_a_mixed_payment_and_back_to_cash(): void
    {
        $this->sold([['tender' => 'cash', 'amount' => '30000'], ['tender' => 'card', 'amount' => '100000'] + self::CARD]);
        [$cash, $card] = Payment::orderBy('id')->get()->all();

        $this->change($card, 'card', 'cash')->assertOk();
        $x = $this->x();
        $this->assertSame(['130000.00', '0.00', '230000.00'], [$this->tender($x, 'cash'), $this->tender($x, 'card'), $x['cash']['expected']]);
        $this->assertNull($card->refresh()->getAttribute('transaction_id'));

        // A transfer (P2P) is a QR confirmed by hand
        $this->change($cash, 'cash', 'qr', ['reference' => 'P2P 4821'])->assertOk()->assertJsonPath('data.bill.payments.0.reference', 'P2P 4821');
        // And back to what the receipt says: no mark is left
        $this->change($card, 'cash', 'card', self::CARD)->assertOk()->assertJsonPath('data.bill.payments.1.registered_tender', null);
        $x = $this->x();
        $this->assertSame(['0.00', '100000.00', '30000.00', '100000.00'], [$this->tender($x, 'cash'), $this->tender($x, 'card'), $this->tender($x, 'qr'), $x['cash']['expected']]);
        $this->assertSame(0, CashMovement::where('type', 'sale')->count());
        $this->assertSame(['count' => 1, 'amount' => '30000.00'], $x['tender_changes']);
    }

    public function test_the_second_person_never_overwrites_the_first(): void
    {
        $this->sold();
        $payment = Payment::sole();
        $this->change($payment, 'cash', 'card', self::CARD)->assertOk();
        // The other till still shows cash
        $this->change($payment, 'cash', 'qr')->assertConflict()->assertJsonPath('data.reason', 'tender_already_changed')->assertJsonPath('data.tender', 'card');
        $this->change($payment, 'card', 'card', self::CARD)->assertUnprocessable()->assertJsonPath('data.reason', 'tender_same');
        $this->assertSame(PosTender::CARD->value, $payment->refresh()->provider);
        $this->assertCount(1, $payment->payload['tender_changes']);

        // A till next to it does not reach into this one's shift
        $till = $this->pairTerminal($this->owner, $this->branch);
        $token = $this->pinSession($till, $this->cashier);
        $this->openShift('0', $till['device']);
        $this->pos('POST', "/payments/{$payment->uuid}/tender", ['from' => 'card', 'to' => 'cash', 'reason' => 'Naqd edi'], $token)
            ->assertConflict()->assertJsonPath('data.reason', 'tender_change_other_till');
    }

    public function test_a_partly_refunded_payment_keeps_what_went_back_where_it_went(): void
    {
        $this->sold();
        $payment = Payment::sole();
        $refund = fn (string $amount) => $this->posAs($this->manager, 'POST', '/refunds', ['payment_uuid' => $payment->uuid, 'amount' => $amount, 'reason' => 'Taom sifatsiz', 'shift_uuid' => $this->shift->uuid])->assertCreated();
        $refund('30000');
        // 30 000 left the drawer in cash, whichever way the guest had paid
        $this->change($payment, 'cash', 'card', self::CARD)->assertOk();
        $x = $this->x();
        $this->assertSame(['130000.00', '30000.00', '70000.00'], [$this->tender($x, 'card'), $x['cash']['refunds'], $x['cash']['expected']]);

        // The next part goes back by card; its receipt is in the form the sale's was registered with
        $uuid = $refund('40000')->assertJsonPath('data.method', 'card')->json('data.uuid');
        $this->assertSame(FiscalPaymentForm::CASH, $this->fiscal->document("pos-refund:{$uuid}")->payments[0]->form);
        // A part went back through the terminal: the money did come by card
        $this->change($payment, 'card', 'cash')->assertConflict()->assertJsonPath('data.reason', 'payment_partly_refunded');
        $refund('60000');
        $this->change($payment, 'card', 'qr')->assertConflict()->assertJsonPath('data.reason', 'payment_refunded');
    }

    public function test_only_types_a_cashier_enters_by_hand(): void
    {
        $this->sold([['tender' => 'qr', 'amount' => '130000']]);
        $payment = Payment::sole();
        foreach (['account', 'prepayment', 'voucher', 'payme'] as $to) {
            $this->change($payment, 'qr', $to)->assertUnprocessable();
        }
        // Confirmed by the provider itself
        PosQrPayment::forceCreate($this->qrRow($payment));
        $this->change($payment, 'qr', 'cash')->assertUnprocessable()->assertJsonPath('data.reason', 'tender_change_provider');
        PosQrPayment::query()->toBase()->delete();
        $payment->forceFill(['provider' => 'account'])->save();
        $this->change($payment, 'account', 'cash')->assertUnprocessable()->assertJsonPath('data.reason', 'tender_change_unsupported');
        $this->assertSame('account', $payment->refresh()->provider);
        $this->assertSame(0, CashMovement::where('type', 'sale')->count());
    }

    public function test_a_tip_moves_with_its_payment_unless_the_drawer_paid_it_out(): void
    {
        $this->tipSettings(TipMode::PERSONAL);
        $this->sold([['tender' => 'cash', 'amount' => '130000', 'tendered_amount' => '140000', 'tip_amount' => '10000']]);
        $payment = Payment::sole();
        $this->assertSame('240000.00', $this->x()['cash']['expected']);
        $this->change($payment, 'cash', 'card', self::CARD)->assertOk();
        $this->assertSame('card', PosTip::sole()->method->value);
        // The terminal charged the bill and the tip together
        $this->assertSame(['100000.00', '140000.00'], [$this->x()['cash']['expected'], app(ShiftCardTotals::class)->of($this->shift)['total']->toString()]);

        $this->change($payment, 'card', 'cash')->assertOk();
        $this->posAs($this->manager, 'POST', "/shifts/{$this->shift->uuid}/cash-movements", ['type' => 'wage', 'category' => 'tips', 'amount' => '10000', 'employee_id' => $this->waiter->id])->assertCreated();
        $this->change($payment, 'cash', 'card', self::CARD)->assertConflict()->assertJsonPath('data.reason', 'tips_paid_out');
        $this->assertSame(['cash', 'cash'], [$payment->refresh()->provider, PosTip::sole()->method->value]);
    }

    public function test_the_registered_receipt_is_marked_for_the_accountant(): void
    {
        $this->app->forgetInstance(FiscalIssuer::class);
        $this->app->forgetInstance(FiscalLineBuilder::class);
        $this->product->forceFill(['mxik_code' => '10202001001000001'])->save();
        $this->store->forceFill(['tin' => '301234567', 'tax_regime' => 'vat', 'fiscal_settings' => ['enabled' => true, 'driver' => 'sandbox']])->save();
        foreach (['50000', '70000'] as $total) {
            $order = $this->posOrder([]);
            OrderItem::create(['order_id' => $order->id, 'product_variant_id' => $this->variant->id, 'product_name' => 'Osh', 'quantity' => '1', 'unit' => 'piece', 'unit_price' => $total, 'total_price' => $total]);
            $order->forceFill(['subtotal' => $total, 'total_price' => $total])->save();
            $this->pay((string) $this->bill($order->refresh())->json('data.bills.0.uuid'), [['tender' => 'cash', 'amount' => $total]])->assertOk()->assertJsonPath('data.bill.status', 'paid');
        }
        $payment = Payment::where('amount', '50000')->sole();
        $registered = FiscalReceipt::orderBy('id')->firstOrFail()->getAttributes();
        $this->change($payment, 'cash', 'card', self::CARD)->assertOk();

        $this->assertSame($registered, FiscalReceipt::orderBy('id')->firstOrFail()->getAttributes());
        $mark = [['payment_uuid' => $payment->uuid, 'registered' => 'cash', 'paid' => 'card', 'amount' => '50000.00']];
        $list = $this->owner('GET', '/owner/fiscal/receipts')->assertOk();
        $this->assertSame([[], $mark], array_column($list->json('data.data'), 'tender_marks'));
        $only = $this->owner('GET', '/owner/fiscal/receipts?tender_changed=1')->assertOk();
        $this->assertSame([$mark], array_column($only->json('data.data'), 'tender_marks'));
        $this->owner('GET', '/owner/fiscal/receipts/' . $registered['uuid'])->assertOk()->assertJsonPath('data.tender_marks', $mark);
    }

    /**
     * @return array<string, mixed>
     */
    private function qrRow(Payment $payment): array
    {
        return [
            'uuid' => (string) Str::uuid(), 'store_id' => $payment->store_id, 'branch_id' => $this->branch->id, 'order_id' => $payment->order_id,
            'bill_id' => $payment->bill_id, 'shift_id' => $payment->shift_id, 'payment_id' => $payment->id, 'provider' => 'click', 'amount' => $payment->amount,
            'bill_uuid' => OrderBill::whereKey($payment->bill_id)->value('uuid'), 'driver' => 'sandbox', 'status' => 'paid', 'checkout_payload' => 'x', 'expires_at' => now(),
        ];
    }
}
