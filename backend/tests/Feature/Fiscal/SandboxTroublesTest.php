<?php

namespace Tests\Feature\Fiscal;

use App\Domain\Fiscal\FiscalReceiptStatus;
use App\Domain\Fiscal\FiscalService;
use App\Domain\Fiscal\ProviderAnswer;
use App\Models\FiscalReceipt;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\FiscalFixtures;
use Tests\TestCase;

/**
 * The sandbox provider plays what a real one may do to a receipt: refuse one line's code, take it and lose the answer,
 * lose it before it arrives, not say what it holds. Each walked through to its way out.
 */
class SandboxTroublesTest extends TestCase
{
    use FiscalFixtures;
    use RefreshDatabase;

    private const NEW_MXIK = '10202001001000009';

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpFiscal();
    }

    /** @param  array<string, mixed>  $sandbox */
    private function sold(array $sandbox): FiscalReceipt
    {
        $this->fiscalMode($this->store, ['sandbox' => $sandbox]);
        $lines = [$this->line('5000', self::CHOY_MXIK, name: 'Choy'), $this->line('100000')];

        return $this->receipt($this->issuer()->issue($this->document(lines: $lines, key: 'sale-1'))->receiptUuid);
    }

    private function resend(FiscalReceipt $receipt): FiscalReceipt
    {
        return app(FiscalService::class)->resend($receipt, [$this->line('5000', self::CHOY_MXIK, name: 'Choy'), $this->line('100000', self::NEW_MXIK)]);
    }

    public function test_a_refused_code_names_its_line_and_the_right_one_goes_through(): void
    {
        $receipt = $this->sold(['reject_mxik' => [self::OSH_MXIK]]);
        $this->assertSame(FiscalReceiptStatus::FAILED, $receipt->status);
        $this->assertStringContainsString('2-qator "Osh"', (string) $receipt->error);
        $this->assertFalse($receipt->may_be_registered);

        $again = $this->resend($receipt);
        $this->assertSame([FiscalReceiptStatus::ISSUED, self::NEW_MXIK, 1], [$again->status, $again->lines[1]['mxik_code'], $again->revision]);
    }

    public function test_a_lost_answer_of_a_receipt_it_took(): void
    {
        $receipt = $this->sold(['lose_answer' => 'registered']);
        $this->assertSame([FiscalReceiptStatus::PENDING, true], [$receipt->status, $receipt->may_be_registered]);

        $again = $this->resend($receipt);
        $this->assertSame([FiscalReceiptStatus::ISSUED, self::OSH_MXIK, 0], [$again->status, $again->lines[1]['mxik_code'], $again->revision]);
        $this->assertNotNull($again->receipt_number);
    }

    public function test_a_lost_receipt_it_never_got(): void
    {
        $receipt = $this->sold(['lose_answer' => 'not_registered', 'lose_answer_attempts' => 2]);
        app(FiscalService::class)->retryNow($receipt);
        $this->assertSame([FiscalReceiptStatus::PENDING, 2], [$receipt->fresh()->status, $receipt->fresh()->attempts]);
        $this->assertSame(ProviderAnswer::NOT_THERE, app(FiscalService::class)->askProvider($receipt)->answer);

        $again = $this->resend($receipt);
        $this->assertSame([FiscalReceiptStatus::ISSUED, self::NEW_MXIK], [$again->status, $again->lines[1]['mxik_code']]);
    }

    public function test_a_provider_that_does_not_say_what_it_holds(): void
    {
        $receipt = $this->sold(['lose_answer' => 'not_registered', 'status_down' => true]);
        $this->assertSame(ProviderAnswer::UNKNOWN, app(FiscalService::class)->askProvider($receipt)->answer);

        $again = $this->resend($receipt);
        $this->assertSame([FiscalReceiptStatus::PENDING, self::OSH_MXIK], [$again->status, $again->lines[1]['mxik_code']]);
    }

    public function test_the_settings_know_them_with_the_flag_on_only(): void
    {
        $url = '/api/v1/owner/fiscal/settings';
        $body = ['fiscal_settings' => ['sandbox' => ['reject_mxik' => [self::OSH_MXIK], 'lose_answer' => 'registered', 'lose_answer_attempts' => 3, 'status_down' => true]]];
        $plain = ['latency_ms' => 0, 'fail_attempts' => 0, 'failure_rate' => 0, 'reject' => false];
        $this->actingAs($this->owner, 'sanctum');

        // Off: as before them, the unknown fields are left out
        $this->putJson($url, $body)->assertOk()->assertJsonPath('data.fiscal_settings.sandbox', $plain);
        $this->assertArrayNotHasKey('sandbox', (array) $this->store->fresh()->fiscal_settings);

        config(['fiscal.refused_ways_out' => true]);
        $this->putJson($url, $body)->assertOk()->assertJsonPath('data.fiscal_settings.sandbox', $plain + $body['fiscal_settings']['sandbox']);
        $this->putJson($url, ['fiscal_settings' => ['sandbox' => ['lose_answer' => 'x', 'reject_mxik' => ['1']]]])
            ->assertStatus(422)->assertJsonValidationErrors(['fiscal_settings.sandbox.lose_answer', 'fiscal_settings.sandbox.reject_mxik.0']);
        $this->putJson($url, ['fiscal_settings' => ['sandbox' => ['lose_answer' => null]]])->assertOk()->assertJsonPath('data.fiscal_settings.sandbox.lose_answer', null);
    }
}
