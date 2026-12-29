<?php

namespace Tests\Feature\PosSync;

use App\Domain\Pos\Reports\AccountingExport;
use App\Domain\Pos\Reports\DayReport;
use App\Domain\Pos\Reports\DayReportText;
use App\Domain\Pos\Reports\HourlySales;
use App\Domain\Pos\Shifts\ShiftOwnerSummary;
use App\Domain\Pos\Shifts\ShiftReport;
use App\Domain\Pos\Shifts\ShiftService;
use App\Domain\Pos\TerminalFlow\ShiftCardTotals;
use App\Models\CashMovement;
use App\Models\Order;
use App\Models\OrderBill;
use App\Models\Payment;
use App\Models\PosRefund;
use App\Models\PosShift;
use App\Support\Money;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Wave X round 2: money a till took offline that reached the server after its shift was closed ("late") joins the
 * till's next shift, but its cash was physically taken during the closed shift: counted at that close, or carried in
 * the next shift's opening cash. So it is never part of the next shift's expected cash, `sales` or `by_tender` (it
 * made a false shortage of exactly that amount): it is the X/Z's own line `late_payments`, and the day's revenue of
 * the adopting shift's business day (DayReport `late_payments`, in `grand_total`), once.
 */
class PosSyncLatePaymentTest extends TestCase
{
    use PosSyncFixtures;
    use RefreshDatabase;

