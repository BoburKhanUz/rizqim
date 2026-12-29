<?php

namespace Tests\Feature\PosBanquetOps;

use App\Domain\Pos\Shifts\ShiftReport;
use App\Models\BanquetEvent;
use App\Models\BanquetPaymentEntry;
use App\Models\BanquetSettlement;
use App\Models\Payment;
use App\Models\PosShift;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

/**
 * L review F4: a banquet paid by its advances and settled; later its prepayment is refunded, in part or in full. The money
 * is free on the advance again and waits for the guest (excess `pending`): given back from the open drawer with a
 * manager's approval, once, and the shift's report has it once.
 */
class BanquetRefundAfterSettlementTest extends TestCase
{
    use PosBanquetOpsFixtures;
    use RefreshDatabase;

    private PosShift $today;

    /** Settled on the day before, all of it (20 000 000) by cash advances. */
    private function settledYesterday(): BanquetEvent
    {
        $this->setUpBanquetOps();
        $shift = $this->openShift('100000');
        $event = $this->pricedEvent(100, 100, '2027-01-20', [], null, false);
        foreach ($this->rows($event) as $row) {
            $this->payRow($event, $row, ['tender' => 'cash'])->assertCreated();
        }
        $this->pos('POST', "/banquets/{$event->uuid}/start")->assertOk();
        $this->pos('POST', "/banquets/{$event->uuid}/settle")->assertOk()->assertJsonPath('data.bill.status', 'paid');
        $this->posAs($this->manager, 'POST', "/shifts/{$shift->uuid}/close", ['counted_breakdown' => [], 'force' => true, 'reason' => 'Kun tugadi'])->assertOk();
        $this->travelTo(Carbon::parse('2026-11-15 05:00:00', 'UTC'));
        $this->cashierToken = $this->pinSession($this->till, $this->cashier);
        $this->today = $this->openShift('50000000');

        return $event;
    }

    private function refund(string $amount): void
    {
        $this->pos('POST', '/refunds', ['payment_uuid' => Payment::where('provider', 'prepayment')->sole()->uuid, 'amount' => $amount, 'reason' => 'Taom sifatsiz', 'approval_token' => $this->approval('pos.refund')])->assertCreated();
    }

    private function expectedCash(): string
    {
        return app(ShiftReport::class)->expectedCash($this->today->refresh())->toString();
    }

    private function handedOver(): float
    {
        return (float) BanquetPaymentEntry::where('type', 'refund')->sum('amount');
    }

    #[TestWith(['2000000'])]
    #[TestWith(['20000000'])]
    public function test_the_refunded_advance_reaches_the_guest_once(string $amount): void
    {
        $event = $this->settledYesterday();
        $this->pos('GET', "/banquets/{$event->uuid}/settlement")->assertOk()->assertJsonPath('data.excess', '0.00')->assertJsonPath('data.settlement.excess_status', 'none');

        $this->refund($amount);
        $this->assertSame('50000000.00', $this->expectedCash()); // back on the advance, nothing left the drawer yet
        $this->pos('GET', "/banquets/{$event->uuid}/settlement")->assertOk()
            ->assertJsonPath('data.excess', $amount . '.00')
            ->assertJsonPath('data.due', '0.00')
            ->assertJsonPath('data.settlement.excess_amount', $amount . '.00')
            ->assertJsonPath('data.settlement.excess_status', 'pending');

        $give = fn (array $data) => $this->pos('POST', "/banquets/{$event->uuid}/settlement/refund-excess", $data);
        $give([])->assertForbidden()->assertJsonPath('data.reason', 'approval_required');
        $give(['approval_token' => $this->approval('pos.refund')])->assertOk()
            ->assertJsonPath('data.excess', '0.00')
            ->assertJsonPath('data.due', '0.00')
            ->assertJsonPath('data.settlement.excess_status', 'refunded');
        $left = number_format(50000000 - (float) $amount, 2, '.', '');
        $this->assertSame($left, $this->expectedCash());

        // A second press gives nothing more
        $give(['approval_token' => $this->approval('pos.refund')])->assertOk();
        $this->assertSame((float) $amount, $this->handedOver());
        $this->assertSame($left, $this->expectedCash());

        $this->posAs($this->manager, 'POST', "/shifts/{$this->today->uuid}/close", ['counted_breakdown' => [], 'force' => true, 'reason' => 'Kun tugadi'])->assertOk();
        $this->assertSame($left, (string) $this->today->refresh()->expected_cash);
    }

    /** Two refunds of parts, the first handed over before the second. */
    public function test_a_second_refund_waits_for_the_guest_again(): void
    {
        $event = $this->settledYesterday();
        foreach (['2000000', '3000000'] as $amount) {
            $this->refund($amount);
            $this->pos('GET', "/banquets/{$event->uuid}/settlement")->assertOk()->assertJsonPath('data.excess', $amount . '.00')->assertJsonPath('data.settlement.excess_status', 'pending');
            $this->pos('POST', "/banquets/{$event->uuid}/settlement/refund-excess", ['approval_token' => $this->approval('pos.refund')])->assertOk();
        }
        $this->assertSame(5000000.0, $this->handedOver());
        $this->assertSame('45000000.00', $this->expectedCash());
        $this->assertSame('15000000.00', (string) BanquetSettlement::sole()->applied_amount);
    }

    /** Refunded before this rule (`none` was left on it): the till sees the money waiting too. */
    public function test_an_advance_freed_earlier_is_shown_as_waiting(): void
    {
        $event = $this->settledYesterday();
        $this->refund('20000000');
        BanquetSettlement::sole()->forceFill(['excess_status' => 'none', 'excess_amount' => '0.00'])->save();

        $this->pos('GET', "/banquets/{$event->uuid}/settlement")->assertOk()->assertJsonPath('data.excess', '20000000.00')->assertJsonPath('data.settlement.excess_status', 'pending');
        $this->pos('POST', "/banquets/{$event->uuid}/settlement/refund-excess", ['approval_token' => $this->approval('pos.refund')])->assertOk()->assertJsonPath('data.settlement.excess_status', 'refunded');
        $this->assertSame(20000000.0, $this->handedOver());
    }
}
