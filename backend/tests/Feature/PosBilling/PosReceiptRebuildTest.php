<?php

namespace Tests\Feature\PosBilling;

use App\Domain\Fiscal\FiscalFailureKind;
use App\Domain\Fiscal\FiscalIssuer;
use App\Domain\Fiscal\FiscalLineBuilder;
use App\Domain\Fiscal\FiscalReceiptStatus;
use App\Domain\Fiscal\FiscalService;
use App\Domain\Fiscal\Gateways\FiscalGatewayException;
use App\Domain\Pos\Billing\ReceiptRebuild;
use App\Domain\Pos\Tips\TipMode;
use App\Enums\OrderStatus;
use App\Enums\PlatformRole;
use App\Models\AuditLog;
use App\Models\FiscalReceipt;
use App\Models\FiscalReceiptRevision;
use App\Models\Order;
use App\Models\OrderBill;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\PosRefund;
use App\Models\PosShift;
use App\Models\Product;
use App\Models\ProductVariant;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use RuntimeException;
use Tests\Feature\AdminFixtures;
use Tests\Feature\Fiscal\RefusedReceiptFixtures;
use Tests\Feature\Fiscal\ScriptedGateway;
use Tests\Feature\PosTips\PosTipsFixtures;
use Tests\TestCase;

/**
 * "Tuzatib qayta yuborish" from the till, the panel and the shift's close (config('fiscal.refused_ways_out')): the
 * receipt goes again with the menu's fiscal data of today, and what was sold, for how much and how it was paid stays as
 * it was written at the sale. The provider answers what the test says (ScriptedGateway); it refuses the wrong code.
 */
class PosReceiptRebuildTest extends TestCase
{
    use AdminFixtures;
    use PosTipsFixtures;
    use RefreshDatabase;

    private const WRONG = '10202001001000001';

    private const RIGHT = '10202001001000009';

    private const TEA = '10202001005000001';

    private ScriptedGateway $gateway;

    private ProductVariant $tea;

    protected function setUp(): void
    {
        parent::setUp();
        // The gateway's class lives in this trait's file
        $this->assertTrue(trait_exists(RefusedReceiptFixtures::class));
        config(['fiscal.refused_ways_out' => true, 'fiscal.drivers.scripted' => 'scripted-gateway']);
        $this->gateway = new ScriptedGateway();
        $this->app->instance('scripted-gateway', $this->gateway);

        $this->setUpTips();
        $this->app->forgetInstance(FiscalIssuer::class);
        $this->app->forgetInstance(FiscalLineBuilder::class);
        $this->product->forceFill(['mxik_code' => self::WRONG, 'package_code' => '111'])->save();
        $tea = $this->product->replicate(['uuid'])->forceFill(['name' => 'Choy', 'slug' => 'choy-1', 'mxik_code' => self::TEA, 'package_code' => null]);
        $tea->save();
        $this->tea = ProductVariant::create(['product_id' => $tea->id, 'name' => 'Oddiy', 'price' => 5000, 'stock' => 10, 'is_active' => true, 'uuid' => (string) Str::uuid()]);
        $this->store->forceFill(['tin' => '301234567', 'tax_regime' => 'vat', 'fiscal_settings' => [
            'enabled' => true,
            'driver' => 'scripted',
            'charges' => ['service_charge' => ['mxik' => '10202002001000001'], 'room_fee' => ['mxik' => '10202002001000002']],
        ]])->save();
        $this->openShift('100000');
    }

    /** Osh 2 × 100 000 and Choy 3 × 5 000 less a discount of 15 000, service 20 000, room 50 000: 270 000 */
    private function order(): Order
    {
        $order = $this->posOrder([], ['discount' => '15000', 'service_charge_amount' => '20000', 'room_fee_amount' => '50000', 'waiter_id' => $this->waiter->id]);
        foreach ([[$this->variant, 'Osh', '2', '100000', '200000'], [$this->tea, 'Choy', '3', '5000', '15000']] as [$variant, $name, $quantity, $price, $total]) {
            OrderItem::create(['order_id' => $order->id, 'product_variant_id' => $variant->id, 'product_name' => $name, 'quantity' => $quantity, 'unit' => 'piece', 'unit_price' => $price, 'total_price' => $total]);
        }
        $order->forceFill(['subtotal' => '215000', 'total_price' => '270000'])->save();

        return $order->refresh();
    }

    /**
     * @param  list<array<string, mixed>>  $tenders
     */
    private function refusedSale(array $tenders = [['tender' => 'cash', 'amount' => '270000']], ?Closure $answer = null): FiscalReceipt
    {
        $bill = (string) $this->bill($this->order())->assertCreated()->json('data.bills.0.uuid');
        $this->gateway->answers[] = $answer ?? ScriptedGateway::refuse('1-qator: MXIK noto\'g\'ri');
        $this->pay($bill, $tenders)->assertOk();

        return $this->receiptOfBill($bill);
    }

