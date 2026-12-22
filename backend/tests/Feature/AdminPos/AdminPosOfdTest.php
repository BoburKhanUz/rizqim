<?php

namespace Tests\Feature\AdminPos;

use App\Domain\Fiscal\FiscalReceiptStatus;
use App\Domain\Fiscal\FiscalService;
use App\Domain\Fiscal\Ofd\Emulator\EmulatorDirectory;
use App\Domain\Fiscal\Ofd\OfdMarketplace;
use App\Domain\Fiscal\Ofd\OfdReadiness;
use App\Enums\PlatformRole;
use App\Models\AuditLog;
use App\Models\FiscalReceipt;
use App\Models\OfdDailyReport;
use App\Models\OfdMarketplaceReceipt;
use App\Models\OfdTerminal;
use App\Models\Order;
use App\Models\Store;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\Feature\AdminFixtures;
use Tests\Feature\Fiscal\Ofd\OfdFlowFixtures;
use Tests\TestCase;

/**
 * Wave F step D: the control center's OFD marketpleys screens — the platform's state and VFMs, each store's readiness
 * with its switch and the komitent confirmation, the send journal with retry, "Qayta tuzib yuborish" for a sale whose
 * receipt is stuck, and the daily reports. Real checkouts and payments against the OFD emulator (no network).
 */
class AdminPosOfdTest extends TestCase
{
    use AdminFixtures;
    use OfdFlowFixtures;
    use RefreshDatabase;

