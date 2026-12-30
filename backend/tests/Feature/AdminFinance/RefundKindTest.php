<?php

namespace Tests\Feature\AdminFinance;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\PlatformRole;
use App\Models\Order;
use App\Models\OrderLedgerReversal;
use App\Models\OrderRefundRequest;
use App\Models\Payment;
use App\Models\Store;
use App\Models\StoreTransaction;
use App\Models\StoreWalletTransaction;
use App\Models\User;
use App\Services\Admin\Orders\AdminOrderException;
use App\Services\Admin\Orders\RefundRequestService;
use App\Services\Finance\Billing\CommissionPolicy;
use App\Support\Money;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * docs/PHASE8_COURIERS_PLAN.md 8.3: RIZQIM's commission is taken from the food, so a refund of the food gives it back by the
 * food's share and a refund of the delivery fee gives none of it back; an order placed while the fee was inside the
 * commission gives back exactly what was taken; a refund booked before the kinds existed is never worked out anew.
 */
class RefundKindTest extends TestCase
{
    use FinanceFixtures;
    use RefreshDatabase;

    private Store $store;

    private User $asker;

    private User $approver;

    protected function setUp(): void
    {
        parent::setUp();

        $this->store = $this->v2Store('Haq');
        $this->asker = $this->makeMember(PlatformRole::OPERATOR);
        $this->approver = $this->makeMember(PlatformRole::FINANCE);
    }

    /**
     * Food 100 000 + delivery 12 000, 10%: commission 10 000 of the food, or 11 200 when it was taken of everything.
     *
     * @param  array<string, mixed>  $attributes
     */
    private function delivered(string $provider = 'click', bool $feeInside = false, array $attributes = [], ?Store $store = null): Order
    {
        $attributes += ['total_price' => '112000.00', 'delivery_price' => '12000.00', 'commission_rate' => '10.00', 'commission_channel' => 'own_delivery'];
        $order = $this->financeOrder($store ?? $this->store, $attributes + [
            'order_type' => 'delivery',
            'payment_method' => $provider,
            'payment_owner' => 'PLATFORM',
            'payment_status' => PaymentStatus::PAID,
            'commission_amount' => CommissionPolicy::amountOf($attributes['total_price'], $feeInside ? '0' : $attributes['delivery_price'], $attributes['commission_rate'] ?? '10')->toString(),
        ]);
        Payment::create(['order_id' => $order->id, 'provider' => $provider, 'amount' => $order->total_price, 'status' => 'paid', 'paid_at' => now()]);
        $this->ledger()->processOrderDelivered($order->refresh());

        return $order->refresh();
    }

    private function refund(Order $order, string $amount, ?string $kind = null, bool $old = false): OrderRefundRequest
    {
        $service = app(RefundRequestService::class);
        $request = $service->request($order->fresh(), $this->asker, $amount, 'Qaytarish', $kind);
        if ($old) {
            // As a request made before the kinds existed
            $request->forceFill(['kind' => null])->save();
        }

        return $service->approve($request, $this->approver, null)['request'];
    }

    /** @return array{0: string, 1: string} [commission, settlement] this approval took back */
    private function taken(OrderRefundRequest $request): array
    {
        return [$request->execution['ledger_reversal']['commission'], $request->execution['ledger_reversal']['settlement']];
    }

    /** What the order's rows left the store: its wallet up, its debt down. */
    private function storeKeeps(Order $order): Money
    {
        return Money::of((string) StoreWalletTransaction::where('order_id', $order->id)->sum('amount'))->minus((string) StoreTransaction::where('order_id', $order->id)->sum('amount'));
    }

    private function refused(callable $ask): AdminOrderException
    {
        try {
            $ask();
        } catch (AdminOrderException $e) {
            return $e;
        }
        $this->fail('the refund was accepted');
    }

    public function test_food_gives_back_its_share_of_the_commission_and_the_fee_none(): void
    {
        $order = $this->delivered();
        $this->assertSame('102000.00', $this->storeKeeps($order)->toString());
        $food = $this->refund($order, '50000', 'goods');
        $this->assertSame(['goods', ['5000.00', '50000.00']], [$food->kind, $this->taken($food)]);
        $this->assertSame('57000.00', $this->storeKeeps($order)->toString());

        $other = $this->delivered();
        $fee = $this->refund($other, '12000', 'delivery_fee');
        $this->assertSame(['delivery_fee', ['0.00', '12000.00']], [$fee->kind, $this->taken($fee)]);
        $this->assertSame('90000.00', $this->storeKeeps($other)->toString());
        $this->assertFalse(OrderLedgerReversal::where('order_id', $other->id)->sole()->is_full);
    }