    private function registeredSale(): FiscalReceipt
    {
        $sale = $this->refusedSale(answer: fn () => ScriptedGateway::registered());
        $this->assertSame(FiscalReceiptStatus::ISSUED, $sale->status);

        return $sale;
    }

    private function receiptOfBill(string $bill): FiscalReceipt
    {
        return FiscalReceipt::where('subject_type', 'order_bill')->where('subject_id', OrderBill::where('uuid', $bill)->value('id'))->sole();
    }

    private function billOf(FiscalReceipt $receipt): OrderBill
    {
        return OrderBill::findOrFail($receipt->subject_id);
    }

    private function retryAtTill(FiscalReceipt $receipt): TestResponse
    {
        return $this->pos('POST', "/bills/{$this->billOf($receipt)->uuid}/fiscal-retry");
    }

    /** @param  array<string, mixed>  $data */
    private function retryInPanel(FiscalReceipt $receipt, array $data = []): TestResponse
    {
        return $this->owner('POST', "/owner/fiscal/receipts/{$receipt->uuid}/retry", $data);
    }

    private function preview(FiscalReceipt $receipt): TestResponse
    {
        return $this->owner('GET', "/owner/fiscal/receipts/{$receipt->uuid}/rebuild-preview");
    }

    private function correctTheMenu(): void
    {
        $this->product->forceFill(['mxik_code' => self::RIGHT, 'package_code' => '222'])->save();
    }

    /** @return list<string> */
    private function registered(): array
    {
        return array_values(array_filter($this->gateway->asked, fn (string $asked) => $asked !== 'status'));
    }

    /**
     * What never changes on a line.
     *
     * @return list<array<string, mixed>>
     */
    private function sold(FiscalReceipt $receipt): array
    {
        return array_map(fn (array $line) => array_intersect_key($line, array_flip(['name', 'quantity', 'unit_price', 'amount'])), $receipt->lines);
    }

    private function refund(Payment $payment, string $amount): PosRefund
    {
        $this->posAs($this->manager, 'POST', '/refunds', ['payment_uuid' => $payment->uuid, 'amount' => $amount, 'reason' => 'Mijoz qaytardi', 'shift_uuid' => PosShift::value('uuid')])->assertCreated();

        return PosRefund::latest('id')->firstOrFail();
    }

    public function test_the_till_sends_the_corrected_code_and_the_sale_stays_what_it_was(): void
    {
        $this->tipSettings(TipMode::PERSONAL);
        $receipt = $this->refusedSale([
            ['tender' => 'card', 'amount' => '120000', 'card_type' => 'uzcard', 'transaction_id' => 'RRN7', 'card_last4' => '4821'],
            ['tender' => 'cash', 'amount' => '150000', 'tendered_amount' => '170000', 'tip_amount' => '10000'],
        ]);
        $this->assertSame([FiscalReceiptStatus::FAILED, FiscalFailureKind::REFUSED, false], [$receipt->status, $receipt->failure_kind, $receipt->may_be_registered]);
        $this->correctTheMenu();

        $this->retryAtTill($receipt)->assertOk()
            ->assertJsonPath('data.bill.status', 'paid')
            ->assertJsonPath('data.bill.fiscal.status', 'issued')
            ->assertJsonPath('data.bill.fiscal.error', null)
            ->assertJsonPath('data.order.status', 'delivered');

        $now = $receipt->fresh();
        $this->assertSame([$receipt->uuid, $receipt->idempotency_key, '270000.00', $receipt->payments, 1], [$now->uuid, $now->idempotency_key, $now->total, $now->payments, $now->revision]);
        $this->assertSame(['120000.00', '150000.00'], array_column($now->payments, 'amount'), 'the tip is on no receipt');
        $this->assertSame($this->sold($receipt), $this->sold($now));
        $this->assertSame([[self::RIGHT, '222'], [self::TEA, null], ['10202002001000002', null], ['10202002001000001', null]], array_map(fn (array $line) => [$line['mxik_code'], $line['package_code']], $now->lines));
        $this->assertSame(['register:' . self::WRONG, 'register:' . self::RIGHT], $this->registered());
        $this->assertSame([1, 1], [FiscalReceipt::count(), FiscalReceiptRevision::count()]);

        $audit = AuditLog::where('action', 'fiscal.receipt_rebuilt')->sole();
        $this->assertSame([$this->cashier->id, 0, 1], [$audit->user_id, $audit->before['revision'], $audit->after['revision']]);
        $this->assertSame((int) $this->cashier->id, FiscalReceiptRevision::sole()->replaced_by_user);
    }

