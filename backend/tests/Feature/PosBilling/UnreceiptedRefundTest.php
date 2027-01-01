<?php

namespace Tests\Feature\PosBilling;

use App\Domain\Fiscal\FiscalIssuer;
use App\Domain\Fiscal\FiscalLineBuilder;
use App\Domain\Fiscal\FiscalReceiptStatus;
use App\Domain\Fiscal\FiscalService;
use App\Domain\Pos\Billing\BillStatus;
use App\Domain\Pos\Billing\MissingReceipts;
use App\Domain\Pos\Costing\Reports\ProfitReport;
use App\Domain\Pos\Reports\AccountingExport;
use App\Domain\Pos\Reports\DayReport;
use App\Domain\Pos\Reports\HourlySales;
use App\Domain\Pos\Shifts\ShiftOwnerSummary;
use App\Domain\Pos\StaffPay\StaffPayMetrics;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\FiscalReceipt;
use App\Models\Order;
use App\Models\OrderBill;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\PosQrPayment;
use App\Models\PosRefund;
use App\Models\PosShift;
use App\Support\Money;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Fiscal\RefusedReceiptFixtures;
use Tests\Feature\Fiscal\ScriptedGateway;
use Tests\Feature\PosQr\PosQrFixtures;
use Tests\TestCase;

/**
 * Money given back from a sale whose receipt was refused or never answered (config('fiscal.refused_ways_out')), on the real
 * FiscalService and a provider that answers what the test says: the money goes back at once whatever the provider says,
 * and nothing is registered that should not be, nor twice.
 */
class UnreceiptedRefundTest extends TestCase
{
    use PosQrFixtures;
    use RefreshDatabase;

    private const ELSEWHERE = "Sotuv cheki boshqa kassada chiqarilgan: qaytarish chekini ham o'sha kassada chiqaring va shu yerda qo'lda belgilang.";

    private ScriptedGateway $gateway;

