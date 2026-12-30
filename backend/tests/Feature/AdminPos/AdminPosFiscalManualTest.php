<?php

namespace Tests\Feature\AdminPos;

use App\Domain\Fiscal\FiscalReceiptLock;
use App\Enums\PlatformRole;
use App\Models\AuditLog;
use App\Models\FiscalReceipt;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * POST /admin/pos/fiscal-receipts/{uuid}/manual (config('fiscal.refused_ways_out')): the contract, until it is built.
 */
class AdminPosFiscalManualTest extends TestCase
{
    use AdminPosFixtures;
    use RefreshDatabase;

    private string $uri;

    protected function setUp(): void
    {
        parent::setUp();
        config(['fiscal.refused_ways_out' => true]);
        $this->setUpManagement();
        $receipt = $this->receiptIn('failed');
        $this->uri = "/pos/fiscal-receipts/{$receipt->uuid}/manual";
    }

    private function receiptIn(string $status): FiscalReceipt
    {
        return FiscalReceiptLock::outsideIssuerForTests(fn () => FiscalReceipt::forceCreate([
            'store_id' => $this->store->id, 'branch_id' => $this->branch->id, 'type' => 'sale', 'payment_form' => 'cash', 'status' => $status, 'driver' => 'sandbox',
            'idempotency_key' => bin2hex(random_bytes(8)), 'total' => '50000.00', 'lines' => [], 'payments' => [], 'attempts' => 1,
        ]));
    }

    /** @return array<string, mixed> */
    private function mark(): array
    {
        return ['terminal' => 'KASSA-7', 'number' => '123', 'issued_at' => '2026-06-15T12:30:00+05:00', 'amount' => '50000.00', 'reason' => 'Boshqa kassada'];
    }

    /** @param  array<string, mixed>  $data */
    private function keyed(string $uri, string $token, array $data): TestResponse
    {
        $this->app['auth']->forgetGuards();
        $this->flushHeaders();

        return $this->withToken($token)->withHeader('Idempotency-Key', (string) Str::uuid())->json('POST', '/api/v1/admin' . $uri, $data);
    }

    public function test_permission_step_up_reason_and_key(): void
    {
        $this->keyed($this->uri, $this->confirmedSession($this->makeMember(PlatformRole::OPERATOR)), $this->mark())->assertForbidden();
        $sales = $this->makeMember(PlatformRole::SALES);
        $token = $this->signIn($sales);
        $this->keyed($this->uri, $token, $this->mark())->assertForbidden()->assertJsonPath('code', 'reauth_required');
        $this->stepUp($sales, $token);
        $this->keyed($this->uri, $token, ['reason' => ''] + $this->mark())->assertStatus(422)->assertJsonValidationErrors('reason');
        $this->keyed('/pos/fiscal-receipts/' . Str::uuid() . '/manual', $token, $this->mark())->assertNotFound()->assertJsonPath('code', 'not_found');
        $this->keyed($this->uri, $token, $this->mark())->assertStatus(501)->assertJsonPath('data.reason', 'not_implemented');
        $this->assertSame(0, AuditLog::where('action', 'admin.pos.fiscal_receipt_marked')->count(), 'nothing happened');

        $this->adminJson('POST', $this->uri, $token, $this->mark())->assertStatus(400)->assertJsonPath('data.reason', 'idempotency_key_required');
    }

    public function test_off_it_does_not_exist(): void
    {
        config(['fiscal.refused_ways_out' => false]);
        $token = $this->confirmedSession($this->makeMember(PlatformRole::SALES));
        $this->keyed($this->uri, $token, $this->mark())->assertNotFound()->assertJsonMissingPath('code');
        $this->adminJson('GET', '/pos/fiscal-receipts?status=withdrawn', $token)->assertStatus(422);
    }

    public function test_a_withdrawn_receipt_is_listed_when_asked_for_and_not_retried(): void
    {
        $receipt = $this->receiptIn('withdrawn');
        $token = $this->confirmedSession($this->makeMember(PlatformRole::SALES));
        $this->assertSame([$receipt->uuid], array_column($this->adminJson('GET', '/pos/fiscal-receipts?status=withdrawn', $token)->assertOk()->json('data.data'), 'uuid'));
        $this->assertNotContains($receipt->uuid, array_column($this->adminJson('GET', '/pos/fiscal-receipts', $token)->assertOk()->json('data.data'), 'uuid'));
        $this->adminJson('POST', "/pos/fiscal-receipts/{$receipt->uuid}/retry", $token, ['reason' => 'Qayta'])->assertStatus(422)->assertJsonPath('code', 'receipt_withdrawn');
    }
}