    private string $managerToken;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPosSync();
        $this->managerToken = $this->pinSession($this->pairTerminal($this->owner, $this->branch), $this->manager, self::MANAGER_PIN);
    }

    private function manager(string $uri, array $data = []): TestResponse
    {
        $this->withBearer($this->managerToken)->withHeader('Idempotency-Key', (string) Str::uuid());

        return $this->json('POST', '/api/v1' . $uri, $data);
    }

    /**
     * A sale synced after the shift was force-closed: the payment waits without a shift.
     *
     * @param  list<array<string, mixed>>|null  $tenders
     */
    private function lateSale(?array $tenders = null, string $number = 'K1-001'): Payment
    {
        $sale = $this->walkInSale($number);
        if ($tenders !== null) {
            $sale['ops'][2]['payload']['tenders'] = $tenders;
        }
        if ($this->shift->refresh()->isOpen()) {
            app(ShiftService::class)->close($this->manager, $this->shift, [], true, "Internet yo'q, kun tugadi", null, $this->till['device']);
        }
        $this->sync($sale['ops'])->assertOk();
        $payment = Payment::where('order_id', Order::where('external_id', $sale['order'])->value('id'))->sole();
        $this->assertNull($payment->shift_id);

        return $payment;
    }

    private function nextShift(string $opening = '100000'): PosShift
    {
        return app(ShiftService::class)->open($this->cashier, $this->till['device'], Money::of($opening));
    }

    public function test_late_cash_is_its_own_line_and_never_a_shortage_of_the_next_shift(): void
    {
        $payment = $this->lateSale();
        $next = $this->nextShift();

        $this->assertSame($next->id, $payment->refresh()->shift_id);
        // No drawer row: the cash is in the closed shift's count or in this shift's opening cash already
        $this->assertSame(0, CashMovement::where('payment_id', $payment->id)->count());

        $report = app(ShiftReport::class)->build($next);
        $this->assertSame(['count' => 1, 'amount' => '41000.00', 'cash' => '41000.00'], $report['late_payments']);
        $this->assertSame('0.00', $report['cash']['sales']);
        $this->assertSame('100000.00', $report['cash']['expected']);
        $this->assertSame('0.00', $report['sales']['received']);
        $this->assertSame('0.00', $report['sales']['net']);
        $this->assertSame('0.00', collect($report['by_tender'])->firstWhere('tender', 'cash')['amount']);
        $this->assertSame(0, collect($report['by_tender'])->firstWhere('tender', 'cash')['count']);
        $this->assertSame([], $report['by_channel']);
        $this->assertSame([], $report['by_waiter']);

        // The cashier counts what the drawer was opened with: no difference, and the Z keeps the line
        $closed = app(ShiftService::class)->close($this->manager, $next, ['100000' => 1], true, 'Buyurtma ochiq qoldi', null, $this->till['device']);
        $this->assertSame('0.00', Money::of($closed->difference)->toString());
        $this->assertSame('41000.00', $closed->summary['late_payments']['amount']);
        $this->assertStringContainsString("Kechikkan to'lovlar: 1 ta, 41 000 so'm", app(ShiftOwnerSummary::class)->text($closed, $closed->summary));
    }

    public function test_the_late_money_is_the_revenue_of_the_adopting_shifts_day_once(): void
    {
        $payment = $this->lateSale();
        $days = app(DayReport::class);
        $date = $this->shift->business_date->toDateString();

        // Before the next shift: outside every shift, on the day report's own line, not in any total
        $before = $days->build($this->store, [$this->branch], $date);
        $this->assertSame(['count' => 1, 'amount' => '41000.00'], $before['unassigned_payments']);
        $this->assertSame(['count' => 0, 'amount' => '0.00', 'cash' => '0.00'], $before['late_payments']);

        $next = $this->nextShift();
        $day = $days->build($this->store, [$this->branch], $next->business_date->toDateString());
        $this->assertSame(0, $day['unassigned_payments']['count']);
        $this->assertSame(['count' => 1, 'amount' => '41000.00', 'cash' => '41000.00'], $day['late_payments']);
        $this->assertSame('0.00', $day['sales']['received']);
        $this->assertSame('41000.00', $day['grand_total']);
        $this->assertStringContainsString("Kechikkan to'lovlar", app(DayReportText::class)->render($day));

        // The hours still add up to the day's sales.received
        $hours = app(HourlySales::class)->build($this->store, $this->branch, $next->business_date->toDateString(), $next->business_date->toDateString());
        $this->assertSame($day['sales']['received'], $hours['totals']['received']);

        // The accountant's day row has it in its own column, not in "Tushum" or "Naqd"
        $export = app(AccountingExport::class)->build($this->store, $this->branch, $next->business_date->toDateString(), $next->business_date->toDateString());
        $this->assertContains("Kechikkan to'lov", AccountingExport::DAY_HEADERS);
        $row = collect($export['days'])->firstWhere('date', $next->business_date->toDateString());
        $this->assertNotNull($row);
        $this->assertSame('41000.00', $row['late']);
        $this->assertSame('0.00', $row['revenue']);
        $this->assertSame('0.00', $row['cash']);
        $this->assertSame($payment->id, Payment::where('shift_id', $next->id)->sole()->id);
    }

    /**
     * Round 2 review: the next shift was opened BEFORE the queue drained. The money still belongs to the closed
     * shift's drawer count: it must land exactly as an adopted late payment, not as a sale of the new shift.
     */
    public function test_money_of_a_closed_shift_synced_into_an_already_open_next_shift_is_late_too(): void
    {
        $sale = $this->walkInSale();
        $closedUuid = (string) $this->shift->uuid;
        app(ShiftService::class)->close($this->manager, $this->shift, [], true, "Internet yo'q, kun tugadi", null, $this->till['device']);
        $next = $this->nextShift();

        $this->sync($sale['ops'])->assertOk()->assertJsonPath('data.results.2.status', 'applied');
        $order = Order::where('external_id', $sale['order'])->firstOrFail();
        $payment = Payment::where('order_id', $order->id)->sole();
        $this->assertSame($next->id, $payment->shift_id);
        $this->assertNotNull($payment->bill_id);
        $late = $payment->payload['late_sync'];
        $this->assertFalse($late['pending']);
        $this->assertSame($closedUuid, $late['closed_shift']);
        $this->assertSame((string) $next->uuid, $late['shift']);
        $this->assertSame(0, CashMovement::where('payment_id', $payment->id)->count());
        $this->assertSame('paid', OrderBill::where('order_id', $order->id)->sole()->status->value);
        $this->assertNotNull($order->closed_at);

        $report = app(ShiftReport::class)->build($next);
        $this->assertSame(['count' => 1, 'amount' => '41000.00', 'cash' => '41000.00'], $report['late_payments']);
        $this->assertSame('100000.00', $report['cash']['expected']);
        $this->assertSame('0.00', $report['cash']['sales']);
        $this->assertSame('0.00', $report['sales']['received']);
        $this->assertSame(1, $report['sales']['bills']);
        $this->assertSame('0.00', collect($report['by_tender'])->firstWhere('tender', 'cash')['amount']);

        // A cash refund of it leaves the open drawer, as for adopted money
        $approval = (string) $this->tillAs('POST', '/pos/approvals', ['permission' => 'pos.refund', 'user_id' => $this->manager->id, 'pin' => self::MANAGER_PIN])->assertCreated()->json('data.token');
        $this->tillAs('POST', '/pos/refunds', ['payment_uuid' => $payment->uuid, 'amount' => '41000', 'reason' => 'Sovuq keldi', 'shift_uuid' => $next->uuid, 'approval_token' => $approval])->assertCreated();
        $this->assertSame('59000.00', app(ShiftReport::class)->build($next)['cash']['expected']);
    }

    /** Wave L: the cash tip given with late money was in the closed shift's drawer too: it stands beside the late payments */
    public function test_the_cash_tip_of_a_late_payment_never_raises_the_next_shifts_expected_cash(): void
    {
        $sale = $this->walkInSale();
        $sale['ops'][0]['payload']['waiter_id'] = $this->waiter->id;
        $sale['ops'][2]['payload']['tenders'] = [['tender' => 'cash', 'amount' => '41000', 'tendered_amount' => '50000', 'tip_amount' => '4000']];
        $sale['ops'][2]['payload']['tip_staff_id'] = $this->waiter->id;
        app(ShiftService::class)->close($this->manager, $this->shift, [], true, "Internet yo'q, kun tugadi", null, $this->till['device']);
        $next = $this->nextShift();
        $this->sync($sale['ops'])->assertOk()->assertJsonPath('data.results.2.status', 'applied');

        $report = app(ShiftReport::class)->build($next);
        $this->assertSame('100000.00', $report['cash']['expected']);
        $this->assertSame('0.00', $report['cash']['tips']);
        $this->assertSame(['count' => 1, 'amount' => '41000.00', 'cash' => '41000.00', 'tips' => '4000.00'], $report['late_payments']);
        $this->assertSame('4000.00', $report['tips']['amount']);

        // The waiter still gets it out of the open till: the drawer goes down by what was paid
        $approval = (string) $this->tillAs('POST', '/pos/approvals', ['permission' => 'tips.manage', 'user_id' => $this->manager->id, 'pin' => self::MANAGER_PIN])->json('data.token');
        $this->tillAs('POST', "/pos/shifts/{$next->uuid}/cash-movements", ['type' => 'wage', 'category' => 'tips', 'amount' => '4000', 'employee_id' => $this->waiter->id, 'approval_token' => $approval])->assertCreated();
        $this->assertSame('96000.00', app(ShiftReport::class)->build($next)['cash']['expected']);

        $closed = app(ShiftService::class)->close($this->manager, $next, ['50000' => 1, '20000' => 2, '5000' => 1, '1000' => 1], false, null, null, $this->till['device']);
        $this->assertSame('0.00', Money::of($closed->difference)->toString());
        $text = app(ShiftOwnerSummary::class)->text($closed, $closed->summary);
        $this->assertStringContainsString("Kechikkan to'lovlar: 1 ta, 41 000 so'm", $text);
        $this->assertStringContainsString("naqd choy puli 4 000 so'm", $text);
    }

    public function test_unallocated_money_of_a_closed_shift_synced_into_an_open_next_shift_is_late_too(): void
    {
        $sale = $this->walkInSale();
        $closedUuid = (string) $this->shift->uuid;
        $this->sync([$sale['ops'][0]])->assertOk();
        app(ShiftService::class)->close($this->manager, $this->shift, [], true, "Internet yo'q, kun tugadi", null, $this->till['device']);
        $next = $this->nextShift();

        // No bill on the server: the money is kept on the order, outside a bill
        $this->sync([$sale['ops'][2]])->assertOk()->assertJsonPath('data.results.0.reason', 'payment_unallocated');
        $payment = Payment::where('order_id', Order::where('external_id', $sale['order'])->value('id'))->sole();
        $this->assertSame($next->id, $payment->shift_id);
        $this->assertNull($payment->bill_id);
        $this->assertFalse($payment->payload['late_sync']['pending']);
        $this->assertSame($closedUuid, $payment->payload['late_sync']['closed_shift']);
        $this->assertSame(0, CashMovement::where('payment_id', $payment->id)->count());

        $report = app(ShiftReport::class)->build($next);
        $this->assertSame(['count' => 1, 'amount' => '41000.00', 'cash' => '41000.00'], $report['late_payments']);
        $this->assertSame('100000.00', $report['cash']['expected']);
        $this->assertSame('0.00', $report['sales']['received']);
    }

    public function test_a_late_card_payment_is_not_in_the_next_shifts_bank_terminal_total(): void
    {
        $payment = $this->lateSale([['tender' => 'card', 'amount' => '41000', 'card_type' => 'uzcard', 'transaction_id' => 'RRN-1']]);
        $next = $this->nextShift();
        $this->assertSame($next->id, $payment->refresh()->shift_id);

        $report = app(ShiftReport::class)->build($next);
        $this->assertSame(['count' => 1, 'amount' => '41000.00', 'cash' => '0.00'], $report['late_payments']);
        $this->assertSame([], $report['cards']);
        $this->assertSame('0.00', collect($report['by_tender'])->firstWhere('tender', 'card')['amount']);
        $this->assertSame('0.00', app(ShiftCardTotals::class)->of($next)['total']->toString());
    }

    public function test_attached_late_money_stays_out_of_the_drawer_and_its_cash_refund_leaves_it(): void
    {
        $payment = $this->lateSale();
        $next = $this->nextShift();
        $reports = app(ShiftReport::class);

        $this->manager("/pos/sync/payments/{$payment->uuid}/attach")->assertOk()->assertJsonPath('data.bill.status', 'paid');
        $bill = OrderBill::where('order_id', $payment->order_id)->where('status', 'paid')->sole();
        $this->assertSame($next->id, $bill->shift_id);
        $report = $reports->build($next);
        $this->assertSame('100000.00', $report['cash']['expected']);
        $this->assertSame('0.00', $report['sales']['received']);
        $this->assertSame('41000.00', $report['late_payments']['amount']);
        // The bill is what was sold on this shift's day
        $this->assertSame(1, $report['sales']['bills']);

        // The guest comes back: cash leaves the open drawer, so the expected cash goes down by it
        $approval = (string) $this->tillAs('POST', '/pos/approvals', ['permission' => 'pos.refund', 'user_id' => $this->manager->id, 'pin' => self::MANAGER_PIN])->assertCreated()->json('data.token');
        $this->tillAs('POST', '/pos/refunds', ['payment_uuid' => $payment->uuid, 'amount' => '41000', 'reason' => 'Sovuq keldi', 'shift_uuid' => $next->uuid, 'approval_token' => $approval])->assertCreated();
        $report = $reports->build($next);
        $this->assertSame('41000.00', $report['cash']['refunds']);
        $this->assertSame('59000.00', $report['cash']['expected']);
        $this->assertSame('41000.00', $report['refunds']['amount']);
        $this->assertSame('41000.00', $report['late_payments']['amount']);
    }

    public function test_unallocated_late_cash_given_back_leaves_the_open_drawer(): void
    {
        $payment = $this->lateSale();
        $next = $this->nextShift();

        $this->manager("/pos/sync/payments/{$payment->uuid}/refund", ['reason' => 'Mijoz ketdi'])->assertCreated()->assertJsonPath('data.refund.method', 'cash');
        $report = app(ShiftReport::class)->build($next);
        $this->assertSame('59000.00', $report['cash']['expected']);
        $this->assertSame(1, $report['refunds']['count']);
        $this->assertSame(['count' => 1, 'amount' => '41000.00', 'cash' => '41000.00'], $report['late_payments']);
    }

    public function test_a_late_payment_split_at_attach_keeps_both_parts_late(): void
    {
        $payment = $this->lateSale([['tender' => 'cash', 'amount' => '50000']]);
        $next = $this->nextShift();

        $this->manager("/pos/sync/payments/{$payment->uuid}/attach")->assertOk()->assertJsonPath('data.remainder.amount', '9000.00');
        $report = app(ShiftReport::class)->build($next);
        $this->assertSame(['count' => 2, 'amount' => '50000.00', 'cash' => '50000.00'], $report['late_payments']);
        $this->assertSame('100000.00', $report['cash']['expected']);
        $this->assertSame(0, CashMovement::where('shift_id', $next->id)->where('type', 'sale')->count());
    }

    /**
     * Money review: a payment of a closed shift put onto a bill it does not cover could not be given back at all
     * (POST /pos/refunds: refund_outside_shift; the sync refund: payment_allocated). The whole payment is now
     * reversed on the still unpaid bill in the open shift: the cash leaves today's drawer.
     */
    public function test_a_closed_shifts_payment_on_an_unpaid_bill_is_reversed_in_the_open_shift(): void
    {
        $sale = $this->walkInSale('K1-007', '30000');
        $this->sync([$sale['ops'][0]])->assertOk();
        $this->sync([$sale['ops'][2]])->assertOk()->assertJsonPath('data.results.0.reason', 'payment_unallocated');
        $payment = Payment::where('order_id', Order::where('external_id', $sale['order'])->value('id'))->sole();
        $first = $this->shift;
        app(ShiftService::class)->close($this->manager, $first, [], true, 'Kun tugadi', null, $this->till['device']);
        $next = $this->nextShift();

        $this->manager("/pos/sync/payments/{$payment->uuid}/attach")->assertOk()->assertJsonPath('data.bill.status', 'open');
        $this->assertSame($first->id, $payment->refresh()->shift_id);

        $approval = fn () => (string) $this->tillAs('POST', '/pos/approvals', ['permission' => 'pos.refund', 'user_id' => $this->manager->id, 'pin' => self::MANAGER_PIN])->assertCreated()->json('data.token');
        // Only whole, as any reversal on an unpaid bill
        $this->tillAs('POST', '/pos/refunds', ['payment_uuid' => $payment->uuid, 'amount' => '10000', 'reason' => 'Mijoz ketdi', 'shift_uuid' => $next->uuid, 'approval_token' => $approval()])
            ->assertStatus(422)->assertJsonPath('data.reason', 'reversal_must_be_full');
        $this->tillAs('POST', '/pos/refunds', ['payment_uuid' => $payment->uuid, 'amount' => '30000', 'reason' => 'Mijoz ketdi', 'shift_uuid' => $next->uuid, 'approval_token' => $approval()])
            ->assertCreated()->assertJsonPath('data.fiscal.status', 'not_required');

        $refund = PosRefund::where('payment_id', $payment->id)->sole();
        $this->assertSame($next->id, $refund->shift_id);
        $this->assertSame($first->id, $refund->origin_shift_id);
        $this->assertSame('refunded', $payment->refresh()->status->value);
        $report = app(ShiftReport::class)->build($next);
        $this->assertSame('70000.00', $report['cash']['expected']);
        $this->assertSame(['count' => 1, 'amount' => '30000.00'], \Illuminate\Support\Arr::only($report['refunds']['late'], ['count', 'amount']));
        // The closed shift's Z is untouched
        $this->assertSame(0, PosRefund::where('shift_id', $first->id)->count());
    }

    public function test_a_closed_shifts_payment_on_a_paid_bill_is_refunded_in_the_open_shift(): void
    {
        $sale = $this->walkInSale('K1-008');
        $this->sync($sale['ops'])->assertOk();
        $payment = Payment::where('order_id', Order::where('external_id', $sale['order'])->value('id'))->sole();
        app(ShiftService::class)->close($this->manager, $this->shift, ['50000' => 2, '10000' => 4, '1000' => 1], false, null, null, $this->till['device']);
        $next = $this->nextShift();

        $approval = (string) $this->tillAs('POST', '/pos/approvals', ['permission' => 'pos.refund', 'user_id' => $this->manager->id, 'pin' => self::MANAGER_PIN])->assertCreated()->json('data.token');
        $this->tillAs('POST', '/pos/refunds', ['payment_uuid' => $payment->uuid, 'amount' => '41000', 'reason' => 'Sovuq', 'shift_uuid' => $next->uuid, 'approval_token' => $approval])
            ->assertCreated()->assertJsonPath('data.fiscal.status', 'issued');
        $refund = PosRefund::where('payment_id', $payment->id)->sole();
        $this->assertSame([$next->id, $this->shift->id], [$refund->shift_id, $refund->origin_shift_id]);
    }

    /**
     * Money review: the adoption runs inside the shift's opening transaction and must never be in its way. A
     * deadlock inside it (its locks against attach() or refund()) aborts the database transaction, and Laravel does
     * not roll a nested transaction back to its savepoint on a concurrency error: the open then failed. The adoption
     * has its own savepoint now, rolled back whatever the failure.
     */
    public function test_a_failing_adoption_leaves_the_shift_open_and_usable(): void
    {
        $payment = $this->lateSale();
        // What a deadlock leaves behind: a failed statement (the transaction is aborted) and a concurrency error
        $fail = true;
        Payment::saving(function (Payment $saved) use (&$fail, $payment) {
            if ($fail && (int) $saved->id === (int) $payment->id) {
                try {
                    \Illuminate\Support\Facades\DB::select('select 1 / 0');
                } catch (\Throwable) {
                    throw new \PDOException('SQLSTATE[40P01]: Deadlock detected: 7 ERROR: deadlock detected');
                }
            }
        });

        $next = $this->nextShift();
        $this->assertTrue($next->refresh()->isOpen());
        $this->assertNull($payment->refresh()->shift_id);
        $this->assertTrue((bool) $payment->payload['late_sync']['pending']);
        // The shift works: its report, a sale, its close
        $this->assertSame('100000.00', app(ShiftReport::class)->build($next)['cash']['expected']);
        $fail = false;
        $sale = $this->walkInSale('K1-020');
        $sale['ops'][2]['payload']['shift_uuid'] = $next->uuid;
        $this->sync($sale['ops'])->assertOk()->assertJsonPath('data.results.2.status', 'applied');
        $this->assertSame('141000.00', app(ShiftReport::class)->build($next)['cash']['expected']);

        // The money still waits, and the till's following shift takes it
        app(ShiftService::class)->close($this->manager, $next, ['100000' => 1, '10000' => 4, '1000' => 1], true, 'Buyurtma ochiq qoldi', null, $this->till['device']);
        $third = $this->nextShift();
        $this->assertSame($third->id, $payment->refresh()->shift_id);
    }

    public function test_a_card_refund_given_with_no_shift_open_joins_the_tills_next_shift_once(): void
    {
        $payment = $this->lateSale([['tender' => 'card', 'amount' => '41000', 'card_type' => 'uzcard', 'transaction_id' => 'RRN-2']]);

        // No shift is open on any till: the card payment is reversed on the bank terminal all the same
        $this->manager("/pos/sync/payments/{$payment->uuid}/refund", ['reason' => 'Mijoz ketdi'])->assertCreated()->assertJsonPath('data.refund.shift_uuid', null);
        $refund = PosRefund::where('payment_id', $payment->id)->sole();
        $this->assertNull($refund->shift_id);

        $next = $this->nextShift();
        $this->assertSame($next->id, $refund->refresh()->shift_id);
        $report = app(ShiftReport::class)->build($next);
        $this->assertSame(1, $report['refunds']['count']);
        $this->assertSame('41000.00', $report['refunds']['amount']);
        $this->assertSame(['count' => 1, 'amount' => '41000.00'], \Illuminate\Support\Arr::only($report['refunds']['late'], ['count', 'amount']));
        $this->assertSame('100000.00', $report['cash']['expected']);

        // A later shift takes nothing of it again
        app(ShiftService::class)->close($this->manager, $next, ['100000' => 1], true, 'Buyurtma ochiq qoldi', null, $this->till['device']);
        $third = $this->nextShift();
        $this->assertSame($next->id, $refund->refresh()->shift_id);
        $this->assertSame(0, app(ShiftReport::class)->build($third)['refunds']['count']);
        $this->assertSame(0, app(ShiftReport::class)->build($third)['late_payments']['count']);
    }

    public function test_a_card_refund_of_a_closed_shifts_unallocated_payment_joins_the_next_shift_as_late(): void
    {
        // Taken in the open shift (unallocated: its bill never came), the shift closed, then given back
        $sale = $this->walkInSale('K1-009');
        $sale['ops'][2]['payload']['tenders'] = [['tender' => 'card', 'amount' => '41000', 'card_type' => 'humo', 'transaction_id' => 'RRN-3']];
        $this->sync([$sale['ops'][0]])->assertOk();
        $this->sync([$sale['ops'][2]])->assertOk()->assertJsonPath('data.results.0.reason', 'payment_unallocated');
        $payment = Payment::where('order_id', Order::where('external_id', $sale['order'])->value('id'))->sole();
        $this->assertSame($this->shift->id, $payment->shift_id);
        app(ShiftService::class)->close($this->manager, $this->shift, [], true, 'Kun tugadi', null, $this->till['device']);
        $frozen = $this->shift->refresh()->summary;

        $this->manager("/pos/sync/payments/{$payment->uuid}/refund", ['reason' => 'Mijoz ketdi'])->assertCreated();
        $refund = PosRefund::where('payment_id', $payment->id)->sole();
        $this->assertNull($refund->shift_id);
        $this->assertSame($this->shift->id, $refund->origin_shift_id);

        $next = $this->nextShift();
        $this->assertSame($next->id, $refund->refresh()->shift_id);
        $this->assertSame(['count' => 1, 'amount' => '41000.00'], \Illuminate\Support\Arr::only(app(ShiftReport::class)->build($next)['refunds']['late'], ['count', 'amount']));
        // The closed shift's Z is as it was frozen
        $this->assertSame($frozen, $this->shift->refresh()->summary);
    }
}