    public function test_all_the_food_after_the_fee_leaves_no_commission_behind(): void
    {
        $order = $this->delivered();
        $this->refund($order, '12000', 'delivery_fee');
        $this->assertSame(['10000.00', '100000.00'], $this->taken($this->refund($order, '100000', 'goods')));
        $this->assertSame('0.00', $this->storeKeeps($order)->toString());
        $this->assertTrue(OrderLedgerReversal::where('order_id', $order->id)->latest('id')->first()->is_full);

        // The other way round: the commission is all back with the food, the fee is still the store's, then goes too
        $order = $this->delivered();
        $this->assertSame(['10000.00', '100000.00'], $this->taken($this->refund($order, '100000', 'goods')));
        $this->assertSame('12000.00', $this->storeKeeps($order)->toString());
        $this->assertStringContainsString("Faqat yetkazish haqi qoldi: 12 000 so'm", $this->refused(fn () => $this->refund($order, '5000'))->getMessage());
        $rest = $this->refund($order, '12000');
        $this->assertSame(['delivery_fee', ['0.00', '12000.00']], [$rest->kind, $this->taken($rest)], 'only the fee is left: it is for the fee, also when nobody said so');
        $this->assertSame('0.00', $this->storeKeeps($order)->toString());
    }

    public function test_an_order_of_the_old_rule_gives_back_exactly_what_was_taken(): void
    {
        $order = $this->delivered(feeInside: true);
        $this->assertSame('11200.00', $order->commission_amount);
        $this->assertTrue(CommissionPolicy::feeIsInside($order));

        // 1 200 of the 11 200 was taken from the fee, 10 000 from the food
        $this->assertSame(['1200.00', '12000.00'], $this->taken($this->refund($order, '12000', 'delivery_fee')));
        $this->assertSame(['5000.00', '50000.00'], $this->taken($this->refund($order, '50000', 'goods')));
        $this->assertSame(['5000.00', '50000.00'], $this->taken($this->refund($order, '50000', 'goods')));
        $this->assertSame('0.00', $this->storeKeeps($order)->toString());

        // The snapshot decides, also of an order read without it, and one without a rate is of the old rule
        $this->assertTrue(CommissionPolicy::feeIsInside(Order::query()->whereKey($order->id)->first(['id'])));
        $new = $this->delivered();
        $this->assertFalse(CommissionPolicy::feeIsInside(Order::query()->whereKey($new->id)->first(['id'])));
        $this->assertSame('12000.00', CommissionPolicy::feeOf(Order::query()->whereKey($new->id)->first(['id']))->toString());
        $bare = $this->delivered(attributes: ['commission_rate' => null, 'commission_amount' => '10000.00', 'total_price' => '112000.00', 'delivery_price' => '12000.00']);
        $this->assertSame(['1071.43', '12000.00'], $this->taken($this->refund($bare, '12000', 'delivery_fee')));
    }

    public function test_a_request_without_a_kind_made_before_keeps_its_meaning_and_nothing_booked_moves(): void
    {
        $order = $this->delivered();
        $this->assertSame(['4464.29', '50000.00'], $this->taken($this->refund($order, '50000', null, old: true)));

        // What it took stays; the food given back next brings its own share, the last part exactly the rest
        $this->assertSame(['3000.00', '30000.00'], $this->taken($this->refund($order, '30000', 'goods')));
        $this->assertSame(['0.00', '12000.00'], $this->taken($this->refund($order, '12000', 'delivery_fee')));
        $this->assertSame(['2535.71', '20000.00'], $this->taken($this->refund($order, '20000', 'goods')));
        $this->assertSame('0.00', $this->storeKeeps($order)->toString());

        // Asked again for every booked refund (the retry's catch-up): not a row
        $partial = $this->delivered();
        $first = $this->refund($partial, '50000', null, old: true);
        $second = $this->refund($partial, '12000', 'delivery_fee');
        $rows = fn () => [StoreTransaction::count(), StoreWalletTransaction::count(), OrderLedgerReversal::count()];
        $before = $rows();
        $payments = Payment::where('order_id', $partial->id)->get();
        $approved = RefundRequestService::approvedRequests([(int) $partial->id])->get();
        foreach ([$first, $second] as $request) {
            $share = RefundRequestService::deliveryShareOf($partial, $payments, $approved->where('id', '<=', $request->id));
            $this->ledger()->reverseOutstandingShare($partial, (int) $request->id, $share['refunded'], $share['paid'], null, $share['commission']);
        }
        $this->assertSame($before, $rows());
    }