    private PosShift $shift;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-14 07:00:00');
        config(['fiscal.refused_ways_out' => true]);
        $this->setUpQr();
        $this->app->forgetInstance(FiscalIssuer::class);
        $this->app->forgetInstance(FiscalLineBuilder::class);
        // ScriptedGateway lives in the file of the trait
        trait_exists(RefusedReceiptFixtures::class);
        $this->gateway = new ScriptedGateway();
        $this->app->instance('scripted-gateway', $this->gateway);
        config(['fiscal.drivers.scripted' => 'scripted-gateway']);
        $this->product->forceFill(['mxik_code' => '10202001001000001'])->save();
        $this->store->forceFill(['tin' => '301234567', 'tax_regime' => 'vat', 'fiscal_settings' => ['enabled' => true, 'driver' => 'scripted']])->save();
        $this->shift = $this->openShift('0');
    }

    /** @param  array<string, mixed>  $attributes */
    private function menuOrder(array $attributes = []): Order
    {
        $order = $this->posOrder([], $attributes);
        OrderItem::create(['order_id' => $order->id, 'product_variant_id' => $this->variant->id, 'product_name' => 'Osh', 'quantity' => '2', 'unit' => 'piece', 'unit_price' => '50000', 'total_price' => '100000']);
        $order->forceFill(['subtotal' => '100000', 'total_price' => '100000'])->save();

        return $order->refresh();
    }

    /**
     * A bill of 100 000 all paid whose receipt was refused (or ended as $answer says).
     *
     * @param  list<array<string, mixed>>  $tenders
     * @param  array<string, mixed>  $attributes
     */
    private function sale(?Closure $answer = null, array $tenders = [['tender' => 'cash', 'amount' => '100000']], array $attributes = []): OrderBill
    {
        $uuid = (string) $this->bill($this->menuOrder($attributes))->assertCreated()->json('data.bills.0.uuid');
        $this->gateway->answers[] = $answer ?? ScriptedGateway::refuse('MXIK topilmadi');
        $this->pay($uuid, $tenders)->assertOk()->assertJsonPath('data.bill.status', 'open');

        return OrderBill::where('uuid', $uuid)->firstOrFail();
    }

    private function giveBack(OrderBill $bill, string $amount = '100000', int $nth = 0): TestResponse
    {
        $payment = Payment::where('bill_id', $bill->id)->orderBy('id')->skip($nth)->firstOrFail();

        return $this->pos('POST', '/refunds', ['payment_uuid' => $payment->uuid, 'amount' => $amount, 'reason' => 'Mijoz qaytardi', 'approval_token' => $this->approval('pos.refund')]);
    }

    private function cancel(OrderBill $bill): TestResponse
    {
        $order = $this->orderOf($bill);

        return $this->posAs($this->manager, 'POST', "/orders/{$order->uuid}/cancel", ['version' => $order->version, 'reason' => 'Mijoz ketdi']);
    }

    private function orderOf(OrderBill $bill): Order
    {
        return Order::findOrFail($bill->order_id);
    }

    private function saleReceipt(OrderBill $bill): FiscalReceipt
    {
        return FiscalReceipt::where('subject_type', 'order_bill')->where('subject_id', $bill->id)->sole();
    }

    private function sends(): int
    {
        return count(array_filter($this->gateway->asked, fn (string $asked) => $asked !== 'status'));
    }

    private function closeShift(): TestResponse
    {
        return $this->pos('POST', "/shifts/{$this->shift->uuid}/close", ['counted_breakdown' => [], 'accept_unreceipted' => true]);
    }

    private function retryAll(): void
    {
        $this->travel(4)->hours();
        app(FiscalService::class)->sweep();
        app(MissingReceipts::class)->sweep();
    }

    /** @return array<string, array{array<string, mixed>, string}> */
    public static function tenders(): array
    {
        return [
            'cash' => [['tender' => 'cash'], 'cash'],
            'card' => [['tender' => 'card', 'card_type' => 'humo', 'transaction_id' => 'RRN1'], 'card'],
            'qr by hand' => [['tender' => 'qr'], 'qr'],
        ];
    }

    /** @param  array<string, mixed>  $tender */
    #[DataProvider('tenders')]
    public function test_a_refused_sale_given_back_whole_sends_nothing_to_the_tax(array $tender, string $method): void
    {
        $bill = $this->sale(tenders: [$tender + ['amount' => '100000']]);
        $sends = $this->sends();

        $this->giveBack($bill)->assertCreated()
            ->assertJsonPath('message', 'Pul qaytarildi. Sotuv cheki chiqmagan edi, soliqqa hech narsa yuborilmaydi.')
            ->assertJsonPath('data.method', $method)
            ->assertJsonPath('data.fiscal.status', 'withdrawn')
            ->assertJsonPath('data.fiscal.receipt_uuid', null);

        $this->assertSame(FiscalReceiptStatus::WITHDRAWN, $this->saleReceipt($bill)->status);
        $this->assertSame([BillStatus::VOID, 'withdrawn'], [$bill->refresh()->status, $bill->getAttribute('fiscal_status')]);
        $order = $this->orderOf($bill);
        $this->assertSame([PaymentStatus::PENDING, OrderStatus::ACCEPTED, null], [$order->payment_status, $order->status, $order->closed_at]);

        // A retry, the sweeps and the shift's close send nothing, and nothing holds the shift
        $this->pos('POST', "/bills/{$bill->uuid}/fiscal-retry");
        $this->retryAll();
        $x = $this->pos('GET', "/shifts/{$this->shift->uuid}/x-report")->assertOk()->json('data.report');
        $this->assertSame(['count' => 1, 'amount' => '100000.00'], $x['refunded_without_receipt']);
        $this->assertSame(['sales' => ['count' => 0, 'amount' => '0.00'], 'refunds' => ['count' => 0, 'amount' => '0.00']], $x['unreceipted']);
        $this->assertSame(['received' => '100000.00', 'refunded' => '100000.00', 'net' => '0.00'], array_intersect_key($x['sales'], array_flip(['received', 'refunded', 'net'])));
        $this->cancel($bill)->assertOk();
        $z = $this->pos('POST', "/shifts/{$this->shift->uuid}/close", ['counted_breakdown' => []])->assertOk()->json('data.summary');
        $this->assertSame(['count' => 1, 'amount' => '100000.00'], $z['refunded_without_receipt']);
        $this->assertStringContainsString("Chek chiqmasdan qaytarilgan: 1 ta, 100 000 so'm", app(ShiftOwnerSummary::class)->text($this->shift->refresh(), (array) $this->shift->summary));
        $this->assertSame($sends, $this->sends());
        $this->assertSame(1, FiscalReceipt::count());
    }

    public function test_the_order_is_billed_and_paid_anew_after_it(): void
    {
        $bill = $this->sale(attributes: ['waiter_id' => $this->waiter->id, 'business_date' => '2026-12-14']);
        $sales = fn () => (app(StaffPayMetrics::class)->collect($this->branch, '2026-12-14', '2026-12-14')['days'][$this->waiter->id]['2026-12-14']['sales'] ?? Money::zero())->toString();
        $this->assertSame('100000.00', $sales());
        $this->giveBack($bill)->assertCreated();
        $this->assertSame('0.00', $sales(), 'neither the sale nor less than nothing');

        $again = (string) $this->bill($this->orderOf($bill))->assertCreated()->json('data.bills.0.uuid');
        $this->pay($again, [['tender' => 'card', 'amount' => '100000', 'card_type' => 'humo', 'transaction_id' => 'RRN2']])->assertOk()->assertJsonPath('data.bill.status', 'paid');
        $this->assertSame('100000.00', $sales());
        $this->assertSame([1, 1], [FiscalReceipt::where('status', 'issued')->count(), FiscalReceipt::where('status', 'withdrawn')->count()]);
    }

    public function test_a_part_goes_back_and_its_receipt_follows_the_sales(): void
    {
        $bill = $this->sale();

        $this->giveBack($bill, '30000')->assertCreated()
            ->assertJsonPath('message', "Pul qaytarildi. Qaytarish cheki sotuv chekidan keyin o'zi yuboriladi.")
            ->assertJsonPath('data.fiscal.status', 'waiting_sale');
        $this->assertSame(1, FiscalReceipt::count());
        $this->pos('GET', "/orders/{$this->orderOf($bill)->uuid}/bills")->assertOk()
            ->assertJsonPath('data.bills.0.paid_amount', '100000.00')
            ->assertJsonPath('data.bills.0.due_amount', '0.00');
        $this->pay((string) $bill->uuid, [['tender' => 'cash', 'amount' => '30000']])->assertStatus(409)->assertJsonPath('data.reason', 'bill_awaiting_fiscal');

        $this->pos('POST', "/bills/{$bill->uuid}/fiscal-retry")->assertOk()->assertJsonPath('data.bill.status', 'paid');

        $this->assertSame([FiscalReceiptStatus::ISSUED, '100000.00'], [$this->saleReceipt($bill)->status, $this->saleReceipt($bill)->total]);
        $back = FiscalReceipt::where('type', 'refund')->sole();
        $this->assertSame([FiscalReceiptStatus::ISSUED, '30000.00', (int) $this->saleReceipt($bill)->id], [$back->status, $back->total, (int) $back->original_receipt_id]);
        $this->assertSame('issued', PosRefund::sole()->fiscal_status);
        $this->assertSame(PaymentStatus::PAID, $this->orderOf($bill)->payment_status);
    }

    public function test_two_payments_go_back_one_by_one_until_the_sale_is_over(): void
    {
        $bill = $this->sale(tenders: [['tender' => 'cash', 'amount' => '40000'], ['tender' => 'card', 'amount' => '60000', 'card_type' => 'humo', 'transaction_id' => 'RRN1']]);

        $this->giveBack($bill, '40000')->assertCreated()->assertJsonPath('data.fiscal.status', 'waiting_sale');
        $this->assertSame(BillStatus::OPEN, $bill->refresh()->status);
        $this->pay((string) $bill->uuid, [['tender' => 'cash', 'amount' => '40000']])->assertStatus(409)->assertJsonPath('data.reason', 'bill_awaiting_fiscal');
        // Not a reversal of an unpaid bill: a part of the second payment may go back too
        $this->giveBack($bill, '10000', 1)->assertCreated()->assertJsonPath('data.fiscal.status', 'waiting_sale');
        $this->giveBack($bill, '50000', 1)->assertCreated()->assertJsonPath('data.fiscal.status', 'withdrawn');

        $this->assertSame(['withdrawn', 'withdrawn', 'withdrawn'], PosRefund::orderBy('id')->pluck('fiscal_status')->all());
        $this->assertSame(BillStatus::VOID, $bill->refresh()->status);
        $this->assertSame(['count' => 1, 'amount' => '100000.00'], $this->pos('GET', "/shifts/{$this->shift->uuid}/x-report")->json('data.report.refunded_without_receipt'));
        $this->cancel($bill)->assertOk();
    }

    public function test_the_first_payment_back_leaves_the_sale_with_all_its_payments(): void
    {
        $bill = $this->sale(tenders: [['tender' => 'cash', 'amount' => '40000'], ['tender' => 'card', 'amount' => '60000', 'card_type' => 'humo', 'transaction_id' => 'RRN1']]);
        $this->giveBack($bill, '40000')->assertCreated();
        $this->closeShift()->assertOk()->assertJsonPath('data.summary.refunds.amount', '40000.00');

        $this->assertSame(BillStatus::PAID, $bill->refresh()->status, 'the close asked for the sale again');
        $this->assertSame(['40000.00', '60000.00'], array_column($this->saleReceipt($bill)->payments, 'amount'));
        $this->assertSame([FiscalReceiptStatus::ISSUED, '40000.00'], [($back = FiscalReceipt::where('type', 'refund')->sole())->status, $back->total]);
    }

    /** @return array<string, array{array{tender: string, account_uuid?: string}}> */
    public static function ledgers(): array
    {
        return ['nasiya' => [['tender' => 'account', 'account_uuid' => '7b0fcb6e-3ab5-4c1b-9f6a-0d4d3a1b2c3d']], 'advance' => [['tender' => 'prepayment']]];
    }

    /** @param  array{tender: string, account_uuid?: string}  $tender */
    #[DataProvider('ledgers')]
    public function test_a_debt_and_an_advance_go_back_where_they_came_from(array $tender): void
    {
        $order = $this->menuOrder();
        $this->advances->deposits[(int) $order->id] = '60000';
        $bill = (string) $this->bill($order)->json('data.bills.0.uuid');
        $this->gateway->answers[] = ScriptedGateway::refuse();
        $this->pay($bill, [$tender + ['amount' => '60000'], ['tender' => 'cash', 'amount' => '40000']], ['approval_token' => $this->approval('customer_accounts.manage')])->assertOk();
        $bill = OrderBill::where('uuid', $bill)->firstOrFail();

        $this->giveBack($bill, '60000')->assertCreated()->assertJsonPath('data.fiscal.status', 'waiting_sale');
        $this->assertSame(0, PosRefund::where('method', 'cash')->count());
        $back = $tender['tender'] === 'account' ? $this->accounts->reversals : array_values(array_filter($this->advances->applied, fn (array $row) => $row['amount'] === '-60000.00'));
        $this->assertCount(1, $back);
        $this->giveBack($bill, '40000', 1)->assertCreated()->assertJsonPath('data.fiscal.status', 'withdrawn');
        $this->assertSame(BillStatus::VOID, $bill->refresh()->status);
    }

    public function test_one_part_of_a_split_bill_leaves_the_other(): void
    {
        $order = $this->menuOrder();
        [$first, $second] = array_column($this->bill($order, 'equal', ['parts' => 2])->assertCreated()->json('data.bills'), 'uuid');
        $this->pay($first, [['tender' => 'cash', 'amount' => '50000']])->assertOk()->assertJsonPath('data.bill.status', 'paid');
        $this->gateway->answers[] = ScriptedGateway::refuse();
        $this->pay($second, [['tender' => 'cash', 'amount' => '50000']])->assertOk()->assertJsonPath('data.bill.status', 'open');
        $second = OrderBill::where('uuid', $second)->firstOrFail();

        $this->giveBack($second, '50000')->assertCreated()->assertJsonPath('data.fiscal.status', 'withdrawn');

        $this->assertSame(['paid', 'void'], OrderBill::where('order_id', $order->id)->orderBy('id')->pluck('status')->map->value->all());
        $this->assertNull($order->refresh()->closed_at);
        // The other part's money is still there
        $this->cancel($second)->assertStatus(409)->assertJsonPath('data.reason', 'has_payments');
        $again = (string) $this->bill($order)->assertCreated()->json('data.bills.0.uuid');
        $this->assertNotSame($second->uuid, $again);
    }

    public function test_a_lost_answer_is_never_withdrawn_on_doubt(): void
    {
        $bill = $this->sale(ScriptedGateway::silent());
        $this->gateway->status = fn () => throw \App\Domain\Fiscal\Gateways\FiscalGatewayException::unavailable('Javob kelmadi');

        $this->giveBack($bill)->assertCreated()->assertJsonPath('data.fiscal.status', 'waiting_sale');
        $this->assertSame(FiscalReceiptStatus::PENDING, $this->saleReceipt($bill)->status);
        $this->assertSame(BillStatus::VOID, $bill->refresh()->status);

        // Found later: the sale is registered, so its refund is too
        $this->gateway->status = fn () => ScriptedGateway::registered();
        $sends = $this->sends();
        $this->retryAll();
        $this->assertSame(FiscalReceiptStatus::ISSUED, $this->saleReceipt($bill)->status);
        $this->assertSame([$sends + 1, 'issued'], [$this->sends(), PosRefund::sole()->fiscal_status], 'the refund alone was sent');
        $this->cancel($bill)->assertOk();
    }

    public function test_a_lost_answer_that_was_no_registration_is_withdrawn_by_the_next_attempt(): void
    {
        $bill = $this->sale(ScriptedGateway::silent());
        $this->gateway->status = fn () => throw \App\Domain\Fiscal\Gateways\FiscalGatewayException::unavailable('Javob kelmadi');
        $this->giveBack($bill)->assertCreated();
        $sends = $this->sends();

        $this->gateway->status = null;
        app(FiscalService::class)->retryNow($this->saleReceipt($bill));

        $this->assertSame([FiscalReceiptStatus::WITHDRAWN, false], [$this->saleReceipt($bill)->status, $this->saleReceipt($bill)->mayBeRegistered()]);
        $this->assertSame(['withdrawn', 'withdrawn', $sends], [PosRefund::sole()->fiscal_status, $bill->refresh()->getAttribute('fiscal_status'), $this->sends()]);
    }

    /** A provider that takes receipts and cannot be asked whether it holds one. */
    private function muteProvider(): void
    {
        $mute = new class($this->gateway) implements \App\Domain\Fiscal\Gateways\FiscalGateway {
            public function __construct(private readonly ScriptedGateway $inner) {}

            public function register(FiscalReceipt $receipt, \App\Domain\Fiscal\FiscalDocument $document, \App\Models\Store $store): \App\Domain\Fiscal\Gateways\FiscalProviderResponse
            {
                return $this->inner->register($receipt, $document, $store);
            }

            public function status(FiscalReceipt $receipt, \App\Models\Store $store): ?\App\Domain\Fiscal\Gateways\FiscalProviderResponse
            {
                return null;
            }

            public function hasLegalForce(\App\Models\Store $store): bool
            {
                return true;
            }
        };
        $this->app->instance('mute-gateway', $mute);
        config(['fiscal.drivers.mute' => 'mute-gateway']);
        $this->store->forceFill(['fiscal_settings' => ['enabled' => true, 'driver' => 'mute']])->save();
    }

    public function test_a_provider_that_cannot_be_asked_gets_both_receipts_after_a_lost_answer(): void
    {
        $this->muteProvider();
        $bill = $this->sale(ScriptedGateway::silent());
        $this->giveBack($bill)->assertCreated()->assertJsonPath('data.fiscal.status', 'waiting_sale');

        $this->retryAll();

        $this->assertSame(['issued', 'issued'], FiscalReceipt::orderBy('id')->pluck('status')->map->value->all());
        $this->assertSame('issued', PosRefund::sole()->fiscal_status);

        // A clean refusal needs no word: nothing was left without an answer
        $clean = $this->sale();
        $this->giveBack($clean)->assertCreated()->assertJsonPath('data.fiscal.status', 'withdrawn');
    }

    public function test_the_provider_confirms_while_the_money_goes_back(): void
    {
        $bill = $this->sale(ScriptedGateway::silent());
        // The question before the withdrawal finds it registered after all
        $this->gateway->status = fn () => ScriptedGateway::registered();

        $this->giveBack($bill)->assertCreated()->assertJsonPath('message', 'Pul qaytarildi.')->assertJsonPath('data.fiscal.status', 'issued');

        $this->assertSame(['issued', 'issued'], FiscalReceipt::orderBy('id')->pluck('status')->map->value->all());
        $this->assertSame('issued', $bill->refresh()->getAttribute('fiscal_status'));
        $this->assertSame(0, app(MissingReceipts::class)->sweep());
    }

    public function test_a_sale_being_sent_at_this_moment_is_not_withdrawn_under_it(): void
    {
        $bill = $this->sale();
        $receipt = $this->saleReceipt($bill);
        $answer = null;
        // The till's retry has it at the provider when the money goes back; then it is refused again
        $this->gateway->answers[] = function () use ($bill, &$answer) {
            $answer = $this->giveBack($bill)->assertCreated()->json('data.fiscal.status');

            return (ScriptedGateway::refuse())();
        };
        app(FiscalService::class)->retryNow($receipt);

        $this->assertSame('waiting_sale', $answer);
        $this->assertSame([FiscalReceiptStatus::WITHDRAWN, 'withdrawn'], [$receipt->refresh()->status, PosRefund::sole()->fiscal_status]);
    }

    public function test_a_sale_registered_at_this_moment_gets_its_refund(): void
    {
        $bill = $this->sale();
        $this->gateway->answers[] = function () use ($bill) {
            $this->giveBack($bill)->assertCreated();

            return ScriptedGateway::registered();
        };
        app(FiscalService::class)->retryNow($this->saleReceipt($bill));

        $this->assertSame(['issued', 'issued'], FiscalReceipt::orderBy('id')->pluck('status')->map->value->all());
        $this->assertSame('issued', PosRefund::sole()->fiscal_status);
    }

    public function test_a_registered_sale_whose_bill_was_left_behind_is_paid_first(): void
    {
        $bill = $this->sale();
        FiscalReceipt::whereKey($this->saleReceipt($bill)->id)->update(['status' => 'issued', 'issued_at' => now()]);

        $this->giveBack($bill)->assertCreated()->assertJsonPath('data.fiscal.status', 'issued');

        $this->assertSame([BillStatus::PAID, PaymentStatus::REFUNDED], [$bill->refresh()->status, $this->orderOf($bill)->payment_status]);
    }

    public function test_a_bill_our_own_check_refused_has_no_receipt_to_withdraw(): void
    {
        $bill = $this->refusedByUs();
        $this->assertSame(0, FiscalReceipt::count());

        $this->giveBack($bill, '30000')->assertCreated()->assertJsonPath('data.fiscal.status', 'waiting_sale');
        $this->giveBack($bill, '70000')->assertCreated()->assertJsonPath('data.fiscal.status', 'withdrawn');

        $this->retryAll();
        $this->assertSame(0, FiscalReceipt::count());
        $this->cancel($bill)->assertOk();
    }

    public function test_a_bill_without_a_receipt_is_sold_for_all_its_payments_after_a_part_went_back(): void
    {
        $bill = $this->refusedByUs([['tender' => 'cash', 'amount' => '40000'], ['tender' => 'card', 'amount' => '60000', 'card_type' => 'humo', 'transaction_id' => 'RRN1']]);
        $this->giveBack($bill, '40000')->assertCreated();

        $this->retryAll();

        $this->assertSame(['40000.00', '60000.00'], array_column($this->saleReceipt($bill)->payments, 'amount'));
        $this->assertSame([BillStatus::PAID, 'issued'], [$bill->refresh()->status, PosRefund::sole()->fiscal_status]);
    }

    /**
     * A bill our own check refused a receipt before the provider was asked: it has no row at all. Asked again, it is taken.
     *
     * @param  list<array<string, mixed>>  $tenders
     */
    private function refusedByUs(array $tenders = [['tender' => 'cash', 'amount' => '100000']]): OrderBill
    {
        $refusing = new FakeFiscalIssuer();
        $refusing->mode = 'throw';
        $this->app->instance(FiscalIssuer::class, $refusing);
        $bill = $this->sale(tenders: $tenders);
        $this->app->forgetInstance(FiscalIssuer::class);
        $this->gateway->answers = [];

        return $bill;
    }

    public function test_a_sale_of_a_closed_shift_stays_its_sale(): void
    {
        $bill = $this->sale(attributes: ['waiter_id' => $this->waiter->id, 'business_date' => '2026-12-14']);
        $this->gateway->answers[] = ScriptedGateway::refuse();
        $this->closeShift()->assertOk();
        $z = $this->shift->refresh()->summary;
        $was = $this->books('2026-12-14');
        $this->assertSame(1, $was['day']['bills']);

        $this->travelTo('2026-12-15 07:00:00');
        $this->cashierToken = $this->pinSession($this->till, $this->cashier);
        $today = $this->openShift('500000');
        // Before the money is back and after it
        $this->pos('GET', "/orders/{$this->orderOf($bill)->uuid}/bills")->assertOk()->assertJsonPath('data.order.cancel_after_refund', false);
        $this->cancel($bill)->assertStatus(409)->assertJsonPath('data.reason', 'sale_shift_closed');
        $this->giveBack($bill)->assertCreated()->assertJsonPath('data.fiscal.status', 'withdrawn');

        $order = $this->orderOf($bill);
        $this->assertSame([OrderStatus::DELIVERED, PaymentStatus::REFUNDED, BillStatus::PAID], [$order->status, $order->payment_status, $bill->refresh()->status]);
        $this->assertNotNull($order->closed_at);
        $this->cancel($bill)->assertStatus(409)->assertJsonPath('data.reason', 'sale_shift_closed');
        $this->assertSame($was, $this->books('2026-12-14'));
        $this->assertSame($z, $this->shift->refresh()->summary);
        $x = $this->pos('GET', "/shifts/{$today->uuid}/x-report")->assertOk()->json('data.report');
        $this->assertSame([0, '100000.00', 1], [$x['sales']['bills'], $x['sales']['refunded'], $x['refunded_without_receipt']['count']]);
        $this->assertSame(FiscalReceiptStatus::WITHDRAWN, $this->saleReceipt($bill)->status);
    }

    /** @return array<string, mixed> */
    private function books(string $day): array
    {
        return [
            'day' => app(DayReport::class)->build($this->store->refresh(), [$this->branch], $day, true)['sales'],
            'hourly' => app(HourlySales::class)->build($this->store, null, $day, $day)['totals']['bills'],
            'export' => app(AccountingExport::class)->build($this->store, null, $day, $day)['sales']['totals'],
            'pay' => (int) (app(StaffPayMetrics::class)->collect($this->branch, $day, $day)['days'][$this->waiter->id][$day]['bills'] ?? 0),
        ];
    }

    public function test_the_same_refund_again_is_one_refund(): void
    {
        $bill = $this->sale();
        $this->giveBack($bill, '60000')->assertCreated();
        // The second of two tills finds only what is left
        $this->giveBack($bill, '60000')->assertStatus(422)->assertJsonPath('data.reason', 'refund_exceeds_payment')->assertJsonPath('data.left', '40000.00');
        $this->assertSame(1, PosRefund::count());
    }

    public function test_the_refund_of_a_sale_marked_by_hand_is_not_sent(): void
    {
        $bill = $this->sale();
        $this->posAs($this->manager, 'POST', "/bills/{$bill->uuid}/fiscal-manual", ['terminal' => 'kassa-7', 'number' => '123', 'issued_at' => now()->toIso8601String(), 'amount' => '100000', 'reason' => "Internet yo'q edi"])->assertOk()
            ->assertJsonPath('data.bill.fiscal.receipt.provider', 'manual');
        $asked = $this->gateway->asked;

        $this->giveBack($bill, '30000')->assertCreated()->assertJsonPath('data.fiscal.status', 'failed')->assertJsonPath('data.fiscal.error', self::ELSEWHERE)
            ->assertJsonPath('data.fiscal.receipt.failure_kind', 'internal')->assertJsonPath('data.fiscal.receipt.may_be_registered', false);

        $this->retryAll();
        $this->pos('POST', "/shifts/{$this->shift->uuid}/close", ['counted_breakdown' => []])->assertOk()
            ->assertJsonPath('data.summary.manual_receipts', ['count' => 1, 'amount' => '100000.00'])
            ->assertJsonPath('data.summary.unreceipted.refunds', ['count' => 1, 'amount' => '30000.00']);
        $this->assertStringContainsString("Cheki boshqa kassada chiqarilgan (qo'lda belgilangan): 1 ta, 100 000 so'm", app(ShiftOwnerSummary::class)->text($this->shift->refresh(), (array) $this->shift->summary));
        $this->assertSame($asked, $this->gateway->asked, 'our provider was not asked at all');
    }

    public function test_a_mark_by_hand_takes_the_refund_given_before_it_along(): void
    {
        $bill = $this->sale();
        $this->giveBack($bill, '30000')->assertCreated();
        $this->posAs($this->manager, 'POST', "/bills/{$bill->uuid}/fiscal-manual", ['terminal' => 'kassa-7', 'number' => '123', 'issued_at' => now()->toIso8601String(), 'amount' => '100000', 'reason' => "Internet yo'q edi"])->assertOk()->assertJsonPath('data.bill.status', 'paid');

        $refund = PosRefund::sole();
        $this->assertSame('failed', $refund->fiscal_status);
        $this->assertStringContainsString('boshqa kassada', (string) $refund->fiscal_error);
    }

    /** @param  array<string, mixed>  $data */
    private function markAsOwner(FiscalReceipt $receipt, string $number, string $amount, array $data = []): TestResponse
    {
        $this->app['auth']->forgetGuards();
        $this->flushHeaders();

        return $this->actingAs($this->owner, 'sanctum')->postJson("/api/v1/owner/fiscal/receipts/{$receipt->uuid}/manual",
            $data + ['terminal' => 'kassa-7', 'number' => $number, 'issued_at' => now()->toIso8601String(), 'amount' => $amount, 'reason' => "Boshqa kassada urildi"], ['Idempotency-Key' => (string) Str::uuid()]);
    }

    /** @return array<string, array{bool}> */
    public static function markers(): array
    {
        return ['at the till' => [true], 'in the panel' => [false]];
    }

    #[DataProvider('markers')]
    public function test_a_sale_given_back_whole_that_nobody_can_answer_for_is_marked_by_hand(bool $till): void
    {
        $this->muteProvider();
        $bill = $this->sale(ScriptedGateway::silent());
        $this->giveBack($bill)->assertCreated()->assertJsonPath('data.fiscal.status', 'waiting_sale');
        // The provider refuses now, but nobody knows what became of the first send
        $this->gateway->answers = [ScriptedGateway::refuse(), ScriptedGateway::refuse()];
        app(FiscalService::class)->retryNow($this->saleReceipt($bill));
        $this->assertSame([FiscalReceiptStatus::FAILED, true], [$this->saleReceipt($bill)->status, $this->saleReceipt($bill)->mayBeRegistered()]);
        $this->assertSame([BillStatus::VOID, 'waiting_sale'], [$bill->refresh()->status, PosRefund::sole()->fiscal_status]);

        $path = "/orders/{$this->orderOf($bill)->uuid}/bills?all=1";
        $this->pos('GET', $path)->assertOk()->assertJsonPath('data.bills.0.ways_out', ['mark' => true, 'refund' => false]);
        $x = fn () => $this->pos('GET', "/shifts/{$this->shift->uuid}/x-report")->assertOk()->json('data.report');
        $was = $x();
        $mark = fn (array $data = []) => $till
            ? $this->posAs($this->manager, 'POST', "/bills/{$bill->uuid}/fiscal-manual", $data + ['terminal' => 'kassa-7', 'number' => '123', 'issued_at' => now()->toIso8601String(), 'amount' => '100000', 'reason' => "Boshqa kassada urildi"])
            : $this->markAsOwner($this->saleReceipt($bill), '123', '100000', $data);

        $mark()->assertStatus(409)->assertJsonPath('data.reason', 'may_be_registered');
        $mark(['confirm_may_be_registered' => true])->assertOk();

        $this->assertSame([FiscalReceiptStatus::ISSUED, true], [$this->saleReceipt($bill)->status, $this->saleReceipt($bill)->markedByHand()]);
        $this->assertSame([BillStatus::VOID, 'issued', null], [$bill->refresh()->status, $bill->getAttribute('fiscal_status'), $bill->paid_at]);
        $this->assertSame([PaymentStatus::PENDING, null], [$this->orderOf($bill)->payment_status, $this->orderOf($bill)->closed_at]);
        $refund = PosRefund::sole();
        $this->assertSame(['failed', self::ELSEWHERE], [$refund->fiscal_status, $refund->fiscal_error]);
        $this->pos('GET', $path)->assertOk()->assertJsonMissingPath('data.bills.0.ways_out');
        // The money and the sales of the shift are what they were
        $now = $x();
        foreach (['sales', 'by_tender', 'refunds', 'cash', 'manual_receipts', 'refunded_without_receipt'] as $part) {
            $this->assertSame($was[$part], $now[$part], $part);
        }

        // And the refund's own receipt, made there too
        $sends = $this->sends();
        $this->retryAll();
        $this->assertSame($sends, $this->sends());
        $this->markAsOwner(FiscalReceipt::where('type', 'refund')->sole(), '124', '100000')->assertOk();
        $this->assertSame('issued', $refund->refresh()->fiscal_status);
        $this->assertSame(['count' => 0, 'amount' => '0.00'], $x()['unreceipted']['refunds']);
        $this->cancel($bill)->assertOk();
    }

    public function test_a_void_bill_that_waits_for_nothing_is_not_marked(): void
    {
        $mark = fn (OrderBill $bill) => $this->posAs($this->manager, 'POST', "/bills/{$bill->uuid}/fiscal-manual", ['terminal' => 'kassa-7', 'number' => '123', 'issued_at' => now()->toIso8601String(), 'amount' => '100000', 'reason' => "Boshqa kassada urildi"]);
        $withdrawn = $this->sale();
        $this->giveBack($withdrawn)->assertCreated();
        $mark($withdrawn)->assertStatus(409)->assertJsonPath('data.reason', 'receipt_withdrawn');

        $bill = $this->sale();
        OrderBill::whereKey($bill->id)->update(['status' => BillStatus::VOID->value]);
        $mark($bill)->assertStatus(409)->assertJsonPath('data.reason', 'bill_void');
        $this->pos('GET', "/orders/{$this->orderOf($bill)->uuid}/bills?all=1")->assertOk()->assertJsonMissingPath('data.bills.0.ways_out');
    }

    public function test_the_refund_of_a_marked_sale_without_an_mxik_can_be_marked_too(): void
    {
        $bill = $this->refusedByUs();
        $this->product->forceFill(['mxik_code' => null])->save();
        $this->posAs($this->manager, 'POST', "/bills/{$bill->uuid}/fiscal-manual", ['terminal' => 'kassa-7', 'number' => '123', 'issued_at' => now()->toIso8601String(), 'amount' => '100000', 'reason' => "MXIK yo'q"])->assertOk();
        $this->assertSame('', $this->saleReceipt($bill)->lines[0]['mxik_code'] ?? '');

        $this->giveBack($bill, '30000')->assertCreated()->assertJsonPath('data.fiscal.status', 'failed')->assertJsonPath('data.fiscal.error', self::ELSEWHERE)
            ->assertJsonPath('data.fiscal.receipt.failure_kind', 'internal')->assertJsonPath('data.fiscal.receipt.may_be_registered', false);

        $back = FiscalReceipt::where('type', 'refund')->sole();
        $this->assertSame([FiscalReceiptStatus::FAILED, '30000.00', (int) $this->saleReceipt($bill)->id, 'Osh'], [$back->status, $back->total, (int) $back->original_receipt_id, $back->lines[0]['name']]);
        $this->retryAll();
        $this->assertSame([], $this->gateway->asked);
        $this->markAsOwner($back, '124', '30000')->assertOk();
        $this->assertSame('issued', PosRefund::sole()->fiscal_status);
    }

    /** @return array{0: string, 1: string, 2: string} revenue, refunds, taken again */
    private function profit(string $from = '2026-12-14', string $to = '2026-12-14'): array
    {
        $report = app(ProfitReport::class)->build($this->store->refresh(), null, $from, $to);

        return [$report['totals']['revenue'], $report['refunds']['amount'], $report['refunds']['taken_again']];
    }

    public function test_the_profit_report_counts_a_sale_and_its_refunds_together(): void
    {
        $bill = $this->sale();
        $this->assertSame(['100000.00', '0.00', '0.00'], $this->profit(), 'sold, as the X says');
        $this->giveBack($bill, '30000')->assertCreated();
        $this->assertSame(['100000.00', '30000.00', '0.00'], $this->profit());
        $this->giveBack($bill, '70000')->assertCreated()->assertJsonPath('data.fiscal.status', 'withdrawn');
        $this->assertSame(['0.00', '0.00', '0.00'], $this->profit(), 'neither the sale nor its refunds');

        $again = (string) $this->bill($this->orderOf($bill))->assertCreated()->json('data.bills.0.uuid');
        $this->pay($again, [['tender' => 'cash', 'amount' => '100000']])->assertOk()->assertJsonPath('data.bill.status', 'paid');
        $this->assertSame(['100000.00', '0.00', '0.00'], $this->profit());

        config(['fiscal.refused_ways_out' => false]);
        $this->sale();
        $this->assertSame(['100000.00', '0.00', '0.00'], $this->profit(), 'off: a bill counts once its receipt is here');
    }

    public function test_a_pickup_of_a_closed_day_paid_again_without_a_receipt_is_no_second_sale(): void
    {
        [$order, $bill] = $this->pickup();
        $this->pos('POST', "/bills/{$bill->uuid}/fiscal-retry")->assertOk()->assertJsonPath('data.bill.status', 'paid');
        $this->closeShift()->assertOk();
        $this->travelTo('2026-12-15 07:00:00');
        $this->cashierToken = $this->pinSession($this->till, $this->cashier);
        $this->shift = $this->openShift('500000');
        $this->giveBack($bill)->assertCreated();
        $again = (string) $this->bill($order->refresh())->assertCreated()->json('data.bills.0.uuid');
        $this->gateway->answers[] = ScriptedGateway::refuse();
        $this->pay($again, [['tender' => 'cash', 'amount' => '100000']])->assertOk()->assertJsonPath('data.bill.status', 'open');

        $day = fn () => app(DayReport::class)->build($this->store->refresh(), [$this->branch], '2026-12-15', true)['top_products'];
        foreach (['waiting', 'issued'] as $receipt) {
            $this->assertSame(['100000.00', '0.00', '0.00'], $this->profit(), $receipt);
            // Its money went back and came again on this day
            $this->assertSame(['0.00', '0.00', '0.00'], $this->profit('2026-12-15', '2026-12-15'), $receipt);
            $this->assertSame([], $day(), $receipt);
            $this->pos('POST', "/bills/{$again}/fiscal-retry")->assertOk()->assertJsonPath('data.bill.status', 'paid');
        }
    }

    public function test_the_till_is_told_what_can_be_done(): void
    {
        $bill = $this->sale();
        $path = "/orders/{$this->orderOf($bill)->uuid}/bills";
        $this->pos('GET', $path)->assertOk()->assertJsonPath('data.bills.0.ways_out', ['mark' => true, 'refund' => true]);
        $this->giveBack($bill, '30000')->assertCreated();
        $this->pos('GET', $path)->assertOk()->assertJsonPath('data.bills.0.ways_out', ['mark' => true, 'refund' => true]);
        $this->pos('POST', "/bills/{$bill->uuid}/fiscal-retry")->assertOk()->assertJsonMissingPath('data.bill.ways_out');

        config(['fiscal.refused_ways_out' => false]);
        $other = $this->sale();
        $data = $this->pos('GET', "/orders/{$this->orderOf($other)->uuid}/bills")->assertOk()->assertJsonMissingPath('data.bills.0.ways_out');
        $data->assertJsonMissingPath('data.bills.0.fiscal.receipt.provider');
        $x = $this->pos('GET', "/shifts/{$this->shift->uuid}/x-report")->assertOk()->json('data.report');
        $this->assertSame([], array_intersect_key($x, array_flip(['manual_receipts', 'refunded_without_receipt', 'unreceipted'])));
        $this->giveBack($other)->assertStatus(409)->assertJsonPath('data.reason', 'bill_not_fiscalized');
    }

    public function test_an_accountant_who_wants_both_receipts_gets_both(): void
    {
        config(['fiscal.full_refund_without_receipts' => false]);
        $bill = $this->sale();
        $this->giveBack($bill)->assertCreated()->assertJsonPath('data.fiscal.status', 'waiting_sale');
        $this->assertSame(BillStatus::OPEN, $bill->refresh()->status);

        $this->pos('POST', "/bills/{$bill->uuid}/fiscal-retry")->assertOk()->assertJsonPath('data.bill.status', 'paid')->assertJsonPath('data.order.payment_status', 'refunded');
        $this->assertSame(['issued', 'issued'], FiscalReceipt::orderBy('id')->pluck('status')->map->value->all());
        $this->cancel($bill)->assertOk();
    }

    public function test_the_type_of_a_payment_is_put_right_while_the_receipt_is_awaited(): void
    {
        $bill = $this->sale();
        $payment = Payment::where('bill_id', $bill->id)->sole();
        $this->posAs($this->manager, 'POST', "/payments/{$payment->uuid}/tender", ['from' => 'cash', 'to' => 'card', 'card_type' => 'humo', 'transaction_id' => 'RRN9', 'reason' => 'Karta bilan', 'shift_uuid' => $this->shift->uuid])->assertOk();

        $this->giveBack($bill, '30000')->assertCreated()->assertJsonPath('data.method', 'card');
        $this->pos('POST', "/bills/{$bill->uuid}/fiscal-retry")->assertOk();
        // Both say what was written at the sale
        $this->assertSame([['cash'], ['cash']], FiscalReceipt::orderBy('id')->get()->map(fn (FiscalReceipt $receipt) => array_column($receipt->payments, 'form'))->all());
    }

    public function test_an_online_pickup_is_to_be_paid_again(): void
    {
        [$order, $bill] = $this->pickup();
        $this->giveBack($bill)->assertCreated()->assertJsonPath('data.fiscal.status', 'withdrawn');

        $this->assertSame([OrderStatus::READY, PaymentStatus::PENDING, null], [$order->refresh()->status, $order->payment_status, $order->closed_at]);
        $again = (string) $this->bill($order)->assertCreated()->json('data.bills.0.uuid');
        $this->pay($again, [['tender' => 'cash', 'amount' => '100000']])->assertOk()->assertJsonPath('data.bill.status', 'paid');
    }

    public function test_an_online_pickup_handed_over_or_cancelled_is_refunded(): void
    {
        foreach ([OrderStatus::DELIVERED, OrderStatus::CANCELED] as $status) {
            [$order, $bill] = $this->pickup();
            app(\App\Services\Order\OrderStatusService::class)->transition($order, $status, $this->manager, $status === OrderStatus::CANCELED ? ['cancel_reason' => 'other'] : []);
            $this->giveBack($bill)->assertCreated()->assertJsonPath('data.fiscal.status', 'withdrawn');
            $this->assertSame([$status, PaymentStatus::REFUNDED, BillStatus::PAID], [$order->refresh()->status, $order->payment_status, $bill->refresh()->status]);
        }
    }

    /** @return array{0: Order, 1: OrderBill} */
    private function pickup(): array
    {
        $order = $this->menuOrder(['channel' => 'telegram', 'order_type' => 'pickup', 'payment_status' => 'pending']);
        $order->forceFill(['status' => OrderStatus::READY])->save();
        $uuid = (string) $this->bill($order)->assertCreated()->json('data.bills.0.uuid');
        $this->gateway->answers[] = ScriptedGateway::refuse();
        $this->pay($uuid, [['tender' => 'cash', 'amount' => '100000']])->assertOk()->assertJsonPath('data.bill.status', 'open');

        return [$order->refresh(), OrderBill::where('uuid', $uuid)->firstOrFail()];
    }

    /** @param  array<string, mixed>|Closure  $fake */
    private function fakeHttp(array|Closure $fake): void
    {
        Http::swap(new Factory(app('events')));
        Http::fake($fake);
    }

    private function qrPaid(string $bill, string $amount): PosQrPayment
    {
        $qr = $this->qrModel($this->qr($bill, 'click', ['amount' => $amount])->assertCreated()->json('data.qr.uuid'));
        $this->click(0, $qr)->assertJsonPath('error', 0);
        $this->click(1, $qr)->assertJsonPath('error', 0);

        return $qr->refresh();
    }

    public function test_a_provider_qr_goes_back_through_its_provider(): void
    {
        $uuid = (string) $this->bill($this->menuOrder())->json('data.bills.0.uuid');
        $this->gateway->answers[] = ScriptedGateway::refuse();
        $this->qrPaid($uuid, '100000');
        $bill = OrderBill::where('uuid', $uuid)->firstOrFail();
        $this->fakeHttp(['api.click.uz/*' => Http::response(['error_code' => 0, 'payment_id' => 7700001])]);

        $this->giveBack($bill)->assertCreated()->assertJsonPath('data.method', 'qr')->assertJsonPath('data.fiscal.status', 'withdrawn');
        $this->assertSame(BillStatus::VOID, $bill->refresh()->status);
    }

    /**
     * Half by QR whose refund the provider left without an answer, the other half in cash, the receipt refused, and then
     * the QR money turns out to be back: a refund of a part of the sale, whichever way the sale gets its receipt.
     */
    #[DataProvider('roads')]
    public function test_a_qr_refund_confirmed_after_the_bill_was_covered_is_a_part_given_back(string $road): void
    {
        $uuid = (string) $this->bill($this->menuOrder())->json('data.bills.0.uuid');
        $this->qrPaid($uuid, '50000');
        $bill = OrderBill::where('uuid', $uuid)->firstOrFail();
        $this->fakeHttp(fn () => throw new ConnectionException('cURL error 28: Operation timed out'));
        $this->giveBack($bill, '50000')->assertStatus(409)->assertJsonPath('data.reason', 'qr_refund_unknown');
        $this->gateway->answers[] = ScriptedGateway::refuse();
        $this->pay($uuid, [['tender' => 'cash', 'amount' => '50000']])->assertOk()->assertJsonPath('data.bill.fiscal.status', 'failed');

        $this->travel(2)->minutes();
        $this->fakeHttp(['api.click.uz/*/payment/status/*' => Http::response(['error_code' => 0, 'payment_id' => 7700001, 'payment_status' => -99])]);
        $this->artisan('pos:expire-qr-payments')->assertSuccessful();
        $this->assertSame(['50000.00', 'waiting_sale'], [PosRefund::sole()->amount, PosRefund::sole()->fiscal_status]);

        if ($road === 'retry') {
            $this->pos('POST', "/bills/{$uuid}/fiscal-retry")->assertOk()->assertJsonPath('data.bill.status', 'paid');
            $this->assertSame([['sale', '100000.00', 'issued'], ['refund', '50000.00', 'issued']], FiscalReceipt::orderBy('id')->get()->map(fn (FiscalReceipt $receipt) => [$receipt->type->value, $receipt->total, $receipt->status->value])->all());
            $this->assertSame('issued', PosRefund::sole()->fiscal_status);
        } else {
            $this->posAs($this->manager, 'POST', "/bills/{$uuid}/fiscal-manual", ['terminal' => 'kassa-7', 'number' => '123', 'issued_at' => now()->toIso8601String(), 'amount' => '100000', 'reason' => "Internet yo'q edi"])->assertOk()->assertJsonPath('data.bill.status', 'paid');
            $this->assertSame('failed', PosRefund::sole()->fiscal_status, 'its receipt is made where the sale was receipted');
        }
        $x = $this->pos('GET', "/shifts/{$this->shift->uuid}/x-report")->assertOk()->json('data.report');
        $this->assertSame(['100000.00', '50000.00', '50000.00', '50000.00'], [$x['sales']['received'], $x['sales']['refunded'], $x['sales']['net'], $x['cash']['expected']]);
    }

    /** @return array<string, array{string}> */
    public static function roads(): array
    {
        return ['the till\'s retry' => ['retry'], 'a mark by hand' => ['mark']];
    }
}
