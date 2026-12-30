<?php

namespace Tests\Feature\PosBilling;

use App\Domain\Fiscal\FiscalReceiptLock;
use App\Models\FiscalManualMark;
use App\Models\FiscalReceipt;
use App\Models\IdempotencyKey;
use App\Models\PosApproval;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * The contract of the new endpoints of config('fiscal.refused_ways_out') at the till and in the panel: not there while
 * it is off; on: who may call and what must be sent. What a mark does: ManualFiscalMarkTest; the admin's:
 * Tests\Feature\AdminPos\AdminPosFiscalManualTest. The rebuild preview answers 501 `not_implemented` until it is built.
 */
class FiscalManualRoutesTest extends TestCase
{
    use PosBillingFixtures;
    use RefreshDatabase;

    private string $bill;

    private FiscalReceipt $receipt;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        config(['fiscal.refused_ways_out' => true]);
        $this->setUpPosBilling();
        $this->openShift();
        $this->bill = (string) $this->bill($this->posOrder())->json('data.bills.0.uuid');
        $this->receipt = $this->receiptOf((int) $this->store->id, (int) $this->branch->id);
    }

    private function receiptOf(int $store, int $branch): FiscalReceipt
    {
        return FiscalReceiptLock::outsideIssuerForTests(fn () => FiscalReceipt::forceCreate([
            'store_id' => $store, 'branch_id' => $branch, 'type' => 'sale', 'payment_form' => 'cash', 'status' => 'failed', 'driver' => 'sandbox',
            'idempotency_key' => bin2hex(random_bytes(8)), 'total' => '130000.00', 'lines' => [], 'payments' => [], 'attempts' => 1, 'failure_kind' => 'refused',
        ]));
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function mark(array $extra = []): array
    {
        return $extra + ['terminal' => 'KASSA-7', 'number' => '123', 'issued_at' => now()->toIso8601String(), 'amount' => '130000.00', 'reason' => 'Internet yo\'q edi'];
    }

    /** @param  array<string, mixed>  $data */
    private function as(User $user, string $method, string $uri, array $data = []): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->withoutHeader('Authorization')->actingAs($user, 'sanctum')->json($method, $uri, $data);
    }

    private function owner(string $path): string
    {
        return "/api/v1/owner/fiscal/receipts/{$this->receipt->uuid}/{$path}";
    }

    public function test_off_the_paths_do_not_exist(): void
    {
        config(['fiscal.refused_ways_out' => false]);
        $unknown = fn (string $method, string $path) => $this->as($this->owner, $method, $path)->assertNotFound();

        $this->pos('POST', "/bills/{$this->bill}/fiscal-manual", $this->mark(['approval_token' => 'x']))->assertNotFound();
        $this->posAs($this->manager, 'POST', "/bills/{$this->bill}/fiscal-manual", [])->assertNotFound();
        $unknown('POST', $this->owner('manual'));
        $unknown('GET', $this->owner('manual/photo'));
        $unknown('GET', $this->owner('rebuild-preview'));
    }

    public function test_the_till_asks_for_the_refund_permission_or_a_manager(): void
    {
        $uri = "/bills/{$this->bill}/fiscal-manual";
        $this->pos('POST', $uri, $this->mark())->assertForbidden()->assertJsonPath('data.reason', 'approval_required')->assertJsonPath('data.permission', 'pos.refund');

        $token = (string) $this->pos('POST', '/approvals', [
            'permission' => 'pos.refund', 'action' => 'pos.fiscal_manual_mark', 'bill_uuid' => $this->bill, 'user_id' => $this->manager->id, 'pin' => self::MANAGER_PIN,
        ])->assertCreated()->json('data.token');
        $this->pos('POST', $uri, $this->mark(['approval_token' => $token]))->assertStatus(409)->assertJsonPath('data.reason', 'bill_not_covered');
        $this->assertNull(PosApproval::sole()->used_at, 'a manager is not asked twice when the mark was refused');
        $this->posAs($this->manager, 'POST', $uri, $this->mark())->assertStatus(409);
        $this->posAs($this->manager, 'POST', '/bills/' . Str::uuid() . '/fiscal-manual', $this->mark())->assertNotFound();
        // Another person's sign-in on the till ends the cashier's
        $this->pos('POST', $uri, $this->mark(), $this->pinSession($this->till, $this->waiter))->assertForbidden();
        $this->assertSame(0, FiscalManualMark::count());
    }

    public function test_the_panel_is_for_the_owner_and_a_manager_of_the_branch(): void
    {
        $post = fn ($user) => $this->withHeader('Idempotency-Key', (string) Str::uuid())->as($user, 'POST', $this->owner('manual'), $this->mark());
        $post($this->manager)->assertOk()->assertJsonPath('data.status', 'issued');
        $post($this->owner)->assertOk();
        $this->assertSame((int) $this->manager->id, (int) FiscalManualMark::sole()->marked_by);
        $post($this->cashier)->assertForbidden();

        // The owner's answer (managers may), in one place
        config(['fiscal.manual_mark.manager_may_mark' => false]);
        $post($this->manager)->assertForbidden()->assertJsonPath('data.reason', 'owner_only');
        $this->posAs($this->manager, 'POST', "/bills/{$this->bill}/fiscal-manual", $this->mark())->assertForbidden()->assertJsonPath('data.reason', 'owner_only');
        $post($this->owner)->assertOk();

        // Another branch's receipt, another store's
        config(['fiscal.manual_mark.manager_may_mark' => true]);
        $this->receipt = $this->receiptOf((int) $this->store->id, (int) $this->makeBranch($this->store, 'Ikkinchi')->id);
        $post($this->manager)->assertForbidden();
        $foreign = $this->makeStore('Begona');
        $this->receipt = $this->receiptOf((int) $foreign->id, (int) $this->makeBranch($foreign, 'Begona filial')->id);
        $post($this->owner)->assertNotFound();
        $this->as($this->owner, 'GET', $this->owner('rebuild-preview'))->assertNotFound();
    }

    public function test_never_from_a_pin_session_in_the_panel_and_the_preview_needs_the_settings_permission(): void
    {
        $this->withBearer($this->pinSession($this->till, $this->manager, self::MANAGER_PIN))->withHeader('Idempotency-Key', (string) Str::uuid())
            ->postJson($this->owner('manual'), $this->mark())->assertForbidden();
        $this->as($this->owner, 'GET', $this->owner('rebuild-preview'))->assertStatus(501)->assertJsonPath('data.reason', 'not_implemented');
        $this->as($this->manager, 'GET', $this->owner('rebuild-preview'))->assertForbidden();
    }

    public function test_a_key_is_required_and_is_good_for_one_mark(): void
    {
        $this->withBearer($this->cashierToken)->flushHeaders();
        $this->withBearer($this->cashierToken)->postJson("/api/v1/pos/bills/{$this->bill}/fiscal-manual", $this->mark())->assertStatus(428)->assertJsonPath('data.reason', 'idempotency_key_required');
        $this->flushHeaders();
        $this->as($this->owner, 'POST', $this->owner('manual'), $this->mark())->assertStatus(400)->assertJsonPath('data.reason', 'idempotency_key_required');

        $key = (string) Str::uuid();
        $data = $this->mark();
        $this->withHeader('Idempotency-Key', $key)->as($this->owner, 'POST', $this->owner('manual'), $data)->assertOk()->assertHeaderMissing('Idempotent-Replayed');
        $this->withHeader('Idempotency-Key', $key)->as($this->owner, 'POST', $this->owner('manual'), $data)->assertOk()->assertHeader('Idempotent-Replayed');
        $this->assertSame([1, 1], [IdempotencyKey::where('key', $key)->count(), FiscalManualMark::count()]);
    }

    public function test_what_must_be_sent(): void
    {
        $send = fn (array $data) => $this->withHeader('Idempotency-Key', (string) Str::uuid())->as($this->owner, 'POST', $this->owner('manual'), $data);
        $send([])->assertStatus(422)->assertJsonValidationErrors(['terminal', 'number', 'issued_at', 'amount', 'reason'])->assertJsonMissingValidationErrors(['photo', 'sign']);
        foreach ([
            'issued_at' => ['2026-06-15 12:30', '2026-06-15T12:30:00', '2026-13-45T12:30:00Z', 'kecha'],
            'amount' => ['130 000', '-5', '1.234', '1e5', '0'],
            'reason' => ['x', str_repeat('a', 501)],
            'number' => [str_repeat('1', 65), '  '],
            'confirm_may_be_registered' => ['ha'],
        ] as $field => $values) {
            foreach ($values as $value) {
                $send($this->mark([$field => $value]))->assertStatus(422)->assertJsonValidationErrors([$field]);
            }
        }
        $this->assertSame(0, FiscalManualMark::count());
        foreach ([now()->utc()->format('Y-m-d\TH:i:s\Z'), now()->utc()->format('Y-m-d\TH:i:s.v\Z'), now('Asia/Tashkent')->format('Y-m-d\TH:iP')] as $n => $at) {
            $this->receipt = $this->receiptOf((int) $this->store->id, (int) $this->branch->id);
            $send($this->mark(['number' => "N-{$n}", 'issued_at' => $at, 'sign' => '900100', 'confirm_may_be_registered' => true]))->assertOk();
            $this->assertEqualsWithDelta(now()->timestamp, FiscalManualMark::latest('id')->firstOrFail()->issued_at->timestamp, 90);
        }
        $this->receipt = $this->receiptOf((int) $this->store->id, (int) $this->branch->id);

        // The owner's answer about the photo (optional), in one place
        config(['fiscal.manual_mark.photo_required' => true]);
        $send($this->mark())->assertStatus(422)->assertJsonValidationErrors(['photo']);
        $this->pos('POST', "/bills/{$this->bill}/fiscal-manual", $this->mark())->assertStatus(422)->assertJsonValidationErrors(['photo']);
        $upload = fn (UploadedFile $photo) => $this->flushHeaders()->actingAs($this->owner, 'sanctum')
            ->post($this->owner('manual'), $this->mark(['photo' => $photo]), ['Accept' => 'application/json', 'Idempotency-Key' => (string) Str::uuid()]);
        $upload(UploadedFile::fake()->create('chek.pdf', 10, 'application/pdf'))->assertStatus(422)->assertJsonValidationErrors(['photo']);
        $upload(UploadedFile::fake()->create('chek.jpg', 100, 'image/jpeg'))->assertOk()->assertJsonPath('data.manual_mark.has_photo', true);
    }
}
