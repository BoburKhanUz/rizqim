<?php

namespace Tests\Feature\Fiscal;

use App\Domain\Fiscal\FiscalException;
use App\Domain\Fiscal\FiscalReceiptStatus;
use App\Domain\Fiscal\FiscalReceiptType;
use App\Domain\Fiscal\Gateways\FiscalGatewayException;
use App\Domain\Fiscal\ManualReceiptMark;
use App\Events\Broadcast\FiscalReceiptUpdatedBroadcast;
use App\Models\FiscalManualMark;
use App\Models\FiscalReceipt;
use App\Support\Money;
use Carbon\CarbonInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Tests\TestCase;

/**
 * FiscalService::recordManual: the receipt was made on another device and a person wrote it down. Ours is then issued
 * and never sent; two receipts of one sale are guarded against.
 */
class ManualReceiptMarkTest extends TestCase
{
    use RefreshDatabase;
    use RefusedReceiptFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpRefused();
    }

    private function mark(string $number = '123', string $amount = '100000', bool $confirmed = false, ?CarbonInterface $at = null, ?CarbonInterface $notBefore = null, string $terminal = 'kassa-7'): ManualReceiptMark
    {
        return new ManualReceiptMark($terminal, $number, $at ?? now(), Money::of($amount), 'Internet yo\'q edi', sign: '900100', notBefore: $notBefore,
            markedBy: (int) $this->owner->id, mayBeRegisteredConfirmed: $confirmed);
    }

    public function test_a_refused_receipt_is_issued_by_hand_and_never_sent(): void
    {
        $receipt = $this->refusedSale();
        Event::fake([FiscalReceiptUpdatedBroadcast::class]);
        $marked = $this->service()->recordManual($this->document(key: 'sale-1'), $this->mark(' 12 3a '));

        $this->assertSame([$receipt->uuid, FiscalReceiptStatus::ISSUED, 'external', 'manual', 'KASSA-7', '12 3A', '900100', false, null],
            [$marked->uuid, $marked->status, $marked->driver, $marked->provider, $marked->terminal_id, $marked->receipt_number, $marked->fiscal_sign, $marked->non_fiscal, $marked->error]);
        $this->assertSame(self::OSH_MXIK, $marked->lines[0]['mxik_code']);
        $mark = FiscalManualMark::sole();
        $this->assertSame([$receipt->uuid, 'KASSA-7', '12 3A', 'scripted', 'MXIK topilmadi', false, (int) $this->owner->id],
            [$mark->receipt_uuid, $mark->terminal, $mark->number, $mark->previous_driver, $mark->previous_error, $mark->may_be_registered, $mark->marked_by]);
        Event::assertDispatchedTimes(FiscalReceiptUpdatedBroadcast::class, 1);

        $asked = $this->gateway->asked;
        $this->travel(40)->days();
        $this->service()->sweep();
        $this->service()->retryNow($marked);
        $this->assertSame('issued', $this->issuer()->reissue($this->document(key: 'sale-1'))->status);
        $this->assertSame($asked, $this->gateway->asked);
    }

    public function test_a_sale_that_never_had_a_receipt_gets_one(): void
    {
        Event::fake([FiscalReceiptUpdatedBroadcast::class]);
        // Our own check refused it (no MXIK): no row was ever written
        $marked = $this->service()->recordManual($this->document(lines: [$this->line('100000', '')], key: 'sale-1'), $this->mark());

        $this->assertSame([FiscalReceiptStatus::ISSUED, 'external', 0], [$marked->status, $marked->driver, $marked->attempts]);
        $this->assertNull(FiscalManualMark::sole()->previous_driver);
        $this->assertSame([], $this->gateway->asked);
        Event::assertDispatched(FiscalReceiptUpdatedBroadcast::class, fn ($event) => $event->uuid === $marked->uuid && $event->status === 'issued');
    }

    public function test_a_receipt_the_provider_holds_is_recorded_as_ours(): void
    {
        $receipt = $this->refusedSale(ScriptedGateway::silent());
        $this->gateway->status = fn () => ScriptedGateway::registered('55');

        $this->assertRefused(FiscalException::ALREADY_ISSUED, 409, fn () => $this->service()->recordManual($this->document(key: 'sale-1'), $this->mark(confirmed: true)));
        $this->assertSame([FiscalReceiptStatus::ISSUED, '55', 'scripted', 0], [$receipt->fresh()->status, $receipt->fresh()->receipt_number, $receipt->fresh()->driver, FiscalManualMark::count()]);
    }

    public function test_a_receipt_that_may_be_registered_needs_a_second_yes(): void
    {
        $receipt = $this->refusedSale(ScriptedGateway::silent());
        $this->gateway->status = fn () => throw FiscalGatewayException::unavailable('Yo\'q');

        $this->assertRefused(FiscalException::MAY_BE_REGISTERED, 409, fn () => $this->service()->recordManual($this->document(key: 'sale-1'), $this->mark()));
        $this->assertSame(FiscalReceiptStatus::PENDING, $receipt->fresh()->status);

        $marked = $this->service()->recordManual($this->document(key: 'sale-1'), $this->mark(confirmed: true));
        $this->assertSame([FiscalReceiptStatus::ISSUED, true, true], [$marked->status, $marked->may_be_registered, FiscalManualMark::sole()->may_be_registered]);
    }

    public function test_the_same_mark_again_is_the_same_answer_and_another_one_is_refused(): void
    {
        $this->refusedSale();
        $first = $this->service()->recordManual($this->document(key: 'sale-1'), $this->mark());
        $recorded = null;
        $again = $this->service()->recordManual($this->document(key: 'sale-1'), $this->mark(terminal: 'KASSA-7 '), function (FiscalReceipt $receipt, bool $new) use (&$recorded) {
            $recorded = $new;
        });
        $this->assertSame([$first->uuid, false], [$again->uuid, $recorded]);
        $this->assertRefused(FiscalException::ALREADY_ISSUED, 409, fn () => $this->service()->recordManual($this->document(key: 'sale-1'), $this->mark('999')));
        $this->assertSame(1, FiscalManualMark::count());
    }

    public function test_one_paper_receipt_covers_one_sale(): void
    {
        $this->refusedSale();
        $first = $this->service()->recordManual($this->document(key: 'sale-1'), $this->mark());
        $second = $this->refusedSale(document: $this->document(key: 'sale-2'));

        $e = $this->assertRefused(FiscalException::RECEIPT_ALREADY_USED, 409, fn () => $this->service()->recordManual($this->document(key: 'sale-2'), $this->mark(terminal: ' Kassa-7')));
        $this->assertSame($first->uuid, $e->context['receipt_uuid']);
        $this->assertSame(FiscalReceiptStatus::FAILED, $second->fresh()->status);
        // A sale without a row leaves none behind either
        $this->assertRefused(FiscalException::RECEIPT_ALREADY_USED, 409, fn () => $this->service()->recordManual($this->document(key: 'sale-3'), $this->mark()));
        $this->assertSame(0, FiscalReceipt::where('idempotency_key', 'sale-3')->count());
        // The same number on another kassa is another receipt
        $this->assertSame(FiscalReceiptStatus::ISSUED, $this->service()->recordManual($this->document(key: 'sale-2'), $this->mark(terminal: 'kassa-8'))->status);
    }

    public function test_a_receipt_we_registered_ourselves_covers_no_other_sale(): void
    {
        // Our own receipt of another sale: terminal VK-1, number 77
        $own = $this->refusedSale(fn () => ScriptedGateway::registered());
        $refused = $this->refusedSale(document: $this->document(key: 'sale-2'));

        foreach (['sale-2', 'sale-3'] as $key) {
            $e = $this->assertRefused(FiscalException::RECEIPT_ALREADY_USED, 409, fn () => $this->service()->recordManual($this->document(key: $key), $this->mark('77', terminal: ' vk-1 ')));
            $this->assertSame($own->uuid, $e->context['receipt_uuid']);
        }
        $this->assertSame([FiscalReceiptStatus::FAILED, 0, 0], [$refused->fresh()->status, FiscalManualMark::count(), FiscalReceipt::where('idempotency_key', 'sale-3')->count()]);

        // Another device's number 77 and our other numbers are free
        $this->assertSame(FiscalReceiptStatus::ISSUED, $this->service()->recordManual($this->document(key: 'sale-2'), $this->mark('77'))->status);
        $this->assertSame(FiscalReceiptStatus::ISSUED, $this->service()->recordManual($this->document(key: 'sale-3'), $this->mark('78', terminal: 'VK-1'))->status);
    }

    public function test_a_receipt_registered_under_a_number_that_was_marked_is_recorded_and_said_aloud(): void
    {
        $this->refusedSale();
        $marked = $this->service()->recordManual($this->document(key: 'sale-1'), $this->mark('77', terminal: 'vk-1'));
        Log::spy();
        $this->assertSame(FiscalReceiptStatus::ISSUED, $this->refusedSale(fn () => ScriptedGateway::registered(), $this->document(key: 'sale-2'))->status);
        $this->issuer()->recordExternal($this->document(key: 'sale-3'), 'payme', ['receipt_number' => '77', 'terminal_id' => 'VK-1']);

        Log::shouldHaveReceived('critical')->twice()->withArgs(fn (string $message, array $context) => $context['marked_receipt'] === $marked->uuid);
    }

    public function test_a_mark_and_a_registration_of_one_number_wait_for_each_other(): void
    {
        config(['fiscal.idempotency.lock_timeout_ms' => 100, 'database.connections.other' => config('database.connections.' . DB::getDefaultConnection())]);
        $this->refusedSale();
        $other = DB::connection('other');
        try {
            // Of the session: a transaction opened on it would hold back this connection's after-commit work
            $other->select('SELECT pg_advisory_lock(hashtextextended(?, 0))', ["fiscal-number:{$this->store->id}:VK-1:77"]);

            $this->assertRefused(FiscalException::RECEIPT_BUSY, 409, fn () => $this->service()->recordManual($this->document(key: 'sale-1'), $this->mark('77', terminal: 'vk-1')));
            // The registration is not lost: it is asked for again
            $late = $this->refusedSale(fn () => ScriptedGateway::registered(), $this->document(key: 'sale-2'));
            $this->assertSame([FiscalReceiptStatus::PENDING, true], [$late->status, $late->may_be_registered]);
        } finally {
            $other->select('SELECT pg_advisory_unlock_all()');
            DB::purge('other');
        }
        $this->gateway->status = fn () => ScriptedGateway::registered();
        $this->assertSame(FiscalReceiptStatus::ISSUED, $this->service()->retryNow($late)->status);
    }

    public function test_the_sum_and_the_time_are_the_sales(): void
    {
        $this->refusedSale();
        $document = $this->document(key: 'sale-1');
        $e = $this->assertRefused(FiscalException::AMOUNT_MISMATCH, 422, fn () => $this->service()->recordManual($document, $this->mark(amount: '99999.99')));
        $this->assertSame('100000.00', $e->context['expected']);
        $this->assertRefused(FiscalException::ISSUED_AT_INVALID, 422, fn () => $this->service()->recordManual($document, $this->mark(at: now()->addMinutes(6))));
        $this->assertRefused(FiscalException::ISSUED_AT_INVALID, 422, fn () => $this->service()->recordManual($document, $this->mark(at: now()->subMinutes(20), notBefore: now()->subMinutes(10))));
        $this->assertRefused(FiscalException::INVALID_DOCUMENT, 422, fn () => $this->service()->recordManual($document, $this->mark(' ')));
        $this->assertSame(0, FiscalManualMark::count());

        // Two devices, two clocks
        $this->assertSame(FiscalReceiptStatus::ISSUED, $this->service()->recordManual($document, $this->mark(at: now()->subMinutes(12), notBefore: now()->subMinutes(10)))->status);
    }

    public function test_not_while_an_attempt_runs(): void
    {
        $receipt = $this->refusedSale();
        $this->gateway->answers[] = function () {
            $this->assertRefused(FiscalException::RECEIPT_BUSY, 409, fn () => $this->service()->recordManual($this->document(key: 'sale-1'), $this->mark(confirmed: true)));

            return ScriptedGateway::registered();
        };
        $this->assertSame([FiscalReceiptStatus::ISSUED, 'scripted'], [$this->service()->retryNow($receipt)->status, $receipt->fresh()->driver]);
    }

    public function test_the_callers_part_and_the_mark_are_written_together(): void
    {
        $receipt = $this->refusedSale();
        try {
            $this->service()->recordManual($this->document(key: 'sale-1'), $this->mark(), fn () => throw new RuntimeException('the key was taken over'));
            $this->fail('the callback was not run');
        } catch (RuntimeException) {
        }
        $this->assertSame([FiscalReceiptStatus::FAILED, 0], [$receipt->fresh()->status, FiscalManualMark::count()]);
    }

    public function test_a_receipt_whose_registration_cannot_be_written_can_be_marked_by_hand(): void
    {
        $receipt = $this->refusedSale();
        $this->gateway->status = fn () => ScriptedGateway::registered();
        FiscalReceipt::updating(fn (FiscalReceipt $row) => $row->isDirty('status') && $row->status === FiscalReceiptStatus::ISSUED && $row->driver !== 'external'
            ? throw new RuntimeException('Lock not available') : null);

        $this->assertRefused(FiscalException::MAY_BE_REGISTERED, 409, fn () => $this->service()->recordManual($this->document(key: 'sale-1'), $this->mark()));
        $marked = $this->service()->recordManual($this->document(key: 'sale-1'), $this->mark(confirmed: true));
        $this->assertSame([$receipt->uuid, FiscalReceiptStatus::ISSUED, true], [$marked->uuid, $marked->status, FiscalManualMark::sole()->may_be_registered]);
    }

    public function test_a_withdrawn_sale_and_a_refund(): void
    {
        $receipt = $this->refusedSale();
        $this->service()->withdraw($receipt, $this->service()->askProvider($receipt));
        $this->assertRefused(FiscalException::RECEIPT_WITHDRAWN, 409, fn () => $this->service()->recordManual($this->document(key: 'sale-1'), $this->mark()));

        // The refund of a sale that was marked by hand is marked by hand too
        $this->refusedSale(document: $this->document(key: 'sale-2'));
        $sale = $this->service()->recordManual($this->document(key: 'sale-2'), $this->mark());
        $refund = $this->service()->recordManual($this->document(FiscalReceiptType::REFUND, key: 'refund-2', original: $sale->uuid), $this->mark('124'));
        $this->assertSame([FiscalReceiptStatus::ISSUED, (int) $sale->id], [$refund->status, (int) $refund->original_receipt_id]);
    }
}
