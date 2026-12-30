<?php

namespace Tests\Feature\Fiscal;

use App\Domain\Fiscal\FiscalFailureKind;
use App\Domain\Fiscal\FiscalReceiptStatus;
use App\Domain\Fiscal\FiscalReceiptType;
use App\Domain\Fiscal\Gateways\FiscalGatewayException;
use App\Models\FiscalReceipt;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

/**
 * What a receipt that was not registered says of itself: how its last attempt ended (failure_kind) and whether the
 * provider may hold it (may_be_registered). Written whatever config('fiscal.refused_ways_out') says.
 */
class FiscalFailureKindTest extends TestCase
{
    use RefreshDatabase;
    use RefusedReceiptFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpRefused();
    }

    /** @return array{0: string, 1: string|null, 2: bool} */
    private function state(FiscalReceipt $receipt): array
    {
        $receipt = $receipt->fresh();

        return [$receipt->status->value, $receipt->failure_kind?->value, $receipt->may_be_registered];
    }

    public function test_a_clean_refusal_leaves_no_doubt(): void
    {
        $this->assertSame(['failed', 'refused', false], $this->state($this->refusedSale()));
    }

    public function test_the_doubt_is_written_before_the_request_leaves(): void
    {
        $seen = null;
        $receipt = $this->refusedSale(function (FiscalReceipt $receipt) use (&$seen) {
            $seen = DB::table('fiscal_receipts')->where('id', $receipt->id)->first(['attempts', 'may_be_registered']);

            return ScriptedGateway::registered();
        });

        $this->assertSame([1, true], [(int) $seen->attempts, (bool) $seen->may_be_registered]);
        $this->assertSame(['issued', null, false], $this->state($receipt));
    }

    public function test_an_unanswered_send_leaves_a_doubt_that_a_later_refusal_does_not_clear(): void
    {
        $receipt = $this->refusedSale(ScriptedGateway::silent());
        $this->assertSame(['pending', 'unanswered', true], $this->state($receipt));

        $this->gateway->answers[] = ScriptedGateway::refuse();
        $this->service()->retryNow($receipt);
        $this->assertSame(['failed', 'refused', true], $this->state($receipt));

        // A refusal of the next try does not either; an issued receipt has none
        $this->gateway->answers[] = ScriptedGateway::refuse();
        $this->service()->retryNow($receipt->fresh());
        $this->assertSame(['failed', 'refused', true], $this->state($receipt));
        $this->service()->retryNow($receipt->fresh());
        $this->assertSame(['issued', null, false], $this->state($receipt));
    }

    public function test_an_error_of_the_driver_is_an_unanswered_send(): void
    {
        $receipt = $this->refusedSale(fn () => throw new RuntimeException('cURL error 28'));
        $this->assertSame(['pending', 'unanswered', true], $this->state($receipt));
    }

    public function test_a_provider_that_cannot_be_asked_was_not_sent_the_receipt(): void
    {
        $receipt = $this->refusedSale();
        $this->gateway->status = fn () => throw FiscalGatewayException::unavailable('Yo\'q');
        $this->service()->retryNow($receipt);

        $this->assertSame(['register:' . self::OSH_MXIK, 'status'], $this->gateway->asked);
        $this->assertSame(['pending', 'unanswered', false], $this->state($receipt));
    }

    public function test_a_receipt_we_refuse_ourselves_was_not_sent(): void
    {
        $sale = $this->refusedSale(fn () => ScriptedGateway::registered());
        $refund = $this->refusedSale(ScriptedGateway::refuse(), $this->document(FiscalReceiptType::REFUND, key: 'refund-1', original: $sale->uuid));
        // The month of the sale was archived: its row is gone
        DB::table('fiscal_receipts')->where('id', $sale->id)->delete();
        $refund->forceFill(['original_receipt_id' => $sale->id])->save();

        $this->service()->retryNow($refund);
        $this->assertSame(['failed', 'internal', false], $this->state($refund));
        $this->assertCount(2, $this->gateway->asked, 'nothing was sent');
    }

    public function test_attempts_that_ran_out_and_an_old_receipt_keep_what_was_known(): void
    {
        config(['fiscal.retry.max_attempts' => 1]);
        $receipt = $this->refusedSale(ScriptedGateway::silent());
        $this->assertSame(['failed', 'unanswered', true], $this->state($receipt));

        $old = $this->refusedSale(ScriptedGateway::silent(), $this->document(key: 'sale-2'));
        $old->forceFill(['status' => FiscalReceiptStatus::PENDING])->save();
        $this->travel(40)->days();
        $this->service()->sweep();
        $this->assertSame(['failed', 'unanswered', true], $this->state($old));
    }

    public function test_a_receipt_sent_by_the_code_of_before_is_one_the_provider_may_hold(): void
    {
        $receipt = $this->refusedSale();
        // As an app server that still runs the old code writes it while the new one is being rolled out
        DB::table('fiscal_receipts')->where('id', $receipt->id)->update(['failure_kind' => null, 'may_be_registered' => false]);
        $this->assertTrue($receipt->fresh()->mayBeRegistered());

        $this->gateway->answers[] = ScriptedGateway::refuse();
        $this->service()->retryNow($receipt->fresh());
        $this->assertSame(['failed', FiscalFailureKind::REFUSED->value, true], $this->state($receipt));
    }
}
