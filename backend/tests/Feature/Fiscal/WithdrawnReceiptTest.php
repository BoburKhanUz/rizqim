<?php

namespace Tests\Feature\Fiscal;

use App\Domain\Fiscal\FiscalException;
use App\Domain\Fiscal\FiscalReceiptStatus;
use App\Domain\Fiscal\FiscalReceiptType;
use App\Domain\Fiscal\ProviderAnswer;
use App\Domain\Fiscal\ProviderWord;
use App\Events\Broadcast\FiscalReceiptUpdatedBroadcast;
use App\Models\FiscalReceipt;
use App\Services\Admin\Pos\PosFiscal;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

/**
 * FiscalService::withdraw: a sale given back whole before the provider held its receipt. Final: nothing sends it.
 */
class WithdrawnReceiptTest extends TestCase
{
    use RefreshDatabase;
    use RefusedReceiptFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpRefused();
    }

    private function withdrawn(): FiscalReceipt
    {
        $receipt = $this->refusedSale();

        return $this->service()->withdraw($receipt, $this->service()->askProvider($receipt));
    }

    public function test_nothing_sends_a_withdrawn_receipt(): void
    {
        $receipt = $this->withdrawn();
        $this->assertSame([FiscalReceiptStatus::WITHDRAWN, null], [$receipt->status, $receipt->next_attempt_at]);
        $asked = $this->gateway->asked;

        $this->travel(40)->days();
        $this->assertSame(0, $this->service()->sweep());
        $this->assertNull($this->service()->attempt((int) $receipt->id, force: true));
        $this->service()->retryNow($receipt);
        $this->service()->resend($receipt, [$this->line('100000', self::NEW_MXIK)]);
        // The till's retry, the order's close and the shift's close ask through reissue()
        $this->assertSame('withdrawn', $this->issuer()->reissue($this->document(key: 'sale-1'))->status);
        $this->assertSame('withdrawn', $this->issuer()->issue($this->document(key: 'sale-1'))->status);

        $this->assertSame($asked, $this->gateway->asked);
        $this->assertSame(FiscalReceiptStatus::WITHDRAWN, $receipt->fresh()->status);
        $this->assertSame(0, FiscalReceipt::unissued()->count(), 'it is in no list of receipts that wait');
        $this->assertFalse(app(PosFiscal::class)->retryable($receipt->fresh()));
    }

    public function test_it_is_announced_once_and_may_stand_in_the_refunds_transaction(): void
    {
        $receipt = $this->refusedSale();
        $word = $this->service()->askProvider($receipt);
        Event::fake([FiscalReceiptUpdatedBroadcast::class]);

        DB::transaction(fn () => $this->service()->withdraw($receipt, $word));
        $this->service()->withdraw($receipt, $word);

        Event::assertDispatchedTimes(FiscalReceiptUpdatedBroadcast::class, 1);
        Event::assertDispatched(FiscalReceiptUpdatedBroadcast::class, fn ($event) => $event->status === 'withdrawn');
    }

    public function test_a_receipt_the_provider_may_hold_is_not_withdrawn(): void
    {
        $lost = $this->refusedSale(ScriptedGateway::silent());
        $this->assertRefused(FiscalException::MAY_BE_REGISTERED, 409, fn () => $this->service()->withdraw($lost, new ProviderWord($lost->uuid, ProviderAnswer::UNKNOWN, 1)));

        // It is there after all: ours, issued
        $this->gateway->status = fn () => ScriptedGateway::registered();
        $word = $this->service()->askProvider($lost);
        $this->assertSame(ProviderAnswer::FOUND, $word->answer);
        $this->assertRefused(FiscalException::ALREADY_ISSUED, 409, fn () => $this->service()->withdraw($lost, $word));
    }

    public function test_the_providers_word_lets_a_lost_receipt_go(): void
    {
        $lost = $this->refusedSale(ScriptedGateway::silent());
        $this->assertSame(FiscalReceiptStatus::WITHDRAWN, $this->service()->withdraw($lost, $this->service()->askProvider($lost))->status);
    }

    public function test_not_while_it_is_being_sent_and_nothing_but_a_sale(): void
    {
        $receipt = $this->refusedSale();
        $word = $this->service()->askProvider($receipt);
        $this->gateway->answers[] = function (FiscalReceipt $running) use ($word) {
            $this->assertRefused(FiscalException::RECEIPT_BUSY, 409, fn () => $this->service()->withdraw($running->fresh(), $word));

            return ScriptedGateway::registered();
        };
        $this->assertSame(FiscalReceiptStatus::ISSUED, $this->service()->retryNow($receipt)->status);

        $refund = $this->refusedSale(ScriptedGateway::refuse(), $this->document(FiscalReceiptType::REFUND, key: 'refund-1', original: $receipt->uuid));
        $this->assertRefused(FiscalException::INVALID_DOCUMENT, 422, fn () => $this->service()->withdraw($refund, $this->service()->askProvider($refund)));
    }

    public function test_an_answer_that_comes_after_it_is_not_lost_without_a_word(): void
    {
        Log::spy();
        $receipt = null;
        $this->refusedSale(function (FiscalReceipt $running) use (&$receipt) {
            $receipt = $running;
            $this->travel(config('fiscal.retry.lease_seconds') + 1)->seconds();
            $this->service()->withdraw($running->fresh(), $this->service()->askProvider($running->fresh()));

            return ScriptedGateway::registered();
        });

        $this->assertSame(FiscalReceiptStatus::WITHDRAWN, $receipt->fresh()->status);
        Log::shouldHaveReceived('critical')->once()->withArgs(fn (string $message, array $context) => $context['receipt'] === $receipt->uuid && $context['receipt_number'] === '77');
    }
}
