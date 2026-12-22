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
        $this->assertSame(['pending' => 0, 'failed' => 0, 'uncertain' => 0, 'blocked' => 0], array_diff_key($data['receipts'], ['last_accepted_at' => 1]));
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
            ['id', 'receipt_uuid', 'store', 'order', 'terminal_id', 'receipt_seq', 'kind', 'is_refund', 'amount', 'vat', 'status', 'uncertain', 'sends', 'receipt_status', 'error', 'ofd_code', 'ofd_message',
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
        $this->assertSame(0, AuditLog::where('action', 'admin.pos.ofd_sale_rebuilt')->count());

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
        $token = $this->admin();
        $rebuild = fn (int $paymentId) => $this->adminJson('POST', "/pos/ofd/sales/{$paymentId}/rebuild", $token, ['reason' => 'Qayta tuzish']);

        // Accepted: never a second receipt
        $order = $this->paidOrder('1946296773');
        $accepted = $this->clickPayment('1946296773');
        $rebuild($accepted->id)->assertStatus(422)->assertJsonPath('code', 'already_issued');
        // Even if the receipt row were marked failed by mistake, the accepted journal row decides
        FiscalReceipt::where('uuid', $this->receiptsOf($order)->sole()->uuid)->update(['status' => 'failed']);
        $rebuild($accepted->id)->assertStatus(422)->assertJsonPath('code', 'already_issued');

        // Uncertain: a send without an answer, then given up on
        $this->emulator->loseNextAnswer();
        $second = $this->ofdOrder('click');
        $this->completeClick($second, '1946296774')->assertJsonPath('error', 0);
        $uncertain = $this->clickPayment('1946296774');
        $pending = $this->receiptsOf($second)->sole();
        $rebuild($uncertain->id)->assertStatus(422)->assertJsonPath('code', 'in_progress');
        FiscalReceipt::where('uuid', $pending->uuid)->update(['status' => 'failed', 'error' => "Chek OFD'da ro'yxatdan o'tgan bo'lishi mumkin"]);
        $refusal = $rebuild($uncertain->id)->assertStatus(422)->assertJsonPath('code', 'may_be_registered');
        $this->assertStringContainsString('chek raqami 2', $refusal->json('message'));
        $row = collect($this->adminJson('GET', '/pos/ofd/receipts?uncertain=1', $token)->assertOk()->json('data.data'))->sole();
        $this->assertSame([false, true, $uncertain->id], [$row['rebuildable'], $row['retryable'], $row['payment_id']]);
        $this->assertStringContainsString("ro'yxatdan o'tgan bo'lishi mumkin", $row['rebuild_refusal']);

        // A number the OFD has not refused for good (it only said "later"): the retry is the way, not a new receipt
        OfdMarketplaceReceipt::where('fiscal_receipt_uuid', $pending->uuid)->update(['uncertain' => false]);
        $rebuild($uncertain->id)->assertStatus(422)->assertJsonPath('code', 'number_open');

        // Nothing was written or sent by any refusal
        $this->assertCount(2, FiscalReceipt::where('driver', OfdMarketplace::DRIVER)->get());
        $this->assertCount(2, $this->journal());
        $this->assertSame(0, AuditLog::where('action', 'admin.pos.ofd_sale_rebuilt')->count());

        // Not an OFD order, not paid
        $this->store->forceFill(['fiscal_settings' => ['enabled' => true, 'driver' => 'sandbox']])->save();
        $plain = $this->checkout($this->customer, 1, 'click');
        $this->assertNotSame('ofd_marketplace', $plain->fresh()->fiscal_route);
        $this->completeClick($plain, '1946296775');
        $rebuild($this->clickPayment('1946296775')->id)->assertStatus(422)->assertJsonPath('code', 'not_ofd_order');
        \App\Models\Payment::whereKey($accepted->id)->update(['status' => 'refunded']);
        $rebuild($accepted->id)->assertStatus(422)->assertJsonPath('code', 'not_paid');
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
