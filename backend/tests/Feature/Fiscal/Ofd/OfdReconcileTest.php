<?php

namespace Tests\Feature\Fiscal\Ofd;

use App\Domain\Fiscal\FiscalReceiptStatus;
use App\Domain\Fiscal\Ofd\IssueOfdMarketplaceReceipt;
use App\Domain\Fiscal\Ofd\OfdMarketplaceOrders;
use App\Domain\Fiscal\Ofd\OfdReconciliation;
use App\Enums\PaymentStatus;
use App\Models\AlertRule;
use App\Models\FiscalReceipt;
use App\Models\OfdMarketplaceReceipt;
use App\Models\Order;
use App\Models\Payment;
use App\Services\Admin\Monitoring\AlertFinding;
use App\Services\Admin\Monitoring\Checks\OfdCertificateCheck;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

/**
 * Wave F, review of C1/C2 (S1, S3): what the event hooks alone cannot promise.
 *
 * S1 — a paid payment of an OFD-route order whose sale receipt was never written (the queue push or the job was lost,
 * the receipt was `blocked` and the cause fixed since, a second payment that was kept while the first went back) is
 * found by the hourly `ofd:reconcile` and queued again; what stays without a receipt is named by the alert
 * `ofd_marketplace` / `missing_receipts`.
 *
 * S3 — a payment provider that reports a receipt of its own for such an order: alert `provider_receipt`, and RIZQIM's
 * own receipt is held if the OFD cannot hold a number of it yet.
 */
class OfdReconcileTest extends TestCase
{
    use OfdFlowFixtures;
    use RefreshDatabase;

