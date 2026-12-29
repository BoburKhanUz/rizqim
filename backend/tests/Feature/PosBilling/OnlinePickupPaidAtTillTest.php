<?php

namespace Tests\Feature\PosBilling;

use App\Domain\Partner\Orders\CancelPreview;
use App\Domain\Pos\Costing\Sweep\CostSweeper;
use App\Domain\Pos\Reports\DayReport;
use App\Domain\Pos\Shifts\ShiftReport;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\OrderBill;
use App\Models\Payment;
use App\Models\PosShift;
use App\Models\StoreTransaction;
use App\Models\TelegramAction;
use App\Services\Order\OrderStatusService;
use App\Services\Order\StaffOrderPresenter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\Feature\AdminFixtures;
use Tests\Feature\Stock\Sweep\StockSweepFixtures;
use Tests\TestCase;

/**
 * Review L, finding 2: a pickup order of the Mini App or the customer app paid in cash is paid at the till like a bill
 * of its own: the drawer, X and Z, the receipt, the refund; the sale is counted once everywhere and the marketplace
 * commission stays what it was.
 */
class OnlinePickupPaidAtTillTest extends TestCase
{
    use AdminFixtures;
    use RefreshDatabase;
    use StockSweepFixtures;

    private const COUNTED = ['100000' => 3, '20000' => 1, '5000' => 1, '1000' => 1];

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCostedMenu();
        $this->stockIn($this->meat, '10', '1000000');
        $this->at('2026-12-14 12:05:00');
    }

    /** 226 000 so'm: two burgers (106 000) and 1.5 kg of osh (120 000), with the checkout's own payment row. */
    private function pickup(OrderStatus $status = OrderStatus::READY, array $attributes = []): Order
    {
        $order = $this->orderWithItems($status, $attributes + [
            'channel' => 'telegram', 'order_type' => 'pickup', 'payment_method' => 'cash', 'payment_status' => 'pending',
            'total_price' => '226000', 'subtotal' => '226000', 'commission_amount' => '22600', 'commission_rate' => '10',
        ]);
        Payment::create(['order_id' => $order->id, 'store_id' => $order->store_id, 'provider' => $order->payment_method, 'amount' => $order->total_price, 'status' => 'pending']);

        return $order->refresh();
    }

    /** Billed and paid at the till. @param list<array<string, mixed>>|null $tenders */
    private function take(Order $order, ?array $tenders = null): OrderBill
    {
        $uuid = (string) $this->bill($order)->assertCreated()->json('data.bills.0.uuid');
        $total = (string) $order->refresh()->total_price;
        $this->pay($uuid, $tenders ?? [['tender' => 'cash', 'amount' => $total, 'tendered_amount' => '300000']])->assertOk()->assertJsonPath('data.bill.status', 'paid');

        return OrderBill::where('uuid', $uuid)->firstOrFail();
    }

    private function to(Order $order, OrderStatus $status, array $options = []): void
    {
        app(OrderStatusService::class)->transition($order->refresh(), $status, $this->manager, $options);
    }

    private function x(PosShift $shift): array
    {
        return app(ShiftReport::class)->build($shift->refresh());
    }

    private function day(): array
    {
        return app(DayReport::class)->build($this->store->refresh(), [$this->branch], '2026-12-14', true);
    }

    public function test_the_cash_of_an_online_pickup_is_in_the_drawer_and_the_shift_closes_without_a_difference(): void
    {
        $shift = $this->openShift('100000');
        $order = $this->pickup();

        $bill = $this->take($order);

        $order->refresh();
        $this->assertSame([PaymentStatus::PAID, OrderStatus::READY, 'cash'], [$order->payment_status, $order->status, $order->payment_method], 'paid, not handed over yet');
        $this->assertNotNull($order->closed_at);
        $this->assertSame('issued', $bill->getAttribute('fiscal_status'));
        $x = $this->x($shift);
        $this->assertSame('326000.00', $x['cash']['expected']);
        $this->assertSame(['count' => 1, 'amount' => '226000.00', 'cash' => '226000.00'], $x['online_orders']);
        // The row the checkout wrote is not a second payment
        $this->assertSame(['cancelled', 'paid'], Payment::where('order_id', $order->id)->orderBy('id')->get()->map(fn (Payment $payment) => $payment->status->value)->all());

        $this->to($order, OrderStatus::DELIVERED);
        $this->posAs($this->manager, 'POST', "/shifts/{$shift->uuid}/close", ['counted_breakdown' => self::COUNTED])->assertOk()
            ->assertJsonPath('data.summary.online_orders.amount', '226000.00');
        $this->assertSame('0.00', (string) $shift->refresh()->difference);
    }

    public function test_the_sale_is_counted_once_and_the_commission_stays(): void
    {
        $this->openShift('100000');
        $plain = $this->pickup();
        $this->to($plain, OrderStatus::DELIVERED);
        $before = $this->day();
        $commission = fn (Order $order) => StoreTransaction::where('order_id', $order->id)->orderBy('id')->get()->map(fn (StoreTransaction $row) => [$row->type->value, (string) $row->amount])->all();
        $owed = $commission($plain);
        $this->assertNotSame([], $owed);

        $order = $this->pickup();
        $this->take($order);
        $this->to($order, OrderStatus::DELIVERED);

        $this->assertSame($owed, $commission($order));
        $day = $this->day();
        $this->assertSame($before['online'], $day['online'], 'not an online sale a second time');
        $this->assertSame('226000.00', $day['sales']['received']);
        $this->assertSame('452000.00', $day['grand_total']);

        $this->at('2026-12-14 12:30:00');
        app(CostSweeper::class)->sweep((int) $this->store->id);
        app(CostSweeper::class)->sweep((int) $this->store->id);
        $profit = $this->ask($this->owner, '/owner/reports/profit?from=2026-12-14&to=2026-12-14')->assertOk()->json('data.totals');
        $this->assertSame('452000.00', $profit['revenue']);
        // Two orders of two burgers, 150 g each
        $this->assertSame('9.400000', $this->onHand($this->meat));
    }

    public function test_card_and_a_mixed_payment_are_taken_like_any_bill(): void
    {
        $shift = $this->openShift('100000');
        $this->take($this->pickup(OrderStatus::ACCEPTED, ['channel' => 'mobile']), [
            ['tender' => 'card', 'amount' => '200000', 'card_type' => 'uzcard', 'transaction_id' => 'T1'],
            ['tender' => 'cash', 'amount' => '26000'],
        ]);

        $x = $this->x($shift);
        $this->assertSame(['count' => 1, 'amount' => '226000.00', 'cash' => '26000.00'], $x['online_orders']);
        $this->assertSame('126000.00', $x['cash']['expected']);
        $this->assertSame([['channel' => 'mobile', 'orders' => 1, 'amount' => '226000.00']], $x['by_channel']);
    }

    public function test_the_money_is_taken_once(): void
    {
        $this->openShift('100000');
        $order = $this->pickup();
        $version = (int) $order->version;
        $this->take($order);

        // The other till, with the list it still shows, and again with a fresh one
        foreach ([$version, (int) $order->refresh()->version] as $seen) {
            $this->pos('POST', "/orders/{$order->uuid}/bills", ['version' => $seen, 'mode' => 'single'])
                ->assertStatus(409)->assertJsonPath('data.reason', 'order_closed')->assertJsonPath('message', 'Bu buyurtmaning puli kassada olingan.');
        }
        $bill = OrderBill::where('order_id', $order->id)->sole();
        $this->pay($bill->uuid, [['tender' => 'cash', 'amount' => '226000']])->assertStatus(409);
        $this->assertSame(1, Payment::where('order_id', $order->id)->where('status', 'paid')->count());
    }

    public function test_promo_is_already_off_the_bill(): void
    {
        $this->openShift('100000');
        $bill = $this->take($this->pickup(OrderStatus::READY, ['discount' => '26000', 'total_price' => '200000']), [['tender' => 'cash', 'amount' => '200000']]);

        $this->assertSame(['200000.00', '26000.00'], [(string) $bill->total, (string) $bill->discount]);
    }

    public function test_only_an_unpaid_cash_pickup_is_taken(): void
    {
        $this->openShift('100000');
        $refused = [
            [['payment_method' => 'click', 'payment_status' => 'paid'], OrderStatus::READY, 'not_pos_order', "Bu buyurtma onlayn to'langan: kassada pul olinmaydi."],
            [['payment_method' => 'keshbek', 'payment_status' => 'paid'], OrderStatus::READY, 'not_pos_order', "Bu buyurtma onlayn to'langan: kassada pul olinmaydi."],
            [['order_type' => 'delivery'], OrderStatus::READY, 'not_pos_order', 'Yetkazib berish buyurtmasining pulini kuryer oladi.'],
            [['channel' => 'aggregator'], OrderStatus::READY, 'not_pos_order', "Bu buyurtma kassada hisob-kitob qilinmaydi (POS buyurtmasi emas)."],
            [[], OrderStatus::NEW, 'order_not_accepted', 'Avval buyurtmani qabul qiling.'],
            [[], OrderStatus::CANCELED, 'order_closed', 'Buyurtma bekor qilingan.'],
        ];
        foreach ($refused as [$attributes, $status, $reason, $message]) {
            $order = $this->pickup($status, $attributes);
            $this->bill($order)->assertStatus(409)->assertJsonPath('data.reason', $reason)->assertJsonPath('message', $message);
            $this->assertSame(0, OrderBill::where('order_id', $order->id)->count());
        }
    }

    public function test_the_till_lists_what_is_to_be_taken_and_opens_the_order(): void
    {
        $this->openShift('100000');
        $order = $this->pickup();
        $paidOnline = $this->pickup(OrderStatus::READY, ['payment_method' => 'click', 'payment_status' => 'paid']);

        $rows = collect($this->pos('GET', '/orders')->assertOk()->json('data'))->keyBy('uuid');
        $this->assertTrue($rows[$order->uuid]['till_payable']);
        $this->assertArrayNotHasKey('till_payable', $rows[$paidOnline->uuid]);
        $this->pos('GET', "/orders/{$order->uuid}")->assertOk()->assertJsonPath('data.total_price', '226000.00')->assertJsonCount(2, 'data.items');
        $this->pos('GET', "/orders/{$paidOnline->uuid}")->assertStatus(422)->assertJsonPath('data.reason', 'not_pos_order');

        $this->take($order);
        // Paid and not handed over: still in the queue, and among today's closed orders for its receipt and refund
        $row = collect($this->pos('GET', '/orders')->json('data'))->firstWhere('uuid', $order->uuid);
        $this->assertSame('paid', $row['payment_status']);
        $this->assertArrayNotHasKey('till_payable', $row);
        $this->assertSame([$order->uuid], array_column($this->pos('GET', '/orders?scope=closed')->json('data'), 'uuid'));
        $this->pos('GET', "/orders/{$order->uuid}")->assertOk();
    }

    public function test_handed_over_without_the_money_is_said_and_can_still_be_taken_today(): void
    {
        $order = $this->pickup();
        $card = fn () => app(StaffOrderPresenter::class)->order($order->refresh(), $this->manager);
        $this->assertArrayNotHasKey('till_unpaid', $card(), 'a store without an open till: nothing changes');

        $shift = $this->openShift('100000');
        $this->app->forgetInstance(StaffOrderPresenter::class);
        $this->assertTrue($card()['till_unpaid']);
        $this->actingAs($this->manager, 'sanctum')->postJson("/api/v1/staff/orders/{$order->uuid}/status", ['status' => 'delivered'])->assertOk()
            ->assertJsonPath('data.status', 'delivered')->assertJsonPath('data.till_unpaid', true);

        $this->app['auth']->forgetGuards();
        $row = collect($this->pos('GET', '/orders?scope=closed')->json('data'))->firstWhere('uuid', $order->uuid);
        $this->assertTrue($row['till_payable']);
        $this->take($order);
        $this->assertSame([OrderStatus::DELIVERED, PaymentStatus::PAID], [$order->refresh()->status, $order->payment_status]);
        $this->assertSame('326000.00', $this->x($shift)['cash']['expected']);
        $this->assertSame('226000.00', $this->day()['grand_total']);
        $this->assertArrayNotHasKey('till_unpaid', $card());

        // Yesterday's order is in yesterday's report already
        $old = $this->pickup(OrderStatus::DELIVERED);
        Order::whereKey($old->id)->update(['created_at' => now()->subDay()]);
        $this->bill($old)->assertStatus(409)->assertJsonPath('data.reason', 'order_closed');
    }

    public function test_telegram_says_that_the_money_was_not_taken(): void
    {
        config(['services.telegram.webhook_secret' => 'till-hook', 'services.telegram.bot_token' => '123456:fake-token']);
        Http::fake();
        $this->manager->update(['telegram_id' => '5001']);
        $press = function (Order $order): string {
            TelegramAction::create(['order_id' => $order->id, 'action' => 'handover', 'token' => $token = Str::random(32), 'expires_at' => now()->addDay()]);
            $this->postJson('/api/v1/telegram/webhook', ['update_id' => random_int(1, 1000000), 'callback_query' => [
                'id' => "cb-{$order->id}", 'from' => ['id' => 5001, 'first_name' => 'Tester'], 'message' => ['message_id' => 42, 'chat' => ['id' => 5001]], 'data' => $token,
            ]], ['X-Telegram-Bot-Api-Secret-Token' => 'till-hook'])->assertOk();
            $this->assertSame(OrderStatus::DELIVERED, $order->refresh()->status);

            return (string) collect(Http::recorded())->map(fn (array $pair) => $pair[0]->data())->firstWhere('callback_query_id', "cb-{$order->id}")['text'];
        };

        $this->assertStringNotContainsString('olinmagan', $press($this->pickup()), 'no open till');
        $this->openShift('100000');
        $this->assertStringContainsString('Puli kassada olinmagan', $press($this->pickup()));
    }

    public function test_cancelled_after_the_money_was_taken_goes_back_at_the_till(): void
    {
        $shift = $this->openShift('100000');
        $order = $this->pickup(OrderStatus::PREPARING);
        $bill = $this->take($order);
        $payment = Payment::where('bill_id', $bill->id)->sole();

        $preview = app(CancelPreview::class)->of($order->refresh(), OrderStatus::CANCELED);
        $this->assertSame(['226000.00', 'manual', "226 000 so'm kassada olingan: uni ovqatxona kassadan qaytaradi."], [$preview['paid_amount'], $preview['refund'], $preview['text']]);
        $this->to($order, OrderStatus::CANCELED, ['cancel_reason' => 'other']);
        $this->assertStringContainsString("uni ovqatxona kassadan qaytaradi. Summa: 226 000 so'm.", (string) $order->statusHistories()->latest('id')->value('notes'));

        // The till finds it and gives the money back; the platform's own refund request is not a second road
        $row = collect($this->pos('GET', '/orders?scope=closed')->json('data'))->firstWhere('uuid', $order->uuid);
        $this->assertSame(['canceled', 'paid'], [$row['status'], $row['payment_status']]);
        $operator = $this->confirmedSession($this->makeMember(\App\Enums\PlatformRole::OPERATOR));
        $this->adminJson('POST', "/orders/{$order->uuid}/refund-requests", $operator, ['amount' => '226000', 'reason' => 'Bekor'])
            ->assertStatus(422)->assertJsonPath('data.reason', 'till_money');
        $this->pos('POST', '/refunds', ['payment_uuid' => $payment->uuid, 'amount' => '226000', 'reason' => 'Mijoz kelmadi', 'approval_token' => $this->approval('pos.refund')])->assertCreated();

        $this->assertSame(PaymentStatus::REFUNDED, $order->refresh()->payment_status);
        $this->assertSame('100000.00', $this->x($shift)['cash']['expected']);
        $this->assertSame([], StoreTransaction::where('order_id', $order->id)->get()->all(), 'no commission of an order that was not handed over');
        // Nothing was served: not a sale of the profit report
        app(CostSweeper::class)->sweep((int) $this->store->id);
        $this->assertSame('0.00', $this->ask($this->owner, '/owner/reports/profit?from=2026-12-14&to=2026-12-14')->json('data.totals.revenue'));
    }

    public function test_a_payment_started_and_the_order_cancelled(): void
    {
        $shift = $this->openShift('100000');
        $order = $this->pickup();
        $uuid = (string) $this->bill($order)->json('data.bills.0.uuid');
        $this->pay($uuid, [['tender' => 'cash', 'amount' => '26000']])->assertOk();

        $this->assertSame('26000.00', app(CancelPreview::class)->of($order->refresh(), OrderStatus::CANCELED)['paid_amount']);
        $this->to($order, OrderStatus::CANCELED, ['cancel_reason' => 'other']);
        $this->pay($uuid, [['tender' => 'cash', 'amount' => '200000']])->assertStatus(409)->assertJsonPath('data.reason', 'order_closed');
        $this->assertContains($order->uuid, array_column($this->pos('GET', '/orders?scope=closed')->json('data'), 'uuid'));
        $payment = Payment::where('bill_id', OrderBill::where('uuid', $uuid)->value('id'))->sole();
        $this->pos('POST', '/refunds', ['payment_uuid' => $payment->uuid, 'amount' => '26000', 'reason' => 'Bekor', 'approval_token' => $this->approval('pos.refund')])->assertCreated();
        $this->assertSame('100000.00', $this->x($shift)['cash']['expected']);
    }

    public function test_a_shift_without_online_money_keeps_its_report(): void
    {
        $shift = $this->openShift('100000');
        $this->take($this->posOrder([['Osh', '1', '50000']]), [['tender' => 'cash', 'amount' => '50000']]);

        $this->assertSame(['count' => 0, 'amount' => '0.00', 'cash' => '0.00'], $this->x($shift)['online_orders']);
        $this->assertStringNotContainsString('Onlayn buyurtma puli', app(\App\Domain\Pos\Shifts\ShiftOwnerSummary::class)->text($shift, $this->x($shift)));
    }
}