    public function test_each_kind_is_limited_to_what_is_left_of_it(): void
    {
        $order = $this->delivered();
        $more = $this->refused(fn () => $this->refund($order, '12000.01', 'delivery_fee'));
        $this->assertSame(['amount_exceeds_kind', 422], [$more->reason, $more->status]);
        $this->assertSame(['kind' => 'delivery_fee', 'refundable' => '112000.00', 'goods_refundable' => '100000.00', 'delivery_fee_refundable' => '12000.00'], $more->data);
        // Between the food and everything: how much of it is the fee nobody said
        $this->assertSame('amount_exceeds_kind', $this->refused(fn () => $this->refund($order, '105000'))->reason);
        $this->assertSame('amount_exceeds_refundable', $this->refused(fn () => $this->refund($order, '112000.01', 'goods'))->reason);

        $this->refund($order, '5000', 'delivery_fee');
        $this->assertSame('7000.00', $this->refused(fn () => $this->refund($order, '7000.01', 'delivery_fee'))->data['delivery_fee_refundable']);
        $this->refund($order, '40000');
        $this->assertSame('60000.00', $this->refused(fn () => $this->refund($order, '60000.01', 'goods'))->data['goods_refundable']);
        // Everything that is left, the fee with it: all of the commission is back
        $this->assertSame(['6000.00', '67000.00'], $this->taken($this->refund($order, '67000')));
        $this->assertSame('0.00', $this->storeKeeps($order)->toString());

        // The whole order at once: its own refund path, as before
        $whole = $this->delivered();
        $this->assertSame('order_refunded', $this->refund($whole, '112000', 'goods')->execution['mode']);
        $this->assertSame([OrderStatus::REFUNDED, '0.00'], [$whole->fresh()->status, $this->storeKeeps($whole)->toString()]);

        // A discount that ate into the fee: at most what the customer paid of it, and no commission was taken
        $eaten = $this->delivered(attributes: ['total_price' => '7000.00', 'delivery_price' => '12000.00']);
        $this->assertSame('0.00', $eaten->commission_amount);
        $this->assertSame('7000.00', $this->refused(fn () => $this->refund($eaten, '3000', 'goods'))->data['delivery_fee_refundable']);
        $this->assertSame(['0.00', '3000.00'], $this->taken($this->refund($eaten, '3000', 'delivery_fee')));

        // No fee, or not delivered: nothing to give back for the fee; a cancelled order's request has no kind
        $pickup = $this->delivered(attributes: ['total_price' => '100000.00', 'delivery_price' => '0.00', 'order_type' => 'pickup']);
        $this->assertSame('amount_exceeds_kind', $this->refused(fn () => $this->refund($pickup, '1000', 'delivery_fee'))->reason);
        $this->assertSame(['1000.00', '10000.00'], $this->taken($this->refund($pickup, '10000')));
        $canceled = $this->delivered();
        Order::whereKey($canceled->id)->update(['status' => OrderStatus::CANCELED->value]);
        $this->assertSame('amount_exceeds_kind', $this->refused(fn () => $this->refund($canceled, '1000', 'delivery_fee'))->reason);
        $this->assertNull($this->refund($canceled, '105000')->kind);
    }

    public function test_the_limit_is_checked_again_when_it_is_approved(): void
    {
        $order = $this->delivered();
        $service = app(RefundRequestService::class);
        $request = $service->request($order, $this->asker, '12000', 'Haq', 'delivery_fee');
        // The fee went back meanwhile (one pending request per order is the rule; the row says otherwise)
        OrderRefundRequest::create(['order_id' => $order->id, 'store_id' => $order->store_id, 'amount' => '5000', 'kind' => 'delivery_fee', 'status' => 'approved', 'reason' => 'Haq',
            'execution' => ['order_status_before' => 'delivered', 'allocations' => [['payment_id' => Payment::where('order_id', $order->id)->sole()->id, 'amount' => '5000.00']]]]);
        $this->assertSame('amount_exceeds_kind', $this->refused(fn () => $service->approve($request, $this->approver, null))->reason);
        $this->assertSame('pending', $request->fresh()->status);
        $this->assertSame('102000.00', $this->storeKeeps($order)->toString());
    }

