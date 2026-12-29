<?php

namespace Tests\Feature\PosBilling;

use App\Domain\Pos\Costing\Reports\ProfitReport;
use App\Domain\Pos\Reports\DayReport;
use App\Domain\Pos\Reports\DayReportText;
use App\Domain\Pos\Shifts\ShiftOwnerSummary;
use App\Domain\Pos\Shifts\ShiftReport;
use App\Enums\PaymentStatus;
use App\Enums\UserRole;
use App\Models\CashMovement;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PosRefund;
use App\Models\PosShift;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Review L (LH 4), owner's decision: a guest comes back after the shift was closed. The money goes out of the shift
 * open today, with a manager's approval; the closed shift, its Z and its day stay as they were; today's X, Z, day and
 * profit reports name the bill and the day it was sold.
 */
class PosLateRefundTest extends TestCase
{
    use PosBillingFixtures;
    use RefreshDatabase;

    private PosShift $yesterday;

    private PosShift $today;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-14 08:00:00');
        $this->setUpPosBilling();
        $this->yesterday = $this->openShift('100000');
    }

    /**
     * @param  list<array<string, mixed>>  $tenders
     */
    private function sold(array $tenders = [['tender' => 'cash', 'amount' => '130000']]): Order
    {
        $order = $this->posOrder([['Osh', '1.5', '120000'], ['Choy', '2', '10000']], ['business_date' => '2026-12-14']);
        $this->pay((string) $this->bill($order)->json('data.bills.0.uuid'), $tenders)->assertOk()->assertJsonPath('data.bill.status', 'paid');

        return $order->refresh();
    }

    /** The evening's Z, and the next morning's shift. */
    private function nextDay(string $openingCash = '200000'): void
    {
        $this->posAs($this->manager, 'POST', "/shifts/{$this->yesterday->uuid}/close", ['counted_breakdown' => [], 'force' => true, 'reason' => 'Kun tugadi'])->assertOk();
        $this->travelTo('2026-12-15 08:00:00');
        $this->cashierToken = $this->pinSession($this->till, $this->cashier);
        $this->today = $this->openShift($openingCash);
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function refund(Payment $payment, string $amount, array $extra = [], ?string $key = null): \Illuminate\Testing\TestResponse
    {
        return $this->posAs($this->manager, 'POST', '/refunds', ['payment_uuid' => $payment->uuid, 'amount' => $amount, 'reason' => 'Taom sifatsiz', 'shift_uuid' => $this->today->uuid] + $extra, $key);
    }

    /**
     * @return array<string, mixed>
     */
    private function day(string $date): array
    {
        return Arr::except(app(DayReport::class)->build($this->store->refresh(), [$this->branch], $date, true), ['generated_at']);
    }

    public function test_a_closed_shifts_cash_is_given_back_from_todays_drawer_and_the_closed_day_stays(): void
    {
        $order = $this->sold();
        $payment = Payment::firstOrFail();
        $this->nextDay();
        $z = PosShift::whereKey($this->yesterday->id)->sole()->getAttributes();
        $before = $this->day('2026-12-14');

        // The cashier alone: the till's usual road, a manager's approval
        $data = ['payment_uuid' => $payment->uuid, 'amount' => '50000', 'reason' => 'Taom sifatsiz'];
        $this->pos('POST', '/refunds', $data)->assertForbidden()->assertJsonPath('data.reason', 'approval_required');
        $key = (string) Str::uuid();
        $data['approval_token'] = $this->approval('pos.refund');
        $first = $this->pos('POST', '/refunds', $data, null, $key)->assertCreated()->assertJsonPath('data.method', 'cash')->assertJsonPath('data.fiscal.status', 'issued');
        // The answer was lost: the same request again gives the same refund, no second one
        $this->pos('POST', '/refunds', $data, null, $key)->assertCreated()->assertJsonPath('data.uuid', $first->json('data.uuid'));
        $this->assertSame(1, PosRefund::count());

        $refund = PosRefund::sole();
        $this->assertSame([$this->today->id, $this->yesterday->id, $this->manager->id], [(int) $refund->shift_id, (int) $refund->origin_shift_id, (int) $refund->approved_by]);
        $this->assertSame($this->today->id, (int) CashMovement::where('type', 'refund')->sole()->shift_id);

        // Yesterday: the Z and the day's report as they were
        $this->assertSame($z, PosShift::whereKey($this->yesterday->id)->sole()->getAttributes());
        $this->assertSame($before, $this->day('2026-12-14'));

        // Today: on the refund line, said to be of an earlier sale
        $line = ['number' => "{$order->short_code}-1", 'sale_date' => '2026-12-14', 'amount' => '50000.00', 'method' => 'cash'];
        $x = app(ShiftReport::class)->build($this->today);
        $this->assertSame(['count' => 1, 'amount' => '50000.00', 'items' => [$line]], $x['refunds']['late']);
        $this->assertSame(['50000.00', '150000.00'], [$x['cash']['refunds'], $x['cash']['expected']]);
        $day = $this->day('2026-12-15');
        $this->assertSame(['count' => 1, 'amount' => '50000.00', 'items' => [$line]], $day['refunds']['late']);
        $told = "#{$order->short_code}-1 (14.12.2026): 50 000 so'm, naqd";
        $this->assertStringContainsString($told, app(DayReportText::class)->render($day));
        $this->assertStringContainsString($told, app(ShiftOwnerSummary::class)->text($this->today, $x));
        $profit = fn (string $date) => app(ProfitReport::class)->build($this->store, null, $date, $date)['refunds'];
        $this->assertSame(['count' => 1, 'amount' => '50000.00', 'taken_again' => '0.00', 'earlier' => ['count' => 1, 'amount' => '50000.00', 'items' => [$line]]], $profit('2026-12-15'));
        $this->assertSame(['count' => 0, 'amount' => '0.00', 'taken_again' => '0.00', 'earlier' => ['count' => 0, 'amount' => '0.00', 'items' => []]], $profit('2026-12-14'));

        // Today's Z keeps it
        $this->posAs($this->manager, 'POST', "/shifts/{$this->today->uuid}/close", ['counted_breakdown' => ['50000' => 3]])->assertOk()->assertJsonPath('data.difference', '0.00');
        $this->assertEquals([$line], $this->today->refresh()->summary['refunds']['late']['items']);
    }

    public function test_the_refunds_of_two_tills_never_add_up_to_more_than_the_payment(): void
    {
        $order = $this->sold();
        $payment = Payment::firstOrFail();
        $this->nextDay('500000');
        $second = $this->pairTerminal($this->owner, $this->branch);
        $other = $this->openShift('500000', $second['device'], $this->makeStaff(UserRole::CASHIER, $this->branch));

        $this->refund($payment, '100000')->assertCreated();
        $this->refund($payment, '100000', ['shift_uuid' => $other->uuid])->assertStatus(422)
            ->assertJsonPath('data.reason', 'refund_exceeds_payment')->assertJsonPath('data.left', '30000.00');
        $this->refund($payment, '30000', ['shift_uuid' => $other->uuid])->assertCreated();
        $this->refund($payment, '1')->assertStatus(422);

        $this->assertSame(PaymentStatus::REFUNDED, $payment->refresh()->status);
        $this->assertSame(PaymentStatus::REFUNDED, $order->refresh()->payment_status);
    }

    public function test_a_card_goes_back_by_card_or_in_cash_and_the_terminals_total_follows(): void
    {
        $this->sold([['tender' => 'card', 'amount' => '130000', 'card_type' => 'uzcard', 'transaction_id' => 'T1']]);
        $payment = Payment::firstOrFail();
        $this->nextDay();

        $this->refund($payment, '30000')->assertCreated()->assertJsonPath('data.method', 'card');
        $this->assertSame(0, CashMovement::where('type', 'refund')->count());
        $this->refund($payment, '40000', ['method' => 'cash'])->assertCreated()->assertJsonPath('data.method', 'cash');

        $x = app(ShiftReport::class)->build($this->today);
        $this->assertSame([['method' => 'card', 'count' => 1, 'amount' => '30000.00'], ['method' => 'cash', 'count' => 1, 'amount' => '40000.00']], $x['refunds']['by_method']);
        $this->assertSame('160000.00', $x['cash']['expected']);
        // The bank terminal gave back only the first one
        $this->assertSame('-30000.00', app(\App\Domain\Pos\TerminalFlow\ShiftCardTotals::class)->of($this->today)['total']->toString());
        $this->refund($payment, '60001', ['method' => 'cash'])->assertStatus(422)->assertJsonPath('data.left', '60000.00');
    }

    public function test_a_deposit_never_comes_back_as_cash(): void
    {
        $order = $this->posOrder([['Osh', '1', '130000']]);
        $this->advances->deposits[$order->id] = '130000';
        $this->pay((string) $this->bill($order)->json('data.bills.0.uuid'), [['tender' => 'prepayment', 'amount' => '130000']])->assertOk();
        $this->nextDay();

        $this->refund(Payment::firstOrFail(), '10000', ['method' => 'cash'])->assertStatus(422)->assertJsonPath('data.reason', 'refund_method_invalid');
        $this->refund(Payment::firstOrFail(), '10000')->assertCreated()->assertJsonPath('data.method', 'prepayment');
        $this->assertSame('-10000.00', end($this->advances->applied)['amount']);
        $this->assertSame(0, CashMovement::where('type', 'refund')->count());
    }

    public function test_a_drawer_that_should_hold_less_warns_and_lets_the_cashier_go_on(): void
    {
        $this->sold();
        $payment = Payment::firstOrFail();
        $this->nextDay('20000');
        $data = ['payment_uuid' => $payment->uuid, 'amount' => '50000', 'reason' => 'Taom sifatsiz', 'approval_token' => $this->approval('pos.refund')];

        $this->pos('POST', '/refunds', $data)->assertStatus(409)->assertJsonPath('data.reason', 'not_enough_cash')->assertJsonPath('data.expected_cash', '20000.00');
        $this->assertSame(0, PosRefund::count());
        // The same approval still stands: the manager is not asked twice
        $this->pos('POST', '/refunds', $data + ['cash_short_ok' => true])->assertCreated();
        $this->assertSame('-30000.00', app(ShiftReport::class)->build($this->today)['cash']['expected']);
        // The journal says the drawer should not have held it (L review F6)
        $payload = (array) \App\Models\AuditLog::where('action', 'pos.refund')->sole()->payload_json;
        $this->assertSame([true, '20000.00'], [$payload['cash_short'] ?? null, $payload['expected_cash'] ?? null]);

        // The flag sent with enough money in the drawer is no short drawer
        $this->posAs($this->manager, 'POST', "/shifts/{$this->today->uuid}/cash-movements", ['type' => 'cash_in', 'amount' => '100000', 'category' => 'change_fund'])->assertCreated();
        $this->refund(Payment::firstOrFail(), '1000', ['cash_short_ok' => true])->assertCreated();
        $payload = (array) \App\Models\AuditLog::where('action', 'pos.refund')->latest('id')->first()->payload_json;
        $this->assertArrayNotHasKey('cash_short', $payload);
        $this->assertArrayNotHasKey('expected_cash', $payload);
    }

    public function test_a_payment_of_a_shift_still_open_on_another_till_is_refunded_there(): void
    {
        $this->sold();
        $second = $this->pairTerminal($this->owner, $this->branch);
        $this->today = $this->openShift('500000', $second['device'], $this->makeStaff(UserRole::CASHIER, $this->branch));

        $this->refund(Payment::firstOrFail(), '1000')->assertStatus(409)->assertJsonPath('data.reason', 'refund_outside_shift')
            ->assertJsonPath('message', "Bu to'lovni boshqa kassa olgan va uning smenasi hali ochiq: pulni o'sha kassada qaytaring.");
    }

    public function test_an_old_bill_is_found_by_the_number_on_its_receipt(): void
    {
        $order = $this->sold();
        $open = $this->posOrder();
        $this->nextDay();
        $find = fn (string $q, ?string $token = null) => $this->pos('GET', '/orders?scope=by_number&q=' . urlencode($q), [], $token)->assertOk();

        foreach ([$order->short_code, '#' . strtolower($order->short_code), "#{$order->short_code}-1", substr($order->short_code, 0, 6)] as $typed) {
            $this->assertSame([$order->uuid], array_column($find($typed)->json('data'), 'uuid'), $typed);
        }
        $this->assertSame('2026-12-14', $find($order->short_code)->json('data.0.business_date'));
        $this->assertContains($order->uuid, array_column($find((string) $order->queue_number)->json('data'), 'uuid'));
        // Not paid yet: nothing to refund
        $this->assertSame([], $find($open->short_code)->json('data'));
        $this->pos('GET', '/orders?scope=by_number')->assertStatus(422);
        $this->pos('GET', '/orders?scope=by_number&q=' . urlencode('%_'))->assertStatus(422);

        // Another branch's bill: said so, and never refunded here
        $other = $this->makeStaff(UserRole::MANAGER, $this->otherBranch);
        $answer = $this->posAs($other, 'GET', '/orders?scope=by_number&q=' . $order->short_code)->assertOk()->assertJsonPath('data', []);
        $this->assertStringContainsString($this->branch->name, (string) $answer->json('message'));
        $this->posAs($other, 'POST', '/refunds', ['payment_uuid' => Payment::firstOrFail()->uuid, 'amount' => '1000', 'reason' => 'Xato'])->assertNotFound();
    }

    /**
     * The till may take the money of an online pickup on an ordinary bill (review L, finding 2): the refund looks at the
     * bill and its payment, never at the order's channel, status, business day or whether it is closed.
     */
    public function test_a_bill_of_an_online_order_is_found_and_refunded_the_same_way(): void
    {
        $order = $this->sold();
        $order->forceFill(['channel' => 'telegram', 'status' => 'canceled', 'closed_at' => null, 'business_date' => null])->save();
        $this->nextDay();

        foreach ([$order->short_code, (string) $order->queue_number] as $typed) {
            $this->assertContains($order->uuid, array_column($this->pos('GET', '/orders?scope=by_number&q=' . $typed)->assertOk()->json('data'), 'uuid'), $typed);
        }
        $this->refund(Payment::firstOrFail(), '1000')->assertCreated();
        $late = app(ShiftReport::class)->build($this->today)['refunds']['late'];
        $this->assertSame([1, "{$order->short_code}-1", '2026-12-14'], [$late['count'], $late['items'][0]['number'], $late['items'][0]['sale_date']]);
    }
}
