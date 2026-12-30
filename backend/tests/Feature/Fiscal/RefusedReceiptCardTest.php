<?php

namespace Tests\Feature\Fiscal;

use App\Domain\Fiscal\FiscalReceiptStatus;
use App\Domain\Pos\Billing\PosFiscalReceipt;
use App\Models\FiscalReceipt;
use App\Models\OrderBill;
use App\Services\Admin\Pos\PosFiscal;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * What the panel's, the admin's and the till's receipt say more with config('fiscal.refused_ways_out') on, and that they
 * say exactly what they did with it off.
 */
class RefusedReceiptCardTest extends TestCase
{
    use RefreshDatabase;
    use RefusedReceiptFixtures;

    private const MORE = ['failure_kind', 'may_be_registered', 'can_rebuild', 'revisions'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpRefused();
    }

    private function corrected(): FiscalReceipt
    {
        $receipt = $this->refusedSale(document: $this->document(key: 'sale-1', subjectType: OrderBill::FISCAL_SUBJECT));
        $this->gateway->answers[] = ScriptedGateway::refuse('Yana rad');

        return $this->service()->resend($receipt, [$this->line('100000', self::NEW_MXIK)], $this->owner);
    }

    public function test_off_nothing_is_added_anywhere(): void
    {
        $receipt = $this->corrected();
        $card = $this->as($this->owner, 'GET', "/api/v1/owner/fiscal/receipts/{$receipt->uuid}")->assertOk()->json('data');
        $row = $this->as($this->owner, 'GET', '/api/v1/owner/fiscal/receipts')->assertOk()->json('data.data.0');
        foreach ([$card, $row, app(PosFiscal::class)->row($receipt), app(PosFiscal::class)->detail($receipt), PosFiscalReceipt::present($receipt)] as $answer) {
            $this->assertSame([], array_intersect(self::MORE, array_keys($answer)));
        }
        $this->as($this->owner, 'GET', '/api/v1/owner/fiscal/receipts?status=withdrawn')->assertStatus(422);
    }

    public function test_on_the_card_says_how_it_failed_and_what_was_replaced(): void
    {
        config(['fiscal.refused_ways_out' => true]);
        $receipt = $this->corrected();
        $card = $this->as($this->owner, 'GET', "/api/v1/owner/fiscal/receipts/{$receipt->uuid}")->assertOk()->json('data');

        $this->assertSame(['refused', false, true], [$card['failure_kind'], $card['may_be_registered'], $card['can_rebuild']]);
        $this->assertSame(self::NEW_MXIK, $card['lines'][0]['mxik_code']);
        $revision = $card['revisions'][0];
        $this->assertSame([0, self::OSH_MXIK, 'vat', 'scripted', 'refused', 'MXIK topilmadi', 1, ['id' => (int) $this->owner->id, 'name' => $this->owner->name]], [
            $revision['revision'], $revision['lines'][0]['mxik_code'], $revision['tax_regime'], $revision['driver'], $revision['failure_kind'], $revision['error'], $revision['attempts'], $revision['replaced_by'],
        ]);

        $this->assertSame($card['revisions'], $this->as($this->owner, 'GET', '/api/v1/owner/fiscal/receipts')->assertOk()->json('data.data.0.revisions'));
        $admin = app(PosFiscal::class)->detail($receipt->fresh());
        $this->assertSame(['refused', false, true, 1], [$admin['failure_kind'], $admin['may_be_registered'], $admin['can_rebuild'], count($admin['revisions'])]);
        // The till: why, and whether a second yes is needed; not the history
        $till = PosFiscalReceipt::present($receipt->fresh());
        $this->assertSame(['refused', false], [$till['failure_kind'], $till['may_be_registered']]);
        $this->assertArrayNotHasKey('revisions', $till);
    }

    public function test_a_withdrawn_receipt_is_shown_and_not_retried(): void
    {
        config(['fiscal.refused_ways_out' => true]);
        $receipt = $this->refusedSale();
        $this->service()->withdraw($receipt, $this->service()->askProvider($receipt));
        $asked = $this->gateway->asked;

        $this->as($this->owner, 'GET', '/api/v1/owner/fiscal/receipts?status=withdrawn')->assertOk()->assertJsonPath('data.data.0.status', 'withdrawn')->assertJsonPath('data.data.0.can_rebuild', false);
        $this->as($this->owner, 'POST', "/api/v1/owner/fiscal/receipts/{$receipt->uuid}/retry")->assertStatus(422)->assertJsonPath('data.reason', 'receipt_withdrawn');
        $this->assertSame([FiscalReceiptStatus::WITHDRAWN, $asked], [$receipt->fresh()->status, $this->gateway->asked]);
    }
}
