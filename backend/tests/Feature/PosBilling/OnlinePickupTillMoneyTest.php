<?php

namespace Tests\Feature\PosBilling;

use App\Domain\Pos\Costing\Sweep\CostSweeper;
use App\Domain\Pos\Reports\DayReport;
use App\Domain\Pos\Reports\HourlySales;
use App\Domain\Pos\Shifts\ShiftReport;
use App\Domain\Pos\Shifts\ShiftService;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\NotificationLog;
use App\Models\Order;
use App\Models\OrderBill;
use App\Models\Payment;
use App\Models\PosRefund;
use App\Models\PosShift;
use App\Services\Order\OrderStatusService;
use App\Services\Order\StaffOrderPresenter;
use App\Services\Push\OrderPushMessages;
use App\Support\Money;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Stock\Sweep\StockSweepFixtures;
use Tests\TestCase;

/**
 * Review LR of "online pickup orders paid at the till" (OnlineTillPayment): what the customer and the cashier are told of
 * money the till holds for a cancelled order (E3), the business day an order's cash is taken and counted on (E4), a
 * wrong tender given back and taken again (E5), money in the drawer whose receipt is awaited (E6).
 */
class OnlinePickupTillMoneyTest extends TestCase
{
    use RefreshDatabase;
    use StockSweepFixtures;