    public function test_off_the_same_lines_go_again(): void
    {
        config(['fiscal.refused_ways_out' => false]);
        $receipt = $this->refusedSale();
        $this->correctTheMenu();

        $this->gateway->answers[] = ScriptedGateway::refuse();
        $this->retryInPanel($receipt, ['accept_regime_change' => 'nimadir'])->assertOk()->assertJsonPath('data.status', 'failed');
        $this->store->forceFill(['tax_regime' => 'turnover'])->save();
        $this->retryAtTill($receipt)->assertOk()->assertJsonPath('data.bill.status', 'paid');

        $this->assertSame(array_fill(0, 3, 'register:' . self::WRONG), $this->registered());
        $this->assertSame([0, 0], [FiscalReceiptRevision::count(), AuditLog::where('action', 'fiscal.receipt_rebuilt')->count()]);
    }

    public function test_the_panel_shows_old_and_new_and_sends_the_new(): void
    {
        $receipt = $this->refusedSale();
        $this->product->forceFill(['mxik_code' => self::RIGHT, 'vat_rate' => '0'])->save();
        $asked = $this->gateway->asked;

        $preview = $this->preview($receipt)->assertOk()->json('data');
        $this->assertSame([true, null, null, ['stored' => 'vat', 'current' => 'vat'], '270000.00'], [$preview['can_rebuild'], $preview['blocked_reason'], $preview['blocked_message'], $preview['tax_regime'], $preview['total']]);
        $this->assertSame([self::WRONG, self::RIGHT], [$preview['old_lines'][0]['mxik_code'], $preview['new_lines'][0]['mxik_code']]);
        $this->assertSame([(int) $this->product->id, (int) $this->tea->product_id, null, null], array_column($preview['new_lines'], 'product_id'));
        $this->assertSame(['12', '0'], [$preview['old_lines'][0]['vat_rate'], $preview['new_lines'][0]['vat_rate']]);
        $this->assertSame($receipt->vat_total, $preview['vat_total']['old']);
        $this->assertSame($this->sumOf(array_column($preview['new_lines'], 'vat_amount')), $preview['vat_total']['new']);
        $this->assertSame($receipt->uuid, $preview['receipt']['uuid']);
        // Nothing was asked, sent or written
        $this->assertSame([$asked, FiscalReceiptStatus::FAILED, 0], [$this->gateway->asked, $receipt->fresh()->status, $receipt->fresh()->revision]);

        $this->owner('POST', "/owner/fiscal/receipts/{$receipt->uuid}/retry", [], $this->manager)->assertForbidden();
        $answer = $this->retryInPanel($receipt)->assertOk()->assertJsonPath('message', "Chek ro'yxatdan o'tdi.")->json('data');
        $this->assertSame(['issued', self::RIGHT, $preview['vat_total']['new']], [$answer['status'], $answer['lines'][0]['mxik_code'], $answer['vat_total']]);
        $this->assertSame(self::WRONG, $answer['revisions'][0]['lines'][0]['mxik_code']);
        // What the panel did reaches the bill and the order
        $this->assertSame(['paid', OrderStatus::DELIVERED], [$this->billOf($receipt)->status->value, Order::sole()->status]);

        $this->preview($receipt)->assertOk()->assertJsonPath('data.can_rebuild', false)->assertJsonPath('data.blocked_reason', 'already_issued')->assertJsonPath('data.new_lines', null);
    }

    public function test_a_part_reversed_while_the_bill_was_open_stays_out_of_the_receipt(): void
    {
        $bill = (string) $this->bill($this->order())->json('data.bills.0.uuid');
        $this->pay($bill, [['tender' => 'cash', 'amount' => '100000']])->assertOk();
        $this->pay($bill, [['tender' => 'card', 'amount' => '70000', 'card_type' => 'humo', 'transaction_id' => 'RRN1']])->assertOk();
        $this->assertSame('not_required', $this->refund(Payment::where('amount', '70000')->sole(), '70000')->fiscal_status);
        $this->gateway->answers[] = ScriptedGateway::refuse();
        $this->pay($bill, [['tender' => 'cash', 'amount' => '170000']])->assertOk()->assertJsonPath('data.bill.fiscal.status', 'failed');

        $receipt = $this->receiptOfBill($bill);
        $this->correctTheMenu();
        $this->retryAtTill($receipt)->assertOk()->assertJsonPath('data.bill.status', 'paid');

        $now = $receipt->fresh();
        $this->assertSame([['cash', '100000.00'], ['cash', '170000.00']], array_map(fn (array $payment) => [$payment['form'], $payment['amount']], $now->payments));
        $this->assertSame(['270000.00', self::RIGHT, 1], [$now->total, $now->lines[0]['mxik_code'], FiscalReceipt::count()]);
        $this->assertSame('not_required', PosRefund::sole()->fiscal_status);
    }

