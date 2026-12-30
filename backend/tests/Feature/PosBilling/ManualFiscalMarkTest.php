<?php

namespace Tests\Feature\PosBilling;

use App\Domain\Fiscal\FiscalIssuer;
use App\Domain\Fiscal\FiscalLineBuilder;
use App\Domain\Fiscal\FiscalReceiptStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\AuditLog;
use App\Models\FiscalManualMark;
use App\Models\FiscalReceipt;
use App\Models\Order;
use App\Models\OrderBill;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\PosApproval;
use App\Models\PosRefund;
use App\Models\PosShift;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Fiscal\RefusedReceiptFixtures;
use Tests\Feature\Fiscal\ScriptedGateway;
use Tests\TestCase;

/**
 * "Chek boshqa kassada chiqarilgan" (App\Domain\Pos\Billing\ManualFiscalMark) on the real FiscalService and a provider
 * that answers what the test says: from the till with a manager's PIN, from the panel, and what it does to the bill.
 */
class ManualFiscalMarkTest extends TestCase
{
    use PosBillingFixtures;
    use RefreshDatabase;

    private const MARK = 'pos.fiscal_manual_mark';

    private ScriptedGateway $gateway;

    protected function setUp(): void
    {
        parent::setUp();
        config(['fiscal.refused_ways_out' => true]);
        Storage::fake('local');
        $this->setUpPosBilling();
        $this->app->forgetInstance(FiscalIssuer::class);
        $this->app->forgetInstance(FiscalLineBuilder::class);
        // ScriptedGateway lives in the file of the trait
        trait_exists(RefusedReceiptFixtures::class);
        $this->gateway = new ScriptedGateway();
        $this->app->instance('scripted-gateway', $this->gateway);
        config(['fiscal.drivers.scripted' => 'scripted-gateway']);
        $this->product->forceFill(['mxik_code' => '10202001001000001'])->save();
        $this->store->forceFill(['tin' => '301234567', 'tax_regime' => 'vat', 'fiscal_settings' => ['enabled' => true, 'driver' => 'scripted']])->save();
        $this->openShift('0');
    }

    private function menuOrder(string $quantity = '2', string $total = '100000'): Order
    {
        $order = $this->posOrder([]);
        OrderItem::create([
            'order_id' => $order->id, 'product_variant_id' => $this->variant->id, 'product_name' => 'Osh',
            'quantity' => $quantity, 'unit' => 'piece', 'unit_price' => '50000', 'total_price' => $total,
        ]);
        $order->forceFill(['subtotal' => $total, 'total_price' => $total])->save();

        return $order->refresh();
    }

