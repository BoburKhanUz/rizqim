<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthRateLimitTest extends TestCase
{
    use RefreshDatabase;

    protected User $customer;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.telegram.bot_token' => '123456:TEST-bot-token',
            'services.telegram.bot_username' => 'rizqim_test_bot',
        ]);

        $this->customer = User::create(['name' => 'Throttle User', 'telegram_id' => '9090909', 'role' => UserRole::CUSTOMER]);
    }

    private const LOGINS_PER_IP = 300;
    private const LOGINS_PER_ACCOUNT = 10;

    private function telegramLogin(array $server, ?int $telegramId = null)
    {
        $user = $telegramId === null ? '' : '&user=' . rawurlencode(json_encode(['id' => $telegramId, 'first_name' => 'X']));

        return $this->withServerVariables($server)->postJson('/api/v1/auth/telegram', [
            'initData' => 'auth_date=' . time() . $user . '&hash=invalid',
            'bot_username' => 'rizqim_test_bot',
        ]);
    }

    /**
     * Sends $allowed requests (any status) and asserts the next one is throttled with an Uzbek message.
     */
    private function assertThrottledAfter(int $allowed, callable $request): void
    {
        for ($i = 0; $i < $allowed; $i++) {
            $this->assertNotSame(429, $request()->status(), "Request #" . ($i + 1) . " was throttled too early");
        }

        $response = $request()->assertStatus(429)->assertJsonPath('success', false);
        $this->assertStringContainsString("Juda ko'p urinish", (string) $response->json('message'));
        $this->assertNotNull($response->headers->get('Retry-After'));
    }

    public function test_telegram_login_is_throttled_per_client_ip(): void
    {
        $clientA = ['REMOTE_ADDR' => '203.0.113.10'];

        $this->assertThrottledAfter(self::LOGINS_PER_IP, fn () => $this->telegramLogin($clientA));

        $this->telegramLogin(['REMOTE_ADDR' => '203.0.113.11'])->assertUnauthorized();
    }

    public function test_telegram_login_is_limited_per_account_without_blocking_others_on_a_shared_ip(): void
    {
        $sharedIp = ['REMOTE_ADDR' => '203.0.113.30'];

        $this->assertThrottledAfter(self::LOGINS_PER_ACCOUNT, fn () => $this->telegramLogin($sharedIp, 111111));

        // Other users behind the same address are unaffected, and the bucket cannot be filled from elsewhere
        $this->telegramLogin($sharedIp, 222222)->assertUnauthorized();
        $this->telegramLogin(['REMOTE_ADDR' => '203.0.113.31'], 111111)->assertUnauthorized();
    }

    public function test_clients_behind_the_mini_app_proxy_are_limited_individually(): void
    {
        $viaProxy = fn (string $clientIp) => ['REMOTE_ADDR' => '172.18.0.5', 'HTTP_X_FORWARDED_FOR' => $clientIp];

        $this->assertThrottledAfter(self::LOGINS_PER_IP, fn () => $this->telegramLogin($viaProxy('198.51.100.7')));

        $this->telegramLogin($viaProxy('198.51.100.8'))->assertUnauthorized();
    }

    public function test_untrusted_clients_cannot_dodge_the_limit_with_forwarded_headers(): void
    {
        $counter = 0;
        $spoofing = function () use (&$counter) {
            $counter++;

            return $this->telegramLogin(['REMOTE_ADDR' => '203.0.113.20', 'HTTP_X_FORWARDED_FOR' => "192.0.2.{$counter}"]);
        };

        $this->assertThrottledAfter(self::LOGINS_PER_IP, $spoofing);
    }

    private function refresh(string $token, string $ip)
    {
        return $this->withServerVariables(['REMOTE_ADDR' => $ip])->postJson('/api/v1/auth/refresh', ['refresh_token' => $token, 'device_uuid' => '9b2f7a4e-1d3c-4b5a-8e6f-0a1b2c3d4e5f']);
    }

    /** Phase 9: the phones of one mobile operator share an address; the session is what is limited */
    public function test_refresh_is_limited_per_token_without_blocking_others_on_a_shared_ip(): void
    {
        for ($phone = 0; $phone < 40; $phone++) {
            $this->refresh("rt_phone_{$phone}", '203.0.113.40')->assertUnauthorized();
        }

        $this->assertThrottledAfter(10, fn () => $this->refresh('rt_hammered', '203.0.113.40'));
        // ... from whatever address, and nobody else is held back by it
        $this->refresh('rt_hammered', '203.0.113.41')->assertStatus(429);
        $this->refresh('rt_phone_1', '203.0.113.40')->assertUnauthorized();
        // A token that is no string is counted by the address, and breaks nothing
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.40'])->postJson('/api/v1/auth/refresh', ['refresh_token' => ['x']])->assertStatus(422);
    }

    /** Signing out with the refresh token (no user yet) is the same case */
    public function test_signing_out_by_refresh_token_is_limited_per_token_on_a_shared_ip(): void
    {
        $logout = fn (string $token) => $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.42'])->postJson('/api/v1/auth/logout', ['refresh_token' => $token]);
        for ($phone = 0; $phone < 40; $phone++) {
            $logout("rt_phone_{$phone}")->assertOk();
        }

        $this->assertThrottledAfter(10, fn () => $logout('rt_hammered'));
        $logout('rt_phone_1')->assertOk();
    }

    private function checkCode(string $phone, string $ip, array $body = [])
    {
        return $this->withServerVariables(['REMOTE_ADDR' => $ip])->postJson('/api/v1/auth/phone/verify', $body + ['phone' => $phone, 'code' => '000000',
            'device' => ['type' => 'customer_mobile', 'uuid' => '9b2f7a4e-1d3c-4b5a-8e6f-0a1b2c3d4e5f']]);
    }

    public function test_the_customer_apps_code_check_is_limited_per_phone_and_60_an_address(): void
    {
        config(['customer_app.enabled' => true]);
        $phone = fn (int $n) => sprintf('+99890555%04d', $n);

        $this->assertThrottledAfter(10, fn () => $this->checkCode($phone(0), '203.0.113.43'));
        // One phone is ten a minute whatever address asks, and its neighbours behind the address go on
        $this->checkCode($phone(0), '203.0.113.44')->assertStatus(429);
        // (the ten above are counted by the address too, and so is the one that was refused)
        for ($n = 1; $n <= 49; $n++) {
            $this->checkCode($phone($n), '203.0.113.43')->assertStatus(422);
        }
        $this->checkCode($phone(50), '203.0.113.43')->assertStatus(429);
        $this->checkCode($phone(50), '203.0.113.45')->assertStatus(422);
    }

    /** A store's couriers and managers share its Wi-Fi: the same rule, whether or not the customer app is switched on */
    public function test_the_staffs_code_check_is_limited_per_phone_and_60_an_address(): void
    {
        config(['customer_app.enabled' => false]);
        $phone = fn (int $n) => sprintf('+99890556%04d', $n);
        $check = fn (string $phone, string $ip, string $type = 'courier') => $this->checkCode($phone, $ip, [
            'account' => 'staff', 'device' => ['type' => $type, 'uuid' => '9b2f7a4e-1d3c-4b5a-8e6f-0a1b2c3d4e5f']]);

        $this->assertThrottledAfter(10, fn () => $check($phone(0), '203.0.113.48'));
        $check($phone(0), '203.0.113.49', 'partner_mobile')->assertStatus(429)->assertHeader('Retry-After');
        for ($n = 1; $n <= 49; $n++) {
            $check($phone($n), '203.0.113.48', $n % 2 ? 'courier' : 'partner_mobile')->assertStatus(422);
        }
        $check($phone(50), '203.0.113.48')->assertStatus(429);
        $check($phone(50), '203.0.113.50')->assertStatus(422);
    }

    /** Several staff accounts on one phone: the choice is limited by its token */
    public function test_the_choice_of_a_staff_account_is_limited_per_token_and_60_an_address(): void
    {
        $choose = fn (string $token, string $ip) => $this->withServerVariables(['REMOTE_ADDR' => $ip])->postJson('/api/v1/auth/phone/select-account', [
            'selection_token' => $token, 'user_id' => 1, 'device' => ['type' => 'courier', 'uuid' => '9b2f7a4e-1d3c-4b5a-8e6f-0a1b2c3d4e5f']]);

        $this->assertThrottledAfter(10, fn () => $choose('ticket-0', '203.0.113.51'));
        $choose('ticket-0', '203.0.113.52')->assertStatus(429);
        for ($n = 1; $n <= 49; $n++) {
            $choose("ticket-{$n}", '203.0.113.51')->assertStatus(422);
        }
        $choose('ticket-50', '203.0.113.51')->assertStatus(429);
    }

    public function test_the_choice_between_accounts_is_limited_per_token_in_the_app(): void
    {
        config(['customer_app.enabled' => true]);
        $choose = fn (string $token) => $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.46'])->postJson('/api/v1/auth/phone/select-account', ['selection_token' => $token, 'ref' => 'x']);
        for ($phone = 0; $phone < 20; $phone++) {
            $choose("sel_{$phone}")->assertStatus(422);
        }
        $this->assertThrottledAfter(10, fn () => $choose('sel_hammered'));
    }

    public function test_order_creation_is_throttled_per_user(): void
    {
        $this->assertThrottledAfter(10, fn () => $this->actingAs($this->customer, 'sanctum')->postJson('/api/v1/orders', []));
    }

    public function test_promo_validation_is_throttled_per_user(): void
    {
        $this->assertThrottledAfter(20, fn () => $this->actingAs($this->customer, 'sanctum')->postJson('/api/v1/promo/validate', []));
    }

    public function test_store_rating_is_throttled_per_user(): void
    {
        $store = Store::create(['name' => 'Rated Store', 'slug' => 'rated-store', 'commission_rate' => 10, 'status' => 'active']);

        $this->assertThrottledAfter(10, fn () => $this->actingAs($this->customer, 'sanctum')->postJson("/api/v1/stores/{$store->id}/rate", []));
    }

    public function test_complaints_are_throttled_per_user(): void
    {
        $this->assertThrottledAfter(5, fn () => $this->actingAs($this->customer, 'sanctum')->postJson('/api/v1/complaints', []));
    }

    public function test_limits_are_per_user(): void
    {
        $this->assertThrottledAfter(10, fn () => $this->actingAs($this->customer, 'sanctum')->postJson('/api/v1/orders', []));

        $other = User::create(['name' => 'Other Throttle User', 'telegram_id' => '9090910', 'role' => UserRole::CUSTOMER]);
        $this->assertNotSame(429, $this->actingAs($other, 'sanctum')->postJson('/api/v1/orders', [])->status());
    }

    public function test_payment_and_telegram_webhooks_are_not_throttled(): void
    {
        config(['services.telegram.webhook_secret' => 'webhook-secret']);

        for ($i = 0; $i < 70; $i++) {
            $this->assertNotSame(429, $this->postJson('/api/v1/payments/click/webhook', [])->status());
            $this->assertNotSame(429, $this->postJson('/api/v1/payments/payme/webhook', [])->status());
            $this->postJson('/api/v1/telegram/webhook', ['update_id' => $i], ['X-Telegram-Bot-Api-Secret-Token' => 'webhook-secret'])
                ->assertOk();
        }
    }
}