    public function test_each_bill_of_a_split_order_keeps_its_share(): void
    {
        $bills = $this->bill($this->order(), 'equal', ['parts' => 4])->assertCreated()->json('data.bills');
        foreach ($bills as $bill) {
            $this->gateway->answers[] = ScriptedGateway::refuse();
            $this->pay($bill['uuid'], [['tender' => 'cash', 'amount' => $bill['total']]])->assertOk()->assertJsonPath('data.bill.fiscal.status', 'failed');
        }
        $this->correctTheMenu();

        foreach ($bills as $i => $bill) {
            $before = $this->receiptOfBill($bill['uuid']);
            $this->retryAtTill($before)->assertOk()->assertJsonPath('data.bill.status', 'paid')->assertJsonPath('data.order.status', $i === 3 ? 'delivered' : 'accepted');
            $after = $before->fresh();
            $this->assertSame([$this->sold($before), $bill['total'], self::RIGHT], [$this->sold($after), $after->total, $after->lines[0]['mxik_code']]);
        }
        $this->assertSame('270000.00', $this->sumOf(FiscalReceipt::pluck('total')));
    }

    public function test_an_advance_and_a_nasiya_part_stay_marked(): void
    {
        $order = $this->order();
        $this->advances->deposits[(int) $order->id] = '60000';
        $bill = (string) $this->bill($order)->json('data.bills.0.uuid');
        $this->gateway->answers[] = ScriptedGateway::refuse();
        $account = '00000000-0000-4000-8000-0000000000a1';
        $this->pay($bill, [
            ['tender' => 'prepayment', 'amount' => '60000'],
            ['tender' => 'account', 'amount' => '110000', 'account_uuid' => $account],
            ['tender' => 'cash', 'amount' => '100000'],
        ], ['approval_token' => $this->approval('customer_accounts.manage')])->assertOk()->assertJsonPath('data.bill.fiscal.status', 'failed');
        $receipt = $this->receiptOfBill($bill);
        $this->correctTheMenu();

        $this->retryInPanel($receipt)->assertOk()->assertJsonPath('data.status', 'issued');
        $now = $receipt->fresh();
        $this->assertSame($receipt->payments, $now->payments);
        $this->assertSame([[true, false], [false, true], [false, false]], array_map(fn (array $payment) => [$payment['prepayment'], $payment['credit']], $now->payments));
        // Nothing was charged or offset a second time
        $this->assertSame([1, 1], [count($this->accounts->charges), count($this->advances->applied)]);
    }

    /**
     * The tax is that of the day of the sale: today's codes under the receipt's own regime, on every road; the regime of
     * today only when a person asks for it.
     */
    public function test_a_tax_regime_changed_since_the_sale_does_not_change_the_receipts(): void
    {
        $receipt = $this->refusedSale();
        $this->correctTheMenu();
        foreach (['vat_simplified', 'turnover'] as $regime) {
            $this->store->forceFill(['tax_regime' => $regime])->save();
            $preview = $this->preview($receipt)->assertOk()->assertJsonPath('data.can_rebuild', true)->assertJsonPath('data.tax_regime', ['stored' => 'vat', 'current' => $regime])->json('data');
            $this->assertSame(self::RIGHT, $preview['new_lines'][0]['mxik_code']);
            $this->assertSame([array_column($receipt->lines, 'vat_rate'), array_column($receipt->lines, 'no_vat')], [array_column($preview['new_lines'], 'vat_rate'), array_column($preview['new_lines'], 'no_vat')]);
            $this->assertSame(['old' => $receipt->vat_total, 'new' => $receipt->vat_total], $preview['vat_total']);
            $this->assertNotSame($receipt->vat_total, $preview['current_regime_vat_total']);
        }
        $this->assertSame('0.00', $preview['current_regime_vat_total']);

        $this->retryAtTill($receipt)->assertOk()->assertJsonPath('data.bill.status', 'paid');
        $now = $receipt->fresh();
        $this->assertSame([self::RIGHT, 'vat', $receipt->vat_total, array_column($receipt->lines, 'vat_rate')], [$now->lines[0]['mxik_code'], $now->tax_regime, $now->vat_total, array_column($now->lines, 'vat_rate')]);
    }

    public function test_a_products_own_wrong_rate_is_put_right_under_the_receipts_regime(): void
    {
        $this->product->forceFill(['vat_rate' => '15'])->save();
        $receipt = $this->refusedSale();
        $this->assertSame('15', $receipt->lines[0]['vat_rate']);
        $this->product->forceFill(['vat_rate' => '7.5'])->save();
        $this->store->forceFill(['tax_regime' => 'turnover'])->save();

        $this->retryInPanel($receipt)->assertOk()->assertJsonPath('data.status', 'issued')->assertJsonPath('data.tax_regime', 'vat')->assertJsonPath('data.lines.0.vat_rate', '7.5');
        // The charges have no rate of their own: the regime's
        $this->assertSame('12', $receipt->fresh()->lines[array_key_last($receipt->lines)]['vat_rate']);
    }