    public function test_cash_and_keshbek_and_the_stores_own_account(): void
    {
        // The till's cash: the store gives 12 000 itself, its commission stays; the food's commission comes back
        $cash = $this->financeOrder($this->store, ['order_type' => 'delivery', 'total_price' => '112000.00', 'delivery_price' => '12000.00', 'commission_rate' => '10.00', 'commission_amount' => '10000.00']);
        Payment::create(['order_id' => $cash->id, 'provider' => 'cash', 'amount' => '112000.00', 'status' => 'pending']);
        $this->ledger()->processOrderDelivered($cash->refresh());
        $fee = $this->refund($cash, '12000', 'delivery_fee');
        $this->assertSame([['0.00', '0.00'], 'store_cash', '12000.00'], [$this->taken($fee), $fee->execution['refund_by'], $fee->execution['manual_amount']]);
        $this->assertSame(['5000.00', '0.00'], $this->taken($this->refund($cash, '50000', 'goods')));
        $this->assertSame('-5000.00', $this->storeKeeps($cash)->toString());

        // The customer's keshbek: the fee is on the balance at once
        $keshbek = $this->delivered('keshbek');
        $before = Money::of($keshbek->user->fresh()->balance);
        $fee = $this->refund($keshbek, '12000', 'delivery_fee');
        $this->assertSame([['0.00', '12000.00'], 'balance'], [$this->taken($fee), $fee->execution['mode']]);
        $this->assertSame('12000.00', Money::of($keshbek->user->fresh()->balance)->minus($before)->toString());

        // Paid into the store's own account: only the commission is RIZQIM's to give back
        $own = $this->delivered(attributes: ['payment_owner' => 'STORE', 'total_price' => '112000.00', 'delivery_price' => '12000.00', 'commission_rate' => '10.00', 'commission_amount' => '10000.00']);
        $this->assertSame(['0.00', '0.00'], $this->taken($this->refund($own, '12000', 'delivery_fee')));
        $this->assertSame(['5000.00', '0.00'], $this->taken($this->refund($own, '50000', 'goods')));
    }

    public function test_the_store_is_told_when_the_money_is_for_the_delivery_fee(): void
    {
        $told = [];
        $this->mock(\App\Services\Notifications\StoreNotices::class)->shouldReceive('send')->andReturnUsing(function ($order, string $text) use (&$told) {
            $told[] = $text;
        });
        $order = $this->delivered();
        // The notice goes out after the commit: called here, the test's own transaction never commits
        foreach ([['12000', 'delivery_fee'], ['50000', 'goods']] as [$amount, $kind]) {
            $told = [];
            app(\App\Services\Notifications\RefundNotices::class)->approved($this->refund($order, $amount, $kind));
            $this->assertNotEmpty($told);
            $this->assertSame($kind === 'delivery_fee', str_contains($told[0], "Yetkazish haqi uchun: Mijozga 12 000 so'm qaytariladi."), $told[0]);
        }
    }