    /** A bill paid in cash whose receipt was refused (or ended as $answer says). */
    private function refusedBill(?\Closure $answer = null, string $total = '100000'): OrderBill
    {
        $this->gateway->answers[] = $answer ?? ScriptedGateway::refuse('MXIK topilmadi');
        $uuid = (string) $this->bill($this->menuOrder(total: $total))->assertCreated()->json('data.bills.0.uuid');
        $this->pay($uuid, [['tender' => 'cash', 'amount' => $total]])->assertOk();

        return OrderBill::where('uuid', $uuid)->firstOrFail();
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function mark(array $extra = []): array
    {
        return $extra + ['terminal' => 'kassa-7', 'number' => '123', 'issued_at' => now()->toIso8601String(), 'amount' => '100000', 'reason' => "Internet yo'q edi"];
    }

    /** @param  array<string, mixed>  $extra */
    private function byManager(OrderBill $bill, array $extra = [], ?string $key = null): TestResponse
    {
        return $this->posAs($this->manager, 'POST', "/bills/{$bill->uuid}/fiscal-manual", $this->mark($extra), $key);
    }

    private function boundApproval(OrderBill $bill, ?User $by = null, string $pin = self::MANAGER_PIN): string
    {
        return (string) $this->pos('POST', '/approvals', [
            'permission' => 'pos.refund', 'action' => self::MARK, 'bill_uuid' => $bill->uuid, 'user_id' => ($by ?? $this->manager)->id, 'pin' => $pin,
        ])->assertCreated()->json('data.token');
    }

    /** @param  array<string, mixed>  $data */
    private function panel(User $user, FiscalReceipt $receipt, array $data = [], ?string $key = null): TestResponse
    {
        $this->app['auth']->forgetGuards();
        $this->flushHeaders();

        return $this->actingAs($user, 'sanctum')->post("/api/v1/owner/fiscal/receipts/{$receipt->uuid}/manual", $this->mark($data), ['Accept' => 'application/json', 'Idempotency-Key' => $key ?? (string) Str::uuid()]);
    }

    private function photoOf(User $user, FiscalReceipt $receipt): TestResponse
    {
        $this->app['auth']->forgetGuards();
        $this->flushHeaders();

        return $this->actingAs($user, 'sanctum')->get("/api/v1/owner/fiscal/receipts/{$receipt->uuid}/manual/photo", ['Accept' => 'application/json']);
    }

    private function sends(): int
    {
        return count(array_filter($this->gateway->asked, fn (string $asked) => str_starts_with($asked, 'register')));
    }

    public function test_a_cashier_with_a_managers_pin_marks_and_the_bill_is_paid_once(): void
    {
        $bill = $this->refusedBill();
        $token = $this->boundApproval($bill);
        $key = (string) Str::uuid();
        $data = $this->mark(['approval_token' => $token]);
        $first = $this->pos('POST', "/bills/{$bill->uuid}/fiscal-manual", $data, key: $key)->assertOk()
            ->assertJsonPath('data.bill.status', 'paid')->assertJsonPath('data.bill.fiscal.status', 'issued')->assertJsonPath('data.order.status', 'delivered');
        // The lost answer: the same key
        $this->assertSame($first->json('data.bill.uuid'), $this->pos('POST', "/bills/{$bill->uuid}/fiscal-manual", $data, key: $key)->assertOk()->json('data.bill.uuid'));

        $receipt = FiscalReceipt::sole();
        $this->assertSame(['external', FiscalReceiptStatus::ISSUED, 'KASSA-7', '123'], [$receipt->driver, $receipt->status, $receipt->terminal_id, $receipt->receipt_number]);
        $mark = FiscalManualMark::sole();
        $this->assertSame([(int) $this->cashier->id, (int) $this->manager->id, null, false], [(int) $mark->marked_by, (int) $mark->approved_by, $mark->photo_path, $mark->may_be_registered]);
        $this->assertNotNull(PosApproval::sole()->used_at);
        $this->assertSame([1, 1], [Payment::where('bill_id', $bill->id)->where('status', PaymentStatus::PAID->value)->count(), $this->sends()]);

        $log = AuditLog::where('action', self::MARK)->sole();
        $this->assertSame((int) $this->cashier->id, (int) $log->user_id);
        $meta = $log->payload_json;
        $this->assertSame([$bill->uuid, 'KASSA-7', '123', '100000.00', "Internet yo'q edi", (int) $this->manager->id, false], [$meta['bill'], $meta['terminal'], $meta['number'], $meta['amount'], $meta['reason'], $meta['approved_by'], $meta['photo']]);
        $this->assertSame(['failed', 'issued'], [$log->before['status'], $log->after['status']]);
    }

    public function test_the_approval_is_for_this_action_on_this_bill_only(): void
    {
        $bill = $this->refusedBill();
        $other = $this->refusedBill();
        $uri = "/bills/{$bill->uuid}/fiscal-manual";
        $refused = fn (string $token) => $this->pos('POST', $uri, $this->mark(['approval_token' => $token]))->assertForbidden()->assertJsonPath('data.reason', 'approval_invalid');

        $refused($this->approval('pos.refund'));
        $refused($this->boundApproval($other));

        // Nor does a PIN typed for a mark give money back, in any spelling of the token
        $token = $this->boundApproval($bill);
        $issued = $this->refusedBill(fn () => ScriptedGateway::registered());
        $payment = Payment::where('bill_id', $issued->id)->firstOrFail();
        foreach ([$token, "{$token}|" . self::MARK . "|{$bill->uuid}"] as $spelling) {
            $this->pos('POST', '/refunds', ['payment_uuid' => $payment->uuid, 'amount' => '100000', 'reason' => 'Mijoz qaytardi', 'approval_token' => substr($spelling, 0, 100)])
                ->assertForbidden()->assertJsonPath('data.reason', 'approval_invalid');
        }
        $this->pos('POST', $uri, $this->mark(['approval_token' => $token]))->assertOk();
        $this->pos('POST', $uri, $this->mark(['approval_token' => $token]))->assertForbidden()->assertJsonPath('data.reason', 'approval_used');
        $this->assertSame(1, FiscalManualMark::count());
    }

    public function test_the_approval_names_the_bill_and_the_bill_must_be_the_branchs(): void
    {
        $bill = $this->refusedBill();
        $ask = fn (array $extra) => $this->pos('POST', '/approvals', $extra + ['permission' => 'pos.refund', 'action' => self::MARK, 'user_id' => $this->manager->id, 'pin' => self::MANAGER_PIN]);
        $ask([])->assertStatus(422)->assertJsonValidationErrors('bill_uuid');
        $ask(['bill_uuid' => (string) Str::uuid()])->assertNotFound();
        $ask(['bill_uuid' => $bill->uuid])->assertCreated();
        $this->assertSame($bill->uuid, AuditLog::where('action', 'pos.approval_granted')->latest('id')->firstOrFail()->payload_json['subject']);

        // Off: an action like any other, as before
        config(['fiscal.refused_ways_out' => false]);
        $ask([])->assertCreated();
    }

    public function test_an_old_token_and_a_manager_who_may_not(): void
    {
        $bill = $this->refusedBill();
        $token = $this->boundApproval($bill);
        config(['fiscal.manual_mark.manager_may_mark' => false]);
        $this->pos('POST', "/bills/{$bill->uuid}/fiscal-manual", $this->mark(['approval_token' => $token]))->assertForbidden()->assertJsonPath('data.reason', 'owner_only');
        $this->byManager($bill)->assertForbidden()->assertJsonPath('data.reason', 'owner_only');
        config(['fiscal.manual_mark.manager_may_mark' => true]);
        $this->assertNull(PosApproval::sole()->used_at);

        PosApproval::query()->update(['expires_at' => now()->subSecond()]);
        $this->pos('POST', "/bills/{$bill->uuid}/fiscal-manual", $this->mark(['approval_token' => $token]))->assertForbidden()->assertJsonPath('data.reason', 'approval_expired');
        $this->assertSame(0, FiscalManualMark::count());
    }

    public function test_a_second_yes_when_the_provider_may_hold_it_and_the_pin_is_not_typed_twice(): void
    {
        $bill = $this->refusedBill(ScriptedGateway::silent());
        $this->gateway->status = fn () => throw \App\Domain\Fiscal\Gateways\FiscalGatewayException::unavailable('Javob kelmadi');
        FiscalReceipt::query()->update(['next_attempt_at' => null]);
        $token = $this->boundApproval($bill);
        $uri = "/bills/{$bill->uuid}/fiscal-manual";
        $photo = fn () => UploadedFile::fake()->create('chek.jpg', 100, 'image/jpeg');
        $this->pos('POST', $uri, $this->mark(['approval_token' => $token]))->assertStatus(409)->assertJsonPath('data.reason', 'may_be_registered');
        $this->byManager($bill, ['photo' => $photo()])->assertStatus(409);
        $this->assertSame([], Storage::disk('local')->allFiles());

        $this->withBearer($this->cashierToken);
        $this->pos('POST', $uri, $this->mark(['approval_token' => $token, 'confirm_may_be_registered' => true]))->assertOk()->assertJsonPath('data.bill.status', 'paid');
        $this->assertTrue(FiscalManualMark::sole()->may_be_registered);
        $this->assertTrue(AuditLog::where('action', self::MARK)->sole()->payload_json['may_be_registered']);
    }

    public function test_a_receipt_the_provider_holds_is_ours_and_the_bill_is_paid(): void
    {
        $bill = $this->refusedBill(ScriptedGateway::silent());
        $this->gateway->status = fn () => ScriptedGateway::registered('88');
        $this->byManager($bill)->assertStatus(409)->assertJsonPath('data.reason', 'already_issued');
        $this->assertSame(['paid', 0], [$bill->refresh()->status->value, FiscalManualMark::count()]);
        $this->assertSame(['scripted', '88'], [FiscalReceipt::sole()->driver, FiscalReceipt::sole()->receipt_number]);
        $this->assertSame(OrderStatus::DELIVERED, Order::findOrFail($bill->order_id)->status);
    }

    public function test_one_paper_receipt_one_sale_and_the_same_mark_again(): void
    {
        $bill = $this->refusedBill();
        $this->byManager($bill)->assertOk();
        $this->byManager($bill, ['terminal' => ' KASSA-7'])->assertOk();
        $this->byManager($bill, ['number' => '124'])->assertStatus(409)->assertJsonPath('data.reason', 'already_issued');
        $this->byManager($this->refusedBill())->assertStatus(409)->assertJsonPath('data.reason', 'receipt_already_used');
        $this->assertSame([1, 1], [FiscalManualMark::count(), AuditLog::where('action', self::MARK)->count()]);
    }

    public function test_the_sum_and_the_time(): void
    {
        $this->travel(-2)->hours();
        $this->cashierToken = $this->pinSession($this->till, $this->cashier);
        $bill = $this->refusedBill();
        $this->travelBack();
        $this->byManager($bill, ['amount' => '99999.99'])->assertStatus(422)->assertJsonPath('data.reason', 'amount_mismatch');
        $this->byManager($bill, ['issued_at' => now()->addHour()->toIso8601String()])->assertStatus(422)->assertJsonPath('data.reason', 'issued_at_invalid');
        $this->byManager($bill, ['issued_at' => now()->subHours(3)->toIso8601String()])->assertStatus(422)->assertJsonPath('data.reason', 'issued_at_invalid');
        $this->byManager($bill, ['issued_at' => now()->subHour()->toIso8601String()])->assertOk();
    }

    public function test_a_bill_our_own_check_refused_has_no_receipt_yet(): void
    {
        $uuid = (string) $this->bill($this->menuOrder())->json('data.bills.0.uuid');
        $bill = OrderBill::where('uuid', $uuid)->firstOrFail();
        $this->byManager($bill)->assertStatus(409)->assertJsonPath('data.reason', 'bill_not_covered');
        // Its code was taken away between the payment and the receipt: the money is taken, nothing was written
        Payment::created(fn () => $this->product->forceFill(['mxik_code' => null])->save());
        $this->withBearer($this->cashierToken);
        $this->pay($uuid, [['tender' => 'cash', 'amount' => '100000']])->assertOk();
        $this->assertSame([0, null], [FiscalReceipt::count(), $bill->refresh()->getAttribute('fiscal_receipt_uuid')]);

        $this->byManager($bill)->assertOk()->assertJsonPath('data.bill.status', 'paid')->assertJsonPath('data.order.status', 'delivered');
        $receipt = FiscalReceipt::sole();
        $this->assertSame(["pos-bill:{$uuid}:sale", 'external', '100000.00', ''], [$receipt->idempotency_key, $receipt->driver, (string) $receipt->total, $receipt->lines[0]['mxik_code']]);
        $this->assertSame($receipt->uuid, $bill->refresh()->getAttribute('fiscal_receipt_uuid'));
        $this->assertSame(0, $this->sends());
    }

    public function test_one_part_of_a_split_bill(): void
    {
        $order = $this->menuOrder();
        $bills = $this->bill($order, 'equal', ['parts' => 2])->assertCreated()->json('data.bills');
        $this->gateway->answers = [ScriptedGateway::refuse(), ScriptedGateway::refuse()];
        foreach ($bills as $part) {
            $this->pay($part['uuid'], [['tender' => 'cash', 'amount' => $part['total']]])->assertOk();
        }
        [$first, $second] = array_map(fn (array $part) => OrderBill::where('uuid', $part['uuid'])->firstOrFail(), $bills);
        $this->byManager($first)->assertStatus(422)->assertJsonPath('data.reason', 'amount_mismatch');
        $this->byManager($first, ['amount' => (string) $first->total])->assertOk()->assertJsonPath('data.bill.status', 'paid');
        $this->assertNotSame(OrderStatus::DELIVERED, $order->refresh()->status);
        $this->assertNotSame('paid', $second->refresh()->status->value);
        $this->byManager($second, ['amount' => (string) $second->total, 'number' => '124'])->assertOk();
        $this->assertSame(OrderStatus::DELIVERED, $order->refresh()->status);
    }

    public function test_not_while_an_attempt_runs_and_not_a_void_bill(): void
    {
        $bill = $this->refusedBill(ScriptedGateway::silent());
        FiscalReceipt::query()->update(['leased_until' => now()->addMinute(), 'lease_token' => (string) Str::uuid()]);
        $this->byManager($bill, ['confirm_may_be_registered' => true])->assertStatus(409)->assertJsonPath('data.reason', 'receipt_busy');

        $order = $this->menuOrder();
        $this->withBearer($this->cashierToken);
        $void = (string) $this->bill($order)->json('data.bills.0.uuid');
        $this->bill($order)->assertCreated();
        $this->byManager(OrderBill::where('uuid', $void)->firstOrFail())->assertStatus(409)->assertJsonPath('data.reason', 'bill_void');
        $this->assertSame(0, FiscalManualMark::count());
    }

    public function test_nothing_sends_it_afterwards(): void
    {
        $bill = $this->refusedBill();
        $this->byManager($bill)->assertOk();
        $asked = $this->gateway->asked;
        $this->travel(3)->hours();

        $this->artisan('fiscal:retry-pending');
        $this->posAs($this->manager, 'POST', "/bills/{$bill->uuid}/fiscal-retry");
        $this->app['auth']->forgetGuards();
        $this->actingAs($this->owner, 'sanctum')->withHeader('Idempotency-Key', (string) Str::uuid())->postJson('/api/v1/owner/fiscal/receipts/' . FiscalReceipt::sole()->uuid . '/retry');
        $this->posAs($this->manager, 'POST', '/shifts/' . PosShift::sole()->uuid . '/close', ['counted_breakdown' => ['100000' => 1]])->assertOk();

        $this->assertSame([$asked, 1, 'external'], [$this->gateway->asked, FiscalReceipt::count(), FiscalReceipt::sole()->driver]);
    }

    public function test_the_panel_marks_with_a_photo_and_shows_it_to_who_may_mark(): void
    {
        $this->refusedBill();
        $receipt = FiscalReceipt::sole();
        $this->photoOf($this->owner, $receipt)->assertNotFound();
        $card = $this->panel($this->manager, $receipt, ['photo' => UploadedFile::fake()->create('chek.png', 100, 'image/png'), 'sign' => '900100'])->assertOk()->json('data');
        $this->assertSame('issued', $card['status']);
        $this->assertSame(['KASSA-7', '123', '900100', true, (int) $this->manager->id, null, false], [
            $card['manual_mark']['terminal'], $card['manual_mark']['number'], $card['manual_mark']['sign'], $card['manual_mark']['has_photo'],
            $card['manual_mark']['marked_by']['id'], $card['manual_mark']['approved_by'], $card['manual_mark']['by_rizqim'],
        ]);
        $path = (string) FiscalManualMark::sole()->photo_path;
        $this->assertStringNotContainsString($path, json_encode($card));
        Storage::disk('local')->assertExists($path);
        $this->assertSame('paid', OrderBill::sole()->status->value);

        foreach ([$this->owner, $this->manager] as $user) {
            $photo = $this->photoOf($user, $receipt)->assertOk()->assertHeader('Content-Type', 'image/png')->assertHeader('X-Content-Type-Options', 'nosniff');
            $this->assertStringContainsString('no-store', (string) $photo->headers->get('Cache-Control'));
        }
        $this->photoOf($this->cashier, $receipt)->assertForbidden();
        // A manager of another branch, another store, and the flag off
        $elsewhere = $this->makeStaff(\App\Enums\UserRole::MANAGER, $this->makeBranch($this->store, 'Ikkinchi'));
        $this->photoOf($elsewhere, $receipt)->assertForbidden();
        $this->panel($elsewhere, $receipt)->assertForbidden();
        $this->photoOf($this->makeStaff(\App\Enums\UserRole::OWNER, null, $this->makeStore('Begona')), $receipt)->assertNotFound();
        config(['fiscal.refused_ways_out' => false]);
        $this->photoOf($this->owner, $receipt)->assertNotFound();
    }

    public function test_no_photo_is_left_when_the_mark_is_not_written(): void
    {
        $bill = $this->refusedBill();
        $photo = fn () => UploadedFile::fake()->create('chek.jpg', 100, 'image/jpeg');
        $receipt = FiscalReceipt::sole();
        $this->panel($this->owner, $receipt, ['photo' => $photo(), 'amount' => '1'])->assertStatus(422);
        $this->assertSame([], Storage::disk('local')->allFiles());

        // Something fails after the file is written and before the commit
        $seen = [];
        FiscalManualMark::created(function (FiscalManualMark $mark) use (&$seen) {
            $seen[] = $mark->photo_path;
        });
        $disk = Storage::disk('local');
        Storage::set('local', new class($disk->getDriver(), $disk->getAdapter(), $disk->getConfig()) extends \Illuminate\Filesystem\FilesystemAdapter {
            public function putFileAs($path, $file, $name = null, $options = [])
            {
                parent::putFileAs($path, $file, $name, $options);

                throw new \RuntimeException('the database went away');
            }
        });
        $this->panel($this->owner, $receipt, ['photo' => $photo()])->assertStatus(500);
        $this->assertCount(1, $seen);
        $this->assertSame([[], 0, 'failed'], [Storage::disk('local')->allFiles(), FiscalManualMark::count(), $receipt->fresh()->status->value]);
        $this->assertNotSame('paid', $bill->refresh()->status->value);
        Storage::set('local', $disk);
        $this->panel($this->owner, $receipt, ['photo' => $photo()])->assertOk();
        $this->assertCount(1, Storage::disk('local')->allFiles());
    }

    public function test_the_receipt_of_a_refund_waits_for_its_sale(): void
    {
        $bill = $this->refusedBill();
        $this->byManager($bill)->assertOk();
        $payment = Payment::where('bill_id', $bill->id)->firstOrFail();
        $this->gateway->answers[] = ScriptedGateway::refuse('Asl chek topilmadi');
        $this->posAs($this->manager, 'POST', '/refunds', ['payment_uuid' => $payment->uuid, 'amount' => '100000', 'reason' => 'Mijoz qaytardi', 'shift_uuid' => PosShift::sole()->uuid])->assertCreated();
        $refund = FiscalReceipt::where('type', 'refund')->sole();
        $sale = FiscalReceipt::where('type', 'sale')->sole();
        $this->assertSame('failed', $refund->status->value);

        \App\Domain\Fiscal\FiscalReceiptLock::outsideIssuerForTests(fn () => FiscalReceipt::whereKey($sale->id)->update(['status' => 'failed']));
        $this->panel($this->owner, $refund, ['number' => '124'])->assertStatus(422)->assertJsonPath('data.reason', 'original_receipt_invalid');
        \App\Domain\Fiscal\FiscalReceiptLock::outsideIssuerForTests(fn () => FiscalReceipt::whereKey($sale->id)->update(['status' => 'issued']));
        $this->panel($this->owner, $refund, ['number' => '124'])->assertOk()->assertJsonPath('data.status', 'issued');
        $this->assertSame('issued', PosRefund::sole()->getAttribute('fiscal_status'));
    }

    public function test_the_same_key_in_the_panel_is_one_mark(): void
    {
        $this->refusedBill();
        $receipt = FiscalReceipt::sole();
        $key = (string) Str::uuid();
        $at = now()->toIso8601String();
        $this->panel($this->owner, $receipt, ['issued_at' => $at], $key)->assertOk();
        $this->panel($this->owner, $receipt, ['issued_at' => $at], $key)->assertOk()->assertHeader('Idempotent-Replayed');
        $this->assertSame([1, 1], [FiscalManualMark::count(), AuditLog::where('action', self::MARK)->count()]);
    }
}