    public function test_todays_regime_is_taken_when_a_person_asks_for_it(): void
    {
        $receipt = $this->refusedSale();
        $this->correctTheMenu();
        $this->store->forceFill(['tax_regime' => 'vat_simplified'])->save();
        $vat = $this->preview($receipt)->assertOk()->json('data.current_regime_vat_total');
        $this->retryInPanel($receipt, ['accept_regime_change' => 'nimadir'])->assertStatus(422)->assertJsonValidationErrors('accept_regime_change');

        $this->retryInPanel($receipt, ['accept_regime_change' => true])->assertOk()->assertJsonPath('data.status', 'issued')->assertJsonPath('data.tax_regime', 'vat_simplified')
            ->assertJsonPath('data.lines.0.vat_rate', '6')->assertJsonPath('data.total', '270000.00')->assertJsonPath('data.vat_total', $vat);
        $this->assertSame('paid', $this->billOf($receipt)->status->value);
    }

    public function test_the_shifts_close_and_the_sweep_keep_the_receipts_regime(): void
    {
        $receipt = $this->refusedSale(answer: ScriptedGateway::silent());
        $this->store->forceFill(['tax_regime' => 'turnover'])->save();
        $this->gateway->answers[] = ScriptedGateway::refuse('Kod eskirgan');
        app(FiscalService::class)->retryNow($receipt);
        $this->assertSame([FiscalReceiptStatus::FAILED, 'vat', $receipt->lines], [$receipt->fresh()->status, $receipt->fresh()->tax_regime, $receipt->fresh()->lines]);

        $this->correctTheMenu();
        $this->posAs($this->manager, 'POST', '/shifts/' . PosShift::value('uuid') . '/close', ['counted_breakdown' => ['100000' => 3, '50000' => 1, '20000' => 1]])->assertOk();
        $this->assertSame([FiscalReceiptStatus::ISSUED, 'vat', self::RIGHT, $receipt->vat_total], [$receipt->fresh()->status, $receipt->fresh()->tax_regime, $receipt->fresh()->lines[0]['mxik_code'], $receipt->fresh()->vat_total]);
    }

    public function test_a_dish_that_lost_its_code_does_not_hold_the_receipt(): void
    {
        $receipt = $this->refusedSale();
        $this->product->forceFill(['mxik_code' => null])->save();
        $this->preview($receipt)->assertOk()->assertJsonPath('data.can_rebuild', false)->assertJsonPath('data.blocked_reason', 'mxik_missing')->assertJsonPath('data.new_lines', null);

        $this->gateway->answers[] = ScriptedGateway::refuse('Kod eskirgan');
        $message = (string) $this->retryInPanel($receipt)->assertOk()->assertJsonPath('data.status', 'failed')->json('message');
        $this->assertStringContainsString('Kod eskirgan', $message);
        $this->assertStringContainsString('"Osh" uchun MXIK', $message);
        // The provider takes the lines as they were: they go
        $this->retryAtTill($receipt)->assertOk()->assertJsonPath('data.bill.status', 'paid');
        $this->assertSame([array_fill(0, 3, 'register:' . self::WRONG), 0], [$this->registered(), $receipt->fresh()->revision]);
    }

    public function test_a_lost_answer(): void
    {
        // Taken after all: recorded with what was sent
        $taken = $this->refusedSale(answer: ScriptedGateway::silent());
        $this->assertSame([FiscalReceiptStatus::PENDING, true], [$taken->status, $taken->may_be_registered]);
        $this->correctTheMenu();
        $this->gateway->status = fn () => ScriptedGateway::registered('55');
        $this->retryAtTill($taken)->assertOk()->assertJsonPath('data.bill.status', 'paid')->assertJsonPath('data.bill.fiscal.receipt.receipt_number', '55')->assertJsonPath('data.bill.fiscal.receipt.lines.0.mxik_code', self::WRONG);
        $this->assertCount(1, $this->registered());

        // No word from the provider: only the same lines
        $this->product->forceFill(['mxik_code' => self::WRONG])->save();
        $this->gateway->status = fn () => throw FiscalGatewayException::unavailable("Yo'q");
        $silent = $this->refusedSale(answer: ScriptedGateway::silent());
        $this->correctTheMenu();
        $this->retryInPanel($silent)->assertOk()->assertJsonPath('data.status', 'pending')->assertJsonPath('data.lines.0.mxik_code', self::WRONG);
        $this->assertNotContains('register:' . self::RIGHT, $this->registered());

        // Its word that it has none: still nobody refused them, they go as they were
        $this->gateway->status = null;
        $this->store->forceFill(['tax_regime' => 'turnover'])->save();
        $this->preview($silent)->assertOk()->assertJsonPath('data.can_rebuild', false)->assertJsonPath('data.blocked_reason', 'only_unanswered')->assertJsonPath('data.current_regime_vat_total', '0.00');
        $this->retryInPanel($silent)->assertOk()->assertJsonPath('data.status', 'issued')->assertJsonPath('data.lines', $silent->lines)->assertJsonPath('data.tax_regime', 'vat');
        $this->assertSame(0, $silent->fresh()->revision);
    }