    private const FIXED_MXIK = '10202001001000002';

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpOfdFlow();
    }

    private function admin(): string
    {
        return $this->confirmedSession($this->makeMember(PlatformRole::SUPERADMIN));
    }

    /** The customer's phone as the signed document carries it: must never be in an answer */
    private function buyerPhone(): string
    {
        $digits = preg_replace('/\D/', '', (string) $this->customer->phone);
        $this->assertGreaterThanOrEqual(9, strlen((string) $digits));

        return (string) $digits;
    }

    private function assertNoBuyerData(TestResponse $response): void
    {
        $body = (string) $response->getContent();
        $this->assertStringNotContainsString('request_json', $body);
        $this->assertStringNotContainsString('PhoneNumber', $body);
        $this->assertStringNotContainsString($this->buyerPhone(), $body);
        $this->assertStringNotContainsString(substr($this->buyerPhone(), -9), $body);
        $this->assertStringNotContainsString('certificate_pem', $body);
        $this->assertStringNotContainsString('BEGIN CERTIFICATE', $body);
        // Step D review S2: where the keys are mounted is the server's business
        $this->assertStringNotContainsString($this->ofdKeyDir, $body);
        $this->assertStringNotContainsString(str_replace('/', '\\/', $this->ofdKeyDir), $body);
    }

    private function replay(\App\Models\Payment $payment): void
    {
        // What a redelivered PaymentPaid, a retried queue job or ofd:reconcile do
        app(\App\Domain\Fiscal\Ofd\IssueOfdMarketplaceReceipt::class, ['paymentId' => (int) $payment->id])->handle(app(\App\Domain\Fiscal\Ofd\OfdMarketplaceOrders::class));
        event(new \App\Events\PaymentPaid($payment->fresh()));
    }

    private function approveRefund(Order $order, string $amount): void
    {
        static $sequence = 0;
        $sequence++;
        \Illuminate\Support\Facades\DB::table('orders')->where('id', $order->id)->update(['status' => \App\Enums\OrderStatus::CANCELED->value]);
        $service = app(\App\Services\Admin\Orders\RefundRequestService::class);
        $request = $service->request($order->fresh(), $this->platformMember("RAsker{$sequence}"), $amount, 'Qisman qaytarish');
        $service->approve($request, $this->platformMember("RApprover{$sequence}"), null);
    }

    private function paidOrder(string $clickTransId = '1946296773'): Order
    {
        $order = $this->ofdOrder('click');
        $this->completeClick($order, $clickTransId)->assertJsonPath('error', 0);

        return $order;
    }

    public function test_reads_need_devices_view_and_writes_need_stores_manage_a_step_up_and_a_reason(): void
    {
        $order = $this->paidOrder();
        $receipt = $this->receiptsOf($order)->sole();
        $payment = $this->clickPayment();

        $reads = ['/pos/ofd/overview', '/pos/ofd/stores', "/pos/ofd/stores/{$this->store->id}", '/pos/ofd/receipts', '/pos/ofd/sales', '/pos/ofd/daily-reports'];
        foreach ($reads as $uri) {
            $this->adminJson('GET', $uri)->assertUnauthorized();
            // Finance has neither admin.devices.view nor admin.stores.manage
            $this->adminJson('GET', $uri, $this->signIn($this->makeMember(PlatformRole::FINANCE)))->assertForbidden();
        }
        // A store's owner is not a member of the platform team
        $this->as($this->owner, 'GET', '/api/v1/admin/pos/ofd/overview')->assertForbidden()->assertJsonMissingPath('data.terminals');
        $this->as($this->owner, 'GET', '/api/v1/admin/pos/ofd/receipts')->assertForbidden();

        $operator = $this->signIn($this->makeMember(PlatformRole::OPERATOR));
        foreach ($reads as $uri) {
            $this->adminJson('GET', $uri, $operator)->assertOk();
        }

        $writes = [
            ["/pos/ofd/stores/{$this->store->id}/switch", ['enabled' => false, 'reason' => 'Sinov']],
            ["/pos/ofd/stores/{$this->store->id}/komitent", ['registered' => true, 'reason' => 'Sinov']],
            ["/pos/ofd/stores/{$this->store->id}/check", []],
            ["/pos/ofd/receipts/{$receipt->uuid}/retry", ['reason' => 'Sinov']],
            ["/pos/ofd/sales/{$payment->id}/rebuild", ['reason' => 'Sinov']],
            ["/pos/ofd/sales/{$payment->id}/manual-refund", ['reason' => 'Sinov']],
        ];
        // Operators read only
        $operatorConfirmed = $this->confirmedSession($this->makeMember(PlatformRole::OPERATOR));
        $sales = $this->makeMember(PlatformRole::SALES);
        $salesToken = $this->signIn($sales);
        foreach ($writes as [$uri, $data]) {
            $this->adminJson('POST', $uri, null, $data)->assertUnauthorized();
            $this->adminJson('POST', $uri, $operatorConfirmed, $data)->assertForbidden();
            // The permission alone is not enough: a fresh second factor
            $this->adminJson('POST', $uri, $salesToken, $data)->assertForbidden()->assertJsonPath('code', 'reauth_required');
        }
        $this->stepUp($sales, $salesToken);
        foreach ([$writes[0], $writes[1], $writes[3], $writes[4]] as [$uri, $data]) {
            unset($data['reason']);
            $this->adminJson('POST', $uri, $salesToken, $data)->assertStatus(422)->assertJsonValidationErrors('reason');
        }

        // Nothing was changed by any of the refused calls
        $this->assertTrue(OfdReadiness::state($this->store->fresh())['enabled']);
        $this->assertNull(OfdReadiness::state($this->store->fresh())['komitent_status']);
        $this->assertSame(0, AuditLog::where('action', 'like', 'admin.pos.ofd_%')->count());
    }

    public function test_the_overview_shows_the_master_switch_the_environment_the_vfms_and_what_stops_the_receipts(): void
    {
        $this->paidOrder();
        $first = $this->terminal;
        // A second certificate installed but not made active, then a rotation: the first is retired
        $issued = $this->pki->issue();
        file_put_contents("{$this->ofdKeyDir}/standby.key", $issued['key']);
        app(\App\Domain\Fiscal\Ofd\OfdTerminals::class)->install($issued['certificate'], OfdMarketplace::ENV_EMULATOR, 'standby');
        $token = $this->signIn($this->makeMember(PlatformRole::OPERATOR));

        $response = $this->adminJson('GET', '/pos/ofd/overview', $token)->assertOk();
        $this->assertNoBuyerData($response);
        $data = $response->json('data');
        $this->assertSame([true, OfdMarketplace::ENV_EMULATOR, true, []], [$data['enabled'], $data['environment'], $data['ready'], $data['problems']]);
        $this->assertSame([[$first->terminal_id, 'active', true, true, 1], [$issued['terminal_id'], 'standby', false, true, 0]],
            array_map(fn (array $row) => [$row['terminal_id'], $row['status'], $row['current'], $row['valid'], $row['last_receipt_seq']], $data['terminals']));
        $this->assertGreaterThan(300, $data['terminals'][0]['days_left']);
        $this->assertSame(['pending' => 0, 'failed' => 0, 'uncertain' => 0, 'blocked' => 0, 'manual_refunds' => 0], array_diff_key($data['receipts'], ['last_accepted_at' => 1]));
        $this->assertNotNull($data['receipts']['last_accepted_at']);
        $this->assertSame(['enabled' => 1, 'komitent_missing' => 0], $data['stores']);
        $this->assertNull($data['daily_report']);

        // The active certificate expires, the master switch goes off: said plainly, nothing breaks
        OfdTerminal::where('terminal_id', $first->terminal_id)->update(['not_after' => now()->subDay()]);
        config(['fiscal.ofd_marketplace.enabled' => false]);
        $data = $this->adminJson('GET', '/pos/ofd/overview', $token)->assertOk()->json('data');
        $this->assertSame([false, false, ['certificate_expired']], [$data['enabled'], $data['ready'], array_column($data['problems'], 'code')]);
        $this->assertStringContainsString($first->terminal_id, $data['problems'][0]['text']);
        $this->assertSame([false, -1], [$data['terminals'][0]['valid'], $data['terminals'][0]['days_left']]);

        // No VFM of the configured environment
        config(['fiscal.ofd_marketplace.environment' => OfdMarketplace::ENV_TEST, 'fiscal.ofd_marketplace.base_url' => 'https://test.ofd.uz']);
        $data = $this->adminJson('GET', '/pos/ofd/overview', $token)->assertOk()->json('data');
        $this->assertSame(['test', ['terminal_missing']], [$data['environment'], array_column($data['problems'], 'code')]);
        $this->assertSame([false, false], array_column($data['terminals'], 'current'));
    }

    public function test_the_stores_list_the_switch_and_the_manual_komitent_confirmation(): void
    {
        $member = $this->makeMember(PlatformRole::SUPERADMIN);
        $token = $this->confirmedSession($member);

        // Only the stores of the rollout by default; `all` finds any store by name
        $rows = $this->adminJson('GET', '/pos/ofd/stores', $token)->assertOk()->json('data.data');
        $this->assertSame([[$this->store->id, true, true, true, 'tin', '305123456', null]],
            array_map(fn (array $row) => [$row['id'], $row['enabled'], $row['ready'], $row['fiscal_enabled'], $row['komitent_id_kind'], $row['komitent_id'], $row['komitent']['status']], $rows));
        $all = $this->adminJson('GET', '/pos/ofd/stores?scope=all&q=foreign', $token)->assertOk()->json('data.data');
        $this->assertSame([[$this->foreignStore->id, false, false, null]], array_map(fn (array $row) => [$row['id'], $row['enabled'], $row['ready'], $row['komitent_id_kind']], $all));
        $this->assertSame([], $this->adminJson('GET', '/pos/ofd/stores?scope=enabled&store_id=' . $this->foreignStore->id, $token)->assertOk()->json('data.data'));

        // A store without a TIN or PINFL cannot be switched on
        $this->adminJson('POST', "/pos/ofd/stores/{$this->foreignStore->id}/switch", $token, ['enabled' => true, 'reason' => 'Yoqamiz'])
            ->assertStatus(422)->assertJsonPath('code', 'komitent_id_missing');
        $this->assertFalse(OfdReadiness::state($this->foreignStore->fresh())['enabled']);
        $this->assertSame(0, AuditLog::where('action', 'admin.pos.ofd_store_switched')->count());
        $card = $this->adminJson('GET', "/pos/ofd/stores/{$this->foreignStore->id}", $token)->assertOk()->json('data');
        $this->assertSame([false, false, false, null], [$card['enabled'], $card['ready'], $card['can_enable'], $card['local']['komitent_id']]);

        // A sole proprietor's PINFL is a personal number: shown masked, and the store can be switched on
        $this->foreignStore->forceFill(['tax_number' => '30123456789012', 'tax_regime' => 'turnover', 'fiscal_settings' => ['enabled' => true, 'driver' => 'sandbox']])->save();
        $on = $this->adminJson('POST', "/pos/ofd/stores/{$this->foreignStore->id}/switch", $token, ['enabled' => true, 'reason' => "Shartnoma imzolandi"])->assertOk();
        $on->assertJsonPath('data.enabled', true)->assertJsonPath('data.ready', true)->assertJsonPath('data.local.komitent_id_kind', 'pinfl')->assertJsonPath('data.local.komitent_id', '**********9012');
        $this->assertStringNotContainsString('30123456789012', (string) $on->getContent());
        $this->assertTrue(OfdReadiness::storeReady($this->foreignStore->fresh()));
        // The owner's own settings are untouched
        $this->assertSame([true, 'sandbox'], [$this->foreignStore->fresh()->fiscal_settings['enabled'], $this->foreignStore->fresh()->fiscal_settings['driver']]);
        $audit = AuditLog::where('action', 'admin.pos.ofd_store_switched')->sole();
        $this->assertSame([$member->id, $this->foreignStore->id, false, true, 'Shartnoma imzolandi'],
            [$audit->user_id, $audit->store_id, $audit->before['enabled'], $audit->after['enabled'], $audit->payload_json['reason']]);

        // By hand: not a komitent → the store is no longer ready (its new orders go back to the provider's receipt)
        $this->adminJson('POST', "/pos/ofd/stores/{$this->foreignStore->id}/komitent", $token, ['registered' => false, 'reason' => "Ro'yxatda yo'q"])->assertOk()
            ->assertJsonPath('data.komitent.status', 'missing')->assertJsonPath('data.ready', false)->assertJsonPath('data.enabled', true);
        $this->assertFalse(OfdReadiness::storeReady($this->foreignStore->fresh()));
        $this->adminJson('POST', "/pos/ofd/stores/{$this->foreignStore->id}/komitent", $token, ['registered' => true, 'detail' => 'my.soliq.uz skrinshoti keldi', 'reason' => 'Tasdiqlandi'])->assertOk()
            ->assertJsonPath('data.komitent.status', 'manual')->assertJsonPath('data.komitent.detail', 'my.soliq.uz skrinshoti keldi')->assertJsonPath('data.ready', true);
        $this->assertSame(['missing', 'manual'], AuditLog::where('action', 'admin.pos.ofd_komitent_confirmed')->orderBy('id')->get()->map(fn (AuditLog $log) => $log->after['komitent_status'])->all());
        $this->assertSame(2, $this->adminJson('GET', '/pos/ofd/stores?scope=enabled', $token)->assertOk()->json('data.total'));

        // Off again
        $this->adminJson('POST', "/pos/ofd/stores/{$this->foreignStore->id}/switch", $token, ['enabled' => false, 'reason' => 'Tugadi'])->assertOk()
            ->assertJsonPath('data.enabled', false)->assertJsonPath('data.ready', false);
        $this->assertFalse(OfdReadiness::storeReady($this->foreignStore->fresh()));

        $this->adminJson('GET', '/pos/ofd/stores/999999', $token)->assertNotFound()->assertJsonPath('code', 'not_found');
        $this->adminJson('POST', '/pos/ofd/stores/999999/switch', $token, ['enabled' => true, 'reason' => "Yo'q"])->assertNotFound();
        $this->adminJson('POST', '/pos/ofd/stores/999999/komitent', $token, ['registered' => true, 'reason' => "Yo'q"])->assertNotFound();
    }

    public function test_a_live_check_stores_the_komitent_answer_and_keeps_the_warnings_for_the_card(): void
    {
        config(['fiscal.ofd_marketplace.txkm.commissioner_tin' => '309876543']);
        $directory = app(EmulatorDirectory::class);
        $directory->addCommitent('309876543', '305123456', now()->subYear()->toDateString(), now()->addYear()->toDateString(), null);
        $directory->setVatPayer('305123456', false);
        $directory->addMxik('10202001001000001', 'Osh', ['1500000']);
        $token = $this->admin();

        $card = $this->adminJson('GET', "/pos/ofd/stores/{$this->store->id}", $token)->assertOk()->json('data');
        $this->assertSame([null, null, '309876543', true], [$card['komitent']['status'], $card['last_check'], $card['commissioner_tin'], $card['can_enable']]);

        $checked = $this->adminJson('POST', "/pos/ofd/stores/{$this->store->id}/check", $token)->assertOk()->json('data');
        $this->assertSame('registered', $checked['komitent']['status']);
        // The store charges VAT but is no VAT payer at the committee; its package code is not one of the code's
        $this->assertSame(['warning', false], [$checked['last_check']['vat']['status'], $checked['last_check']['vat']['payer']]);
        $this->assertSame('warning', $checked['last_check']['mxik']['status']);
        $dish = collect($checked['last_check']['mxik']['problems'])->firstWhere('mxik', '10202001001000001');
        $this->assertSame(['package_mismatch', '1503985', [$this->product->id]], [$dish['problem'], $dish['package_code'], array_column($dish['products'], 'id')]);
        $this->assertSame('registered', OfdReadiness::state($this->store->fresh())['komitent_status']);
        $this->assertSame(['registered'], AuditLog::where('action', 'admin.pos.ofd_store_checked')->get()->map(fn (AuditLog $log) => $log->after['komitent_status'])->all());

        // The card afterwards (nobody is asked again)
        \Illuminate\Support\Facades\Http::fake(fn () => $this->fail('the card must not ask the tax committee'));
        $card = $this->adminJson('GET', "/pos/ofd/stores/{$this->store->id}", $token)->assertOk()->json('data');
        $this->assertSame(['registered', 'warning'], [$card['komitent']['status'], $card['last_check']['mxik']['status']]);
    }

    public function test_the_journal_lists_the_sent_receipts_without_the_signed_document_or_the_buyers_phone(): void
    {
        $order = $this->paidOrder();
        $receipt = $this->receiptsOf($order)->sole();
        // Another store's row
        $foreign = OfdMarketplaceReceipt::create([
            'store_id' => $this->foreignStore->id, 'fiscal_receipt_uuid' => (string) \Illuminate\Support\Str::uuid(), 'terminal_id' => $this->terminal->terminal_id,
            'receipt_seq' => 77, 'receipt_time' => now(), 'card' => 5_000_00, 'request_json' => '{"ExtraInfo":{"PhoneNumber":"998900000001"}}',
            'status' => OfdMarketplaceReceipt::ALLOCATED, 'uncertain' => true, 'sends' => 1,
        ]);
        $token = $this->signIn($this->makeMember(PlatformRole::OPERATOR));

        $response = $this->adminJson('GET', '/pos/ofd/receipts', $token)->assertOk();
        $this->assertNoBuyerData($response);
        $this->assertStringNotContainsString('998900000001', (string) $response->getContent());
        $this->assertSame(2, $response->json('data.total'));
        $row = collect($response->json('data.data'))->firstWhere('receipt_uuid', $receipt->uuid);
        $this->assertSame(
            [$this->store->id, $this->store->name, $order->id, $order->short_code, $this->terminal->terminal_id, 1, 0, false, '100000.00', 'accepted', false, 1, 'issued', null, 0, true, false, false, false],
            [$row['store']['id'], $row['store']['name'], $row['order']['id'], $row['order']['short_code'], $row['terminal_id'], $row['receipt_seq'], $row['kind'], $row['is_refund'], $row['amount'],
                $row['status'], $row['uncertain'], $row['sends'], $row['receipt_status'], $row['error'], $row['ofd_code'], $row['non_fiscal'], $row['retryable'], $row['rebuildable'], $row['superseded']],
        );
        $this->assertSame([$receipt->fiscal_sign, $receipt->qr_url], [$row['fiscal_sign'], $row['qr_url']]);
        $this->assertNotNull($row['accepted_at']);
        $this->assertNotNull($row['last_sent_at']);
        $this->assertEqualsCanonicalizing(
            ['id', 'receipt_uuid', 'store', 'order', 'terminal_id', 'receipt_seq', 'kind', 'is_refund', 'amount', 'vat', 'status', 'uncertain', 'may_be_registered', 'sends', 'receipt_status', 'error', 'ofd_code', 'ofd_message',
                'receipt_time', 'created_at', 'last_sent_at', 'accepted_at', 'fiscal_sign', 'qr_url', 'non_fiscal', 'retryable', 'superseded', 'payment_id', 'rebuildable', 'rebuild_refusal'],
            array_keys($row),
        );

        $ids = fn (string $query) => array_column($this->adminJson('GET', '/pos/ofd/receipts' . $query, $token)->assertOk()->json('data.data'), 'id');
        $own = OfdMarketplaceReceipt::where('fiscal_receipt_uuid', $receipt->uuid)->sole();
        $this->assertSame([$foreign->id, $own->id], $ids(''));
        $this->assertSame([$own->id], $ids('?store_id=' . $this->store->id));
        $this->assertSame([$foreign->id], $ids('?store_id=' . $this->foreignStore->id));
        $this->assertSame([$own->id], $ids('?status=accepted'));
        $this->assertSame([$foreign->id], $ids('?status=allocated'));
        $this->assertSame([$foreign->id], $ids('?uncertain=1'));
        $this->assertSame([$own->id], $ids('?uncertain=0'));
        $this->assertSame([$foreign->id], $ids('?q=77'));
        $this->assertSame([$own->id], $ids('?q=' . $receipt->uuid));
        $this->adminJson('GET', '/pos/ofd/receipts?status=nope', $token)->assertStatus(422);
    }

    public function test_retry_sends_a_failed_receipt_again_and_an_uncertain_one_with_the_very_same_bytes(): void
    {
        // Refused for good once (a field value): failed
        $this->emulator->fail(10);
        $order = $this->paidOrder();
        $receipt = $this->receiptsOf($order)->sole();
        $this->assertSame(FiscalReceiptStatus::FAILED, $receipt->status);
        $member = $this->makeMember(PlatformRole::SUPERADMIN);
        $token = $this->confirmedSession($member);

        $row = $this->adminJson('GET', '/pos/ofd/receipts?status=rejected', $token)->assertOk()->json('data.data.0');
        $this->assertSame(['rejected', 'failed', 10, true, false], [$row['status'], $row['receipt_status'], $row['ofd_code'], $row['retryable'], $row['uncertain']]);
        $this->assertNotNull($row['error']);

        $response = $this->adminJson('POST', "/pos/ofd/receipts/{$receipt->uuid}/retry", $token, ['reason' => 'OFD tuzaldi'])->assertOk()
            ->assertJsonPath('message', "Chek ro'yxatdan o'tdi.")->assertJsonPath('data.status', 'issued')->assertJsonPath('data.rows.0.status', 'accepted');
        $this->assertNoBuyerData($response);
        $this->assertSame(FiscalReceiptStatus::ISSUED, $receipt->fresh()->status);
        // The same number: one journal row, one document at the OFD
        $this->assertCount(1, $this->journal());
        $this->assertSame(1, $this->registeredAtOfd());
        $audit = AuditLog::where('action', 'admin.pos.ofd_receipt_retried')->sole();
        $this->assertSame([$member->id, $this->store->id, 'failed', 'issued', 'OFD tuzaldi'], [$audit->user_id, $audit->store_id, $audit->before['status'], $audit->after['status'], $audit->payload_json['reason']]);

        $this->adminJson('POST', "/pos/ofd/receipts/{$receipt->uuid}/retry", $token, ['reason' => 'Yana'])->assertStatus(422)->assertJsonPath('code', 'already_issued');

        // An answer that never arrived: the OFD holds the number, the row says so
        $this->emulator->loseNextAnswer();
        $second = $this->ofdOrder('click');
        $this->completeClick($second, '1946296774')->assertJsonPath('error', 0);
        $pending = $this->receiptsOf($second)->sole();
        $this->assertSame(FiscalReceiptStatus::PENDING, $pending->status);
        $uncertain = OfdMarketplaceReceipt::where('fiscal_receipt_uuid', $pending->uuid)->sole();
        $this->assertTrue($uncertain->uncertain);
        $sent = $uncertain->request_json;
        $this->assertSame([true, true], array_values(array_intersect_key($this->adminJson('GET', '/pos/ofd/receipts?uncertain=1', $token)->assertOk()->json('data.data.0'), ['uncertain' => 1, 'retryable' => 1])));

        // Time passes (the receipt would be re-timed if it were mapped again): the retry sends the stored bytes
        $this->travel(3)->hours();
        $this->adminJson('POST', "/pos/ofd/receipts/{$pending->uuid}/retry", $this->confirmedSession($member), ['reason' => 'Javob kelmagan'])->assertOk()
            ->assertJsonPath('data.status', 'issued')->assertJsonPath('data.rows.0.uncertain', false)->assertJsonPath('data.rows.0.sends', 2);
        $this->assertSame($sent, $uncertain->fresh()->request_json);
        // Still one document per order at the OFD
        $this->assertSame(2, $this->registeredAtOfd());
        $this->assertTrue(AuditLog::where('action', 'admin.pos.ofd_receipt_retried')->orderByDesc('id')->first()->payload_json['uncertain']);

        // A receipt of another driver is not an OFD receipt
        $other = \App\Domain\Fiscal\FiscalReceiptLock::outsideIssuerForTests(fn () => FiscalReceipt::forceCreate([
            'store_id' => $this->store->id, 'type' => 'sale', 'payment_form' => 'cash', 'status' => 'failed', 'driver' => 'sandbox',
            'idempotency_key' => 'till-1', 'total' => '1000.00', 'lines' => [], 'payments' => [],
        ]));
        $this->adminJson('POST', "/pos/ofd/receipts/{$other->uuid}/retry", $this->confirmedSession($member), ['reason' => 'Boshqa'])->assertNotFound()->assertJsonPath('code', 'not_found');
    }

    public function test_rebuild_issues_a_new_receipt_from_the_fixed_order_after_the_ofd_refused_the_mxik_for_good(): void
    {
        $this->emulator->rejectMxik('10202001001000001');
        $order = $this->paidOrder();
        $payment = $this->clickPayment();
        $refused = $this->receiptsOf($order)->sole();
        $this->assertSame(FiscalReceiptStatus::FAILED, $refused->status);
        $member = $this->makeMember(PlatformRole::SUPERADMIN);
        $token = $this->confirmedSession($member);

        // The sale is on the stuck list and on the journal, both offering the rebuild
        $sale = $this->adminJson('GET', '/pos/ofd/sales', $token)->assertOk()->json('data.data.0');
        $this->assertSame([$payment->id, 'failed', ['ofd_rejected'], $refused->uuid, true, null, $order->short_code, '100000.00'],
            [$sale['payment_id'], $sale['status'], array_column($sale['problems'], 'code'), $sale['receipt_uuid'], $sale['rebuildable'], $sale['rebuild_refusal'], $sale['order']['short_code'], $sale['amount']]);
        $row = $this->adminJson('GET', '/pos/ofd/receipts', $token)->assertOk()->json('data.data.0');
        $this->assertSame(['rejected', 30, $payment->id, true, true], [$row['status'], $row['ofd_code'], $row['payment_id'], $row['rebuildable'], $row['retryable']]);

        // A retry sends the receipt as it was written: the same wrong code, refused again
        $this->product->forceFill(['mxik_code' => self::FIXED_MXIK])->save();
        $this->adminJson('POST', "/pos/ofd/receipts/{$refused->uuid}/retry", $token, ['reason' => 'Sinab ko\'ramiz'])->assertOk()->assertJsonPath('data.status', 'failed');
        $this->assertSame(0, $this->registeredAtOfd());

        // Built again from the order: the fixed code, a new receipt and a new number, registered
        $response = $this->adminJson('POST', "/pos/ofd/sales/{$payment->id}/rebuild", $token, ['reason' => 'MXIK tuzatildi'])->assertOk()
            ->assertJsonPath('data.status', 'issued')->assertJsonPath('data.rebuilt', 1)->assertJsonPath('data.rows.0.status', 'accepted')->assertJsonPath('data.rows.0.receipt_seq', 2);
        $this->assertNoBuyerData($response);
        $receipts = $this->receiptsOf($order);
        $this->assertSame([["ofd:{$payment->id}:sale", FiscalReceiptStatus::FAILED], ["ofd:{$payment->id}:sale:r1", FiscalReceiptStatus::ISSUED]],
            $receipts->map(fn (FiscalReceipt $receipt) => [$receipt->idempotency_key, $receipt->status])->all());
        $new = $receipts->last();
        $this->assertSame($new->uuid, $response->json('data.receipt_uuid'));
        $this->assertSame(self::FIXED_MXIK, $this->registered(2)['Items'][0]['SPIC']);
        $this->assertNull($this->emulator->accepted($this->terminal->terminal_id, 1));
        // The payment follows the new receipt
        $fiscal = $payment->fresh()->payload['fiscal'];
        $this->assertSame(['recorded', [], $new->uuid], [$fiscal['status'], $fiscal['problems'], $fiscal['receipt_uuid']]);
        $audit = AuditLog::where('action', 'admin.pos.ofd_sale_rebuilt')->sole();
        $this->assertSame([$member->id, $this->store->id, 'issued', $payment->id, 1, 'MXIK tuzatildi'],
            [$audit->user_id, $audit->store_id, $audit->after['status'], $audit->payload_json['payment_id'], $audit->payload_json['rebuilt'], $audit->payload_json['reason']]);

        // One sale — one receipt: nothing more can be built, and the old receipt can never be sent again
        $this->adminJson('POST', "/pos/ofd/sales/{$payment->id}/rebuild", $token, ['reason' => 'Yana'])->assertStatus(422)->assertJsonPath('code', 'already_issued');
        $this->adminJson('POST', "/pos/ofd/receipts/{$refused->uuid}/retry", $token, ['reason' => 'Eski'])->assertStatus(422)->assertJsonPath('code', 'superseded');
        $old = collect($this->adminJson('GET', '/pos/ofd/receipts', $token)->assertOk()->json('data.data'))->firstWhere('receipt_uuid', $refused->uuid);
        $this->assertSame([true, false, false], [$old['superseded'], $old['retryable'], $old['rebuildable']]);
        // Not through the owner's "Qayta yuborish" either (the gateway refuses it before anything is sent)
        $sentBefore = OfdMarketplaceReceipt::sum('sends');
        $again = app(FiscalService::class)->retryNow($refused->fresh());
        $this->assertSame(FiscalReceiptStatus::FAILED, $again->status);
        $this->assertStringContainsString('qayta tuzilgan', (string) $again->error);
        $this->assertSame((int) $sentBefore, (int) OfdMarketplaceReceipt::sum('sends'));
        $this->assertNull($this->emulator->accepted($this->terminal->terminal_id, 3));
        $this->assertSame('recorded', $payment->fresh()->payload['fiscal']['status'], 'the old receipt no longer speaks for the payment');
        $this->assertSame(0, $this->adminJson('GET', '/pos/ofd/sales', $token)->assertOk()->json('data.total'));
        $this->assertSame(0, $this->clickHttpSent());
    }

    public function test_rebuild_writes_the_receipt_of_a_blocked_sale_once_the_store_fixed_its_data(): void
    {
        $order = $this->ofdOrder('click');
        $this->product->forceFill(['package_code' => null])->save();
        $this->completeClick($order)->assertJsonPath('error', 0);
        $payment = $this->clickPayment();
        $this->assertCount(0, $this->receiptsOf($order));
        $token = $this->admin();

        $overview = $this->adminJson('GET', '/pos/ofd/overview', $token)->assertOk();
        $this->assertSame(1, $overview->json('data.receipts.blocked'));
        $response = $this->adminJson('GET', '/pos/ofd/sales?status=blocked', $token)->assertOk();
        $this->assertNoBuyerData($response);
        $this->assertStringNotContainsString((string) $this->customer->name, (string) $response->getContent());
        $sale = $response->json('data.data.0');
        $this->assertSame([$payment->id, $this->store->id, 'blocked', ['package_code_missing'], null, true, 'click'],
            [$sale['payment_id'], $sale['store']['id'], $sale['status'], array_column($sale['problems'], 'code'), $sale['receipt_uuid'], $sale['rebuildable'], $sale['provider']]);
        $this->assertSame([], $this->adminJson('GET', '/pos/ofd/sales?status=failed', $token)->assertOk()->json('data.data'));
        $this->assertSame([], $this->adminJson('GET', '/pos/ofd/sales?store_id=' . $this->foreignStore->id, $token)->assertOk()->json('data.data'));

        // Not fixed yet: refused, with what is missing; nothing is written or sent
        $this->adminJson('POST', "/pos/ofd/sales/{$payment->id}/rebuild", $token, ['reason' => 'Sinov'])->assertStatus(422)
            ->assertJsonPath('code', 'still_blocked')->assertJsonPath('data.problems.0.code', 'package_code_missing');
        $this->assertCount(0, $this->receiptsOf($order));
        // Review N8: the refused attempt is on record with its code
        $refused = AuditLog::where('action', 'admin.pos.ofd_sale_rebuilt')->sole();
        $this->assertSame(['still_blocked', 422, $payment->id, 'Sinov', $this->store->id], [$refused->payload_json['refused'], $refused->payload_json['status'], $refused->payload_json['payment_id'], $refused->payload_json['reason'], $refused->store_id]);

        $this->product->forceFill(['package_code' => '1503985'])->save();
        $this->adminJson('POST', "/pos/ofd/sales/{$payment->id}/rebuild", $token, ['reason' => "Qadoq kodi to'ldirildi"])->assertOk()
            ->assertJsonPath('data.status', 'issued')->assertJsonPath('data.rebuilt', 0)->assertJsonPath('data.rows.0.receipt_seq', 1);
        $receipt = $this->receiptsOf($order)->sole();
        $this->assertSame(["ofd:{$payment->id}:sale", FiscalReceiptStatus::ISSUED], [$receipt->idempotency_key, $receipt->status]);
        $this->assertSame(1, $this->registeredAtOfd());
        $this->assertSame('recorded', $payment->fresh()->payload['fiscal']['status']);
        $this->assertSame(0, $this->adminJson('GET', '/pos/ofd/sales', $token)->assertOk()->json('data.total'));

        $this->adminJson('POST', '/pos/ofd/sales/999999999/rebuild', $token, ['reason' => "Yo'q"])->assertNotFound()->assertJsonPath('code', 'not_found');
    }

    public function test_rebuild_is_refused_while_the_ofd_holds_or_may_hold_a_number_of_the_sale(): void
    {
        $member = $this->makeMember(PlatformRole::SUPERADMIN);
        $token = $this->confirmedSession($member);
        $rebuild = function (int $paymentId) use (&$token) {
            return $this->adminJson('POST', "/pos/ofd/sales/{$paymentId}/rebuild", $token, ['reason' => 'Qayta tuzish']);
        };

        // Accepted: never a second receipt
        $order = $this->paidOrder('1946296773');
        $accepted = $this->clickPayment('1946296773');
        $rebuild($accepted->id)->assertStatus(422)->assertJsonPath('code', 'already_issued');
        // Even if the receipt row were marked failed by mistake, the accepted journal row decides
        FiscalReceipt::where('uuid', $this->receiptsOf($order)->sole()->uuid)->update(['status' => 'failed']);
        $rebuild($accepted->id)->assertStatus(422)->assertJsonPath('code', 'already_issued');

        // Uncertain: a send without an answer. While the retries run it is in progress
        $this->emulator->loseNextAnswer();
        $second = $this->ofdOrder('click');
        $this->completeClick($second, '1946296774')->assertJsonPath('error', 0);
        $uncertain = $this->clickPayment('1946296774');
        $pending = $this->receiptsOf($second)->sole();
        $this->assertSame(FiscalReceiptStatus::PENDING, $pending->status);
        $rebuild($uncertain->id)->assertStatus(422)->assertJsonPath('code', 'in_progress');
        // The retries run out without an answer (the fiscal core gives up after its last attempt): failed, the number
        // still unanswered
        config(['fiscal.retry.max_attempts' => 2]);
        $this->emulator->loseNextAnswer();
        $this->sweepAfter(30);
        $token = $this->confirmedSession($member);
        $this->assertSame(FiscalReceiptStatus::FAILED, $pending->fresh()->status);
        $this->assertTrue(OfdMarketplaceReceipt::where('fiscal_receipt_uuid', $pending->uuid)->sole()->uncertain);
        $refusal = $rebuild($uncertain->id)->assertStatus(422)->assertJsonPath('code', 'may_be_registered');
        $this->assertStringContainsString('chek raqami 2', $refusal->json('message'));
        $row = collect($this->adminJson('GET', '/pos/ofd/receipts?uncertain=1', $token)->assertOk()->json('data.data'))->sole();
        $this->assertSame([false, true, $uncertain->id], [$row['rebuildable'], $row['retryable'], $row['payment_id']]);
        $this->assertStringContainsString("ro'yxatdan o'tgan bo'lishi mumkin", $row['rebuild_refusal']);

        // A number the OFD has not refused for good (it only said "later" until the retries ran out): the retry is the
        // way, not a new receipt
        config(['fiscal.retry.max_attempts' => 1]);
        $this->emulator->fail(11);
        $third = $this->ofdOrder('click');
        $this->completeClick($third, '1946296776')->assertJsonPath('error', 0);
        $later = $this->clickPayment('1946296776');
        $open = OfdMarketplaceReceipt::where('fiscal_receipt_uuid', $this->receiptsOf($third)->sole()->uuid)->sole();
        $this->assertSame([FiscalReceiptStatus::FAILED, 'allocated', false, false], [$this->receiptsOf($third)->sole()->status, $open->status, $open->uncertain, $open->may_be_registered]);
        $rebuild($later->id)->assertStatus(422)->assertJsonPath('code', 'number_open');
        config(['fiscal.retry.max_attempts' => 12]);

        // Nothing was written or sent by any refusal
        $this->assertCount(3, FiscalReceipt::where('driver', OfdMarketplace::DRIVER)->get());
        $this->assertCount(3, $this->journal());
        $this->assertSame(3, (int) $this->terminal->fresh()->last_receipt_seq);
        // Review N8: every refused attempt is on record with its code, none as a rebuild that happened
        $this->assertSame(['already_issued', 'already_issued', 'in_progress', 'may_be_registered', 'number_open'],
            AuditLog::where('action', 'admin.pos.ofd_sale_rebuilt')->orderBy('id')->get()->map(fn (AuditLog $log) => $log->payload_json['refused'] ?? 'done')->all());
        $this->assertSame([422], AuditLog::where('action', 'admin.pos.ofd_sale_rebuilt')->get()->map(fn (AuditLog $log) => $log->payload_json['status'] ?? 200)->unique()->values()->all());

        // Not an OFD order, not paid
        $this->store->forceFill(['fiscal_settings' => ['enabled' => true, 'driver' => 'sandbox']])->save();
        $plain = $this->checkout($this->customer, 1, 'click');
        $this->assertNotSame('ofd_marketplace', $plain->fresh()->fiscal_route);
        $this->completeClick($plain, '1946296775');
        $rebuild($this->clickPayment('1946296775')->id)->assertStatus(422)->assertJsonPath('code', 'not_ofd_order');
        \App\Models\Payment::whereKey($accepted->id)->update(['status' => 'refunded']);
        $rebuild($accepted->id)->assertStatus(422)->assertJsonPath('code', 'not_paid');
    }

    /**
     * Step D review B1 (reproduced there): the answer to the first send is lost (the OFD holds number 1), the team's
     * retry is then refused for good. The number stays "may be registered": no rebuild, whoever asks and however the
     * row looks otherwise, so the OFD never holds two receipts of one payment.
     */
    public function test_a_number_refused_after_a_lost_answer_is_never_rebuilt(): void
    {
        $this->emulator->loseNextAnswer();
        $order = $this->paidOrder();
        $payment = $this->clickPayment();
        $receipt = $this->receiptsOf($order)->sole();
        $this->assertSame(FiscalReceiptStatus::PENDING, $receipt->status);
        $this->assertNotNull($this->emulator->accepted($this->terminal->terminal_id, 1));
        $member = $this->makeMember(PlatformRole::SUPERADMIN);
        $token = $this->confirmedSession($member);

        $this->emulator->fail(10);
        $retried = $this->adminJson('POST', "/pos/ofd/receipts/{$receipt->uuid}/retry", $token, ['reason' => 'Javob kelmagan'])->assertOk()
            ->assertJsonPath('data.status', 'failed')->assertJsonPath('data.rows.0.status', 'rejected')
            ->assertJsonPath('data.rows.0.uncertain', false)->assertJsonPath('data.rows.0.may_be_registered', true)
            ->assertJsonPath('data.rows.0.rebuildable', false);
        $this->assertStringContainsString("ro'yxatdan o'tgan bo'lishi mumkin", (string) $retried->json('data.error'));
        $this->assertStringContainsString("ro'yxatdan o'tgan bo'lishi mumkin", (string) $retried->json('data.rows.0.rebuild_refusal'));

        $refusal = $this->adminJson('POST', "/pos/ofd/sales/{$payment->id}/rebuild", $token, ['reason' => 'Qayta tuzish'])->assertStatus(422)->assertJsonPath('code', 'may_be_registered');
        $this->assertStringContainsString('chek raqami 1', $refusal->json('message'));
        app(\App\Domain\Fiscal\Ofd\IssueOfdMarketplaceReceipt::class, ['paymentId' => (int) $payment->id])->handle(app(\App\Domain\Fiscal\Ofd\OfdMarketplaceOrders::class));

        // One receipt, one number, one document at the OFD
        $this->assertSame($receipt->uuid, $this->receiptsOf($order)->sole()->uuid);
        $this->assertCount(1, $this->journal());
        $this->assertSame(1, $this->registeredAtOfd());
        $this->assertSame(1, (int) $this->terminal->fresh()->last_receipt_seq);
        $sale = $this->adminJson('GET', '/pos/ofd/sales', $token)->assertOk()->json('data.data.0');
        $this->assertSame([$payment->id, false], [$sale['payment_id'], $sale['rebuildable']]);

        // The journal names such rows and finds them
        $ids = fn (string $query) => array_column($this->adminJson('GET', '/pos/ofd/receipts' . $query, $token)->assertOk()->json('data.data'), 'receipt_uuid');
        $this->assertSame([$receipt->uuid], $ids('?may_be_registered=1'));
        $this->assertSame([], $ids('?may_be_registered=0'));
        $this->assertSame(1, $this->adminJson('GET', '/pos/ofd/overview', $token)->assertOk()->json('data.receipts.uncertain'));

        // The way out is the same number: the stored document again, accepted, and the doubt is over
        $stored = OfdMarketplaceReceipt::where('fiscal_receipt_uuid', $receipt->uuid)->sole()->request_json;
        $this->travel(3)->hours();
        $this->adminJson('POST', "/pos/ofd/receipts/{$receipt->uuid}/retry", $this->confirmedSession($member), ['reason' => 'OFD tuzaldi'])->assertOk()
            ->assertJsonPath('data.status', 'issued')->assertJsonPath('data.rows.0.may_be_registered', false)->assertJsonPath('data.rows.0.receipt_seq', 1);
        $this->assertSame($stored, OfdMarketplaceReceipt::where('fiscal_receipt_uuid', $receipt->uuid)->sole()->request_json);
        $this->assertSame(1, $this->registeredAtOfd());
        $this->assertSame('recorded', $payment->fresh()->payload['fiscal']['status']);
    }

    public function test_after_a_rebuild_refunds_and_replays_follow_the_new_receipt_only(): void
    {
        $this->emulator->rejectMxik('10202001001000001');
        $order = $this->paidOrder();
        $payment = $this->clickPayment();
        $old = $this->receiptsOf($order)->sole();
        $token = $this->admin();
        $this->product->forceFill(['mxik_code' => self::FIXED_MXIK])->save();
        $this->adminJson('POST', "/pos/ofd/sales/{$payment->id}/rebuild", $token, ['reason' => 'MXIK tuzatildi'])->assertOk()->assertJsonPath('data.status', 'issued');
        $new = $this->receiptsOf($order, 'sale')->last();
        $this->assertSame(["ofd:{$payment->id}:sale:r1", FiscalReceiptStatus::ISSUED], [$new->idempotency_key, $new->status]);

        // The payment's events and jobs come again: the rebuilt receipt stands, nothing is written or sent
        $this->replay($payment);
        $this->assertCount(2, $this->receiptsOf($order));
        $this->assertCount(2, $this->journal());
        $this->assertSame([2, 1], [(int) $this->terminal->fresh()->last_receipt_seq, $this->emulator->accepted($this->terminal->terminal_id, 1) === null ? 1 : 0]);
        $this->assertSame(['recorded', $new->uuid], [$payment->fresh()->payload['fiscal']['status'], $payment->fresh()->payload['fiscal']['receipt_uuid']]);

        // A refund is against the receipt the OFD holds, never against the one built over
        $this->approveRefund($order, '30000');
        $refund = $this->receiptsOf($order, 'refund')->sole();
        $this->assertSame([$new->id, "ofd:{$new->uuid}:refund:3000000", FiscalReceiptStatus::ISSUED, '30000.00'], [$refund->original_receipt_id, $refund->idempotency_key, $refund->status, $refund->total]);
        $this->assertSame(0, FiscalReceipt::where('original_receipt_id', $old->id)->count());
        $info = $this->registered(3);
        $this->assertSame([1, '2', $new->fiscal_sign], [$info['IsRefund'], (string) $info['RefundInfo']['ReceiptSeq'], $info['RefundInfo']['FiscalSign']]);
        \App\Domain\Fiscal\Ofd\IssueOfdMarketplaceRefund::dispatchSync((int) $order->id);
        $this->assertCount(3, $this->receiptsOf($order));
    }

    public function test_a_rebuilt_receipt_that_failed_too_is_followed_by_a_second_rebuild_and_the_old_ones_are_never_sent(): void
    {
        $this->emulator->rejectMxik('10202001001000001');
        $order = $this->paidOrder();
        $payment = $this->clickPayment();
        $first = $this->receiptsOf($order)->sole();
        $member = $this->makeMember(PlatformRole::SUPERADMIN);
        $token = $this->confirmedSession($member);

        // Built again before the code was fixed: refused again
        $this->adminJson('POST', "/pos/ofd/sales/{$payment->id}/rebuild", $token, ['reason' => 'Shoshildik'])->assertOk()
            ->assertJsonPath('data.status', 'failed')->assertJsonPath('data.rebuilt', 1)->assertJsonPath('data.rows.0.status', 'rejected');
        $second = $this->receiptsOf($order)->last();
        $this->assertSame(["ofd:{$payment->id}:sale:r1", FiscalReceiptStatus::FAILED], [$second->idempotency_key, $second->status]);

        // A replay while :r1 is failed writes nothing and sends nothing
        $sends = (int) OfdMarketplaceReceipt::sum('sends');
        $this->replay($payment);
        $this->assertCount(2, $this->receiptsOf($order));
        $this->assertSame([2, $sends], [$this->journal()->count(), (int) OfdMarketplaceReceipt::sum('sends')]);
        $this->assertSame(['failed', $second->uuid], [$payment->fresh()->payload['fiscal']['status'], $payment->fresh()->payload['fiscal']['receipt_uuid']]);

        // The receipt built over is not sent by any "Qayta yuborish": the OFD screen's, the fiscal journal's, the owner's
        $this->adminJson('POST', "/pos/ofd/receipts/{$first->uuid}/retry", $token, ['reason' => 'Eski'])->assertStatus(422)->assertJsonPath('code', 'superseded');
        $this->assertSame('superseded', AuditLog::where('action', 'admin.pos.ofd_receipt_retried')->sole()->payload_json['refused']);
        $generic = $this->adminJson('POST', "/pos/fiscal-receipts/{$first->uuid}/retry", $token, ['reason' => 'Eski'])->assertOk()->assertJsonPath('data.status', 'failed');
        $this->assertStringContainsString('qayta tuzilgan', (string) $generic->json('message'));
        $owner = $this->as($this->owner, 'POST', "/api/v1/owner/fiscal/receipts/{$first->uuid}/retry")->assertOk()->assertJsonPath('data.status', 'failed');
        $this->assertStringContainsString('qayta tuzilgan', (string) $owner->json('message'));
        $this->assertSame([2, $sends, 0], [$this->journal()->count(), (int) OfdMarketplaceReceipt::sum('sends'), $this->registeredAtOfd()]);
        $this->assertSame($second->uuid, $payment->fresh()->payload['fiscal']['receipt_uuid'], 'the old receipt no longer speaks for the payment');

        // Fixed: the second rebuild follows the first
        $this->product->forceFill(['mxik_code' => self::FIXED_MXIK])->save();
        $this->adminJson('POST', "/pos/ofd/sales/{$payment->id}/rebuild", $token, ['reason' => 'MXIK tuzatildi'])->assertOk()
            ->assertJsonPath('data.status', 'issued')->assertJsonPath('data.rebuilt', 2)->assertJsonPath('data.rows.0.receipt_seq', 3);
        $this->assertSame(["ofd:{$payment->id}:sale", "ofd:{$payment->id}:sale:r1", "ofd:{$payment->id}:sale:r2"], $this->receiptsOf($order)->pluck('idempotency_key')->all());
        $this->assertSame([null, null, true], [$this->emulator->accepted($this->terminal->terminal_id, 1), $this->emulator->accepted($this->terminal->terminal_id, 2), $this->emulator->accepted($this->terminal->terminal_id, 3) !== null]);
        // Now :r1 is built over as well
        $this->adminJson('POST', "/pos/ofd/receipts/{$second->uuid}/retry", $token, ['reason' => 'Eski'])->assertStatus(422)->assertJsonPath('code', 'superseded');
        $this->adminJson('POST', "/pos/ofd/sales/{$payment->id}/rebuild", $token, ['reason' => 'Yana'])->assertStatus(422)->assertJsonPath('code', 'already_issued');
        $this->assertSame(3, (int) $this->terminal->fresh()->last_receipt_seq);
    }

    public function test_rebuild_after_a_number_replaced_on_a_new_vfm_and_of_a_receipt_that_never_got_a_number(): void
    {
        $member = $this->makeMember(PlatformRole::SUPERADMIN);
        $token = $this->confirmedSession($member);
        config(['fiscal.retry.max_attempts' => 1]);

        // (a) The receipt never got a number: no VFM was active when it was sent, and the retries ran out
        $order = $this->ofdOrder('click');
        OfdTerminal::whereKey($this->terminal->id)->update(['status' => OfdTerminal::RETIRED]);
        $this->completeClick($order, '1946296773')->assertJsonPath('error', 0);
        $payment = $this->clickPayment('1946296773');
        $numberless = $this->receiptsOf($order)->sole();
        $this->assertSame([FiscalReceiptStatus::FAILED, 0], [$numberless->status, $this->journal()->count()]);
        OfdTerminal::whereKey($this->terminal->id)->update(['status' => OfdTerminal::ACTIVE]);
        $sale = $this->adminJson('GET', '/pos/ofd/sales', $token)->assertOk()->json('data.data.0');
        $this->assertSame([$payment->id, 'failed', true], [$sale['payment_id'], $sale['status'], $sale['rebuildable']]);
        $this->adminJson('POST', "/pos/ofd/sales/{$payment->id}/rebuild", $token, ['reason' => 'VFM yoqildi'])->assertOk()
            ->assertJsonPath('data.status', 'issued')->assertJsonPath('data.rebuilt', 1)->assertJsonPath('data.rows.0.receipt_seq', 1);
        $this->assertSame(1, $this->registeredAtOfd());

        // (b) A number the OFD only postponed (code 11) on a VFM that was then replaced: the next send takes a number
        // of the new VFM and the old row is `replaced`; refused there for good, the sale may be built again
        $this->emulator->fail(11);
        $second = $this->ofdOrder('click');
        $this->completeClick($second, '1946296774')->assertJsonPath('error', 0);
        $later = $this->clickPayment('1946296774');
        $receipt = $this->receiptsOf($second)->sole();
        $this->assertSame([FiscalReceiptStatus::FAILED, 'allocated', false], [$receipt->status, $this->journal()->last()->status, $this->journal()->last()->uncertain]);
        $newVfm = $this->installTerminal();
        $this->assertSame([OfdTerminal::RETIRED, OfdTerminal::ACTIVE], [$this->terminal->fresh()->status, $newVfm->fresh()->status]);
        $this->emulator->fail(10);
        $this->adminJson('POST', "/pos/ofd/receipts/{$receipt->uuid}/retry", $token, ['reason' => 'Yangi VFM'])->assertOk()->assertJsonPath('data.status', 'failed');
        $rows = OfdMarketplaceReceipt::where('fiscal_receipt_uuid', $receipt->uuid)->orderBy('id')->get();
        $this->assertSame([[$this->terminal->terminal_id, 'replaced'], [$newVfm->terminal_id, 'rejected']], $rows->map(fn (OfdMarketplaceReceipt $row) => [$row->terminal_id, $row->status])->all());
        $this->assertFalse($rows->contains(fn (OfdMarketplaceReceipt $row) => $row->mayHoldNumber()));

        $this->adminJson('POST', "/pos/ofd/sales/{$later->id}/rebuild", $token, ['reason' => 'Qayta tuzish'])->assertOk()
            ->assertJsonPath('data.status', 'issued')->assertJsonPath('data.rebuilt', 1)->assertJsonPath('data.rows.0.terminal_id', $newVfm->terminal_id)->assertJsonPath('data.rows.0.receipt_seq', 2);
        $this->assertNotNull($this->emulator->accepted($newVfm->terminal_id, 2));
        $this->assertNull($this->emulator->accepted($newVfm->terminal_id, 1));
        $this->assertNull($this->emulator->accepted($this->terminal->terminal_id, 2));
    }

    public function test_a_rebuild_that_meets_a_locked_receipt_is_answered_as_in_progress(): void
    {
        $this->emulator->rejectMxik('10202001001000001');
        $this->paidOrder();
        $payment = $this->clickPayment();
        $token = $this->admin();
        // Another rebuild or a retry holds the receipt's rows: PostgreSQL answers lock_not_available (55P03)
        $locked = new \Illuminate\Database\QueryException('pgsql', 'select * from "fiscal_receipts" for update', [], new \PDOException('SQLSTATE[55P03]: Lock not available', 0));
        (function () { $this->code = '55P03'; })->call($locked);
        $this->mock(\App\Domain\Fiscal\Ofd\OfdSaleRebuild::class, function ($mock) use ($locked) {
            $mock->shouldReceive('rebuild')->once()->andThrow($locked);
            $mock->shouldReceive('refusal')->andReturn(null);
        });

        $response = $this->adminJson('POST', "/pos/ofd/sales/{$payment->id}/rebuild", $token, ['reason' => 'Qayta tuzish'])->assertStatus(422)->assertJsonPath('code', 'in_progress');
        $this->assertStringNotContainsString('fiscal_receipts', (string) $response->getContent());
        $this->assertSame('in_progress', AuditLog::where('action', 'admin.pos.ofd_sale_rebuilt')->sole()->payload_json['refused']);
    }

    public function test_a_receipt_built_over_while_its_send_was_under_way_is_not_sent(): void
    {
        $this->emulator->rejectMxik('10202001001000001');
        $order = $this->paidOrder();
        $payment = $this->clickPayment();
        $old = $this->receiptsOf($order)->sole();
        $this->emulator->rejectMxik('00000000000000000');

        // The send of the old receipt is past the first check when the sale is built again (a stalled worker past its
        // lease): the signer is the last step before the request, so the rebuild is made to land right there
        $signer = new class extends \App\Domain\Fiscal\Ofd\OfdSigner {
            public ?\Closure $before = null;

            public function sign(string $json, OfdTerminal $terminal): string
            {
                $before = $this->before;
                $this->before = null;
                $before !== null && $before();

                return parent::sign($json, $terminal);
            }
        };
        $signer->before = function () use ($old, $payment) {
            $later = $old->replicate(['id']);
            \App\Domain\Fiscal\FiscalReceiptLock::outsideIssuerForTests(fn () => $later->forceFill(['uuid' => (string) \Illuminate\Support\Str::uuid(), 'idempotency_key' => "ofd:{$payment->id}:sale:r1", 'status' => FiscalReceiptStatus::PENDING])->save());
        };
        $this->app->instance(\App\Domain\Fiscal\Ofd\OfdSigner::class, $signer);
        foreach ([\App\Domain\Fiscal\Gateways\FiscalGatewayManager::class, FiscalService::class, \App\Domain\Fiscal\FiscalIssuer::class, \App\Domain\Fiscal\Ofd\OfdMarketplaceGateway::class] as $resolved) {
            $this->app->forgetInstance($resolved);
        }

        $sends = (int) OfdMarketplaceReceipt::sum('sends');
        $posts = Http::recorded(fn ($request) => str_contains($request->url(), '/emp/v3/receipt'))->count();
        $again = app(FiscalService::class)->retryNow($old->fresh());

        $this->assertNull($signer->before, 'the old receipt reached the signer');
        $this->assertSame(FiscalReceiptStatus::FAILED, $again->status, (string) $again->error);
        $this->assertStringContainsString('qayta tuzilgan', (string) $again->error);
        $this->assertSame($sends, (int) OfdMarketplaceReceipt::sum('sends'));
        $this->assertSame($posts, Http::recorded(fn ($request) => str_contains($request->url(), '/emp/v3/receipt'))->count());
        $this->assertSame(0, $this->registeredAtOfd());
        $row = OfdMarketplaceReceipt::where('fiscal_receipt_uuid', $old->uuid)->sole();
        $this->assertSame(['rejected', false, false], [$row->status, $row->uncertain, $row->may_be_registered]);
    }

    public function test_no_screen_shows_the_buyers_data_or_where_the_keys_are_kept(): void
    {
        \Illuminate\Support\Facades\Log::spy();
        $this->paidOrder();
        app(\App\Domain\Fiscal\Ofd\OfdDailyReportSender::class)->send($this->terminal, now()->setTimezone('Asia/Tashkent')->toDateString());
        // The key file is gone: the screens and the alert name the file, never the directory
        unlink("{$this->ofdKeyDir}/{$this->terminal->key_name}" . \App\Domain\Fiscal\Ofd\OfdSigner::KEY_EXTENSION);
        $token = $this->admin();

        $overview = $this->adminJson('GET', '/pos/ofd/overview', $token)->assertOk();
        $problem = collect($overview->json('data.problems'))->firstWhere('code', 'key_mismatch');
        $this->assertStringContainsString($this->terminal->key_name . '.key', $problem['text']);
        $this->assertSame($this->terminal->key_name, $overview->json('data.terminals.0.key_name'));
        $responses = [
            $overview,
            $this->adminJson('GET', '/pos/ofd/stores', $token)->assertOk(),
            $this->adminJson('GET', "/pos/ofd/stores/{$this->store->id}", $token)->assertOk(),
            $this->adminJson('POST', "/pos/ofd/stores/{$this->store->id}/check", $token)->assertOk(),
            $this->adminJson('GET', '/pos/ofd/receipts', $token)->assertOk(),
            $this->adminJson('GET', '/pos/ofd/sales', $token)->assertOk(),
            $this->adminJson('GET', '/pos/ofd/daily-reports', $token)->assertOk()->assertJsonPath('data.total', 1),
            $this->as($this->owner, 'GET', '/api/v1/owner/fiscal/ofd-marketplace')->assertOk()->assertJsonPath('data.available', true),
        ];
        foreach ($responses as $response) {
            $this->assertNoBuyerData($response);
        }

        // The alert the team reads in the control centre: the same rule
        $rule = \App\Models\AlertRule::ensureAll()['ofd_marketplace'];
        $findings = collect(app(\App\Services\Admin\Monitoring\Checks\OfdCertificateCheck::class)->findings($rule))->keyBy(fn ($finding) => $finding->subjectKey);
        $this->assertStringContainsString($this->terminal->key_name . '.key', $findings['key']->title);
        $this->assertStringNotContainsString($this->ofdKeyDir, json_encode([$findings['key']->title, $findings['key']->details], JSON_UNESCAPED_SLASHES));
        // The server's log is where the directory is named (for whoever fixes the mount), once in a while
        \Illuminate\Support\Facades\Log::shouldHaveReceived('error')->withArgs(fn (string $message, array $context = []) => str_contains($message, 'VFM private key') && ($context['key_dir'] ?? null) === $this->ofdKeyDir)->once();
    }

    /**
     * Review S2 (C1): a Click or Payme payment of a cancelled order stays `paid` (the money goes back by hand in the
     * provider's cabinet), so no refund event ever comes: the OFD keeps the sale without a refund. The alert names it
     * and the team issues the refund receipt once the money is back.
     */
    public function test_a_cancelled_order_refunded_by_hand_gets_its_refund_receipt_from_the_team(): void
    {
        $order = $this->paidOrder();
        $payment = $this->clickPayment();
        $sale = $this->receiptsOf($order, 'sale')->sole();
        $member = $this->makeMember(PlatformRole::SUPERADMIN);
        $token = $this->confirmedSession($member);
        $manual = fn (int $paymentId, string $reason = "Click kabinetida qaytarildi") => $this->adminJson('POST', "/pos/ofd/sales/{$paymentId}/manual-refund", $token, ['reason' => $reason]);
        $alert = function (): array {
            app(\App\Domain\Fiscal\Ofd\OfdReconciliation::class)->summary(true);

            return collect(app(\App\Services\Admin\Monitoring\Checks\OfdCertificateCheck::class)->findings(\App\Models\AlertRule::ensureAll()['ofd_marketplace']))
                ->keyBy(fn ($finding) => $finding->subjectKey)->all();
        };

        // Not cancelled: nothing to refund, nothing listed
        $manual($payment->id)->assertStatus(422)->assertJsonPath('code', 'not_manual_refund');
        $this->assertSame([], $alert());

        app(\App\Services\Order\OrderStatusService::class)->transition($order->fresh(), \App\Enums\OrderStatus::CANCELED, $this->owner, ['cancel_reason' => \App\Enums\CancelReason::OUT_OF_STOCK]);
        $this->assertSame([\App\Enums\PaymentStatus::PAID, true], [$payment->fresh()->status, $payment->fresh()->payload['manual_refund_required']]);
        $this->assertCount(0, $this->receiptsOf($order, 'refund'), 'no refund event came: the payment is still paid');

        // The alert and the screen name it
        $finding = $alert()['manual_refund'];
        $this->assertSame(['warning', 1, [['payment_id' => $payment->id, 'order_id' => $order->id, 'store_id' => $this->store->id]]], [$finding->severity, $finding->details['count'], $finding->details['payments']]);
        $this->assertSame(1, $this->adminJson('GET', '/pos/ofd/overview', $token)->assertOk()->json('data.receipts.manual_refunds'));
        $list = $this->adminJson('GET', '/pos/ofd/sales?status=manual_refund', $token)->assertOk();
        $this->assertNoBuyerData($list);
        $row = $list->json('data.data.0');
        $this->assertSame([$payment->id, 'manual_refund', $sale->uuid, false, 'click', '100000.00', $order->short_code],
            [$row['payment_id'], $row['status'], $row['receipt_uuid'], $row['rebuildable'], $row['provider'], $row['amount'], $row['order']['short_code']]);
        $this->assertSame(0, $this->adminJson('GET', '/pos/ofd/sales', $token)->assertOk()->json('data.total'), 'not a stuck sale');
        $this->assertSame(0, $this->adminJson('GET', '/pos/ofd/sales?status=manual_refund&store_id=' . $this->foreignStore->id, $token)->assertOk()->json('data.total'));

        // A reason is required; then the refund receipt of the whole payment, against the sale
        $this->adminJson('POST', "/pos/ofd/sales/{$payment->id}/manual-refund", $token, [])->assertStatus(422);
        $this->assertCount(0, $this->receiptsOf($order, 'refund'));
        $response = $manual($payment->id)->assertOk()->assertJsonPath('data.status', 'issued')->assertJsonPath('data.amount', '100000.00')
            ->assertJsonPath('data.rows.0.is_refund', true)->assertJsonPath('data.rows.0.receipt_seq', 2);
        $this->assertNoBuyerData($response);
        $refund = $this->receiptsOf($order, 'refund')->sole();
        $this->assertSame([$refund->uuid, $sale->id, "ofd:{$sale->uuid}:refund:10000000", FiscalReceiptStatus::ISSUED, '100000.00'],
            [$response->json('data.receipt_uuid'), $refund->original_receipt_id, $refund->idempotency_key, $refund->status, $refund->total]);
        $info = $this->registered(2);
        $this->assertSame([1, 10000000, '1'], [$info['IsRefund'], $info['ReceivedCard'], (string) $info['RefundInfo']['ReceiptSeq']]);
        $fiscal = $payment->fresh()->payload['fiscal'];
        $this->assertSame(['recorded', $refund->uuid], [$fiscal['refund_status'], $fiscal['refund_receipt_uuid']]);
        $this->assertNotEmpty($fiscal['manual_refund_confirmed_at']);
        $audit = AuditLog::where('action', 'admin.pos.ofd_manual_refund_receipted')->whereNull('payload_json->refused')->sole();
        $this->assertSame([$member->id, $this->store->id, 'issued', $payment->id, $order->id, '100000.00', 'Click kabinetida qaytarildi'],
            [$audit->user_id, $audit->store_id, $audit->after['status'], $audit->payload_json['payment_id'], $audit->payload_json['order_id'], $audit->payload_json['amount'], $audit->payload_json['reason']]);
        $this->assertSame('not_manual_refund', AuditLog::where('action', 'admin.pos.ofd_manual_refund_receipted')->orderBy('id')->first()->payload_json['refused']);

        // Off the list, the alert closes; asked again (a double click, a second member): the same receipt, nothing new
        $this->assertSame(0, $this->adminJson('GET', '/pos/ofd/sales?status=manual_refund', $token)->assertOk()->json('data.total'));
        $this->assertSame([], $alert());
        $manual($payment->id, 'Yana bosildi')->assertOk()->assertJsonPath('data.receipt_uuid', $refund->uuid);
        // The payment is marked refunded later (the provider's own cancel arrives, a refund request is approved): no second receipt
        \App\Models\Payment::whereKey($payment->id)->update(['status' => 'refunded']);
        \App\Domain\Fiscal\Ofd\IssueOfdMarketplaceRefund::dispatchSync((int) $order->id);
        $this->assertCount(1, $this->receiptsOf($order, 'refund'));
        $this->assertSame([2, 2], [$this->registeredAtOfd(), (int) $this->terminal->fresh()->last_receipt_seq]);
    }

    public function test_the_manual_refund_receipt_is_refused_without_a_registered_sale_or_for_another_route(): void
    {
        $token = $this->admin();
        $cancel = fn (Order $order) => app(\App\Services\Order\OrderStatusService::class)->transition($order->fresh(), \App\Enums\OrderStatus::CANCELED, $this->owner, ['cancel_reason' => \App\Enums\CancelReason::OUT_OF_STOCK]);

        // The sale was refused by the OFD: there is nothing to refund there
        $this->emulator->fail(10);
        $refusedOrder = $this->paidOrder('1946296773');
        $refused = $this->clickPayment('1946296773');
        $cancel($refusedOrder);
        $this->adminJson('POST', "/pos/ofd/sales/{$refused->id}/manual-refund", $token, ['reason' => 'Qaytarildi'])->assertStatus(422)->assertJsonPath('code', 'sale_not_issued');
        $this->assertSame(0, $this->adminJson('GET', '/pos/ofd/sales?status=manual_refund', $token)->assertOk()->json('data.total'));
        $this->assertArrayNotHasKey('manual_refund_confirmed_at', $refused->fresh()->payload['fiscal']);

        // An order of the provider's route is not ours to receipt
        $this->store->forceFill(['fiscal_settings' => ['enabled' => true, 'driver' => 'sandbox']])->save();
        $plain = $this->checkout($this->customer, 1, 'click');
        $this->completeClick($plain, '1946296775');
        $cancel($plain);
        $this->adminJson('POST', "/pos/ofd/sales/{$this->clickPayment('1946296775')->id}/manual-refund", $token, ['reason' => 'Qaytarildi'])->assertStatus(422)->assertJsonPath('code', 'not_ofd_order');
        $this->adminJson('POST', '/pos/ofd/sales/999999999/manual-refund', $token, ['reason' => "Yo'q"])->assertNotFound();

        $this->assertSame(0, FiscalReceipt::where('type', 'refund')->count());
        $this->assertSame(0, $this->registeredAtOfd());
    }

    public function test_the_daily_reports_list(): void
    {
        OfdDailyReport::create([
            'terminal_id' => $this->terminal->terminal_id, 'report_date' => now()->subDays(2)->toDateString(), 'status' => OfdDailyReport::ACCEPTED, 'attempts' => 1, 'sent_at' => now()->subDay(),
            'totals' => ['ReportDate' => now()->subDays(2)->toDateString(), 'TotalCount' => 3,
                'PurchaseReceipt' => ['Sale' => ['Count' => 2, 'Cash' => 0, 'Card' => 15_000_000, 'VAT' => 1_607_142], 'Refund' => ['Count' => 1, 'Cash' => 0, 'Card' => 5_000_000, 'VAT' => 535_714]],
                'AdvanceReceipt' => ['Sale' => ['Count' => 0, 'Cash' => 0, 'Card' => 0, 'VAT' => 0], 'Refund' => ['Count' => 0, 'Cash' => 0, 'Card' => 0, 'VAT' => 0]]],
            'response' => ['Code' => 0, 'Message' => 'accepted'],
        ]);
        $failed = OfdDailyReport::create([
            'terminal_id' => $this->terminal->terminal_id, 'report_date' => now()->subDay()->toDateString(), 'status' => OfdDailyReport::FAILED, 'attempts' => 4, 'sent_at' => now(),
            'totals' => ['TotalCount' => 1], 'response' => ['Code' => 10, 'Message' => 'Bad value'],
        ]);
        $token = $this->signIn($this->makeMember(PlatformRole::OPERATOR));

        $rows = $this->adminJson('GET', '/pos/ofd/daily-reports', $token)->assertOk()->json('data.data');
        $this->assertSame([[now()->subDay()->toDateString(), 'failed', 4, 1, 10, 'Bad value'], [now()->subDays(2)->toDateString(), 'accepted', 1, 3, 0, 'accepted']],
            array_map(fn (array $row) => [$row['report_date'], $row['status'], $row['attempts'], $row['receipts'], $row['ofd_code'], $row['ofd_message']], $rows));
        $this->assertSame(['150000.00', '50000.00', '10714.28'], [$rows[1]['sales'], $rows[1]['refunds'], $rows[1]['vat']]);
        $this->assertSame([$failed->id], array_column($this->adminJson('GET', '/pos/ofd/daily-reports?status=failed', $token)->assertOk()->json('data.data'), 'id'));

        $overview = $this->adminJson('GET', '/pos/ofd/overview', $token)->assertOk()->json('data.daily_report');
        $this->assertSame([now()->subDay()->toDateString(), 'failed'], [$overview['report_date'], $overview['status']]);
    }

    public function test_the_owner_card_is_read_only_shows_only_the_callers_store_and_only_while_the_master_switch_is_on(): void
    {
        $uri = '/api/v1/owner/fiscal/ofd-marketplace';
        config(['fiscal.ofd_marketplace.txkm.commissioner_tin' => '309876543']);
        $this->dish('Somsa', '10202001001000009', null);
        app(OfdReadiness::class)->confirmKomitent($this->store, true, 'Tasdiqlandi');

        $this->as(null, 'GET', $uri)->assertUnauthorized();
        // A courier has neither menu.view nor settings.manage
        $this->as($this->makeStaff(\App\Enums\UserRole::COURIER), 'GET', $uri)->assertForbidden();

        $card = $this->as($this->owner, 'GET', $uri)->assertOk()->json('data');
        $this->assertTrue($card['available']);
        $this->assertSame([true, true, '309876543', 'manual', 'Tasdiqlandi', 'tin', '305123456', true, 1, ['Somsa'], null],
            [$card['card']['enabled'], $card['card']['ready'], $card['card']['commissioner_tin'], $card['card']['komitent']['status'], $card['card']['komitent']['detail'],
                $card['card']['local']['komitent_id_kind'], $card['card']['local']['komitent_id'], $card['card']['local']['fiscal_enabled'], $card['card']['local']['products_missing_package'],
                array_column($card['card']['local']['products_missing_package_sample'], 'name'), $card['card']['last_check']]);

        // Another store's owner sees their own store, whatever they ask for
        $foreign = $this->as($this->foreignOwner, 'GET', $uri . '?store_id=' . $this->store->id)->assertOk();
        $this->assertSame([false, false, null, null, 0], [$foreign->json('data.card.enabled'), $foreign->json('data.card.ready'), $foreign->json('data.card.komitent.status'),
            $foreign->json('data.card.local.komitent_id'), $foreign->json('data.card.local.products_missing_package')]);
        $this->assertStringNotContainsString('305123456', (string) $foreign->getContent());
        $this->assertStringNotContainsString('Somsa', (string) $foreign->getContent());

        // Read-only: there is nothing to write, and the owner's settings form cannot switch the store on
        foreach (['POST', 'PUT', 'PATCH', 'DELETE'] as $method) {
            $this->as($this->foreignOwner, $method, $uri, ['enabled' => true])->assertStatus(405);
        }
        $this->as($this->foreignOwner, 'PUT', '/api/v1/owner/fiscal/settings', ['fiscal_settings' => ['ofd_marketplace' => ['enabled' => true]]]);
        $this->assertFalse(OfdReadiness::state(Store::findOrFail($this->foreignStore->id))['enabled']);
        // The team's screens are not the owner's
        $this->assertContains($this->as($this->owner, 'GET', "/api/v1/admin/pos/ofd/stores/{$this->store->id}")->status(), [401, 403]);
        $this->assertContains($this->as($this->owner, 'POST', "/api/v1/admin/pos/ofd/stores/{$this->foreignStore->id}/switch", ['enabled' => true, 'reason' => 'x'])->status(), [401, 403]);

        // Master switch off: the page shows nothing
        config(['fiscal.ofd_marketplace.enabled' => false]);
        $this->assertSame(['available' => false, 'card' => null], $this->as($this->owner, 'GET', $uri)->assertOk()->json('data'));
    }

    public function test_the_owners_settings_save_never_writes_over_what_the_team_or_the_nightly_check_stored_meanwhile(): void
    {
        app(OfdReadiness::class)->confirmKomitent($this->store, true, 'Tasdiqlandi');
        $this->assertSame('manual', OfdReadiness::state(Store::findOrFail($this->store->id))['komitent_status']);

        // The nightly check lands right after the owner's request read the store (the request works on a stale copy)
        $landed = 0;
        $land = function (Store $store) use (&$landed): void {
            if ($landed === 0 && (int) $store->id === (int) $this->store->id) {
                $landed++;
                app(OfdReadiness::class)->confirmKomitent(Store::findOrFail($store->id), false, "Ro'yxatda yo'q");
                app(OfdReadiness::class)->setEnabled(Store::findOrFail($store->id), false);
            }
        };
        Store::retrieved($land);

        $this->as($this->owner, 'PUT', '/api/v1/owner/fiscal/settings', ['fiscal_settings' => ['charges' => ['delivery' => ['mxik' => '10202002001000005']]]])->assertOk();

        $this->assertSame(1, $landed);
        $stored = Store::findOrFail($this->store->id);
        $this->assertSame(['missing', false, "Ro'yxatda yo'q"], [OfdReadiness::state($stored)['komitent_status'], OfdReadiness::state($stored)['enabled'], $stored->fiscal_settings['ofd_marketplace']['komitent_detail']]);
        $this->assertSame('10202002001000005', \App\Domain\Fiscal\FiscalSettings::of($stored)->charge('delivery')['mxik'], "the owner's own change is saved");

        // The same through the store's general settings form
        $landed = 0;
        app(OfdReadiness::class)->confirmKomitent(Store::findOrFail($this->store->id), true);
        $landed = 0;
        $current = $this->as($this->owner, 'GET', '/api/v1/owner/settings')->assertOk()->json('data');
        $landed = 0;
        $this->as($this->owner, 'POST', '/api/v1/owner/settings', [
            'name' => $stored->name, 'is_open' => true, 'min_order_amount' => 0, 'payment_settings' => $current['payment_settings'] ?? [],
            'fiscal_settings' => ['charges' => ['delivery' => ['mxik' => '10202002001000006']]],
        ])->assertOk();
        $this->assertSame(1, $landed);
        $stored = Store::findOrFail($this->store->id);
        $this->assertSame(['missing', '10202002001000006'], [OfdReadiness::state($stored)['komitent_status'], \App\Domain\Fiscal\FiscalSettings::of($stored)->charge('delivery')['mxik']]);

        // And the owner cannot put the team's keys in at all
        $this->as($this->owner, 'PUT', '/api/v1/owner/fiscal/settings', ['fiscal_settings' => ['ofd_marketplace' => ['enabled' => true, 'komitent_status' => 'registered']]]);
        $this->assertSame(['missing', false], [OfdReadiness::state(Store::findOrFail($this->store->id))['komitent_status'], OfdReadiness::state(Store::findOrFail($this->store->id))['enabled']]);
    }

    private function dish(string $name, ?string $mxik, ?string $package): \App\Models\Product
    {
        return \App\Models\Product::create([
            'store_id' => $this->store->id,
            'category_id' => $this->product->category_id,
            'name' => $name,
            'slug' => \Illuminate\Support\Str::slug($name) . '-' . \Illuminate\Support\Str::random(5),
            'status' => 'active',
            'mxik_code' => $mxik,
            'package_code' => $package,
        ]);
    }
}