    private const TRX = '61396aaed8b87a4c215ae556';

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpOfdFlow();
    }

    /**
     * A paid payment whose receipt job never ran (the push was lost, the worker died for good).
     */
    private function paidWithoutItsJob(string $clickTransId = '1946296773'): Order
    {
        $order = $this->ofdOrder('click');
        $real = Bus::getFacadeRoot();
        Bus::fake([IssueOfdMarketplaceReceipt::class]);
        $this->completeClick($order, $clickTransId)->assertJsonPath('error', 0);
        Bus::assertDispatched(IssueOfdMarketplaceReceipt::class);
        Bus::swap($real);
        $this->assertCount(0, $this->receiptsOf($order));

        return $order;
    }

    /**
     * @return array<string, AlertFinding> by subject
     */
    private function findings(): array
    {
        app(OfdReconciliation::class)->summary(true);
        $found = app(OfdCertificateCheck::class)->findings(AlertRule::ensureAll()['ofd_marketplace']);
        $this->assertIsArray($found);

        return collect($found)->keyBy(fn (AlertFinding $finding) => $finding->subjectKey)->all();
    }

    public function test_a_sale_whose_receipt_job_was_lost_is_queued_again_and_receipted_once(): void
    {
        $order = $this->paidWithoutItsJob();
        $payment = $this->clickPayment();

        // Too young: the hook's own job may still be on its way
        $this->artisan('ofd:reconcile')->expectsOutputToContain('topilmadi')->assertSuccessful();
        $this->assertCount(0, $this->receiptsOf($order));

        $this->travel(OfdReconciliation::GRACE_MINUTES + 1)->minutes();
        $this->artisan('ofd:reconcile', ['--dry-run' => true])->expectsOutputToContain("#{$payment->id}")->assertSuccessful();
        $this->assertCount(0, $this->receiptsOf($order), 'a dry run queues nothing');

        $this->artisan('ofd:reconcile')->expectsOutputToContain("Qayta navbatga qo'yildi: 1 ta")->assertSuccessful();
        $receipt = $this->receiptsOf($order)->sole();
        $this->assertSame([FiscalReceiptStatus::ISSUED, "ofd:{$payment->id}:sale"], [$receipt->status, $receipt->idempotency_key]);
        $this->assertSame(1, $this->registeredAtOfd());
        $this->assertSame('recorded', $payment->fresh()->payload['fiscal']['status']);

        // The next runs find nothing: one sale — one receipt
        $this->artisan('ofd:reconcile')->expectsOutputToContain('topilmadi')->assertSuccessful();
        $this->travel(3)->hours();
        $this->artisan('ofd:reconcile')->expectsOutputToContain('topilmadi')->assertSuccessful();
        $this->assertCount(1, $this->receiptsOf($order));
        $this->assertSame(1, (int) $this->terminal->fresh()->last_receipt_seq);
        $this->assertSame([], $this->findings());
    }

    public function test_the_run_is_a_no_op_while_the_master_switch_is_off_and_looks_only_at_its_window_and_route(): void
    {
        $old = $this->paidWithoutItsJob('1946296773');
        $recent = $this->paidWithoutItsJob('1946296774');
        // An order of the provider's route, a cash and a keshbek payment, a payment that is not paid: never ours
        $this->store->forceFill(['fiscal_settings' => ['enabled' => true, 'driver' => 'sandbox']])->save();
        $provider = $this->checkout($this->customer, 1, 'click');
        $this->completeClick($provider, '1946296775')->assertJsonPath('error', 0);
        foreach ([['provider' => 'cash'], ['provider' => 'keshbek'], ['status' => PaymentStatus::PENDING, 'paid_at' => null]] as $attributes) {
            Payment::create($attributes + ['order_id' => $recent->id, 'store_id' => $recent->store_id, 'provider' => 'payme',
                'provider_transaction_id' => 'x-' . bin2hex(random_bytes(4)), 'amount' => '1000', 'status' => PaymentStatus::PAID, 'paid_at' => now()]);
        }
        Payment::where('provider_transaction_id', '1946296773')->update(['paid_at' => now()->subDays(OfdReconciliation::days() + 1)]);
        $this->travel(OfdReconciliation::GRACE_MINUTES + 1)->minutes();

        config(['fiscal.ofd_marketplace.enabled' => false]);
        $this->artisan('ofd:reconcile')->expectsOutputToContain("o'chiq")->assertSuccessful();
        $this->assertSame(0, FiscalReceipt::where('driver', 'ofd_marketplace')->count());

        // By hand, for the orders routed before the switch went off
        $this->artisan('ofd:reconcile', ['--force' => true])->expectsOutputToContain("Qayta navbatga qo'yildi: 1 ta")->assertSuccessful();
        $this->assertCount(1, $this->receiptsOf($recent));
        $this->assertCount(0, $this->receiptsOf($old), 'older than the window');
        $this->assertSame(1, FiscalReceipt::where('driver', 'ofd_marketplace')->count());
        $this->assertSame(1, $this->registeredAtOfd());

        // A wider window by configuration reaches the old one
        config(['fiscal.ofd_marketplace.enabled' => true, 'fiscal.ofd_marketplace.reconcile.days' => 30]);
        $this->artisan('ofd:reconcile')->assertSuccessful();
        $this->assertCount(1, $this->receiptsOf($old));
    }

    public function test_a_blocked_sale_is_built_again_once_its_cause_is_fixed_and_named_by_the_alert_until_then(): void
    {
        $order = $this->ofdOrder('click');
        $this->product->forceFill(['package_code' => null])->save();
        $this->completeClick($order)->assertJsonPath('error', 0);
        $payment = $this->clickPayment();
        $this->assertSame('blocked', $payment->fresh()->payload['fiscal']['status']);

        // Still not fixed: asked again, blocked again, nothing written
        $this->travel(OfdReconciliation::GRACE_MINUTES + 1)->minutes();
        $this->artisan('ofd:reconcile')->expectsOutputToContain("to'xtab turgani: 1")->assertSuccessful();
        $this->assertCount(0, $this->receiptsOf($order));
        $this->assertSame(['blocked', ['package_code_missing']], [$payment->fresh()->payload['fiscal']['status'], $payment->fresh()->payload['fiscal']['problems']]);
        $this->assertArrayNotHasKey('missing_receipts', $this->findings(), 'the alert gives the reconciliation two hours');

        $this->travel(OfdReconciliation::ALERT_AFTER_MINUTES)->minutes();
        $finding = $this->findings()['missing_receipts'];
        $this->assertSame(['warning', 1, [['payment_id' => $payment->id, 'order_id' => $order->id, 'store_id' => $this->store->id, 'state' => 'blocked']]],
            [$finding->severity, $finding->details['count'], $finding->details['payments']]);
        $this->assertStringContainsString('1 ta', $finding->title);
        // No customer data in the alert
        $this->assertStringNotContainsString((string) $this->customer->phone, json_encode([$finding->title, $finding->details]));

        // The store fills the package code in: the next hourly run writes the receipt, the alert closes
        $this->product->forceFill(['package_code' => '1503985'])->save();
        $this->artisan('ofd:reconcile')->assertSuccessful();
        $this->assertSame(FiscalReceiptStatus::ISSUED, $this->receiptsOf($order)->sole()->status);
        $this->assertSame(['recorded', []], [$payment->fresh()->payload['fiscal']['status'], $payment->fresh()->payload['fiscal']['problems']]);
        $this->assertSame([], $this->findings());
    }

    public function test_a_second_payment_that_was_kept_gets_its_receipt_once_the_first_went_back(): void
    {
        Log::spy();
        $order = $this->ofdOrder('payme');
        $first = $this->payWithPayme($order, self::TRX);
        $sale = $this->receiptsOf($order, 'sale')->sole();
        // The order was paid twice; the second payment is owed no receipt while the first is paid (one sale — one receipt)
        $second = Payment::create(['order_id' => $order->id, 'store_id' => $order->store_id, 'provider' => 'click', 'provider_transaction_id' => 'second-1',
            'amount' => $order->total_price, 'status' => PaymentStatus::PAID, 'paid_at' => now()]);
        IssueOfdMarketplaceReceipt::dispatchSync((int) $second->id);
        $this->travel(OfdReconciliation::ALERT_AFTER_MINUTES + 1)->minutes();
        $this->artisan('ofd:reconcile')->expectsOutputToContain('topilmadi')->assertSuccessful();
        $this->assertSame([], $this->findings(), 'owed no receipt: neither queued nor counted');
        $this->assertCount(1, $this->receiptsOf($order));

        // The first payment goes back (its refund receipt follows); the second is the sale now
        $this->payme('CancelTransaction', ['id' => self::TRX, 'reason' => 5])->assertJsonPath('result.state', -2);
        $this->assertSame(PaymentStatus::REFUNDED, $first->fresh()->status);
        $this->assertSame([$sale->id], $this->receiptsOf($order, 'refund')->pluck('original_receipt_id')->all());
        $this->assertCount(1, $this->receiptsOf($order, 'sale'), 'nothing receipts the kept payment by itself');
        $this->assertSame(1, $this->findings()['missing_receipts']->details['count']);

        $this->artisan('ofd:reconcile')->expectsOutputToContain("#{$second->id}")->assertSuccessful();
        $sales = $this->receiptsOf($order, 'sale');
        $this->assertSame(["ofd:{$first->id}:sale", "ofd:{$second->id}:sale"], $sales->pluck('idempotency_key')->all());
        $this->assertSame(FiscalReceiptStatus::ISSUED, $sales->last()->status);
        $this->assertSame(3, $this->registeredAtOfd());
        $this->assertSame([], $this->findings());
        $this->artisan('ofd:reconcile')->expectsOutputToContain('topilmadi')->assertSuccessful();
        $this->assertSame(3, (int) $this->terminal->fresh()->last_receipt_seq);
    }

    public function test_the_reconciliation_is_scheduled_hourly_and_a_queue_that_is_away_never_fails_the_run(): void
    {
        $event = collect(app(Schedule::class)->events())->first(fn ($event) => str_contains((string) $event->command, 'ofd:reconcile'));
        $this->assertNotNull($event, 'ofd:reconcile is scheduled');
        $this->assertSame(['50 * * * *', 'Asia/Tashkent', true], [$event->expression, (string) $event->timezone, $event->withoutOverlapping]);

        $order = $this->paidWithoutItsJob();
        $this->travel(OfdReconciliation::GRACE_MINUTES + 1)->minutes();
        Log::spy();
        Bus::shouldReceive('dispatch')->andThrow(new \RuntimeException('the queue is away'));
        $this->artisan('ofd:reconcile')->assertSuccessful();
        $this->assertCount(0, $this->receiptsOf($order));
        Log::shouldHaveReceived('error')->withArgs(fn (string $message) => str_starts_with($message, 'OFD marketplace reconciliation: the sale receipt could not be queued'))->once();
    }

    // ---- S3: a receipt the provider reports for an order RIZQIM receipts itself ----

    /**
     * @return array<string, mixed>
     */
    private function paymeFiscalData(): array
    {
        return ['id' => self::TRX, 'type' => 'PERFORM', 'fiscal_data' => [
            'receipt_id' => 121, 'status_code' => 0, 'message' => 'accepted', 'terminal_id' => 'EP000000000025',
            'fiscal_sign' => '800031554082', 'qr_code_url' => 'https://ofd.soliq.uz/epi?t=EP000000000025&r=121&c=20220706221021&s=800031554082', 'date' => '20220706221021',
        ]];
    }

    public function test_a_provider_receipt_reported_before_ours_was_written_holds_ours_until_the_team_decides(): void
    {
        Log::spy();
        $order = $this->ofdOrder('payme');
        $real = Bus::getFacadeRoot();
        Bus::fake([IssueOfdMarketplaceReceipt::class]);
        $payment = $this->payWithPayme($order, self::TRX);
        Bus::swap($real);
        // Payme reports its own receipt before our job ran
        $this->payme('SetFiscalData', $this->paymeFiscalData())->assertJsonPath('result.success', true);

        IssueOfdMarketplaceReceipt::dispatchSync((int) $payment->id);

        $this->assertCount(0, $this->receiptsOf($order));
        $this->assertSame(0, (int) $this->terminal->fresh()->last_receipt_seq);
        $fiscal = $payment->fresh()->payload['fiscal'];
        $this->assertSame(['ofd_marketplace', 'blocked', [OfdMarketplaceOrders::PROBLEM_PROVIDER_RECEIPT], 121], [$fiscal['provider'], $fiscal['status'], $fiscal['problems'], $fiscal['perform_data']['receipt_id']]);
        Log::shouldHaveReceived('error')->withArgs(fn (string $message) => str_starts_with($message, 'OFD marketplace receipt held'))->once();

        // The alert names it (critical) as held; the reconciliation does not keep asking and does not count it as missing
        $this->travel(OfdReconciliation::ALERT_AFTER_MINUTES + 1)->minutes();
        $this->artisan('ofd:reconcile')->expectsOutputToContain('ushlab turilgani: 1')->assertSuccessful();
        $found = $this->findings();
        $this->assertSame(['provider_receipt'], array_keys($found));
        $this->assertSame(['critical', 1, [['payment_id' => $payment->id, 'order_id' => $order->id, 'store_id' => $this->store->id, 'held' => true]]],
            [$found['provider_receipt']->severity, $found['provider_receipt']->details['count'], $found['provider_receipt']->details['payments']]);
        $this->assertCount(0, $this->receiptsOf($order));

        // The team checked: the provider's receipt is real. Ours is never sent; the alert closes
        $this->artisan('ofd:provider-receipt:resolve', ['payment' => $payment->id, '--keep-held' => true, '--note' => 'Payme tasdiqladi'])->assertSuccessful();
        $this->artisan('ofd:reconcile')->assertSuccessful();
        $this->assertCount(0, $this->receiptsOf($order));
        $this->assertSame([], $this->findings());
        $this->assertSame('Payme tasdiqladi', $payment->fresh()->payload['fiscal']['provider_receipt_note']);
    }

    public function test_a_wrong_provider_report_is_resolved_and_our_receipt_goes_out_then(): void
    {
        $order = $this->ofdOrder('payme');
        $real = Bus::getFacadeRoot();
        Bus::fake([IssueOfdMarketplaceReceipt::class]);
        $payment = $this->payWithPayme($order, self::TRX);
        Bus::swap($real);
        $this->payme('SetFiscalData', $this->paymeFiscalData())->assertJsonPath('result.success', true);
        IssueOfdMarketplaceReceipt::dispatchSync((int) $payment->id);
        $this->assertCount(0, $this->receiptsOf($order));

        $this->artisan('ofd:provider-receipt:resolve', ['payment' => 999999])->assertFailed();
        $this->artisan('ofd:provider-receipt:resolve', ['payment' => $payment->id])->expectsOutputToContain('ofd:reconcile')->assertSuccessful();
        $this->travel(OfdReconciliation::GRACE_MINUTES + 1)->minutes();
        $this->artisan('ofd:reconcile')->assertSuccessful();

        $this->assertSame(FiscalReceiptStatus::ISSUED, $this->receiptsOf($order)->sole()->status);
        $this->assertSame(1, $this->registeredAtOfd());
        $this->assertSame(['recorded', []], [$payment->fresh()->payload['fiscal']['status'], $payment->fresh()->payload['fiscal']['problems']]);
        $this->assertSame([], $this->findings());
        // A payment nobody reported anything for has nothing to resolve
        $other = $this->ofdOrder('click');
        $this->completeClick($other)->assertJsonPath('error', 0);
        $this->artisan('ofd:provider-receipt:resolve', ['payment' => $this->clickPayment()->id])->assertFailed();
    }

    public function test_a_written_receipt_is_held_only_while_the_ofd_cannot_hold_a_number_of_it(): void
    {
        // (a) Written, the OFD said "later" (no number can be registered): the report holds the next send
        $this->emulator->fail(11);
        $order = $this->ofdOrder('payme');
        $payment = $this->payWithPayme($order, self::TRX);
        $receipt = $this->receiptsOf($order)->sole();
        $this->assertSame(FiscalReceiptStatus::PENDING, $receipt->status);
        $this->payme('SetFiscalData', $this->paymeFiscalData())->assertJsonPath('result.success', true);
        $sends = (int) OfdMarketplaceReceipt::sum('sends');

        $this->sweepAfter(30);

        $held = $receipt->fresh();
        $this->assertSame(FiscalReceiptStatus::FAILED, $held->status);
        $this->assertSame(OfdMarketplaceOrders::HOLD_TEXT, $held->error);
        $this->assertSame([$sends, 0], [(int) OfdMarketplaceReceipt::sum('sends'), $this->registeredAtOfd()]);
        $this->assertSame(['failed', [OfdMarketplaceOrders::PROBLEM_PROVIDER_RECEIPT]], [$payment->fresh()->payload['fiscal']['status'], $payment->fresh()->payload['fiscal']['problems']]);
        $this->assertTrue($this->findings()['provider_receipt']->details['payments'][0]['held']);
        // "Qayta yuborish" is held the same way until the team resolves it
        $this->assertSame(FiscalReceiptStatus::FAILED, app(\App\Domain\Fiscal\FiscalService::class)->retryNow($held)->status);
        $this->assertSame(0, $this->registeredAtOfd());
        $this->artisan('ofd:provider-receipt:resolve', ['payment' => $payment->id])->assertSuccessful();
        $this->assertSame(FiscalReceiptStatus::ISSUED, app(\App\Domain\Fiscal\FiscalService::class)->retryNow($held->fresh())->status);
        $this->assertSame(1, $this->registeredAtOfd());

        // (b) The answer to our send was lost: the OFD may hold the number, so the same document is finished (a hold
        // would leave a receipt that may be registered without its answer for ever)
        $this->emulator->loseNextAnswer();
        $second = $this->ofdOrder('payme');
        $doubtful = $this->payWithPayme($second, '71396aaed8b87a4c215ae557');
        $this->assertTrue(OfdMarketplaceReceipt::where('fiscal_receipt_uuid', $this->receiptsOf($second)->sole()->uuid)->sole()->uncertain);
        $this->payme('SetFiscalData', ['id' => '71396aaed8b87a4c215ae557'] + $this->paymeFiscalData())->assertJsonPath('result.success', true);

        $this->sweepAfter(30);

        $this->assertSame(FiscalReceiptStatus::ISSUED, $this->receiptsOf($second)->sole()->status);
        $this->assertSame(2, $this->registeredAtOfd());
        $this->assertSame(2, (int) $this->terminal->fresh()->last_receipt_seq);
        // Two receipts may exist for this sale now: the alert says so, not held
        $reported = collect($this->findings()['provider_receipt']->details['payments'])->firstWhere('payment_id', $doubtful->id);
        $this->assertFalse($reported['held']);
    }
}
