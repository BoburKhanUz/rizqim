<?php

namespace Tests\Feature\PosBilling;

use App\Domain\Account\Deletion\AccountDeletion;
use App\Domain\Pos\Billing\TillMoney;
use App\Domain\Pos\Costing\Reports\ProfitReport;
use App\Domain\Pos\Costing\Sweep\CostSweeper;
use App\Domain\Pos\Reports\AccountingExport;
use App\Domain\Pos\Reports\DayReport;
use App\Domain\Pos\Shifts\ShiftReport;
use App\Domain\Pos\StaffPay\StaffPayMetrics;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\PlatformRole;
use App\Models\Order;
use App\Models\OrderBill;
use App\Models\Payment;
use App\Models\PosRefund;
use App\Models\PosShift;
use App\Services\Admin\Today\Attention\RefundsOwedSource;
use App\Services\Notifications\CustomerRefundWords;
use App\Services\Order\OrderStatusService;
use App\Services\Order\StaffOrderPresenter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Testing\TestResponse;
use Tests\Feature\AdminFixtures;
use Tests\Feature\Stock\Sweep\StockSweepFixtures;
use Tests\TestCase;

/**
 * Review LR, E1: an online pickup paid at the till whose money goes back after the shift that took it was closed — the
 * order cancelled since, or the customer complains the next day. It is given back on its bill out of today's shift; until
 * then the till's list, RIZQIM's "Bugun" and the customer's account say so, with one sentence about who gives it back.
 */