    public function test_the_endpoint_the_card_and_an_old_client(): void
    {
        $order = $this->delivered();
        [$asker, $approver] = [$this->confirmedSession($this->asker), $this->confirmedSession($this->approver)];
        $this->financeJson('GET', "/orders/{$order->uuid}", $asker)->assertOk()
            ->assertJsonPath('data.refunds.goods_refundable', '100000.00')->assertJsonPath('data.refunds.delivery_fee_refundable', '12000.00');

        $ask = fn (array $data) => $this->financeJson('POST', "/orders/{$order->uuid}/refund-requests", $asker, $data + ['reason' => 'Kech yetkazildi']);
        $ask(['amount' => '1000', 'kind' => 'tip'])->assertStatus(422)->assertJsonValidationErrors('kind');
        $ask(['amount' => '13000', 'kind' => 'delivery_fee'])->assertStatus(422)
            ->assertJsonPath('code', 'amount_exceeds_kind')->assertJsonPath('data.delivery_fee_refundable', '12000.00')
            ->assertJsonPath('message', "Yetkazish haqidan 12 000 so'm gacha qaytarish mumkin.");
        $fee = $ask(['amount' => '12000', 'kind' => 'delivery_fee'])->assertCreated()->assertJsonPath('data.kind', 'delivery_fee')->json('data');
        $this->financeJson('POST', "/refund-requests/{$fee['id']}/approve", $approver, ['reason' => 'Tasdiq'])->assertOk()->assertJsonPath('data.execution.ledger_reversal.commission', '0.00');
        $this->assertDatabaseHas('audit_logs', ['action' => 'admin.orders.refund_requested', 'model_id' => $order->id]);

        // An old client says no kind: the food
        $food = $ask(['amount' => '50000'])->assertCreated()->assertJsonPath('data.kind', 'goods')->json('data');
        $this->financeJson('POST', "/refund-requests/{$food['id']}/approve", $approver, ['reason' => 'Tasdiq'])->assertOk()->assertJsonPath('data.execution.ledger_reversal.commission', '5000.00');
        $this->financeJson('GET', "/orders/{$order->uuid}", $asker)->assertOk()
            ->assertJsonPath('data.refunds.goods_refundable', '50000.00')->assertJsonPath('data.refunds.delivery_fee_refundable', '0.00')
            ->assertJsonPath('data.refunds.requests.0.kind', 'goods')->assertJsonPath('data.refunds.requests.1.kind', 'delivery_fee');
    }

    /** The approver is told when the sum is for the food without the fee: in the queue, on the card and after the decision. */
    public function test_a_request_says_when_it_is_for_the_food_without_the_fee(): void
    {
        [$asker, $approver] = [$this->confirmedSession($this->asker), $this->confirmedSession($this->approver)];
        $ask = fn (Order $order, string $amount, ?string $kind = 'goods') => $this->financeJson('POST', "/orders/{$order->uuid}/refund-requests", $asker, array_filter(['amount' => $amount, 'kind' => $kind, 'reason' => 'Taom kelmadi']))->assertCreated();
        $orders = array_map(fn () => $this->delivered(), range(1, 5));

        $ask($orders[0], '50000')->assertJsonPath('data.food_only', true);
        $ask($orders[1], '100000')->assertJsonPath('data.food_only', true);
        $ask($orders[2], '112000')->assertJsonPath('data.food_only', false);
        $ask($orders[3], '12000', 'delivery_fee')->assertJsonPath('data.food_only', false);
        // Everything that is left after a part of the food: the fee is in it
        $this->refund($orders[4], '50000', 'goods');
        $ask($orders[4], '62000')->assertJsonPath('data.food_only', false);
        // No delivery fee: nothing to tell apart
        $plain = $this->delivered(attributes: ['total_price' => '100000.00', 'delivery_price' => '0.00']);
        $ask($plain, '50000')->assertJsonPath('data.food_only', false);

        $queries = 0;
        \Illuminate\Support\Facades\DB::listen(function ($query) use (&$queries) {
            $queries += str_contains($query->sql, 'order_refund_requests') ? 1 : 0;
        });
        $queue = $this->financeJson('GET', '/refund-requests', $approver)->assertOk()->json('data.data');
        $this->assertSame([false, false, false, false, true, true], array_column($queue, 'food_only'));
        $this->assertSame(2, $queries, 'the page and the requests of its orders: not one per row');
        $this->financeJson('GET', "/orders/{$orders[0]->uuid}", $approver)->assertOk()->assertJsonPath('data.refunds.requests.0.food_only', true);
        $this->financeJson('POST', "/refund-requests/{$queue[5]['id']}/approve", $approver, ['reason' => 'Tasdiq'])->assertOk()->assertJsonPath('data.food_only', true);
    }

