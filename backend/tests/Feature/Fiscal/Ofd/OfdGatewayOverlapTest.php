<?php

namespace Tests\Feature\Fiscal\Ofd;

use App\Domain\Fiscal\FiscalDocument;
use App\Domain\Fiscal\FiscalIssuer;
use App\Domain\Fiscal\FiscalIssueResult;
use App\Domain\Fiscal\FiscalReceiptLock;
use App\Domain\Fiscal\FiscalReceiptStatus;
use App\Domain\Fiscal\FiscalService;
use App\Domain\Fiscal\Gateways\FiscalGatewayManager;
use App\Domain\Fiscal\Ofd\OfdMarketplace;
use App\Domain\Fiscal\Ofd\OfdMarketplaceGateway;
use App\Domain\Fiscal\Ofd\OfdSigner;
use App\Models\FiscalReceipt;
use App\Models\OfdMarketplaceReceipt;
use App\Models\OfdTerminal;
use App\Support\Money;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\FiscalFixtures;
use Tests\TestCase;

/**
 * Wave F re-review: what the journal says about a number ("the OFD may hold it") when two attempts at one receipt
 * overlap (one stalled past its lease, the next one claimed the receipt), when the sale is built again at the same
 * moment, and for answers that say nothing about the number (code 100 for a doubtful number, an unknown code).
 *
 * An overlap is forced where the attempt can be stopped from outside: at the signer (the last step before the
 * request) and inside the fake OFD (the request is on the wire).
 */