    private const CHAT = '555001';

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCostedMenu();
        $this->stockIn($this->meat, '10', '1000000');
        $this->at('2026-12-14 12:05:00');
        config(['services.telegram.bot_token' => '1:test']);
        Http::fake(['*' => Http::response(['ok' => true, 'result' => ['message_id' => 1]])]);
    }

    private function pickup(OrderStatus $status = OrderStatus::READY, ?string $placedAt = null): Order
    {
        $order = $this->orderWithItems($status, [
            'channel' => 'telegram', 'order_type' => 'pickup', 'payment_method' => 'cash', 'payment_status' => 'pending',
            'total_price' => '226000', 'subtotal' => '226000', 'commission_amount' => '22600', 'commission_rate' => '10',
        ]);
        Payment::create(['order_id' => $order->id, 'store_id' => $order->store_id, 'provider' => 'cash', 'amount' => '226000', 'status' => 'pending']);
        $order->user->forceFill(['telegram_id' => self::CHAT])->save();
        if ($placedAt !== null) {
            Order::whereKey($order->id)->update(['created_at' => $placedAt]);
        }

        return $order->refresh();
    }

    /** @param list<array<string, mixed>>|null $tenders */
    private function take(Order $order, ?array $tenders = null): Payment
    {
        $uuid = (string) $this->bill($order->refresh())->assertCreated()->json('data.bills.0.uuid');
        $this->pay($uuid, $tenders ?? [['tender' => 'cash', 'amount' => '226000']])->assertOk();

        return Payment::where('bill_id', OrderBill::where('uuid', $uuid)->value('id'))->orderBy('id')->firstOrFail();
    }

    private function giveBack(Payment $payment, ?string $amount = null): void
    {
        $this->pos('POST', '/refunds', ['payment_uuid' => $payment->uuid, 'amount' => $amount ?? (string) $payment->amount, 'reason' => "Xato to'lov", 'approval_token' => $this->approval('pos.refund')])->assertCreated();
    }

    private function to(Order $order, OrderStatus $status): void
    {
        app(OrderStatusService::class)->transition($order->refresh(), $status, $this->manager, $status === OrderStatus::CANCELED ? ['cancel_reason' => 'other'] : []);
        $this->app->forgetInstance(StaffOrderPresenter::class);
    }

    /** @return list<string> what the customer got in Telegram */
    private function told(): array
    {
        return collect(Http::recorded())->map(fn ($pair) => $pair[0]->data())->filter(fn ($data) => (string) ($data['chat_id'] ?? '') === self::CHAT)->pluck('text')->values()->all();
    }

    /** @return array<string, mixed> the order in the customer's "Buyurtmalarim" */
    private function inTheirList(Order $order): array
    {
        $this->app['auth']->forgetGuards();
        $rows = $this->flushHeaders()->actingAs($order->user->fresh(), 'sanctum')->getJson('/api/v1/orders')->assertOk()->json('data');
        $this->app['auth']->forgetGuards();

        return collect($rows['orders'] ?? $rows)->firstWhere('uuid', $order->uuid);
    }

    /** @return list<string> the customer's feed, newest first */
    private function feed(Order $order): array
    {
        $this->app['auth']->forgetGuards();
        $items = $this->flushHeaders()->actingAs($order->user->fresh(), 'sanctum')->getJson('/api/v1/notifications')->assertOk()->json('data.items');
        $this->app['auth']->forgetGuards();

        return array_column($items, 'message');
    }

    /** @return array<string, mixed>|null */
    private function row(Order $order, string $scope = 'open'): ?array
    {
        return collect($this->pos('GET', "/orders?scope={$scope}")->assertOk()->json('data'))->firstWhere('uuid', $order->uuid);
    }

    private function tillUnpaid(Order $order): bool
    {
        $this->app->forgetInstance(StaffOrderPresenter::class);

        return app(StaffOrderPresenter::class)->order($order->refresh(), $this->manager)['till_unpaid'] ?? false;
    }

    private function x(PosShift $shift): array
    {
        return app(ShiftReport::class)->build($shift->refresh());
    }

    private function day(string $date): array
    {
        return app(DayReport::class)->build($this->store->refresh(), [$this->branch], $date, true);
    }

    /** What the day's sales come to: the till's money less what it gave back, and the online part. */
    private function sold(string $date): string
    {
        $day = $this->day($date);

        return Money::of($day['sales']['net'])->plus($day['online']['revenue'])->toString();
    }

    /** @return array<string, mixed> */
    private function profit(string $from, string $to): array
    {
        return $this->ask($this->owner, "/owner/reports/profit?from={$from}&to={$to}")->assertOk()->json('data.totals');
    }

    // --- E3 --------------------------------------------------------------------------------------------------------

    public function test_a_paid_order_cancelled_says_who_gives_the_money_back_and_then_that_it_is_back(): void
    {
        $this->openShift('100000');
        $order = $this->pickup(OrderStatus::PREPARING);
        $payment = $this->take($order);
        $this->assertNull($this->inTheirList($order)['refund'], 'paid at the counter: nothing to give back');

        $this->to($order, OrderStatus::CANCELED);

        $this->assertCount(1, $this->told());
        $this->assertStringContainsString('🏪 Pulni ovqatxona naqd qaytaradi.', $this->told()[0]);
        $this->assertSame("#{$order->short_code} buyurtmangiz bekor qilindi. Pulni ovqatxona naqd qaytaradi.", app(OrderPushMessages::class)->forCustomer($order->fresh())->body);
        $this->assertSame(["Buyurtmangiz #{$order->short_code} bekor qilindi. Pulni ovqatxona naqd qaytaradi."], $this->feed($order));
        $this->assertSame(['refund_by' => 'store_cash', 'returned' => false], $this->inTheirList($order)['refund']);

        $row = $this->row($order, 'closed');
        $this->assertSame(['canceled', '226000.00'], [$row['status'], $row['till_refund_due']]);

        $this->giveBack($payment);
        $this->assertArrayNotHasKey('till_refund_due', $this->row($order, 'closed'));
        $this->assertCount(2, $this->told());
        $this->assertStringContainsString("Ovqatxona pulingizni naqd qaytardi\nBuyurtma #{$order->short_code}\nSumma: 226 000 so'm", $this->told()[1]);
        $this->assertSame(['telegram_customer_canceled', 'refund_returned'], NotificationLog::where('order_id', $order->id)->where('user_id', $order->user_id)->orderBy('id')->pluck('type')->all());
        $this->assertSame(['refund_by' => 'store_cash', 'returned' => true], $this->inTheirList($order)['refund']);
        $this->assertStringNotContainsString('qaytaradi', implode(' ', $this->feed($order)));
    }

    public function test_money_given_back_in_two_parts_is_back_only_with_the_second(): void
    {
        $this->openShift('100000');
        $order = $this->pickup(OrderStatus::PREPARING);
        $payment = $this->take($order);
        $this->to($order, OrderStatus::CANCELED);

        $this->giveBack($payment, '100000');
        $this->assertSame('126000.00', $this->row($order, 'closed')['till_refund_due']);
        $this->assertFalse($this->inTheirList($order)['refund']['returned']);
        $this->giveBack($payment, '126000');
        $this->assertTrue($this->inTheirList($order)['refund']['returned']);
    }

    public function test_a_card_and_a_part_payment_are_told_too_and_an_unpaid_order_says_nothing_of_money(): void
    {
        $this->openShift('100000');
        $card = $this->pickup(OrderStatus::PREPARING);
        $this->take($card, [['tender' => 'card', 'amount' => '226000', 'card_type' => 'uzcard', 'transaction_id' => 'T1']]);
        $this->to($card, OrderStatus::CANCELED);
        $this->assertStringContainsString("Pulni ovqatxona o'z hisobidan qaytaradi.", $this->told()[0]);

        $part = $this->pickup(OrderStatus::PREPARING);
        $payment = $this->take($part, [['tender' => 'cash', 'amount' => '26000']]);
        $this->to($part, OrderStatus::CANCELED);
        $this->assertStringContainsString('Pulni ovqatxona naqd qaytaradi.', $this->told()[1]);
        $this->assertSame('26000.00', $this->row($part, 'closed')['till_refund_due']);
        $this->giveBack($payment);
        $this->assertStringContainsString("Summa: 26 000 so'm", $this->told()[2]);
        $this->assertTrue($this->inTheirList($part)['refund']['returned']);

        $unpaid = $this->pickup(OrderStatus::PREPARING);
        $this->to($unpaid, OrderStatus::CANCELED);
        $this->assertDoesNotMatchRegularExpression("/pul|to'lov|qaytar/iu", $this->told()[3]);
        $this->assertNull($this->inTheirList($unpaid)['refund']);

        // A wrong tender given back at the counter, and then the order cancelled: nobody owes anything
        $settled = $this->pickup(OrderStatus::PREPARING);
        $this->giveBack($this->take($settled));
        $this->to($settled, OrderStatus::CANCELED);
        $this->assertDoesNotMatchRegularExpression("/pul|to'lov|qaytar/iu", $this->told()[4]);
        $this->assertNull($this->inTheirList($settled)['refund']);
    }

    public function test_an_order_refunded_by_rizqim_is_not_called_returned_before_the_till_gave_it(): void
    {
        $this->openShift('100000');
        $order = $this->pickup();
        $payment = $this->take($order);
        $this->to($order, OrderStatus::DELIVERED);
        app(OrderStatusService::class)->transition($order->refresh(), OrderStatus::REFUNDED, null, ['notes' => 'Taom sovuq']);

        $this->assertStringContainsString('Pulni ovqatxona naqd qaytaradi: buyurtma raqamini ayting.', (string) last($this->told()));
        $this->assertStringNotContainsString('qaytarildi', (string) last($this->told()));
        $this->assertSame('226000.00', $this->row($order, 'closed')['till_refund_due']);
        $this->giveBack($payment);
        $this->assertStringContainsString('Ovqatxona pulingizni naqd qaytardi', (string) last($this->told()));
    }

    // --- E4 --------------------------------------------------------------------------------------------------------

    public function test_ordered_yesterday_for_today_is_paid_and_counted_today(): void
    {
        $shift = $this->openShift('100000');
        $order = $this->pickup(placedAt: '2026-12-13 14:00:00');
        $reported = $this->day('2026-12-13');

        $this->to($order, OrderStatus::DELIVERED);

        $this->assertTrue($this->tillUnpaid($order));
        $this->assertTrue($this->row($order, 'closed')['till_payable']);
        $this->assertSame($reported['grand_total'], $this->day('2026-12-13')['grand_total'], 'yesterday was reported already');
        $this->assertSame(['orders' => 1, 'revenue' => '226000.00'], ['orders' => $this->day('2026-12-14')['online']['orders'], 'revenue' => $this->day('2026-12-14')['online']['revenue']]);
        $hours = array_column(app(HourlySales::class)->build($this->store, $this->branch, '2026-12-14', '2026-12-14')['hours'], 'online_revenue', 'hour');
        $this->assertSame('226000.00', $hours[17], 'handed over at 17:05 in Tashkent');

        $this->take($order);
        $this->assertSame('326000.00', $this->x($shift)['cash']['expected']);
        $this->assertSame($reported['grand_total'], $this->day('2026-12-13')['grand_total']);
        $this->assertSame(['0.00', '226000.00'], [$this->day('2026-12-14')['online']['revenue'], $this->day('2026-12-14')['grand_total']]);
        app(CostSweeper::class)->sweep((int) $this->store->id);
        $this->assertSame(['0.00', '226000.00'], [$this->profit('2026-12-13', '2026-12-13')['revenue'], $this->profit('2026-12-14', '2026-12-14')['revenue']]);
    }

    public function test_the_change_of_the_business_day_goes_by_the_hand_over(): void
    {
        // Placed at 04:50, the night's day; handed over at 05:10, the new one
        $this->at('2026-12-15 00:10:00');
        $this->cashierToken = $this->pinSession($this->till, $this->cashier);
        $this->openShift('100000');
        $order = $this->pickup(placedAt: '2026-12-14 23:50:00');
        $this->to($order, OrderStatus::DELIVERED);

        $this->assertTrue($this->tillUnpaid($order));
        $this->take($order);
        $this->assertSame(['0.00', '226000.00'], [$this->day('2026-12-14')['grand_total'], $this->day('2026-12-15')['grand_total']]);
    }

    public function test_a_shift_still_open_after_the_day_changed_takes_the_money_of_its_own_day(): void
    {
        $this->at('2026-12-14 23:40:00');
        $this->cashierToken = $this->pinSession($this->till, $this->cashier);
        $shift = $this->openShift('100000');
        $order = $this->pickup();
        $this->to($order, OrderStatus::DELIVERED);

        $this->at('2026-12-15 00:10:00');
        $this->assertTrue($this->tillUnpaid($order));
        $this->assertTrue($this->row($order, 'closed')['till_payable']);
        $this->take($order);
        $this->assertNotNull($this->row($order, 'closed'), 'paid, and still in the list for its receipt and refund');
        $this->assertSame('2026-12-14', $shift->refresh()->business_date->toDateString());
        $this->assertSame(['226000.00', '0.00'], [$this->day('2026-12-14')['grand_total'], $this->day('2026-12-15')['grand_total']]);
    }

    /** Every kind of online order on the day it always was on; only a cash pickup is moved to its hand-over, and only by days it can be ordered ahead. */
    public function test_only_a_cash_pickup_counts_on_the_day_of_its_hand_over(): void
    {
        $placed = '2026-12-10 08:00:00';
        $paid = $this->pickup(OrderStatus::DELIVERED, $placed);
        $delivery = $this->pickup(OrderStatus::DELIVERED, $placed);
        $unstamped = $this->pickup(OrderStatus::DELIVERED, $placed);
        $forgotten = $this->pickup(OrderStatus::DELIVERED, '2026-12-01 08:00:00');
        $moved = $this->pickup(OrderStatus::DELIVERED, $placed);
        Order::whereKey($paid->id)->update(['payment_method' => 'click', 'pickup_handed_at' => '2026-12-14 08:00:00']);
        Order::whereKey($delivery->id)->update(['order_type' => 'delivery', 'pickup_handed_at' => '2026-12-14 08:00:00']);
        Order::whereKey($unstamped->id)->update(['pickup_handed_at' => null]);
        Order::whereKey([$forgotten->id, $moved->id])->update(['pickup_handed_at' => '2026-12-14 08:00:00']);

        $online = fn (string $from, string $to) => array_column(array_map(fn (array $row) => ['day' => $row['business_date'], 'orders' => $row['online']['orders']], app(DayReport::class)->days($this->store->refresh(), [$this->branch], $from, $to, false)), 'orders', 'day');
        $this->assertSame(['2026-12-01' => 1, '2026-12-10' => 3, '2026-12-14' => 1], $online('2026-12-01', '2026-12-14'));
        $this->assertSame(['2026-12-10' => 3], $online('2026-12-02', '2026-12-13'));
        $this->assertSame(['2026-12-14' => 1], $online('2026-12-14', '2026-12-14'));
        $this->assertSame('226000.00', $this->profit('2026-12-14', '2026-12-14')['revenue']);
        $days = array_column($this->ask($this->owner, '/owner/reports/profit?from=2026-12-01&to=2026-12-14&group_by=day')->assertOk()->json('data.rows'), 'revenue', 'date');
        $this->assertSame(['2026-12-01' => '226000.00', '2026-12-10' => '678000.00', '2026-12-14' => '226000.00'], array_filter($days, fn ($revenue) => $revenue !== '0.00'));
    }

    public function test_handed_over_on_a_day_that_is_reported_is_not_taken_the_next_day(): void
    {
        $order = $this->pickup();
        $this->to($order, OrderStatus::DELIVERED);
        $reported = $this->day('2026-12-14');
        $this->assertSame('226000.00', $reported['grand_total']);

        $this->at('2026-12-15 05:00:00');
        $this->cashierToken = $this->pinSession($this->till, $this->cashier);
        $this->openShift('100000');
        $this->assertFalse($this->tillUnpaid($order));
        $this->assertNull($this->row($order, 'closed'));
        // The other till's shift of that day still open: the money could go into today's all the same
        PosShift::whereKey($this->shiftOn('2026-12-14')->id)->update(['status' => 'open', 'closed_at' => null, 'device_id' => null]);
        $this->assertFalse($this->tillUnpaid($order));
        $this->bill($order)->assertStatus(409)->assertJsonPath('data.reason', 'order_closed');
        $this->assertSame($reported['grand_total'], $this->day('2026-12-14')['grand_total']);
    }

    // --- E5 --------------------------------------------------------------------------------------------------------

    public function test_a_wrong_tender_given_back_is_taken_again(): void
    {
        $shift = $this->openShift('100000');
        $order = $this->pickup();
        $card = $this->take($order, [['tender' => 'card', 'amount' => '226000', 'card_type' => 'uzcard', 'transaction_id' => 'T1']]);
        $this->giveBack($card);

        $order->refresh();
        $this->assertSame([OrderStatus::READY, PaymentStatus::PENDING, null], [$order->status, $order->payment_status, $order->closed_at]);
        $this->assertTrue($this->row($order)['till_payable']);
        $this->assertNull($this->row($order, 'closed'));
        $this->assertSame([], $this->told(), 'the guest stands at the till');

        $this->take($order);
        $this->assertSame(PaymentStatus::PAID, $order->refresh()->payment_status);
        $this->assertNotNull($order->closed_at);
        $x = $this->x($shift);
        $this->assertSame(['326000.00', '226000.00', 1], [$x['cash']['expected'], $x['sales']['net'], $x['sales']['bills']]);
        $this->assertSame([['void', 'issued'], ['paid', 'issued']], OrderBill::where('order_id', $order->id)->orderBy('id')->get()->map(fn (OrderBill $bill) => [$bill->status->value, $bill->getAttribute('fiscal_status')])->all());
        $this->assertSame('issued', PosRefund::where('order_id', $order->id)->sole()->getAttribute('fiscal_status'), 'the refund receipt of the first sale');
        $this->assertSame([], array_merge(...array_values(app(ShiftService::class)->pendingReceipts($shift->refresh()))));

        $this->to($order, OrderStatus::DELIVERED);
        app(CostSweeper::class)->sweep((int) $this->store->id);
        $this->assertSame('226000.00', $this->sold('2026-12-14'));
        $this->assertSame('226000.00', $this->profit('2026-12-14', '2026-12-14')['revenue'], 'one dish is sold once');
        $this->assertSame('9.700000', $this->onHand($this->meat));
    }

    public function test_given_back_and_handed_over_without_the_money_is_an_online_sale_until_it_is_taken(): void
    {
        $this->openShift('100000');
        $order = $this->pickup();
        $this->giveBack($this->take($order));
        $this->to($order, OrderStatus::DELIVERED);

        $this->assertTrue($this->tillUnpaid($order));
        app(CostSweeper::class)->sweep((int) $this->store->id);
        $this->assertSame(['226000.00', '226000.00'], [$this->day('2026-12-14')['online']['revenue'], $this->sold('2026-12-14')]);
        $this->assertSame('226000.00', $this->profit('2026-12-14', '2026-12-14')['revenue']);
        $this->assertSame('9.700000', $this->onHand($this->meat));

        $this->take($order);
        $this->assertSame(['0.00', '226000.00'], [$this->day('2026-12-14')['online']['revenue'], $this->sold('2026-12-14')]);
    }

    public function test_a_mixed_payment_is_taken_again_once_all_of_it_is_back(): void
    {
        $this->openShift('100000');
        $order = $this->pickup();
        $first = $this->take($order, [['tender' => 'card', 'amount' => '200000', 'card_type' => 'uzcard', 'transaction_id' => 'T1'], ['tender' => 'cash', 'amount' => '26000']]);
        $this->giveBack($first);
        $this->assertSame(PaymentStatus::PAID, $order->refresh()->payment_status, 'a part of it is still in the till');

        $this->giveBack(Payment::where('bill_id', $first->bill_id)->where('provider', 'cash')->sole());
        $this->take($order);
        $this->assertSame(PaymentStatus::PAID, $order->refresh()->payment_status);
    }

    public function test_a_refund_after_the_hand_over_does_not_open_the_order_again(): void
    {
        $this->openShift('100000');
        $order = $this->pickup();
        $payment = $this->take($order);
        $this->to($order, OrderStatus::DELIVERED);
        $this->giveBack($payment);

        $this->assertSame(PaymentStatus::REFUNDED, $order->refresh()->payment_status);
        $this->assertNotNull($order->closed_at);
        $this->bill($order)->assertStatus(409);
        $this->assertSame('0.00', $this->sold('2026-12-14'));
    }

    // --- E6 --------------------------------------------------------------------------------------------------------

    public function test_money_in_the_drawer_whose_receipt_is_awaited_is_not_asked_for_again(): void
    {
        $shift = $this->openShift('100000');
        $order = $this->pickup();
        $this->fiscal->mode = 'pending';
        $uuid = (string) $this->bill($order)->json('data.bills.0.uuid');
        $this->pay($uuid, [['tender' => 'cash', 'amount' => '226000']])->assertOk();

        $row = $this->row($order);
        $this->assertTrue($row['fiscal_pending']);
        $this->assertArrayNotHasKey('till_payable', $row);
        $this->assertFalse($this->tillUnpaid($order));
        $this->to($order, OrderStatus::DELIVERED);
        $this->assertArrayNotHasKey('till_payable', $this->row($order, 'closed'));
        $this->assertFalse($this->tillUnpaid($order));
        $this->pos('GET', "/orders/{$order->uuid}")->assertOk();
        $this->pay($uuid, [['tender' => 'cash', 'amount' => '226000']])->assertStatus(409)->assertJsonPath('data.reason', 'bill_awaiting_fiscal');
        $this->assertSame('326000.00', $this->x($shift)['cash']['expected']);
    }

    public function test_a_part_payment_leaves_the_rest_to_be_taken(): void
    {
        $this->openShift('100000');
        $order = $this->pickup();
        $this->take($order, [['tender' => 'cash', 'amount' => '26000']]);

        $this->assertTrue($this->row($order)['till_payable']);
        $this->assertTrue($this->tillUnpaid($order));
    }
}
