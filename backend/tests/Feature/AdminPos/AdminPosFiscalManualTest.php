<?php

namespace Tests\Feature\AdminPos;

use App\Domain\Fiscal\FiscalReceiptLock;
use App\Enums\PlatformRole;
use App\Models\AuditLog;
use App\Models\FiscalManualMark;
use App\Models\FiscalReceipt;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * POST /admin/pos/fiscal-receipts/{uuid}/manual (config('fiscal.refused_ways_out')) and its photo.
 */
class AdminPosFiscalManualTest extends TestCase
{
    use AdminPosFixtures;
    use RefreshDatabase;

    private string $uri;

    private FiscalReceipt $receipt;

    protected function setUp(): void
    {
        parent::setUp();
        config(['fiscal.refused_ways_out' => true]);
        $this->setUpManagement();
        Storage::fake('local');
        $this->receipt = $this->receiptIn('failed');
        $this->uri = "/pos/fiscal-receipts/{$this->receipt->uuid}/manual";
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
        return ['terminal' => 'KASSA-7', 'number' => '123', 'issued_at' => now()->toIso8601String(), 'amount' => '50000.00', 'reason' => 'Boshqa kassada'];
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
        $this->keyed($this->uri, $token, ['amount' => '49999'] + $this->mark())->assertStatus(422)->assertJsonPath('code', 'amount_mismatch')->assertJsonPath('data.reason', 'amount_mismatch');
        $this->assertSame(0, AuditLog::where('action', 'admin.pos.fiscal_receipt_marked')->count(), 'nothing happened');

        $this->adminJson('POST', $this->uri, $token, $this->mark())->assertStatus(400)->assertJsonPath('data.reason', 'idempotency_key_required');
    }

    public function test_a_member_marks_it_and_sees_the_photo(): void
    {
        $sales = $this->makeMember(PlatformRole::SALES);
        $token = $this->confirmedSession($sales);
        $photo = "{$this->uri}/photo";
        $this->adminJson('GET', $photo, $token)->assertNotFound()->assertJsonPath('code', 'not_found');

        $this->app['auth']->forgetGuards();
        $this->flushHeaders();
        $this->withToken($token)->post("/api/v1/admin{$this->uri}", $this->mark() + ['photo' => UploadedFile::fake()->create('chek.webp', 100, 'image/webp')], ['Accept' => 'application/json', 'Idempotency-Key' => (string) Str::uuid()])
            ->assertOk()->assertJsonPath('data.status', 'issued')->assertJsonPath('data.manual_mark.number', '123')->assertJsonPath('data.manual_mark.by_rizqim', true)->assertJsonPath('data.manual_mark.has_photo', true);
        $mark = FiscalManualMark::sole();
        $this->assertSame([(int) $sales->id, null], [(int) $mark->admin_id, $mark->marked_by]);

        // One line, the admin's: who, of which store, why
        $log = AuditLog::where('action', 'admin.pos.fiscal_receipt_marked')->sole();
        $this->assertSame([(int) $sales->id, (int) $this->store->id], [(int) $log->user_id, (int) $log->store_id]);
        $this->assertStringContainsString('Boshqa kassada', (string) json_encode($log->payload_json));
        $this->assertStringContainsString('KASSA-7', (string) json_encode($log->payload_json));
        $this->assertSame(0, AuditLog::where('action', 'pos.fiscal_manual_mark')->count());

        $this->adminJson('GET', $photo, $token)->assertOk()->assertHeader('Content-Type', 'image/webp');
        $this->adminJson('GET', $photo, $this->confirmedSession($this->makeMember(PlatformRole::OPERATOR)))->assertForbidden();
        $this->keyed($this->uri, $token, ['number' => '124'] + $this->mark())->assertStatus(409)->assertJsonPath('code', 'already_issued');
        config(['fiscal.refused_ways_out' => false]);
        $this->adminJson('GET', $photo, $token)->assertNotFound()->assertJsonMissingPath('code');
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