class OfdGatewayOverlapTest extends TestCase
{
    use RefreshDatabase;
    use FiscalFixtures;
    use OfdCoreFixtures;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpFiscal();
        $this->setUpOfd();
    }

    private function service(): FiscalService
    {
        return app(FiscalService::class);
    }

    private function sale(?string $key = null): FiscalDocument
    {
        $lines = [$this->ofdLine('90000', 'Osh', '2', '50000'), $this->ofdLine('15000', 'Yetkazib berish', unit: 'xizmat')];
        $total = Money::sum(...array_map(fn ($line) => $line->amount, $lines));
        $base = $this->document(lines: $lines, payments: [$this->card($total->toString(), 'PAYME-77')], key: $key ?? 'ofd:' . bin2hex(random_bytes(4)) . ':sale', subjectId: 1);

        return new FiscalDocument($base->type, $base->storeId, $base->branchId, null, $base->lines, $base->payments, $base->total, $base->idempotencyKey, null, 'order', $base->subjectId, null);
    }

    private function issue(FiscalDocument $document): FiscalIssueResult
    {
        return $this->service()->issueWith($document, OfdMarketplace::DRIVER);
    }

    private function row(string $uuid): OfdMarketplaceReceipt
    {
        return OfdMarketplaceReceipt::where('fiscal_receipt_uuid', $uuid)->sole();
    }

    /**
     * Runs $stall once, inside the next attempt, after it read its journal row and right before its request: where a
     * worker that stalled past its lease would wake up.
     */
    private function stallBeforeTheRequest(\Closure $stall): void
    {
        $signer = new class extends OfdSigner {
            public ?\Closure $before = null;

            public function sign(string $json, OfdTerminal $terminal): string
            {
                $before = $this->before;
                $this->before = null;
                $before !== null && $before();

                return parent::sign($json, $terminal);
            }
        };
        $signer->before = $stall;
        $this->app->instance(OfdSigner::class, $signer);
        foreach ([FiscalGatewayManager::class, FiscalService::class, FiscalIssuer::class, OfdMarketplaceGateway::class] as $resolved) {
            $this->app->forgetInstance($resolved);
        }
    }

    /** The attempt that takes the receipt over once the lease of the stalled one ran out */
    private function takeOver(): void
    {
        $this->travel(3)->minutes();
        $this->assertNotNull($this->service()->attempt((int) FiscalReceipt::sole()->id, force: true), 'the lease of the stalled attempt has run out');
    }

    /**
     * S1: attempt A stalls before its request, attempt B takes the receipt over, sends, and gets no answer. A wakes up
     * with the row as it read it. It must not send under B's number, and nothing it does may clear B's doubt: after a
     * rotation the receipt would take a second number while the OFD may hold the first.
     */
    public function test_a_stalled_attempt_neither_sends_nor_clears_the_doubt_of_the_attempt_that_took_over(): void
    {
        $this->ofdTerminal('EZ000000000001');
        // B's request gets no answer; A's (if it is sent at all) is told "send later"
        $this->fakeOfd([new ConnectionException('timed out'), 11]);
        $this->stallBeforeTheRequest(fn () => $this->takeOver());

        $result = $this->issue($this->sale());

        $this->assertSame('pending', $result->status);
        $this->assertCount(1, $this->ofdRequests, 'only the attempt that took over sent the receipt');
        $row = $this->row($result->receiptUuid);
        $this->assertSame(['allocated', 1, 1, true], [$row->status, $row->receipt_seq, $row->sends, $row->uncertain]);
        $this->assertTrue($row->mayHoldNumber());

        // A rotation: the number the OFD may hold is finished on its own VFM, never replaced by a second one
        $new = $this->ofdTerminal('EZ000000000002');
        $this->fakeOfd();
        $this->travel(2)->hours();
        $this->service()->attempt((int) $this->receipt($result->receiptUuid)->id, force: true);

        $receipt = $this->receipt($result->receiptUuid);
        $this->assertSame([FiscalReceiptStatus::ISSUED, 'EZ000000000001', '1'], [$receipt->status, $receipt->terminal_id, $receipt->receipt_number]);
        $this->assertSame([['EZ000000000001', 1, 'accepted']], OfdMarketplaceReceipt::orderBy('id')->get()->map(fn ($row) => [$row->terminal_id, $row->receipt_seq, $row->status])->all());
        $this->assertSame(0, $new->fresh()->last_receipt_seq);
        $this->assertSame($this->ofdRequests[0]['raw'], $this->ofdRequests[1]['raw']);
    }

    /**
     * S1: both requests are on the wire. A's is refused, B's (sent while A waited) gets no answer: the refusal says
     * nothing about B's send, and both sends are counted.
     */
    public function test_a_refusal_for_one_attempt_keeps_the_doubt_of_another_attempts_unanswered_send(): void
    {
        $this->ofdTerminal('EZ000000000001');
        $this->fakeOfd([
            function () {
                $this->takeOver();

                return 10;
            },
            new ConnectionException('timed out'),
        ]);

        $result = $this->issue($this->sale());

        $this->assertCount(2, $this->ofdRequests);
        $row = $this->row($result->receiptUuid);
        $this->assertSame([2, true], [$row->sends, $row->may_be_registered]);
        $this->assertTrue($row->mayHoldNumber());
        // The answer of the attempt that lost its lease is not the receipt's: it still waits for the one that holds it
        $this->assertSame(FiscalReceiptStatus::PENDING, $this->receipt($result->receiptUuid)->status);
    }

    /**
     * S1: A's request is on the wire when B's is accepted. A is then refused (the number is taken, by B's document):
     * the accepted row stays accepted.
     */
    public function test_a_refusal_that_arrives_after_another_attempt_was_accepted_does_not_reopen_the_number(): void
    {
        $this->ofdTerminal('EZ000000000001');
        $this->fakeOfd([
            function () {
                $this->takeOver();

                return ['Code' => 10, 'Message' => 'ReceiptSeq already exists'];
            },
        ]);

        $result = $this->issue($this->sale());

        $this->assertCount(2, $this->ofdRequests);
        $receipt = $this->receipt($result->receiptUuid);
        $this->assertSame([FiscalReceiptStatus::ISSUED, '1'], [$receipt->status, $receipt->receipt_number]);
        $row = $this->row($result->receiptUuid);
        $this->assertSame(['accepted', 2, false, false, 0], [$row->status, $row->sends, $row->uncertain, $row->may_be_registered, $row->response['Code']]);
    }

    /**
     * S2: the question "was the sale built again?" and the write "this number is on the wire" are one step for the
     * rebuild (OfdSaleRebuild holds the receipt FOR UPDATE while it decides): asked under a lock on the receipt, in
     * the transaction that marks the row; the request itself leaves with no lock held.
     */
    public function test_the_last_check_and_the_send_mark_are_made_under_a_lock_on_the_receipt(): void
    {
        $this->ofdTerminal('EZ000000000001');
        $base = DB::transactionLevel();
        $onTheWire = null;
        $this->fakeOfd([function () use (&$onTheWire) {
            $onTheWire = DB::transactionLevel();

            return [];
        }]);
        $statements = [];
        DB::listen(function ($query) use (&$statements) {
            $statements[] = [strtolower($query->sql), DB::transactionLevel()];
        });

        $result = $this->issue($this->sale('ofd:4242:sale'));

        $this->assertSame('issued', $result->status);
        // The first statement from $from on that $matches
        $find = function (callable $matches, int $from = 0) use ($statements): int {
            foreach ($statements as $index => [$sql]) {
                if ($index >= $from && $matches($sql)) {
                    return $index;
                }
            }
            $this->fail('a statement the send must make is missing');
        };
        $lock = $find(fn (string $sql) => str_contains($sql, 'from "fiscal_receipts"') && str_ends_with($sql, 'for share'));
        $asked = $find(fn (string $sql) => str_contains($sql, 'from "fiscal_receipts"') && str_contains($sql, '"idempotency_key"::text like'), $lock);
        $rowLock = $find(fn (string $sql) => str_contains($sql, 'from "ofd_marketplace_receipts"') && str_ends_with($sql, 'for update'), $asked);
        $marked = $find(fn (string $sql) => str_starts_with($sql, 'update "ofd_marketplace_receipts"') && str_contains($sql, '"uncertain" = ?'), $rowLock);
        $this->assertStringContainsString('"sends" = ?', $statements[$marked][0]);

        // One transaction from the lock to the mark: nothing between them let the lock go
        $levels = array_column(array_slice($statements, $lock, $marked - $lock + 1), 1);
        $this->assertGreaterThan($base, min($levels), 'the lock on the receipt is held until the row is marked');
        $this->assertSame($base, $onTheWire, 'no lock is held while the OFD is asked');
    }

    /**
     * N3: a receipt that finds itself superseded right before its request gives its number back as refused; a send of
     * that number that got no answer stays on the row (may_be_registered), not as a half-open `uncertain`.
     */
    public function test_a_superseded_receipt_keeps_the_doubt_of_its_unanswered_send_as_may_be_registered(): void
    {
        $this->ofdTerminal('EZ000000000001');
        $this->fakeOfd([new ConnectionException('timed out')]);
        $result = $this->issue($this->sale('ofd:4242:sale'));
        $this->assertSame(['allocated', true, false], [$this->row($result->receiptUuid)->status, $this->row($result->receiptUuid)->uncertain, $this->row($result->receiptUuid)->may_be_registered]);

        $old = $this->receipt($result->receiptUuid);
        $this->stallBeforeTheRequest(function () use ($old) {
            $later = $old->replicate(['id']);
            FiscalReceiptLock::outsideIssuerForTests(fn () => $later->forceFill(['uuid' => (string) Str::uuid(), 'idempotency_key' => 'ofd:4242:sale:r1', 'status' => FiscalReceiptStatus::FAILED])->save());
        });
        $this->travel(2)->hours();
        $this->service()->attempt((int) $old->id, force: true);

        $failed = $this->receipt($old->uuid);
        $this->assertSame(FiscalReceiptStatus::FAILED, $failed->status, (string) $failed->error);
        $this->assertStringContainsString('qayta tuzilgan', (string) $failed->error);
        $this->assertCount(1, $this->ofdRequests);
        $row = $this->row($old->uuid);
        $this->assertSame(['rejected', 1, false, true], [$row->status, $row->sends, $row->uncertain, $row->may_be_registered]);
    }

    /**
     * N1: "the time is older than 24 hours" for a number the OFD may hold. A document with a new time is another
     * document: it is not sent under that number. The receipt fails for the team's check, the bytes stay as sent.
     */
    public function test_code_100_for_a_number_the_ofd_may_hold_is_not_answered_with_another_document(): void
    {
        $this->ofdTerminal('EZ000000000001');
        $this->fakeOfd([new ConnectionException('timed out'), 100]);
        $this->travelTo('2026-12-15 06:30:15');
        $result = $this->issue($this->sale());
        $sent = $this->row($result->receiptUuid)->request_json;

        $this->travel(26)->hours();
        $this->service()->sweep();

        $failed = $this->receipt($result->receiptUuid);
        $this->assertSame(FiscalReceiptStatus::FAILED, $failed->status, (string) $failed->error);
        $this->assertStringContainsString("OFD'da ro'yxatdan o'tgan bo'lishi mumkin", (string) $failed->error);
        $this->assertStringContainsString('kod 100', (string) $failed->error);
        $this->assertStringContainsString('EZ000000000001', (string) $failed->error);
        $this->assertSame([$sent, $sent], array_column($this->ofdRequests, 'raw'));
        $row = $this->row($failed->uuid);
        $this->assertSame(['rejected', 2, false, true, $sent, 100], [$row->status, $row->sends, $row->uncertain, $row->may_be_registered, $row->request_json, $row->response['Code']]);

        // "Qayta yuborish" (after the check at the OFD): the same bytes again; an acceptance of them ends the doubt
        $this->fakeOfd();
        $issued = $this->service()->retryNow($failed);
        $this->assertSame([FiscalReceiptStatus::ISSUED, '1'], [$issued->status, $issued->receipt_number]);
        $this->assertSame($sent, $this->ofdRequests[2]['raw']);
        $this->assertSame(['accepted', false, false], [$this->row($failed->uuid)->status, $this->row($failed->uuid)->uncertain, $this->row($failed->uuid)->may_be_registered]);
    }

    /**
     * N2: a code the specification does not name is no answer about the number: the send stays unanswered, and a
     * refusal that follows is "may be registered".
     */
    public function test_an_unknown_code_leaves_the_send_unanswered(): void
    {
        $this->ofdTerminal('EZ000000000001');
        $this->fakeOfd([77, 10]);

        $result = $this->issue($this->sale());

        $this->assertSame('pending', $result->status);
        $this->assertStringContainsString('kod 77', (string) $result->error);
        $row = $this->row($result->receiptUuid);
        $this->assertSame(['allocated', true, 77], [$row->status, $row->uncertain, $row->response['Code']]);

        $this->travel(2)->hours();
        $this->service()->sweep();

        $failed = $this->receipt($result->receiptUuid);
        $this->assertSame(FiscalReceiptStatus::FAILED, $failed->status);
        $this->assertStringContainsString("ro'yxatdan o'tgan bo'lishi mumkin", (string) $failed->error);
        $row = $this->row($failed->uuid);
        $this->assertSame(['rejected', false, true], [$row->status, $row->uncertain, $row->may_be_registered]);
        $this->assertSame($this->ofdRequests[0]['raw'], $this->ofdRequests[1]['raw']);
    }
}