class OnlinePickupLateRefundTest extends TestCase
{
    use AdminFixtures;
    use RefreshDatabase;
    use StockSweepFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCostedMenu();
        $this->at('2026-12-14 12:05:00');
    }

    private function pickup(OrderStatus $status = OrderStatus::PREPARING): Order
    {
        $order = $this->orderWithItems($status, [
            'channel' => 'telegram', 'order_type' => 'pickup', 'payment_method' => 'cash', 'payment_status' => 'pending',
            'total_price' => '226000', 'subtotal' => '226000', 'commission_amount' => '22600', 'commission_rate' => '10',
        ]);
        Payment::create(['order_id' => $order->id, 'store_id' => $order->store_id, 'provider' => 'cash', 'amount' => '226000', 'status' => 'pending']);

        return $order->refresh();
    }

    /** @param list<array<string, mixed>>|null $tenders */
    private function take(Order $order, ?array $tenders = null): Payment
    {
        $uuid = (string) $this->bill($order->refresh())->assertCreated()->json('data.bills.0.uuid');
        $this->pay($uuid, $tenders ?? [['tender' => 'cash', 'amount' => '226000']])->assertOk();

        return Payment::where('bill_id', OrderBill::where('uuid', $uuid)->value('id'))->orderBy('id')->firstOrFail();
    }

    /** The evening's Z, and the next morning's shift. */
    private function nextDay(PosShift $shift, string $openingCash = '500000'): PosShift
    {
        $this->posAs($this->manager, 'POST', "/shifts/{$shift->uuid}/close", ['counted_breakdown' => [], 'force' => true, 'reason' => 'Kun tugadi'])->assertOk();
        $this->at('2026-12-15 07:00:00');
        $this->app['auth']->forgetGuards();
        $this->cashierToken = $this->pinSession($this->till, $this->cashier);

        return $this->openShift($openingCash);
    }

    private function to(Order $order, OrderStatus $status): void
    {
        app(OrderStatusService::class)->transition($order->refresh(), $status, $this->manager, $status === OrderStatus::CANCELED ? ['cancel_reason' => 'other'] : []);
    }

    private function giveBack(Payment $payment, string $amount): TestResponse
    {
        return $this->pos('POST', '/refunds', ['payment_uuid' => $payment->uuid, 'amount' => $amount, 'reason' => 'Bekor qilindi', 'approval_token' => $this->approval('pos.refund')]);
    }

    /** @return list<array<string, mixed>> */
    private function owed(): array
    {
        return $this->pos('GET', '/order-refunds')->assertOk()->json('data');
    }

    private function platform(string $method, string $uri, array $data = [], PlatformRole $role = PlatformRole::SUPERADMIN): TestResponse
    {
        $answer = $this->adminJson($method, $uri, $this->confirmedSession($this->makeMember($role)), $data);
        $this->app['auth']->forgetGuards();

        return $answer;
    }

    /** @return array<string, string>|null what the customer's own order says is on its way back, and is back */
    private function customer(Order $order): ?array
    {
        $own = Order::findOrFail($order->id);
        CustomerRefundWords::attach(collect([$own]));

        return $own->getRelation('refund_sums')?->all();
    }

    /** @return array<string, mixed> what the panel's order page says of the money */
    private function panel(Order $order): array
    {
        $this->app->forgetInstance(StaffOrderPresenter::class);

        return Arr::only(app(StaffOrderPresenter::class)->order($order->refresh(), $this->manager, true), ['refund_by', 'refund_returned', 'refund_due', 'till_refund_due', 'can_mark_cash_refunded']);
    }

    private function day(string $date): array
    {
        return Arr::except(app(DayReport::class)->build($this->store->refresh(), [$this->branch], $date, true), ['generated_at']);
    }

    public function test_cancelled_after_the_shift_was_closed_the_money_waits_in_every_list_and_goes_back_from_todays_shift(): void
    {
        $order = $this->pickup();
        $first = $this->openShift('100000');
        $payment = $this->take($order);
        $today = $this->nextDay($first);
        $this->assertSame([], $this->owed());
        $closed = $this->day('2026-12-14');
        $z = $first->refresh()->getAttributes();
        $this->to($order, OrderStatus::CANCELED);
        $afterCancel = $this->day('2026-12-14');

        // The till's list names it, and says it is given back on its bill (an older till shows the row and is told so)
        $row = Arr::only($this->owed()[0], ['order_uuid', 'short_code', 'amount', 'bill_refund', 'decided_at']);
        $this->assertSame(['order_uuid' => $order->uuid, 'short_code' => $order->short_code, 'amount' => '226000.00', 'decided_at' => '2026-12-15T07:00:00+00:00', 'bill_refund' => true], $row);
        $this->pos('POST', "/order-refunds/{$order->uuid}/pay", ['shift_uuid' => $today->uuid, 'amount' => '226000', 'approval_token' => $this->approval('pos.refund')])
            ->assertStatus(409)->assertJsonPath('data.reason', 'till_money')
            ->assertJsonPath('message', TillMoney::GIVEN_BACK_BY . " #{$order->short_code} buyurtmasini raqami bilan toping va «Pulni qaytarish»ni bosing.");
        // "Bugun" of RIZQIM, and the customer's account is not erased
        $today_ = app(RefundsOwedSource::class)->collect(10);
        $this->assertSame([1, "226 000 so'm · Cash · " . TillMoney::GIVEN_BACK_BY], [$today_['count'], $today_['items'][0]->subtitle]);
        $this->assertSame((int) $order->id, AccountDeletion::owedOrder((int) $order->user_id)?->id);
        $this->assertSame(['refund_by' => 'store_cash', 'refund_returned' => false, 'refund_due' => '226000.00', 'can_mark_cash_refunded' => false, 'till_refund_due' => '226000.00'], $this->panel($order));
        $this->platform('GET', "/orders/{$order->uuid}")->assertOk()->assertJsonPath('data.till_refund_due', '226000.00')->assertJsonPath('data.refund_by', 'store_cash')
            ->assertJsonPath('data.refund_returned', false)->assertJsonPath('data.actions.can_request_refund', false)->assertJsonPath('data.actions.can_mark_store_refunded', false);
        $this->assertSame(['due' => '226000.00', 'returned' => '0.00'], $this->customer($order));
        // RIZQIM's list of refunds to mark as given back earlier leaves it out, and a mark sent all the same is refused
        $this->platform('GET', '/orders/refunds-owed')->assertOk()->assertJsonPath('data.count', 0)->assertJsonPath('data.data', []);
        $payment->update(['payload' => ['manual_refund_required' => true]]);
        $this->platform('GET', '/orders/refunds-owed')->assertOk()->assertJsonPath('data.count', 0);
        $this->assertSame(1, app(RefundsOwedSource::class)->collect(10)['count'], 'once, as the till\'s');
        $this->platform('POST', '/orders/refunds-owed/settled-earlier', ['reason' => 'Avval qaytarilgan', 'orders' => [['uuid' => $order->uuid, 'amount' => '226000.00']]])
            ->assertOk()->assertJsonPath('data.marked', [])->assertJsonPath('data.skipped', [['uuid' => $order->uuid, 'reason' => 'till_money']]);
        $this->assertSame(['manual_refund_required' => true], $payment->refresh()->payload);

        $this->giveBack($payment, '100000')->assertCreated();
        $this->assertSame('126000.00', $this->owed()[0]['amount']);
        $this->assertSame(['due' => '126000.00', 'returned' => '100000.00'], $this->customer($order));
        $this->giveBack($payment, '126000')->assertCreated();

        $this->assertSame([[$today->id, $first->id], [$today->id, $first->id]], PosRefund::orderBy('id')->get()->map(fn (PosRefund $refund) => [(int) $refund->shift_id, (int) $refund->origin_shift_id])->all());
        $this->assertSame('274000.00', app(ShiftReport::class)->build($today)['cash']['expected']);
        $this->assertSame([], $this->owed());
        $this->assertSame(0, app(RefundsOwedSource::class)->collect(10)['count']);
        $this->assertNull(AccountDeletion::owedOrder((int) $order->user_id));
        $this->assertSame(['due' => '0.00', 'returned' => '226000.00'], $this->customer($order));
        $this->assertSame(['refund_by' => 'store_cash', 'refund_returned' => true, 'refund_due' => '0.00', 'can_mark_cash_refunded' => false, 'till_refund_due' => '0.00'], $this->panel($order));
        $this->platform('GET', "/orders/{$order->uuid}")->assertOk()->assertJsonPath('data.till_refund_due', '0.00')->assertJsonPath('data.refund_returned', true);
        // The refund did not touch the day that was closed, nor its Z
        $this->assertSame([$afterCancel, $z], [$this->day('2026-12-14'), $first->refresh()->getAttributes()]);
        $this->assertSame($closed['sales'], $afterCancel['sales']);
    }

    /** Review G: given back for a wrong tender and taken again before the cancel, the customer is told of one sum, once. */
    #[\PHPUnit\Framework\Attributes\TestWith([false])]
    #[\PHPUnit\Framework\Attributes\TestWith([true])]
    public function test_money_taken_again_before_the_cancel_is_not_told_as_returned(bool $nextDay): void
    {
        $order = $this->pickup();
        $first = $this->openShift('100000');
        $payment = $this->take($order);
        if ($nextDay) {
            $this->nextDay($first);
        }
        $this->giveBack($payment, '226000')->assertCreated();
        $again = $this->take($order);
        $this->to($order, OrderStatus::CANCELED);
        $this->assertSame(['due' => '226000.00', 'returned' => '0.00'], $this->customer($order));

        $this->giveBack($again, '226000')->assertCreated();
        $this->assertSame(['due' => '0.00', 'returned' => '226000.00'], $this->customer($order));
    }

    public function test_a_complaint_the_next_day_is_paid_back_from_todays_shift_and_rizqim_makes_no_debt_of_it(): void
    {
        $order = $this->pickup(OrderStatus::READY);
        $first = $this->openShift('100000');
        $payment = $this->take($order);
        $this->to($order, OrderStatus::DELIVERED);
        $today = $this->nextDay($first);

        $this->platform('POST', "/orders/{$order->uuid}/refund-requests", ['amount' => '50000', 'reason' => 'Taom sovuq'], PlatformRole::OPERATOR)
            ->assertStatus(422)->assertJsonPath('data.reason', 'till_money')->assertJsonPath('message', TillMoney::GIVEN_BACK_BY);
        // The order stands: nothing is owed until the store decides on the complaint
        $this->assertSame([[], 0], [$this->owed(), app(RefundsOwedSource::class)->collect(10)['count']]);
        $this->assertNull($this->panel($order)['till_refund_due']);
        $this->giveBack($payment, '50000')->assertCreated();
        $this->assertSame('450000.00', app(ShiftReport::class)->build($today)['cash']['expected']);
        $this->giveBack($payment, '226000')->assertStatus(422)->assertJsonPath('data.left', '176000.00');
    }

    /** @return array<string, mixed> everything the owner reads of a day */
    private function books(string $date): array
    {
        $this->app->forgetInstance(ProfitReport::class);

        return [
            'day' => $this->day($date),
            'profit' => Arr::except(app(ProfitReport::class)->build($this->store->refresh(), null, $date, $date), ['generated_at']),
            // The cashier's sales, which the pay is counted from
            'pay' => array_map(fn (array $days) => array_map(fn (array $day) => ['sales' => $day['sales']->toString(), 'service_charge' => $day['service_charge']->toString(), 'bills' => $day['bills']], $days),
                Arr::only(app(StaffPayMetrics::class)->collect($this->branch, $date, $date)['days'], [$this->cashier->id])),
            'export' => app(AccountingExport::class)->build($this->store, null, $date, $date, true)['sales'],
        ];
    }

    /**
     * Paid in the evening for the next day, and the wrong tender noticed only then: the money goes back and is taken again
     * today. The closed day keeps its sale, its profit and its pay; today has the refund and the new payment, and the dish
     * is neither sold nor costed a second time. As often as it happens.
     */
    public function test_an_order_still_to_be_handed_over_is_paid_again_and_the_closed_day_does_not_move(): void
    {
        $order = $this->pickup();
        $first = $this->openShift('100000');
        $payment = $this->take($order, [['tender' => 'card', 'amount' => '226000', 'card_type' => 'uzcard', 'transaction_id' => 'T1']]);
        app(CostSweeper::class)->sweep((int) $this->store->id);
        $today = $this->nextDay($first);
        $books = $this->books('2026-12-14');
        $this->assertSame('226000.00', $books['profit']['totals']['revenue']);
        $z = $first->refresh()->getAttributes();

        $this->giveBack($payment, '100000')->assertCreated();
        $this->assertSame(PaymentStatus::PAID, $order->refresh()->payment_status);
        $this->giveBack($payment, '126000')->assertCreated();
        $this->assertSame([OrderStatus::PREPARING, PaymentStatus::PENDING, null], [$order->refresh()->status, $order->payment_status, $order->closed_at]);
        $this->assertSame([$books, $z], [$this->books('2026-12-14'), $first->refresh()->getAttributes()], 'the refund is of today');

        // To pay again, and nothing of the old bill stands in the till's way (an older till reads the same answer)
        $this->assertTrue(collect($this->pos('GET', '/orders')->json('data'))->firstWhere('uuid', $order->uuid)['till_payable']);
        $this->assertNull(collect($this->pos('GET', '/orders?scope=closed')->json('data'))->firstWhere('uuid', $order->uuid));
        $state = $this->pos('GET', "/orders/{$order->uuid}/bills")->assertOk()->json('data');
        $this->assertSame([[], '0.00', '226000.00'], [$state['bills'], $state['order']['paid_amount'], $state['order']['unbilled_amount']]);
        $again = $this->take($order);
        $this->assertSame([PaymentStatus::PAID, true], [$order->refresh()->payment_status, $order->closed_at !== null]);
        $this->assertSame([['paid', true, $first->id], ['paid', false, $today->id]], OrderBill::where('order_id', $order->id)->orderBy('id')->get()
            ->map(fn (OrderBill $bill) => [$bill->status->value, $bill->reopened_at !== null, (int) $bill->getAttribute('shift_id')])->all());

        app(CostSweeper::class)->sweep((int) $this->store->id);
        $this->assertSame($books, $this->books('2026-12-14'));
        $now = $this->books('2026-12-15');
        $x = app(ShiftReport::class)->build($today);
        $this->assertSame(['726000.00', '0.00'], [$x['cash']['expected'], $x['sales']['net']], 'by card yesterday, in cash today');
        $this->assertSame([[], '0.00', 0], [$now['day']['top_products'], $now['profit']['totals']['revenue'], $now['profit']['refunds']['count']]);
        $this->assertSame(['0.00'], array_values(array_map(fn (array $days) => $days['2026-12-15']['sales'], $now['pay'])), 'nobody is paid twice for one sale');
        $this->assertSame([null], array_values(array_unique(array_column($now['export']['rows'], 'cost'))), 'the money of both receipts, the cost once');
        $both = app(ProfitReport::class)->build($this->store, null, '2026-12-14', '2026-12-15')['totals'];
        $this->assertSame([$books['profit']['totals']['revenue'], $books['profit']['totals']['cost']], [$both['revenue'], $both['cost']]);

        // Once more the next day, then cancelled: nothing is left to give back, no line of the closed day is voided
        $this->posAs($this->manager, 'POST', "/shifts/{$today->uuid}/close", ['counted_breakdown' => [], 'force' => true, 'reason' => 'Kun tugadi'])->assertOk();
        $now = $this->books('2026-12-15');
        $this->at('2026-12-16 07:00:00');
        $this->app['auth']->forgetGuards();
        $this->cashierToken = $this->pinSession($this->till, $this->cashier);
        $this->openShift('500000');
        $this->giveBack($again, '226000')->assertCreated();
        $this->to($order, OrderStatus::CANCELED);
        $this->assertSame([[], 0], [$this->owed(), app(RefundsOwedSource::class)->collect(10)['count']]);
        $this->assertSame([$books, $now], [$this->books('2026-12-14'), $this->books('2026-12-15')]);
    }

    /** A part of the bill was taken: the order was never `paid`, and its money waits like any other. */
    public function test_a_part_payment_of_a_cancelled_order_waits_in_the_same_lists(): void
    {
        $order = $this->pickup();
        $first = $this->openShift('100000');
        $payment = $this->take($order, [['tender' => 'cash', 'amount' => '26000']]);
        $this->nextDay($first);
        $this->to($order, OrderStatus::CANCELED);

        $this->assertSame(['26000.00'], array_column($this->owed(), 'amount'));
        $this->assertSame(1, app(RefundsOwedSource::class)->collect(10)['count']);
        $this->assertNotNull(AccountDeletion::owedOrder((int) $order->user_id));
        $this->assertSame(['due' => '26000.00', 'returned' => '0.00'], $this->customer($order));
        $this->giveBack($payment, '26000')->assertCreated();
        $this->assertSame([[], 0, null], [$this->owed(), app(RefundsOwedSource::class)->collect(10)['count'], AccountDeletion::owedOrder((int) $order->user_id)]);
    }

    /** Paid by card at the till: the panels know no code for it but the till's own sum, never "from your provider's cabinet". */
    public function test_a_card_payment_is_said_to_go_back_at_the_till(): void
    {
        $order = $this->pickup();
        $this->openShift('100000');
        $this->take($order, [['tender' => 'card', 'amount' => '226000', 'card_type' => 'uzcard', 'transaction_id' => 'T1']]);
        $this->to($order, OrderStatus::CANCELED);

        $this->assertSame(['refund_by' => null, 'refund_returned' => null, 'refund_due' => null, 'can_mark_cash_refunded' => false, 'till_refund_due' => '226000.00'], $this->panel($order));
        $this->assertSame([true], array_column($this->owed(), 'bill_refund'));
    }

    public function test_the_store_and_rizqim_read_one_sentence_about_who_gives_it_back(): void
    {
        $this->openShift('100000');
        $order = $this->pickup();
        $this->take($order);

        \Laravel\Pennant\Feature::for($this->store)->activate(\App\Features\Features::PARTNER_APP);
        $this->app['auth']->forgetGuards();
        $preview = $this->flushHeaders()->actingAs($this->manager, 'sanctum')->getJson("/api/v1/staff/orders/{$order->uuid}/cancel-preview?status=canceled")->assertOk()->json('data.text');
        $this->assertSame("226 000 so'm kassada olingan: uni ovqatxona kassadan qaytaradi.", $preview);
        $this->platform('POST', "/orders/{$order->uuid}/cancel", ['cancel_reason' => 'other', 'reason' => "Mijoz so'radi"])->assertOk()
            ->assertJsonPath('message', 'Buyurtma bekor qilindi. ' . TillMoney::GIVEN_BACK_BY);
        $this->assertStringContainsString(TillMoney::GIVEN_BACK_BY . " Summa: 226 000 so'm.", (string) $order->statusHistories()->latest('id')->value('notes'));
    }
}