    public function test_another_total_is_never_sent(): void
    {
        $receipt = $this->refusedSale();
        $this->correctTheMenu();
        OrderBill::query()->update(['total' => '260000']);

        $this->preview($receipt)->assertOk()->assertJsonPath('data.can_rebuild', false)->assertJsonPath('data.blocked_reason', 'sale_changed');
        $this->retryInPanel($receipt)->assertConflict()->assertJsonPath('data.reason', 'sale_changed');
        $this->retryAtTill($receipt)->assertConflict()->assertJsonPath('data.reason', 'sale_changed');
        $this->assertSame([['register:' . self::WRONG], FiscalReceiptStatus::FAILED], [$this->registered(), $receipt->fresh()->status]);
    }

    public function test_the_same_total_in_other_quantities_goes_as_it_was_written(): void
    {
        $receipt = $this->refusedSale();
        $this->correctTheMenu();
        OrderItem::where('product_name', 'Osh')->update(['total_price' => '180000']); // another unit price

        $this->preview($receipt)->assertOk()->assertJsonPath('data.blocked_reason', 'sale_changed');
        $this->retryInPanel($receipt)->assertOk()->assertJsonPath('data.status', 'issued')->assertJsonPath('data.lines', $receipt->lines);
    }

    public function test_two_presses_at_once_are_one_send(): void
    {
        $receipt = $this->refusedSale();
        $this->correctTheMenu();
        $second = null;
        // The second press comes while the first is still asking the provider: no attempt runs yet
        $this->gateway->status = function (FiscalReceipt $asked) use (&$second) {
            $second ??= app(ReceiptRebuild::class)->send($asked);

            return null;
        };
        $this->gateway->answers[] = ScriptedGateway::refuse('Yana rad');

        $this->retryInPanel($receipt)->assertOk()->assertJsonPath('data.status', 'failed');
        $this->assertTrue($second?->busy);
        $this->assertSame(['register:' . self::WRONG, 'register:' . self::RIGHT], $this->registered());
        $this->assertSame([2, 1], [$receipt->fresh()->attempts, $receipt->fresh()->revision]);

        // The first is done: the next press is a new one
        $this->retryAtTill($receipt)->assertOk()->assertJsonPath('data.bill.status', 'paid');
    }

    public function test_closing_the_shift_sends_the_corrected_receipt(): void
    {
        $receipt = $this->refusedSale();
        $this->correctTheMenu();
        $this->posAs($this->manager, 'POST', '/shifts/' . PosShift::value('uuid') . '/close', ['counted_breakdown' => ['100000' => 3, '50000' => 1, '20000' => 1]])->assertOk();
        $this->assertSame([FiscalReceiptStatus::ISSUED, self::RIGHT, 'paid'], [$receipt->fresh()->status, $receipt->fresh()->lines[0]['mxik_code'], $this->billOf($receipt)->status->value]);
    }

    public function test_a_refund_says_what_the_registered_sale_says(): void
    {
        $sale = $this->registeredSale();
        $this->product->forceFill(['mxik_code' => null])->save();
        $this->store->forceFill(['fiscal_settings' => ['charges' => []] + $this->store->fiscal_settings])->save();

        // A third of it: the shares, quantities and prices of today, the codes of the sale
        $refund = $this->refund(Payment::sole(), '90000');
        $this->assertSame('issued', $refund->fiscal_status);
        $receipt = FiscalReceipt::where('type', 'refund')->sole();
        $this->assertSame(array_column($sale->lines, 'mxik_code'), array_column($receipt->lines, 'mxik_code'));
        $this->assertSame(array_column($sale->lines, 'vat_rate'), array_column($receipt->lines, 'vat_rate'));
        $this->assertSame([
            ['Osh', '0.667', '100000.00', '62015.50'], ['Choy', '1.000', '5000.00', '4651.16'],
            ["Xona puli", '1.000', '16666.67', '16666.67'], ['Xizmat haqi', '1.000', '6666.67', '6666.67'],
        ], array_map(fn (array $line) => [explode(' (', $line['name'])[0], $line['quantity'], $line['unit_price'], $line['amount']], $receipt->lines));
        $this->assertSame('90000.00', $receipt->total);
    }

    public function test_a_refund_has_the_same_lines_with_the_ways_out_on_and_off(): void
    {
        $this->registeredSale();
        $payment = Payment::sole();
        $this->refund($payment, '77777.77');
        config(['fiscal.refused_ways_out' => false]);
        $this->refund($payment, '77777.77');
        [$on, $off] = FiscalReceipt::where('type', 'refund')->orderBy('id')->get()->all();
        $this->assertSame($off->lines, $on->lines);
    }

