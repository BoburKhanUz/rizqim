<?php

namespace Tests\Feature\PosAuditX4;

use App\Domain\Pos\Contracts\CustomerAccountLedger;
use App\Models\CustomerAccountEntry;
use App\Models\PosShift;
use App\Support\Money;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Feature\PosBooking\PosBookingFixtures;
use Tests\TestCase;

/**
 * Audit au1 F1: a CASH nasiya repayment goes into a drawer, so it is taken on a terminal whose shift is open (409
 * `repayment_needs_shift` otherwise); the entry keeps the shift and that shift's X/Z counts it. Card and QR
 * repayments need no drawer: as before.
 */
class RepaymentShiftTest extends TestCase
{
    use PosBookingFixtures;
    use RefreshDatabase;

    private string $account;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpBookings();
        $this->account = (string) $this->api($this->manager, 'POST', '/api/v1/pos/customer-accounts', ['name' => 'Akmal', 'phone' => '+998901112233', 'credit_limit' => '2000000'])->assertCreated()->json('data.uuid');
        app(CustomerAccountLedger::class)->charge($this->account, Money::of('500000'), (string) Str::uuid(), (int) $this->manager->id);
    }

    public function test_a_cash_repayment_is_refused_without_an_open_shift(): void
    {
        $this->assertSame(0, PosShift::count());
        $uri = "/api/v1/pos/customer-accounts/{$this->account}/repayments";

        // A normal sign-in has no drawer
        $this->api($this->cashier, 'POST', $uri, ['amount' => '100000', 'tender' => 'cash'], ['Idempotency-Key' => 'k1'])
            ->assertStatus(409)->assertJsonPath('data.reason', 'repayment_needs_shift')
            ->assertJsonPath('message', "Naqd qarz to'lovini kassada oling: naqd pul ochiq smenali kassada qabul qilinadi.");
        // A terminal whose shift is not open
        $session = $this->terminalSession($this->cashier, $this->branch);
        $this->apiToken($session['token'], 'POST', $uri, ['amount' => '100000', 'tender' => 'cash'], ['Idempotency-Key' => 'k2'])
            ->assertStatus(409)->assertJsonPath('data.reason', 'repayment_needs_shift');
        $this->assertSame(0, CustomerAccountEntry::where('type', 'repayment')->count());

        // Card and QR need no drawer: as before
        $this->api($this->cashier, 'POST', $uri, ['amount' => '100000', 'tender' => 'card', 'card_type' => 'humo'], ['Idempotency-Key' => 'k3'])->assertCreated();
        $this->api($this->cashier, 'POST', $uri, ['amount' => '50000', 'tender' => 'qr'], ['Idempotency-Key' => 'k4'])->assertCreated();
        $this->assertSame([null, null], CustomerAccountEntry::where('type', 'repayment')->orderBy('id')->pluck('shift_id')->all());
    }

    public function test_a_cash_repayment_keeps_its_shift_and_only_that_shifts_report_counts_it(): void
    {
        $uri = "/api/v1/pos/customer-accounts/{$this->account}/repayments";
        $session = $this->terminalSession($this->cashier, $this->branch);
        $first = (string) $this->apiToken($session['token'], 'POST', '/api/v1/pos/shifts', ['opening_cash' => '100000'], ['Idempotency-Key' => 's-1'])->assertCreated()->json('data.uuid');

        $entry = $this->apiToken($session['token'], 'POST', $uri, ['amount' => '200000', 'tender' => 'cash'], ['Idempotency-Key' => 'r-1'])->assertCreated()->json('data.entry.uuid');
        $shift = PosShift::where('uuid', $first)->firstOrFail();
        $this->assertSame((int) $shift->id, (int) CustomerAccountEntry::where('uuid', $entry)->value('shift_id'));

        $report = $this->apiToken($session['token'], 'GET', "/api/v1/pos/shifts/{$first}/x-report")->assertOk()->json('data.report');
        $this->assertSame(['count' => 1, 'amount' => '200000.00', 'cash' => '200000.00'], $report['credit']['repayments']);
        $this->assertSame('300000.00', $report['cash']['expected']);

        // Z, then the retry of the same request: the entry already made, not a refusal and not a second one
        $this->apiToken($session['token'], 'POST', "/api/v1/pos/shifts/{$first}/close", ['counted_breakdown' => ['100000' => 3]], ['Idempotency-Key' => 's-2'])->assertOk();
        $this->apiToken($session['token'], 'POST', $uri, ['amount' => '200000', 'tender' => 'cash'], ['Idempotency-Key' => 'r-1'])
            ->assertJsonPath('data.entry.uuid', $entry);
        $this->assertSame(1, CustomerAccountEntry::where('type', 'repayment')->count());

        // The next shift on the same terminal: the earlier repayment is not its money, even when the clocks overlap
        $second = (string) $this->apiToken($session['token'], 'POST', '/api/v1/pos/shifts', ['opening_cash' => '0'], ['Idempotency-Key' => 's-3'])->assertCreated()->json('data.uuid');
        PosShift::where('uuid', $second)->update(['opened_at' => now()->subHour()]);
        $report = $this->apiToken($session['token'], 'GET', "/api/v1/pos/shifts/{$second}/x-report")->assertOk()->json('data.report');
        $this->assertSame(['count' => 0, 'amount' => '0.00', 'cash' => '0.00'], $report['credit']['repayments']);
        $this->assertSame('0.00', $report['cash']['expected']);
    }
}
