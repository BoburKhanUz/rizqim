<?php

namespace Tests\Feature\Fiscal;

use App\Domain\Fiscal\FiscalException;
use App\Domain\Fiscal\FiscalLine;
use App\Domain\Fiscal\FiscalReceiptStatus;
use App\Domain\Fiscal\FiscalReceiptType;
use App\Domain\Fiscal\FiscalVat;
use App\Domain\Fiscal\Gateways\FiscalGatewayException;
use App\Domain\Fiscal\Gateways\FiscalProviderResponse;
use App\Domain\Fiscal\ProviderAnswer;
use App\Domain\Fiscal\ProviderWord;
use App\Models\FiscalReceipt;
use App\Models\FiscalReceiptRevision;
use App\Support\Money;
use App\Support\Quantity;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Tests\TestCase;

/**
 * A refused receipt sent again with its fiscal data put right (FiscalService::askProvider, replaceContent, resend): the
 * same receipt with other lines, only when the provider does not hold it, and never another sum.
 */
class CorrectedReceiptTest extends TestCase
{
    use RefreshDatabase;
    use RefusedReceiptFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpRefused();
    }

    /** @return list<FiscalLine> */
    private function corrected(string $amount = '100000'): array
    {
        return [$this->line($amount, self::NEW_MXIK, name: 'Osh (to\'y)')];
    }

    private function mxik(FiscalReceipt $receipt): string
    {
        return (string) $receipt->fresh()->lines[0]['mxik_code'];
    }

    public function test_a_clean_refusal_goes_out_again_with_the_new_code(): void
    {
        $receipt = $this->refusedSale();
        $before = $receipt->fresh();

        $again = $this->service()->resend($receipt, $this->corrected(), $this->owner);

        $this->assertSame(FiscalReceiptStatus::ISSUED, $again->status);
        $this->assertSame(['register:' . self::OSH_MXIK, 'status', 'status', 'register:' . self::NEW_MXIK], $this->gateway->asked);
        $this->assertSame([$before->uuid, $before->idempotency_key, '100000.00', $before->driver], [$again->uuid, $again->idempotency_key, $again->total, $again->driver]);
        $this->assertSame([self::NEW_MXIK, 1, 1], [$this->mxik($again), $again->revision, $again->sent_revision]);
        $this->assertSame(1, FiscalReceipt::count());

        $kept = FiscalReceiptRevision::sole();
        $this->assertSame([$before->uuid, 0, self::OSH_MXIK, 'refused', 'MXIK topilmadi', 1, (int) $this->owner->id, 'vat', 'scripted'], [
            $kept->receipt_uuid, $kept->revision, $kept->lines[0]['mxik_code'], $kept->failure_kind?->value, $kept->error, $kept->attempts, $kept->replaced_by_user, $kept->tax_regime, $kept->driver,
        ]);
    }

    public function test_the_same_lines_write_no_revision(): void
    {
        $receipt = $this->refusedSale();
        $again = $this->service()->resend($receipt, [$this->line('100000')], $this->owner);

        $this->assertSame([FiscalReceiptStatus::ISSUED, 0], [$again->status, $again->revision]);
        $this->assertSame(0, FiscalReceiptRevision::count());
    }

    public function test_a_lost_answer_found_at_the_provider_is_recorded_with_the_old_lines(): void
    {
        $receipt = $this->refusedSale(ScriptedGateway::silent());
        $this->gateway->status = fn () => ScriptedGateway::registered('55');

        $again = $this->service()->resend($receipt, $this->corrected());

        $this->assertSame([FiscalReceiptStatus::ISSUED, '55', self::OSH_MXIK, 0], [$again->status, $again->receipt_number, $this->mxik($again), $again->revision]);
        $this->assertSame(['register:' . self::OSH_MXIK, 'status'], $this->gateway->asked, 'nothing was registered again');
    }

    public function test_a_lost_answer_the_provider_does_not_have_takes_the_new_lines(): void
    {
        $receipt = $this->refusedSale(ScriptedGateway::silent());
        $again = $this->service()->resend($receipt, $this->corrected());

        $this->assertSame([FiscalReceiptStatus::ISSUED, self::NEW_MXIK], [$again->status, $this->mxik($again)]);
    }

    public function test_without_the_providers_word_an_unanswered_receipt_goes_with_the_same_lines(): void
    {
        // A lost answer, then a refusal: the refusal does not clear the doubt
        $receipt = $this->refusedSale(ScriptedGateway::silent());
        $this->gateway->answers[] = ScriptedGateway::refuse();
        $this->service()->retryNow($receipt);

        $this->gateway->status = fn () => throw FiscalGatewayException::unavailable('Yo\'q');
        $again = $this->service()->resend($receipt, $this->corrected());
        $this->assertSame([FiscalReceiptStatus::PENDING, self::OSH_MXIK, 0], [$again->status, $this->mxik($again), $again->revision]);
        $this->assertNotContains('register:' . self::NEW_MXIK, $this->gateway->asked);
    }

    public function test_a_provider_without_the_question_allows_new_lines_after_clean_refusals_only(): void
    {
        $this->useDriver('scripted_mute');
        $clean = $this->refusedSale();
        $lost = $this->refusedSale(ScriptedGateway::silent(), $this->document(key: 'sale-2'));

        $this->assertSame(ProviderAnswer::UNKNOWN, $this->service()->askProvider($lost)->answer);
        $this->assertSame(self::NEW_MXIK, $this->mxik($this->service()->resend($clean, $this->corrected())));
        $this->assertSame(self::OSH_MXIK, $this->mxik($this->service()->resend($lost, $this->corrected())));
    }

    public function test_two_presses_at_once_send_it_once(): void
    {
        $receipt = $this->refusedSale();
        $this->gateway->answers[] = function (FiscalReceipt $running) {
            $this->assertSame(ProviderAnswer::BUSY, $this->service()->askProvider($running)->answer);
            $second = $this->service()->resend($running, [$this->line('100000', '10202001001000008')]);
            $this->assertSame([FiscalReceiptStatus::PENDING, self::NEW_MXIK], [$second->status, $this->mxik($second)]);

            return ScriptedGateway::registered();
        };

        $again = $this->service()->resend($receipt, $this->corrected());
        $this->assertSame([FiscalReceiptStatus::ISSUED, self::NEW_MXIK, 1], [$again->status, $this->mxik($again), $again->revision]);
        $this->assertCount(2, array_filter($this->gateway->asked, fn (string $asked) => str_starts_with($asked, 'register')));
    }

    public function test_the_word_is_worthless_after_another_send(): void
    {
        $receipt = $this->refusedSale();
        $word = $this->service()->askProvider($receipt);
        $this->assertSame([ProviderAnswer::NOT_THERE, 1], [$word->answer, $word->attempts]);
        $this->gateway->answers[] = ScriptedGateway::silent();
        $this->service()->retryNow($receipt);

        $this->assertRefused(FiscalException::RECEIPT_BUSY, 409, fn () => $this->service()->replaceContent($receipt, $this->corrected(), $word));
        $this->assertRefused(FiscalException::MAY_BE_REGISTERED, 409, fn () => $this->service()->replaceContent($receipt, $this->corrected(), new ProviderWord($receipt->uuid, ProviderAnswer::UNKNOWN, 2)));
        $this->assertSame([self::OSH_MXIK, 0], [$this->mxik($receipt), FiscalReceiptRevision::count()]);
    }

    public function test_the_sale_itself_never_changes(): void
    {
        $receipt = $this->refusedSale(document: $this->document(lines: [$this->line('60000'), $this->line('40000', self::CHOY_MXIK, name: 'Choy')], key: 'sale-1'));
        $asked = $this->gateway->asked;
        $twice = new FiscalLine('Osh', self::NEW_MXIK, null, 'dona', Quantity::of(2), Money::of('30000'), Money::of('60000'), '12', FiscalVat::included(Money::of('60000'), '12'));

        foreach ([
            'another total' => [$this->line('60000', self::NEW_MXIK), $this->line('50000')],
            'the sums moved between lines' => [$this->line('50000', self::NEW_MXIK), $this->line('50000')],
            'another quantity and price' => [$twice, $this->line('40000')],
            'a line less' => [$this->line('100000', self::NEW_MXIK), $this->line('0')],
            'the lines the other way round' => [$this->line('40000'), $this->line('60000')],
            'nothing' => [],
        ] as $what => $lines) {
            $e = $this->assertRefused(FiscalException::SALE_CHANGED, 409, fn () => $this->service()->resend($receipt, $lines));
            $this->assertStringContainsString('summa', $e->getMessage(), $what);
        }
        $this->assertSame(FiscalReceiptStatus::FAILED, $receipt->fresh()->status);
        $this->assertSame([], array_filter(array_slice($this->gateway->asked, count($asked)), fn (string $asked) => $asked !== 'status'), 'nothing was sent');
    }

    public function test_a_combo_may_be_written_as_its_parts_and_back(): void
    {
        $receipt = $this->refusedSale(document: $this->document(lines: [$this->line('100000', name: 'Kombo'), $this->line('5000', self::CHOY_MXIK, name: 'Non')], key: 'sale-1'));
        $this->gateway->answers[] = ScriptedGateway::refuse();
        $parts = [$this->line('70000', name: 'Osh'), $this->line('30000', self::CHOY_MXIK, name: 'Choy'), $this->line('0', self::CHOY_MXIK, name: 'Sovg\'a'), $this->line('5000', self::CHOY_MXIK, name: 'Non')];

        $split = $this->service()->resend($receipt, $parts);
        $this->assertSame(['Osh', 'Choy', 'Sovg\'a', 'Non'], array_column($split->lines, 'name'));
        $whole = $this->service()->resend($split, [$this->line('100000', self::NEW_MXIK, name: 'Kombo'), $this->line('5000', self::CHOY_MXIK, name: 'Non')]);
        $this->assertSame([FiscalReceiptStatus::ISSUED, 2, '105000.00'], [$whole->status, $whole->revision, $whole->total]);
        $this->assertSame([0, 1], $whole->revisions->pluck('revision')->all());
    }

    /** A gift of no sum right after the combo is a line of its own, on whichever side it was; nothing need follow it. */
    public function test_a_combo_before_a_line_of_no_sum_may_be_written_as_its_parts_and_back(): void
    {
        $gift = fn () => $this->line('0', self::CHOY_MXIK, name: 'Sovg\'a');
        $combo = [$this->line('100000', name: 'Kombo'), $gift()];
        $parts = [$this->line('70000', name: 'Osh'), $this->line('30000', self::CHOY_MXIK, name: 'Choy'), $gift()];
        $receipt = $this->refusedSale(document: $this->document(lines: $combo, key: 'sale-1'));
        $this->gateway->answers[] = ScriptedGateway::refuse();

        $split = $this->service()->resend($receipt, $parts);
        $this->assertSame(['Osh', 'Choy', 'Sovg\'a'], array_column($split->lines, 'name'));
        $whole = $this->service()->resend($split, $combo);
        $this->assertSame([FiscalReceiptStatus::ISSUED, 2, ['Kombo', 'Sovg\'a']], [$whole->status, $whole->revision, array_column($whole->lines, 'name')]);
    }

    public function test_another_tax_regime_is_taken_only_with_a_yes(): void
    {
        $receipt = $this->refusedSale();
        $second = $this->refusedSale(document: $this->document(key: 'sale-2'));
        $this->store->forceFill(['tax_regime' => 'turnover'])->save();

        // Checked and written in the regime of the sale's day
        $again = $this->service()->resend($receipt, $this->corrected());
        $this->assertSame([FiscalReceiptStatus::ISSUED, 'vat', self::NEW_MXIK, '10714.29', false], [$again->status, $again->tax_regime, $this->mxik($again), $again->vat_total, $again->lines[0]['no_vat']]);

        $lines = [$this->line('100000', self::NEW_MXIK, '0')];
        $again = $this->service()->resend($second, $lines, acceptRegimeChange: true);
        $this->assertSame([FiscalReceiptStatus::ISSUED, 'turnover', '0.00', true], [$again->status, $again->tax_regime, $again->vat_total, $again->lines[0]['no_vat']]);
    }

    public function test_content_the_validator_refuses_changes_nothing(): void
    {
        $receipt = $this->refusedSale();
        $this->assertRefused(FiscalException::MXIK_MISSING, 422, fn () => $this->service()->resend($receipt, [$this->line('100000', '')]));
        $this->assertRefused(FiscalException::INVALID_DOCUMENT, 422, fn () => $this->service()->resend($receipt, [$this->line('100000', '123')]));
        $this->assertSame([FiscalReceiptStatus::FAILED, 0, 0], [$receipt->fresh()->status, $receipt->fresh()->revision, FiscalReceiptRevision::count()]);
    }

    public function test_an_issued_an_external_and_a_platform_receipt_are_not_touched(): void
    {
        $issued = $this->refusedSale(fn () => ScriptedGateway::registered());
        $word = $this->service()->askProvider($issued);
        $this->assertSame(ProviderAnswer::FOUND, $word->answer);
        $this->assertRefused(FiscalException::ALREADY_ISSUED, 409, fn () => $this->service()->replaceContent($issued, $this->corrected(), $word));
        $this->assertSame(self::OSH_MXIK, $this->mxik($this->service()->resend($issued, $this->corrected())));

        $platform = $this->refusedSale(document: $this->document(key: 'ofd:1:sale'));
        $platform->forceFill(['driver' => 'ofd_marketplace'])->save();
        $this->assertRefused(FiscalException::PLATFORM_RECEIPT, 409, fn () => $this->service()->replaceContent($platform, $this->corrected(), $this->service()->askProvider($platform)));
    }

    public function test_an_answer_to_the_old_content_that_comes_late_is_recorded_with_the_old_content(): void
    {
        // The first send hangs past its lease; its content is put right, refused again, and then the first is answered
        $receipt = null;
        $this->refusedSale(function (FiscalReceipt $running) use (&$receipt) {
            $receipt = $running;
            $this->travel(config('fiscal.retry.lease_seconds') + 1)->seconds();
            $this->gateway->answers[] = ScriptedGateway::refuse();
            $second = $this->service()->resend($running->fresh(), $this->corrected());
            $this->assertSame([FiscalReceiptStatus::FAILED, self::NEW_MXIK], [$second->status, $this->mxik($second)]);

            return ScriptedGateway::registered('66');
        });

        $row = $receipt->fresh();
        $this->assertSame([FiscalReceiptStatus::ISSUED, '66', self::OSH_MXIK, 2], [$row->status, $row->receipt_number, $this->mxik($row), $row->revision]);
        $this->assertSame([self::OSH_MXIK, self::NEW_MXIK], $row->revisions->map(fn (FiscalReceiptRevision $kept) => $kept->lines[0]['mxik_code'])->all());
    }

    /**
     * The first send hangs past its lease; "not there", so corrected lines go out, and that send ends as $second says;
     * then the first one is answered: registered, number 66.
     */
    private function answeredLate(Closure $second, ?Closure $between = null): FiscalReceipt
    {
        $receipt = null;
        $this->refusedSale(function (FiscalReceipt $running) use (&$receipt, $second, $between) {
            $receipt = $running;
            $this->travel(config('fiscal.retry.lease_seconds') + 1)->seconds();
            $this->gateway->answers[] = $second;
            $this->service()->resend($running->fresh(), $this->corrected());
            $between !== null && $between($running->fresh());

            return ScriptedGateway::registered('66');
        });

        return $receipt->fresh();
    }

    public function test_the_first_sends_late_answer_is_recorded_when_the_new_content_got_none(): void
    {
        $row = $this->answeredLate(ScriptedGateway::silent());
        $this->assertSame([FiscalReceiptStatus::ISSUED, '66', self::OSH_MXIK, false, null], [$row->status, $row->receipt_number, $this->mxik($row), $row->may_be_registered, $row->next_attempt_at]);

        // The next sweep has nothing to ask and nothing to change
        $this->gateway->status = fn () => ScriptedGateway::registered('67');
        $this->travel(1)->hours();
        $this->service()->sweep();
        $this->assertSame(['66', self::OSH_MXIK], [$row->fresh()->receipt_number, $this->mxik($row)]);
    }

    public function test_the_first_sends_late_answer_is_recorded_while_the_new_content_is_on_its_way(): void
    {
        Log::spy();
        $row = null;
        $this->refusedSale(function (FiscalReceipt $running) use (&$row) {
            $row = $running;
            // The second attempt starts while the first hangs, and is answered after it
            $this->travel(config('fiscal.retry.lease_seconds') + 1)->seconds();
            $first = new \ReflectionMethod($this->service(), 'markIssued');
            $this->gateway->answers[] = function () use ($first, $running) {
                $first->invoke($this->service(), $running, ScriptedGateway::registered('66'), 0);

                return ScriptedGateway::registered('67');
            };
            $this->service()->resend($running->fresh(), $this->corrected());

            throw FiscalGatewayException::unavailable('...');
        });

        $this->assertSame([FiscalReceiptStatus::ISSUED, '66', self::OSH_MXIK], [$row->fresh()->status, $row->fresh()->receipt_number, $this->mxik($row)]);
        Log::shouldHaveReceived('critical')->once()->withArgs(fn (string $message, array $context) => $context['receipt'] === $row->uuid && $context['receipt_number'] === '67');
    }

    public function test_a_late_answer_that_cannot_be_recorded_any_more_is_said_aloud(): void
    {
        Log::spy();
        // Found meanwhile, and recorded with the content sent last
        $row = $this->answeredLate(ScriptedGateway::silent(), function (FiscalReceipt $receipt) {
            $this->gateway->status = fn () => ScriptedGateway::registered('66');
            $this->service()->retryNow($receipt);
        });

        $this->assertSame([FiscalReceiptStatus::ISSUED, self::NEW_MXIK], [$row->status, $this->mxik($row)]);
        Log::shouldHaveReceived('critical')->once()->withArgs(fn (string $message, array $context) => $context['receipt'] === $row->uuid && $context['registered_revision'] === 0 && $context['stored_revision'] === 1);
    }

    public function test_all_the_requests_of_one_attempt_fit_into_half_of_its_lease(): void
    {
        // The OFD sends a receipt at most twice in one attempt (once more with a new time); its status() asks no one
        $this->assertLessThanOrEqual(config('fiscal.retry.lease_seconds') / 2, 2 * config('fiscal.ofd_marketplace.timeout'));
        $this->assertLessThanOrEqual(config('fiscal.ofd_marketplace.timeout'), config('fiscal.ofd_marketplace.connect_timeout'));
    }

    public function test_an_attempt_that_was_told_nothing_for_its_whole_lease_sends_nothing(): void
    {
        $receipt = $this->refusedSale();
        $this->gateway->status = function () {
            $this->travel(config('fiscal.retry.lease_seconds') + 1)->seconds();

            return null;
        };
        $row = $this->service()->retryNow($receipt);

        $this->assertSame(['register:' . self::OSH_MXIK, 'status'], $this->gateway->asked);
        $this->assertSame([FiscalReceiptStatus::PENDING, false], [$row->status, $row->may_be_registered]);
        $this->assertNotNull($row->next_attempt_at);
    }

    public function test_a_registration_we_were_told_of_and_could_not_write_leaves_the_doubt(): void
    {
        $asked = $this->refusedSale();
        $retried = $this->refusedSale(document: $this->document(key: 'sale-2'));
        $this->gateway->status = fn () => ScriptedGateway::registered();
        $fails = true;
        FiscalReceipt::updating(function (FiscalReceipt $row) use (&$fails) {
            if ($fails && $row->isDirty('status') && $row->status === FiscalReceiptStatus::ISSUED) {
                throw new RuntimeException('the database is away');
            }
        });

        // No 500 for whoever asked: "no word", and the doubt stays
        $this->assertSame(ProviderAnswer::UNKNOWN, $this->service()->askProvider($asked)->answer);
        $this->assertSame([FiscalReceiptStatus::FAILED, true], [$asked->fresh()->status, $asked->fresh()->may_be_registered]);
        $row = $this->service()->retryNow($retried);
        $this->assertSame([FiscalReceiptStatus::PENDING, true], [$row->status, $row->may_be_registered]);

        $fails = false;
        $this->assertSame(ProviderAnswer::FOUND, $this->service()->askProvider($asked)->answer);
        $this->assertSame([FiscalReceiptStatus::ISSUED, false], [$asked->fresh()->status, $asked->fresh()->may_be_registered]);
    }

    public function test_an_answer_longer_than_our_columns_is_cut_and_kept_whole_beside_it(): void
    {
        $long = str_repeat('A1', 40);
        $answer = fn () => new FiscalProviderResponse(fiscalSign: $long, receiptNumber: $long, qrUrl: 'https://example.test/' . str_repeat('q', 1000), terminalId: "VK\0-{$long}", payload: ['raw' => "a\0b\xff"]);
        $check = function (FiscalReceipt $row) use ($long) {
            $this->assertSame([FiscalReceiptStatus::ISSUED, substr($long, 0, 64), substr($long, 0, 64), null, substr("VK-{$long}", 0, 64)], [$row->status, $row->receipt_number, $row->fiscal_sign, $row->qr_url, $row->terminal_id]);
            $this->assertSame([$long, 'ab?'], [$row->provider_payload['uncut']['receipt_number'], $row->provider_payload['raw']]);
        };
        // The answer to the send itself
        $check($this->refusedSale($answer));

        // Found by asking, before anything is sent again
        $receipt = $this->refusedSale(document: $this->document(key: 'sale-2'));
        $this->gateway->status = $answer;
        $this->assertSame(ProviderAnswer::FOUND, $this->service()->askProvider($receipt)->answer);
        $check($receipt->fresh());
    }

    public function test_a_registration_found_before_the_new_content_ever_left_is_of_the_old_one(): void
    {
        $receipt = $this->refusedSale(ScriptedGateway::silent());
        $word = $this->service()->askProvider($receipt);
        $this->service()->replaceContent($receipt, $this->corrected(), $word, $this->owner);
        $this->assertSame([1, 0], [$receipt->revision, $receipt->sent_revision]);

        // The first request arrived after the provider said "I do not have it"
        $this->gateway->status = fn () => ScriptedGateway::registered('88');
        $row = $this->service()->retryNow($receipt);
        $this->assertSame([FiscalReceiptStatus::ISSUED, '88', self::OSH_MXIK], [$row->status, $row->receipt_number, $this->mxik($row)]);
    }

    public function test_a_registration_found_after_the_new_content_left_is_of_the_new_one(): void
    {
        $receipt = $this->refusedSale();
        $this->gateway->answers[] = ScriptedGateway::silent();
        $this->assertSame(FiscalReceiptStatus::PENDING, $this->service()->resend($receipt, $this->corrected())->status);

        $this->gateway->status = fn () => ScriptedGateway::registered('99');
        $row = $this->service()->retryNow($receipt->fresh());
        $this->assertSame([FiscalReceiptStatus::ISSUED, self::NEW_MXIK, 1], [$row->status, $this->mxik($row), $row->revision]);
    }

    public function test_a_refund_receipt_is_put_right_too(): void
    {
        $sale = $this->refusedSale(fn () => ScriptedGateway::registered());
        $refund = $this->refusedSale(ScriptedGateway::refuse(), $this->document(FiscalReceiptType::REFUND, key: 'refund-1', original: $sale->uuid));
        $again = $this->service()->resend($refund, $this->corrected());
        $this->assertSame([FiscalReceiptStatus::ISSUED, self::NEW_MXIK], [$again->status, $this->mxik($again)]);
    }

    public function test_which_receipts_can_be_rebuilt(): void
    {
        $bill = fn (string $key) => $this->document(key: $key, subjectType: \App\Models\OrderBill::FISCAL_SUBJECT);
        $clean = $this->refusedSale(document: $bill('b-1'));
        $order = $this->refusedSale(document: $this->document(key: 'o-1'));
        $lost = $this->refusedSale(ScriptedGateway::silent(), $bill('b-2'));
        $this->assertSame([true, false, true], [$this->service()->canRebuild($clean), $this->service()->canRebuild($order), $this->service()->canRebuild($lost)]);

        // The provider cannot be asked about the lost one: only the same lines may go
        FiscalReceipt::whereKey([$clean->id, $lost->id])->update(['driver' => 'scripted_mute']);
        $this->assertSame([true, false], [$this->service()->canRebuild($clean->fresh()), $this->service()->canRebuild($lost->fresh())]);
        $this->assertFalse($this->service()->canRebuild($this->refusedSale(fn () => ScriptedGateway::registered(), $bill('b-3'))));
    }
}