    public function test_a_refused_refund_receipt_takes_the_lines_of_the_sale(): void
    {
        $this->registeredSale();
        // Built from a menu that had gone wrong since (as it was before the ways out)
        config(['fiscal.refused_ways_out' => false]);
        $this->product->forceFill(['mxik_code' => self::RIGHT])->save();
        $this->gateway->answers[] = ScriptedGateway::refuse('Asl chekda bunday kod yo\'q');
        $refund = $this->refund(Payment::sole(), '90000');
        $this->assertSame('failed', $refund->fiscal_status);
        config(['fiscal.refused_ways_out' => true]);

        $receipt = FiscalReceipt::where('type', 'refund')->sole();
        $preview = $this->preview($receipt)->assertOk()->assertJsonPath('data.can_rebuild', true)->json('data');
        $this->assertSame([self::RIGHT, self::WRONG, null], [$preview['old_lines'][0]['mxik_code'], $preview['new_lines'][0]['mxik_code'], $preview['new_lines'][0]['product_id']]);
        $this->retryInPanel($receipt)->assertOk()->assertJsonPath('data.status', 'issued')->assertJsonPath('data.lines.0.mxik_code', self::WRONG);
        $now = $receipt->fresh();
        $this->assertSame([$this->sold($receipt), $receipt->payments, '90000.00'], [$this->sold($now), $now->payments, $now->total]);
        $this->assertSame('issued', $refund->fresh()->fiscal_status);
    }

    public function test_a_refund_is_in_the_regime_of_its_sale(): void
    {
        $sale = $this->registeredSale();
        $this->store->forceFill(['tax_regime' => 'turnover'])->save();
        $this->assertSame('issued', $this->refund(Payment::sole(), '90000')->fiscal_status);
        $receipt = FiscalReceipt::where('type', 'refund')->sole();
        $this->assertSame([array_column($sale->lines, 'vat_rate'), array_column($sale->lines, 'no_vat'), 'vat'], [array_column($receipt->lines, 'vat_rate'), array_column($receipt->lines, 'no_vat'), $receipt->tax_regime]);
        $this->assertGreaterThan(0, (float) $receipt->vat_total);
    }

    public function test_a_refused_refund_in_another_regime_than_its_sale_is_put_right(): void
    {
        $sale = $this->registeredSale();
        $this->store->forceFill(['tax_regime' => 'turnover'])->save();
        config(['fiscal.refused_ways_out' => false]); // the store's regime, as before the ways out
        $this->gateway->answers[] = ScriptedGateway::refuse('QQS asl chekdagidek emas');
        $refund = $this->refund(Payment::sole(), '90000');
        config(['fiscal.refused_ways_out' => true]);
        $receipt = FiscalReceipt::where('type', 'refund')->sole();
        $this->assertSame('turnover', $receipt->tax_regime);

        // Nothing to choose: a refund is what its sale was
        $this->preview($receipt)->assertOk()->assertJsonPath('data.can_rebuild', true)->assertJsonPath('data.new_lines.0.vat_rate', $sale->lines[0]['vat_rate'])->assertJsonPath('data.current_regime_vat_total', null);
        $this->retryInPanel($receipt, ['accept_regime_change' => true])->assertOk()->assertJsonPath('data.status', 'issued')->assertJsonPath('data.tax_regime', 'vat')->assertJsonPath('data.lines.0.vat_rate', $sale->lines[0]['vat_rate']);
        $this->assertSame('issued', $refund->fresh()->fiscal_status);
    }

    public function test_a_sale_of_before_the_fiscal_mode_is_refunded_with_the_menus_codes(): void
    {
        $settings = $this->store->fiscal_settings;
        $this->store->forceFill(['fiscal_settings' => ['enabled' => false]])->save();
        $this->product->forceFill(['mxik_code' => null])->save();
        $bill = (string) $this->bill($this->order())->json('data.bills.0.uuid');
        $this->pay($bill, [['tender' => 'cash', 'amount' => '270000']])->assertOk()->assertJsonPath('data.bill.status', 'paid');
        $this->store->forceFill(['fiscal_settings' => $settings])->save();
        $this->correctTheMenu();

        $this->assertSame('issued', $this->refund(Payment::sole(), '90000')->fiscal_status);
        $this->assertSame(self::RIGHT, FiscalReceipt::where('type', 'refund')->sole()->lines[0]['mxik_code']);
    }

    public function test_a_receipt_of_another_kind_goes_as_it_was(): void
    {
        $receipt = $this->refusedSale();
        FiscalReceipt::whereKey($receipt->id)->update(['subject_type' => 'booking_payment', 'subject_id' => 1]);
        $this->correctTheMenu();
        $this->preview($receipt)->assertOk()->assertJsonPath('data.can_rebuild', false)->assertJsonPath('data.blocked_reason', 'not_rebuildable');
        $this->retryInPanel($receipt)->assertOk()->assertJsonPath('data.status', 'issued')->assertJsonPath('data.lines.0.mxik_code', self::WRONG);
    }