    /**
     * Random orders (rule, rate, fee, who holds the money, the store's debt and invoices), random refunds of both kinds,
     * some made before the kinds, until everything is given back: after every one the customer, the store and RIZQIM
     * add up to what was paid, and the commission is where the food says it is; at the end all of it came back once.
     */
    public function test_random_orders_always_add_up_and_give_the_commission_back_once(): void
    {
        mt_srand(8301);
        $stores = [$this->store, $this->storeWithTwoInvoices('Qarzli')];
        for ($n = 0; $n < 40; $n++) {
            $feeInside = mt_rand(0, 3) === 0;
            $fee = mt_rand(0, 5) === 0 ? 0 : mt_rand(1, 3_000_000);
            $food = mt_rand(0, 9) === 0 ? 0 : mt_rand(1, 20_000_000);
            $total = max(1, $food + $fee);
            $rate = [1000, 1000, 777, 1500, 0][mt_rand(0, 4)];
            $held = ['PLATFORM', 'PLATFORM', 'STORE'][mt_rand(0, 2)];
            $order = $this->delivered(['click', 'payme', 'keshbek'][$held === 'STORE' ? mt_rand(0, 1) : mt_rand(0, 2)], $feeInside, [
                'total_price' => Money::fromTiyin($total)->toString(), 'delivery_price' => Money::fromTiyin($fee)->toString(),
                'commission_rate' => Money::fromTiyin($rate)->toString(), 'payment_owner' => $held,
            ], $stores[$n % 2]);
            $commission = Money::of($order->commission_amount)->toTiyin();
            $case = "#{$n}: food {$food}, fee {$fee}, rate {$rate}, " . ($feeInside ? 'old' : 'new') . " rule, {$held}";

            $given = ['goods' => 0, 'delivery_fee' => 0, 'old' => 0];
            $back = 0;
            $onlyOld = true;
            for ($step = 0; ($all = array_sum($given)) < $total; $step++) {
                $left = app(RefundRequestService::class)->balance($order->fresh());
                [$rest, $goodsLeft, $feeLeft] = [$left['refundable']->toTiyin(), $left['left']['goods']->toTiyin(), $left['left']['delivery_fee']->toTiyin()];
                $this->assertSame($total - $all, $rest, $case);
                // The last one is everything; the first is never the whole order at once (its own refund path)
                [$kind, $amount] = match (true) {
                    $step >= 5 => ['goods', $rest],
                    $rest > 1 && $step < 2 && mt_rand(0, 3) === 0 => ['old', mt_rand(1, $rest - 1)],
                    $feeLeft > 0 && mt_rand(0, 1) === 1 => ['delivery_fee', mt_rand(1, $feeLeft)],
                    $goodsLeft > 0 => ['goods', mt_rand(1, $goodsLeft)],
                    default => ['delivery_fee', $feeLeft],
                };
                $old = $kind === 'old';
                if ($old) {
                    // Made before: booked as it was then, whatever it was for
                    $request = OrderRefundRequest::create(['order_id' => $order->id, 'store_id' => $order->store_id, 'amount' => Money::fromTiyin($amount)->toString(),
                        'status' => 'pending', 'reason' => 'Oldin', 'requested_by' => $this->asker->id]);
                    $request = app(RefundRequestService::class)->approve($request, $this->approver, null)['request'];
                } else {
                    $request = $this->refund($order, Money::fromTiyin($amount)->toString(), $kind);
                }
                $given[$old ? 'old' : $request->kind] += $amount;
                $onlyOld = $onlyOld && $old;
                $all = array_sum($given);
                $back += $order->fresh()->status === OrderStatus::REFUNDED ? $commission : Money::of($request->execution['ledger_reversal']['commission'])->toTiyin();

                // Store + commission + customer = what was paid; a store holding the money gave the refund out itself
                $keeps = $this->storeKeeps($order)->toTiyin() + ($held === 'STORE' ? $total - $all : 0);
                $this->assertSame($total, $keeps + ($commission - $back) + $all, "{$case}, step {$step}: {$kind} {$amount}");

                if ($all >= $total) {
                    $expected = $commission;
                } elseif ($fee === 0 || $feeInside || $commission === Money::fromTiyin($total)->percent(Money::fromTiyin($rate)->toString())->toTiyin()) {
                    $expected = $commission * $all / $total;
                } else {
                    $expected = min($commission, $commission * ($given['old'] / $total + ($total > $fee ? $given['goods'] / ($total - $fee) : 0)));
                }
                // Once rounded; the old parts were rounded row by row (two rows at most)
                $this->assertEqualsWithDelta($expected, $back, $onlyOld ? 1.01 : 0.501, "{$case}, step {$step}: {$kind} {$amount}");
            }

            $this->assertSame([$commission, $total], [$back, $all], $case);
            $this->assertSame(0, $this->storeKeeps($order)->toTiyin(), $case);
        }
        // The orders left no trace on either store's balances
        $this->assertSame(['0.00', '0.00'], [$this->store->fresh()->debt_balance, $this->store->fresh()->wallet_balance]);
        $this->assertSame('298000.00', Money::of($stores[1]->fresh()->debt_balance)->minus($stores[1]->fresh()->wallet_balance)->toString());
    }
}
