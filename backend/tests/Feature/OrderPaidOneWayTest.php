<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\PlatformRole;
use App\Jobs\RefundPaylovPayment;
use App\Models\Order;
use App\Models\OrderBill;
use App\Models\Payment;
use App\Models\User;
use App\Services\Admin\Today\Attention\RefundsOwedSource;
use App\Services\Order\OrderStatusService;
use App\Services\Payment\StoreOwnRefund;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Paylov\PaylovFixtures;
use Tests\Feature\PosSync\PosSyncFixtures;
use Tests\TestCase;

/**
 * Why a cancellation gives a keshbek order back its keshbek and looks no further (RefundPlan): an order is paid one way
 * only. Every route that writes a payment is tried here on a keshbek order, correctly signed, and none adds money to
 * it; and no route puts keshbek on an order of another method. A new way to pay that breaks this has to teach
 * RefundPlan about it first. Should other paid money be there all the same (a row written by hand), the refund does
 * not pass it over in silence.
 */
class OrderPaidOneWayTest extends TestCase
{
    use AdminFixtures;
    use PaylovFixtures;
    use PosSyncFixtures;
    use RefreshDatabase;

    private string $clickKey;

    private string $paymeKey;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpPosSync();
        $this->setUpPaylov();
        $this->store->forceFill(['payment_settings' => array_fill_keys(['click', 'payme', 'paylov'], ['enabled' => true])])->save();
        $this->clickKey = 'platform-' . Str::random(24);
        $this->paymeKey = 'platform-' . Str::random(24);
        config([
            'services.click.secret_key' => $this->clickKey, 'services.click.service_id' => 'click-service', 'services.click.merchant_id' => 'click-merchant',
            'services.payme.secret_key' => $this->paymeKey, 'services.payme.merchant_id' => 'payme-merchant',
        ]);
    }

    public function test_no_route_adds_a_second_payment_to_a_keshbek_order(): void
    {
        $customer = $this->makeCustomer(200000);
        $order = $this->order($customer, 'keshbek');
        $total = (string) $order->total_price;
        $payment = Payment::where('order_id', $order->id)->sole();
        $this->assertSame(['keshbek', PaymentStatus::PAID, $total], [$payment->provider, $payment->status, (string) $payment->amount]);
        $left = bcsub('200000', $total, 2);
        $this->assertSame($left, (string) $customer->fresh()->balance);

        // The customer pays again online: no link, and a payment signed with the platform's own key is refused
        $this->as($customer)->postJson("/api/v1/orders/{$order->uuid}/payment-link")->assertStatus(422)->assertJsonPath('code', 'not_online_payment');
        $this->flushHeaders();
        $this->click($order, 0)->assertOk()->assertJsonPath('error', -5);
        $this->click($order, 1)->assertOk()->assertJsonPath('error', -5);
        $account = ['account' => ['order_id' => $order->uuid], 'amount' => (int) bcmul($total, '100')];
        $this->payme('CheckPerformTransaction', $account)->assertJsonPath('error.code', -31050);
        $this->payme('CreateTransaction', $account + ['id' => 'late-1', 'time' => now()->getTimestampMs()])->assertJsonPath('error.code', -31050);
        $this->payme('PerformTransaction', ['id' => 'late-1'])->assertJsonPath('error.code', -31003);
        $this->check($order)->assertOk()->assertJsonPath('result.statusText', 'Order not found');
        $this->perform($order, (string) Str::uuid())->assertOk()->assertJsonPath('result.statusText', 'Order not found');

        // The till: no bill, no dish added, no payment taken offline, before the store accepted it and after
        foreach ([OrderStatus::NEW, OrderStatus::ACCEPTED] as $status) {
            if ($status !== OrderStatus::NEW) {
                $this->setStatus($order, $this->owner, $status->value)->assertOk();
            }
            $this->tillAs('POST', "/pos/orders/{$order->uuid}/bills", ['version' => (int) $order->fresh()->version, 'mode' => 'single'])
                ->assertStatus(409)->assertJsonPath('data.reason', 'not_pos_order');
            $this->tillAs('POST', "/pos/orders/{$order->uuid}/rounds", ['version' => (int) $order->fresh()->version, 'items' => [['variant_id' => $this->tea->uuid, 'quantity' => '1']]])
                ->assertStatus(422)->assertJsonPath('data.reason', 'not_pos_order');
            $bill = (string) Str::uuid();
            $results = $this->sync([
                $this->op('order.round', ['order' => $order->uuid, 'items' => [$this->line($this->tea, '1')]]),
                $this->op('bill.create', ['order' => $order->uuid, 'bill' => $bill, 'expected_total' => '5000']),
                $this->op('bill.pay', ['order' => $order->uuid, 'bill' => $bill, 'shift_uuid' => $this->shift->uuid, 'tenders' => [['tender' => 'cash', 'amount' => '5000', 'tendered_amount' => '5000']]]),
            ])->assertOk()->json('data.results');
            $this->assertSame(['order_not_found', 'order_not_found', 'order_not_found'], array_column($results, 'reason'));
        }

        // Still the one payment, the same total and method; the cancellation gives all of it back
        $this->assertSame($payment->id, Payment::where('order_id', $order->id)->sole()->id);
        $this->assertSame(0, OrderBill::where('order_id', $order->id)->count());
        $this->assertSame([$total, 'keshbek'], [(string) $order->refresh()->total_price, $order->payment_method]);
        $this->setStatus($order, $this->owner, 'canceled')->assertOk();
        $this->assertSame('200000.00', (string) $customer->fresh()->balance);
        $this->assertSame(PaymentStatus::REFUNDED, $payment->fresh()->status);
    }

    #[DataProvider('otherMethods')]
    public function test_no_route_puts_keshbek_on_an_order_of_another_method(string $method): void
    {
        $customer = $this->makeCustomer(200000);

        $order = $this->order($customer, $method);

        // Checkout: the whole total on one payment of the method chosen, the balance not touched (no part of it by keshbek)
        $payment = Payment::where('order_id', $order->id)->sole();
        $this->assertSame([$method, (string) $order->total_price], [$payment->provider, (string) $payment->amount]);
        $this->assertSame('200000.00', (string) $customer->fresh()->balance);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function otherMethods(): array
    {
        return ['cash' => ['cash'], 'click' => ['click'], 'payme' => ['payme'], 'paylov' => ['paylov']];
    }

    public function test_the_till_takes_no_keshbek(): void
    {
        $sale = $this->walkInSale();
        $this->sync([$sale['ops'][0], $sale['ops'][1]])->assertOk()->assertJsonPath('data.results.1.status', 'applied');
        $bill = OrderBill::query()->sole();

        $this->tillAs('POST', "/pos/bills/{$bill->uuid}/payments", ['tenders' => [['tender' => 'keshbek', 'amount' => '41000']]])
            ->assertStatus(422)->assertJsonValidationErrors('tenders.0.tender');
        $pay = $this->op('bill.pay', ['order' => $sale['order'], 'bill' => $sale['bill'], 'shift_uuid' => $this->shift->uuid, 'tenders' => [['tender' => 'keshbek', 'amount' => '41000']]]);
        $this->sync([$pay])->assertOk()->assertJsonPath('data.results.0.status', 'rejected');

        $this->assertSame(0, Payment::count());
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function endings(): array
    {
        return ['cancelled' => ['canceled'], 'rejected' => ['rejected'], 'refunded after the delivery' => ['refunded']];
    }

    #[DataProvider('endings')]
    public function test_other_paid_money_on_a_keshbek_order_is_not_passed_over_in_silence(string $ending): void
    {
        Bus::fake([RefundPaylovPayment::class]);
        $customer = $this->makeCustomer(200000);
        [$plain, $mixed] = [$this->order($customer, 'keshbek'), $this->order($customer, 'keshbek')];
        $card = Payment::create([
            'order_id' => $mixed->id, 'store_id' => $mixed->store_id, 'merchant_scope' => Payment::merchantScopeOf($mixed),
            'provider' => 'click', 'provider_transaction_id' => (string) Str::uuid(), 'amount' => '25000', 'status' => PaymentStatus::PAID, 'payload' => [],
        ]);
        Log::spy();

        foreach ([$plain, $mixed] as $order) {
            if ($ending === 'refunded') {
                foreach (['accepted', 'preparing', 'ready', 'delivered'] as $status) {
                    $this->setStatus($order, $this->owner, $status)->assertOk();
                }
                app(\App\Services\Order\OrderStatusService::class)->refund($order->refresh(), null, 'Tizim');
            } else {
                $this->setStatus($order, $this->owner, $ending)->assertOk();
            }
            $this->assertSame($ending, $order->refresh()->status->value);
        }

        // The keshbek of both went back; the card's money is where it was, and somebody is told: in the log, once, and in
        // the admin panel's list of money owed until it is given back
        $this->assertSame('200000.00', (string) $customer->fresh()->balance);
        $this->assertSame(PaymentStatus::PAID, $card->fresh()->status);
        $owed = fn (): array => app(RefundsOwedSource::class)->collect(5);
        $this->assertSame(1, $owed()['count']);
        [$line] = $owed()['items'];
        $this->assertSame(['critical', '/orders/' . $mixed->uuid], [$line->severity, $line->href]);
        $this->assertStringStartsWith("25 000 so'm · Click · ", (string) $line->subtitle);
        Log::shouldHaveReceived('critical')->once()->withArgs(fn (string $message, array $context) => str_contains($message, $mixed->uuid)
            && $context === ['order_id' => $mixed->id, 'payment_ids' => [$card->id], 'amount' => '25000.00']);

        // What the log line asks for works: the admin panel still offers exactly the rest
        $operator = $this->confirmedSession($this->makeMember(PlatformRole::OPERATOR));
        $this->adminJson('POST', "/orders/{$mixed->uuid}/refund-requests", $operator, ['amount' => '25000.01', 'reason' => 'Karta puli'])
            ->assertStatus(422)->assertJsonPath('data.refundable', '25000.00');
        $request = $this->adminJson('POST', "/orders/{$mixed->uuid}/refund-requests", $operator, ['amount' => '25000', 'reason' => 'Karta puli'])->assertCreated()->json('data');
        $finance = $this->confirmedSession($this->makeMember(PlatformRole::FINANCE));
        $this->adminJson('POST', "/refund-requests/{$request['id']}/approve", $finance, ['reason' => 'Tasdiqlandi'])
            ->assertOk()->assertJsonPath('data.execution.manual_amount', '25000.00')->assertJsonPath('data.execution.automatic_amount', '0.00');
        $this->assertSame('200000.00', (string) $customer->fresh()->balance);

        // Approved is not returned yet; marked as given back, it leaves the list
        $this->assertSame(1, $owed()['count']);
        $this->adminJson('POST', "/orders/{$mixed->uuid}/store-own-refund/returned", $finance, ['reason' => 'Kabinetda qaytarildi'])->assertOk();
        $this->assertSame(['count' => 0, 'items' => []], $owed());
    }

    /** A part of the stranded card money was given back and marked before the order was refunded: the rest is owed */
    public function test_the_rest_is_owed_after_a_part_was_returned(): void
    {
        Bus::fake([RefundPaylovPayment::class]);
        $customer = $this->makeCustomer(200000);
        $order = $this->order($customer, 'keshbek');
        $total = (string) $order->total_price;
        $card = Payment::create([
            'order_id' => $order->id, 'store_id' => $order->store_id, 'merchant_scope' => Payment::merchantScopeOf($order),
            'provider' => 'click', 'provider_transaction_id' => (string) Str::uuid(), 'amount' => '25000', 'status' => PaymentStatus::PAID, 'payload' => [],
        ]);
        foreach (['accepted', 'preparing', 'ready', 'delivered'] as $status) {
            $this->setStatus($order, $this->owner, $status)->assertOk();
        }
        $operator = $this->confirmedSession($this->makeMember(PlatformRole::OPERATOR));
        $finance = $this->confirmedSession($this->makeMember(PlatformRole::FINANCE));
        $sum = bcadd($total, '10000', 0);
        $request = $this->adminJson('POST', "/orders/{$order->uuid}/refund-requests", $operator, ['amount' => $sum, 'reason' => 'Karta puli'])->json();
        $this->adminJson('POST', "/refund-requests/{$request['data']['id']}/approve", $finance, ['reason' => 'Tasdiqlandi'])->assertOk();
        $this->adminJson('POST', "/orders/{$order->uuid}/store-own-refund/returned", $finance, ['reason' => 'Kabinetda qaytarildi'])->assertOk();
        app(OrderStatusService::class)->refund($order->refresh(), null, 'Tizim');
        $this->assertSame('15000.00', StoreOwnRefund::leftByHand($card->fresh())->toString());
        $this->assertSame(1, app(RefundsOwedSource::class)->collect(5)['count'], 'the rest is owed, but no list says so');
    }

    private function as(User $user): static
    {
        $this->app['auth']->forgetGuards();
        $this->flushHeaders();

        return $this->actingAs($user, 'sanctum');
    }

    private function order(User $customer, string $method): Order
    {
        $response = $this->as($customer)->postJson('/api/v1/orders', [
            'store_id' => $this->store->id, 'type' => 'pickup', 'branch_id' => $this->branch->id, 'payment_method' => $method,
            'items' => [['variant_id' => $this->shashlik->uuid, 'quantity' => 1]],
        ]);
        $this->assertSame(201, $response->status(), (string) $response->getContent());
        $uuid = $response->json('data.order_uuid');

        return Order::where('uuid', $uuid)->firstOrFail();
    }

    private function click(Order $order, int $action): TestResponse
    {
        $amount = (string) $order->total_price;
        $prepareId = $action === 1 ? (string) $order->id : '';

        return $this->postJson('/api/v1/payments/click/webhook', [
            'click_trans_id' => '4242', 'service_id' => 'click-service', 'click_paydoc_id' => '1', 'merchant_trans_id' => $order->uuid,
            'amount' => $amount, 'action' => $action, 'error' => 0, 'sign_time' => '2026-10-22 18:00:00',
            'sign_string' => md5('4242click-service' . $this->clickKey . $order->uuid . $prepareId . $amount . $action . '2026-10-22 18:00:00'),
        ] + ($action === 1 ? ['merchant_prepare_id' => $order->id] : []));
    }

    /**
     * @param  array<string, mixed>  $params
     */
    private function payme(string $method, array $params): TestResponse
    {
        return $this->postJson('/api/v1/payments/payme/webhook', ['jsonrpc' => '2.0', 'id' => 3, 'method' => $method, 'params' => $params], [
            'Authorization' => 'Basic ' . base64_encode('Paycom:' . $this->paymeKey),
        ]);
    }
}
