<?php

namespace Tests\Feature\CustomerApp;

use App\Domain\Account\Deletion\AccountDeletion;
use App\Domain\Account\Deletion\AccountDeletionRequest;
use App\Domain\Account\Deletion\AccountEraser;
use App\Enums\CancelReason;
use App\Enums\OrderChannel;
use App\Enums\OrderStatus;
use App\Models\Brand;
use App\Models\BrandChannel;
use App\Models\ChannelPrice;
use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Auth\CustomerApp\CustomerAppFlow;
use Tests\Feature\OrderLifecycleFixtures;
use Tests\TestCase;

/**
 * Phase 9, C0-S2 (plan 6.1, "POST /orders"): an order from the customer app. What the app must send, the refusals that
 * are only its own, the Mini App's menu, and where the payment page sends the customer back; and next to each of them
 * the Mini App's order of today, which none of it touches.
 */
class AppOrderTest extends TestCase
{
    use AppCheckout;
    use CustomerAppFlow;
    use OrderLifecycleFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpLifecycleStore();
        $this->setUpCustomerApp();
    }

    private static function key(): string
    {
        return (string) Str::uuid();
    }

    // The Mini App of today

    public function test_a_mini_app_order_without_the_new_fields_is_answered_as_before(): void
    {
        config(['app.url' => 'https://api.example.test']);
        $token = $this->miniAppToken($this->customer);
        $body = $this->cart();
        unset($body['expected_total']);

        foreach (['cash' => false, 'click' => true] as $method => $online) {
            // No key, a key that is no UUID: both as ever
            foreach ([[], ['Idempotency-Key' => "cart-{$method}"]] as $headers) {
                $response = $this->with($token, 'POST', '/orders', ['payment_method' => $method] + $body, $headers)->assertCreated();
                $order = Order::orderByDesc('id')->firstOrFail();
                $link = $online ? 'https://my.click.uz/services/pay?service_id=' . config('services.click.service_id') . '&merchant_id=' . config('services.click.merchant_id')
                    . "&amount=50000.00&transaction_param={$order->uuid}&return_url=" . urlencode(url('/')) : null;
                $this->assertSame(json_encode([
                    'success' => true,
                    'message' => 'Order created successfully.',
                    'data' => [
                        'order_uuid' => $order->uuid, 'order_number' => $order->short_code, 'status' => 'new', 'payment_url' => $link,
                        'payment_expires_at' => $online ? $order->created_at->copy()->addMinutes((int) config('orders.unpaid_online_ttl_minutes'))->toIso8601String() : null,
                    ],
                ]), $response->getContent());
                $this->assertSame(OrderChannel::TELEGRAM, $order->channel);
            }
        }
        $this->assertSame(4, Order::count());
    }

    public function test_the_mini_app_pays_with_keshbek_on_any_device_at_once(): void
    {
        $this->customer->forceFill(['balance' => '200000.00'])->save();
        $this->place($this->miniAppToken($this->customer), null, ['payment_method' => 'keshbek'])->assertCreated();
    }

    // What the app must send

    public function test_an_app_order_needs_a_uuid_key_and_the_total_the_customer_saw(): void
    {
        $token = $this->appToken($this->customer);

        foreach ([null, 'cart-1', '0190a3b0-0000-7000-8000', str_repeat('a', 36)] as $key) {
            $this->place($token, $key)->assertStatus(400)->assertExactJson(CustomerContractTest::fixture('order.400.idempotency_key_required.json'));
        }

        foreach ([['expected_total' => null], ['expected_total' => ''], ['expected_total' => 'x']] as $body) {
            $this->place($token, self::key(), $body)->assertStatus(422)->assertJsonValidationErrors('expected_total');
        }
        $this->place($token, self::key(), ['expected_total' => '49999.00'])->assertStatus(422)
            ->assertJsonPath('data.reason', 'total_changed')->assertJsonPath('data.total', '50000.00');
        $this->assertSame(0, Order::count());
        $this->assertSame(0, DB::table('idempotency_keys')->count(), 'a refusal leaves its key free');

        $this->place($token, $key = self::key())->assertCreated();
        $this->place($token, $key)->assertCreated()->assertHeader('Idempotent-Replayed', 'true');
        $this->assertSame([1, OrderChannel::MOBILE], [Order::count(), Order::sole()->channel]);

        // The preview asks for neither
        $this->with($token, 'POST', '/orders/preview', $this->cart())->assertOk()->assertJsonPath('data.total', '50000.00');
    }

    public function test_the_key_of_an_order_is_stored_with_the_order(): void
    {
        $this->place($this->appToken($this->customer), $key = self::key())->assertCreated();

        $this->assertSame(Order::sole()->id, \App\Models\IdempotencyKey::where('key', $key)->sole()->resource_id);
    }

    // Where the payment page sends the customer back

    public function test_after_payment_the_customer_returns_to_the_host_the_order_came_from(): void
    {
        config(['services.telegram.webapp_url' => 'https://app.example.test', 'services.links.url' => 'https://links.rizqim.uz']);
        $app = $this->appToken($this->customer);
        $mini = $this->miniAppToken($this->customer);
        $returnTo = function (string $url): string {
            parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

            return $query['return_url'];
        };

        $fromApp = $this->place($app, self::key(), ['payment_method' => 'click'])->assertCreated()->json('data');
        $fromMini = $this->place($mini, self::key(), ['payment_method' => 'click'])->assertCreated()->json('data');
        $this->assertSame("https://links.rizqim.uz/p/{$fromApp['order_uuid']}", $returnTo($fromApp['payment_url']));
        $this->assertSame('https://app.example.test', $returnTo($fromMini['payment_url']));

        // The link given again is the order's too, whichever host asks for it
        foreach ([$app, $mini] as $token) {
            $this->assertSame($fromApp['payment_url'], $this->with($token, 'POST', "/orders/{$fromApp['order_uuid']}/payment-link")->assertOk()->json('data.payment_url'));
            $this->assertSame($fromMini['payment_url'], $this->with($token, 'POST', "/orders/{$fromMini['order_uuid']}/payment-link")->assertOk()->json('data.payment_url'));
        }
    }

    // The menu: the Mini App's

    public function test_the_app_sees_and_pays_the_mini_apps_prices_in_menu_preview_and_order(): void
    {
        $hidden = $this->makeVariantOf('Katta', '60000');
        $row = fn (string $channel, array $data) => ChannelPrice::create(['store_id' => $this->store->id, 'product_id' => $this->product->id, 'channel' => $channel] + $data);
        $row('telegram', ['product_variant_id' => $this->variant->id, 'price' => '47000']);
        $row('telegram', ['product_variant_id' => $hidden->id, 'is_hidden' => true]);
        // Rows of the `mobile` channel's own are not read
        $row('mobile', ['product_variant_id' => $this->variant->id, 'price' => '39000']);
        $app = $this->appToken($this->customer);

        foreach (['', '&channel=telegram', '&channel=mobile'] as $query) {
            $product = collect($this->with($app, 'GET', "/catalog?store_id={$this->store->uuid}{$query}")->assertOk()->json('data.products'))->firstWhere('id', $this->product->id);
            $this->assertSame([['Regular', '47000.00']], array_map(fn (array $variant) => [$variant['name'], $variant['price']], $product['variants']), $query);
        }
        $this->with($app, 'POST', '/orders/preview', $this->cart())->assertOk()->assertJsonPath('data.total', '47000.00');
        $this->place($app, self::key(), ['expected_total' => '47000.00'])->assertCreated();
        $this->assertSame('47000.00', Order::sole()->getRawOriginal('total_price'));

        $cart = ['items' => [['variant_id' => $hidden->uuid, 'quantity' => 1]], 'expected_total' => '60000.00'];
        $refused = $this->place($app, self::key(), $cart)->assertStatus(422)->json('errors.items.0');
        $this->assertStringContainsString('bu kanal orqali sotilmaydi', $refused);
        $this->with($app, 'POST', '/orders/preview', $this->cart($cart))->assertStatus(422)->assertJsonPath('errors.items.0', $refused);
        $this->assertSame($refused, $this->place($this->miniAppToken($this->customer), null, $cart)->assertStatus(422)->json('errors.items.0'));
    }

    public function test_a_brand_is_sold_in_the_app_as_in_the_mini_app(): void
    {
        $brand = Brand::create(['store_id' => $this->store->id, 'name' => 'Pide', 'short_code' => 'PD', 'color' => '#aa0000', 'is_active' => true]);
        $this->product->forceFill(['brand_id' => $brand->id])->save();
        $telegram = BrandChannel::create(['store_id' => $this->store->id, 'brand_id' => $brand->id, 'channel' => 'telegram', 'is_hidden' => false, 'price_percent' => '10']);
        BrandChannel::create(['store_id' => $this->store->id, 'brand_id' => $brand->id, 'channel' => 'mobile', 'is_hidden' => true]);
        $app = $this->appToken($this->customer);

        $menu = $this->with($app, 'GET', "/catalog?store_id={$this->store->uuid}&channel=mobile")->assertOk()->json('data');
        $this->assertSame(['Pide'], array_column($menu['brands'], 'name'));
        $this->assertSame('55000.00', collect($menu['products'])->firstWhere('id', $this->product->id)['variants'][0]['price']);
        $this->place($app, self::key(), ['expected_total' => '55000.00'])->assertCreated();

        $telegram->update(['is_hidden' => true]);
        $menu = $this->with($app, 'GET', "/catalog?store_id={$this->store->uuid}&channel=mobile")->assertOk()->json('data');
        $this->assertSame([], $menu['brands'] ?? []);
        $this->assertNull(collect($menu['products'])->firstWhere('id', $this->product->id));
        $this->place($app, self::key(), ['expected_total' => '55000.00'])->assertStatus(422);
    }

    // Keshbek on a new device

    public function test_keshbek_waits_24_hours_on_a_new_device(): void
    {
        $this->customer->forceFill(['balance' => '200000.00'])->save();
        $token = $this->appToken($this->customer, now());
        $keshbek = ['payment_method' => 'keshbek'];

        $this->travel(24 * 60 - 1)->minutes();
        $this->place($token, $key = self::key(), $keshbek)->assertStatus(400)
            ->assertExactJson(CustomerContractTest::fixture('order.400.new_device_hold.json'));
        $this->assertSame([0, '200000.00'], [Order::count(), (string) DB::table('users')->where('id', $this->customer->id)->value('balance')]);
        // Any other way to pay is open, with the same key
        $this->place($token, $key)->assertCreated();

        $this->travel(2)->minutes();
        $this->place($token, self::key(), $keshbek)->assertCreated();
        $this->assertSame('150000.00', (string) DB::table('users')->where('id', $this->customer->id)->value('balance'));
    }

    public function test_the_hold_is_counted_from_this_sign_in_not_from_an_older_one_that_was_ended(): void
    {
        $user = $this->customer();
        $user->forceFill(['balance' => '200000.00'])->save();
        $pay = fn (string $token) => $this->place($token, self::key(), ['payment_method' => 'keshbek']);

        $first = $this->signInAsMine();
        $pay($first['token'])->assertStatus(400)->assertJsonPath('data.reason', 'new_device_hold');
        $this->travel(25)->hours();
        // The session goes on (the access token was renewed): the same install, known for 25 hours
        $renewed = $this->anonymous('/auth/refresh', ['refresh_token' => $first['refresh_token'], 'device_uuid' => $first['device']['uuid']])->assertOk()->json('data');
        $pay($renewed['token'])->assertCreated();

        // Signed out and in again on the same phone: it is a new device once more
        $this->as($renewed['token'], 'POST', '/auth/logout')->assertOk();
        $again = $this->signInAsMine();
        $pay($again['token'])->assertStatus(400)->assertJsonPath('data.reason', 'new_device_hold');
    }

    public function test_an_install_the_account_does_not_know_is_held(): void
    {
        $this->customer->forceFill(['balance' => '200000.00'])->save();
        $token = $this->appToken($this->customer);
        \App\Domain\CustomerApp\Identity\DeviceAccountLink::query()->update(['revoked_at' => now()]);

        $this->place($token, self::key(), ['payment_method' => 'keshbek'])->assertStatus(400)->assertJsonPath('data.reason', 'new_device_hold');
    }

    // Bans and the review account

    public function test_the_cash_ban_follows_the_phone_into_the_app(): void
    {
        config([
            'account_deletion.marker_key' => str_repeat('marker-key-of-a-test-', 2),
            'account_deletion.enabled' => true,
            'orders.cash_pickup_ban' => ['window_days' => 30, 'threshold' => 1],
        ]);
        $old = $this->customer();
        $this->makeOrder(OrderStatus::CANCELED, ['user_id' => $old->id, 'order_type' => 'pickup', 'payment_method' => 'cash', 'cancel_reason' => CancelReason::NO_SHOW->value]);
        $request = app(AccountDeletion::class)->request($old, null, true, null, AccountDeletionRequest::VIA_ADMIN);
        $this->travelTo($request->refresh()->execute_after->copy()->addMinute());
        $this->assertSame(AccountEraser::ERASED, app(AccountEraser::class)->erase($request));

        // A new, empty account of the same phone, in the app
        $new = $this->verify()->assertOk()->assertJsonPath('data.is_new_user', true)->json('data');
        $this->assertNotSame($old->id, $new['user']['id']);

        $before = Order::count();
        $refused = $this->place($new['token'], self::key())->assertStatus(400)->json('message');
        $this->assertStringContainsString('naqd pulda buyurtma berish taqiqlangan', $refused);
        $this->assertSame($before, Order::count());
        $this->place($new['token'], self::key(), ['payment_method' => 'click'])->assertCreated();
    }

    /**
     * @return array<string, array{string}>
     */
    public static function hosts(): array
    {
        return ['the app' => ['appToken'], 'the Mini App' => ['miniAppToken']];
    }

    #[DataProvider('hosts')]
    public function test_the_review_account_sees_the_total_and_orders_nothing(string $host): void
    {
        $this->customer->forceFill(['is_app_review' => true, 'balance' => '200000.00'])->save();
        $token = $this->{$host}($this->customer);

        $this->with($token, 'POST', '/orders/preview', $this->cart())->assertOk()->assertJsonPath('data.total', '50000.00');
        foreach (['cash', 'click', 'keshbek'] as $method) {
            $this->place($token, $key = self::key(), ['payment_method' => $method])->assertStatus(409)
                ->assertExactJson(CustomerContractTest::fixture('order.409.review_account.json'));
            $this->attempt($token, $key)->assertNotFound();
        }

        $this->assertSame([0, 10], [Order::count(), $this->variant->fresh()->stock]);
        $this->assertSame([0, 0], [DB::table('payments')->count(), DB::table('idempotency_keys')->whereNotNull('resource_id')->count()]);
        // Nor from a store that is closed: always the same answer
        $this->store->update(['is_active' => false]);
        $this->place($token, self::key())->assertStatus(409)->assertJsonPath('data.reason', 'review_account');
    }

    private function makeVariantOf(string $name, string $price): \App\Models\ProductVariant
    {
        return $this->product->variants()->create(['name' => $name, 'price' => $price, 'stock' => 10, 'is_active' => true, 'sku' => 'SKU-' . uniqid()]);
    }
}