    public function test_the_admins_retry_is_the_same_rebuild(): void
    {
        $receipt = $this->refusedSale();
        $this->correctTheMenu();
        $this->store->forceFill(['tax_regime' => 'turnover'])->save();
        $member = $this->makeMember(PlatformRole::SUPERADMIN);
        $token = $this->confirmedSession($member);
        $uri = "/pos/fiscal-receipts/{$receipt->uuid}/retry";

        // Refused once more: the first in the regime of the sale, the second in today's, as the member asked
        $this->gateway->answers[] = ScriptedGateway::refuse('Yana rad');
        $this->adminJson('POST', $uri, $token, ['reason' => 'MXIK tuzatildi'])->assertOk()->assertJsonPath('data.status', 'failed');
        $this->assertSame([self::RIGHT, $receipt->vat_total, 'vat'], [$receipt->fresh()->lines[0]['mxik_code'], $receipt->fresh()->vat_total, $receipt->fresh()->tax_regime]);
        $this->adminJson('POST', $uri, $token, ['reason' => 'Rejim', 'accept_regime_change' => true])->assertOk()->assertJsonPath('data.status', 'issued')->assertJsonPath('message', "Chek ro'yxatdan o'tdi.");

        $now = $receipt->fresh();
        $this->assertSame([self::RIGHT, '270000.00', '0.00', 'turnover', 2], [$now->lines[0]['mxik_code'], $now->total, $now->vat_total, $now->tax_regime, $now->revision]);
        $this->assertSame([[(int) $member->id], 'paid'], [FiscalReceiptRevision::pluck('replaced_by_user')->unique()->values()->all(), $this->billOf($receipt)->status->value]);
        $this->assertSame(2, AuditLog::where('action', 'admin.pos.fiscal_receipt_retried')->count());

        // The store sees that it was RIZQIM, not who; the owner's own rebuild names its person
        $mine = $this->refusedSale();
        $this->product->forceFill(['mxik_code' => self::WRONG])->save();
        $this->retryInPanel($mine)->assertOk();
        $owners = $this->owner('GET', "/owner/fiscal/receipts/{$receipt->uuid}")->assertOk()->json('data.revisions');
        $this->assertSame([[null, true], [null, true]], array_map(fn (array $kept) => [$kept['replaced_by'], $kept['by_rizqim']], $owners));
        $this->assertStringNotContainsString($member->name, (string) json_encode($owners));
        $rows = AuditLog::where('action', 'fiscal.receipt_rebuilt')->orderBy('id')->get();
        $this->assertSame([null, null], [$rows[0]->user_id, $rows[1]->user_id]);
        $this->assertTrue($rows[0]->payload_json['by_rizqim']);
        $revision = $this->owner('GET', "/owner/fiscal/receipts/{$mine->uuid}")->assertOk()->json('data.revisions.0');
        $this->assertSame([['id' => (int) $this->owner->id, 'name' => $this->owner->name], false], [$revision['replaced_by'], $revision['by_rizqim']]);
        $this->assertSame([(int) $this->owner->id, false], [$rows[2]->user_id, array_key_exists('by_rizqim', $rows[2]->payload_json)]);
    }

    /**
     * The provider holds the receipt and our write of its answer fails (the number's lock is held, the database refuses).
     */
    public function test_an_answer_that_cannot_be_written_stops_neither_the_till_nor_the_shift(): void
    {
        $receipt = $this->refusedSale();
        $this->gateway->status = fn () => ScriptedGateway::registered('55');
        $fails = true;
        FiscalReceipt::updating(function (FiscalReceipt $row) use (&$fails) {
            if ($fails && $row->isDirty('status') && $row->status === FiscalReceiptStatus::ISSUED) {
                throw new RuntimeException('SQLSTATE[55P03]: Lock not available');
            }
        });

        $this->retryAtTill($receipt)->assertOk()->assertJsonPath('data.bill.status', 'open')->assertJsonPath('data.bill.fiscal.status', 'pending');
        $this->retryInPanel($receipt)->assertOk()->assertJsonPath('data.status', 'pending');
        $this->assertSame([true, 0], [$receipt->fresh()->may_be_registered, $receipt->fresh()->revision]);
        $this->posAs($this->manager, 'POST', '/shifts/' . PosShift::value('uuid') . '/close', ['counted_breakdown' => ['100000' => 3, '50000' => 1, '20000' => 1], 'force' => true, 'accept_unreceipted' => true, 'reason' => 'Chek chiqmadi'])->assertOk();

        $fails = false;
        $this->retryAtTill($receipt)->assertOk()->assertJsonPath('data.bill.status', 'paid')->assertJsonPath('data.bill.fiscal.receipt.receipt_number', '55');
        $this->assertCount(1, $this->registered(), 'never sent a second time');
    }

    public function test_a_failure_after_the_receipt_went_does_not_hold_the_bill(): void
    {
        $receipt = $this->refusedSale();
        AuditLog::creating(fn (AuditLog $row) => $row->action === 'fiscal.receipt_rebuilt' ? throw new RuntimeException('no audit') : null);
        $this->correctTheMenu();
        // The till: the receipt went, only what came after it failed
        $this->retryAtTill($receipt)->assertOk()->assertJsonPath('data.bill.status', 'paid');
    }
}
