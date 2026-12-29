<?php

namespace Tests\Feature\SecurityAudit;

use App\Enums\UserRole;
use App\Models\Store;
use App\Models\User;
use App\Services\Sms\SmsServiceInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Audit S3: the platform-wide SMS budget is spent only by codes really handed to the gateway (not by junk requests
 * the validation refuses), an IPv6 caller is limited by its /64, and the sign-in route sends no SMS to a phone that
 * holds no account while answering exactly as if it did.
 */
class OtpBudgetAndSmsAbuseTest extends TestCase
{
    use RefreshDatabase;

    /** @var list<string> phones an SMS went out to */
    private array $smsTo = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->mock(SmsServiceInterface::class)->shouldReceive('send')->andReturnUsing(function (string $phone) {
            $this->smsTo[] = $phone;

            return true;
        });
    }

    private function staffWithLoginPhone(string $phone): User
    {
        $store = Store::firstOrCreate(['slug' => 'otp-store'], ['name' => 'OTP store', 'commission_rate' => 10, 'status' => 'active', 'is_active' => true]);
        $user = User::create(['name' => 'Kassir', 'store_id' => $store->id, 'role' => UserRole::CASHIER]);
        $user->forceFill(['phone' => $phone, 'phone_verified_at' => now(), 'phone_verified_via' => User::PHONE_VIA_VOUCHED])->save();

        return $user;
    }

    private function loginSendCode(string $ip, mixed $phone)
    {
        $this->app['auth']->forgetGuards();

        return $this->withServerVariables(['REMOTE_ADDR' => $ip])->postJson('/api/v1/auth/phone/send-code', ['phone' => $phone]);
    }

    public function test_requests_that_send_no_sms_never_spend_the_platform_wide_budget(): void
    {
        config(['auth.phone_verification.global_per_day' => 3, 'auth.phone_verification.global_per_minute' => 100]);
        $this->staffWithLoginPhone('+998901234567');

        // Anonymous callers from different addresses: bodies that are not phones (422), and phones nobody holds (no SMS)
        foreach (['203.0.113.1', '203.0.113.2', '203.0.113.3', '203.0.113.4'] as $i => $ip) {
            $this->loginSendCode($ip, 'junk' . $i)->assertStatus(422);
        }
        foreach (['203.0.113.5', '203.0.113.6', '203.0.113.7', '203.0.113.8'] as $i => $ip) {
            $this->loginSendCode($ip, '+99890000000' . $i)->assertOk();
        }
        $this->assertSame([], $this->smsTo);

        // A real staff member still gets a code
        $this->loginSendCode('198.51.100.7', '+998901234567')->assertOk();
        $this->assertSame(['+998901234567'], $this->smsTo);
    }

    public function test_the_platform_wide_budget_counts_the_codes_handed_to_the_gateway(): void
    {
        config(['auth.phone_verification.global_per_day' => 2, 'auth.phone_verification.global_per_minute' => 100]);
        foreach (['+998901110001', '+998901110002', '+998901110003'] as $phone) {
            $this->staffWithLoginPhone($phone);
        }

        $this->loginSendCode('10.1.0.1', '+998901110001')->assertOk();
        $this->loginSendCode('10.1.0.2', '+998901110002')->assertOk();
        $refused = $this->loginSendCode('10.1.0.3', '+998901110003')->assertStatus(429)->assertHeader('Retry-After');
        $this->assertStringStartsWith("Juda ko'p urinish", (string) $refused->json('message'));

        $this->assertSame(['+998901110001', '+998901110002'], $this->smsTo);
        $this->assertDatabaseMissing('phone_verifications', ['phone' => '+998901110003']);

        // The same budget covers the signed-in route (POST /phone/send-code)
        $customer = User::create(['name' => 'Mijoz', 'telegram_id' => '909001', 'role' => UserRole::CUSTOMER]);
        $this->actingAs($customer, 'sanctum')->postJson('/api/v1/phone/send-code', ['phone' => '+998901110009'])->assertStatus(429);
        $this->assertCount(2, $this->smsTo);
    }

    public function test_an_ipv6_caller_is_limited_by_its_64_network(): void
    {
        $this->staffWithLoginPhone('+998901110011');
        $this->staffWithLoginPhone('+998901110012');
        $this->staffWithLoginPhone('+998901110013');

        config(['auth.phone_verification.address_per_minute' => 1]);

        // One code a minute per caller: another address of the same /64 is the same caller
        $this->loginSendCode('2001:db8:1:2::1', '+998901110011')->assertOk();
        $this->loginSendCode('2001:db8:1:2:aaaa:bbbb:cccc:dddd', '+998901110012')->assertStatus(429);
        // Another /64 is another caller
        $this->loginSendCode('2001:db8:1:3::1', '+998901110013')->assertOk();

        $this->assertSame(['+998901110011', '+998901110013'], $this->smsTo);
    }

    public function test_the_sign_in_route_sends_no_sms_to_a_phone_without_an_account_and_answers_the_same(): void
    {
        $this->staffWithLoginPhone('+998901110021');
        $customer = User::create(['name' => 'Mijoz', 'telegram_id' => '909002', 'role' => UserRole::CUSTOMER]);
        $customer->forceFill(['phone' => '+998901110022', 'phone_verified_at' => now(), 'phone_verified_via' => User::PHONE_VIA_SMS])->save();
        // A phone typed into a profile but never proved is nobody's sign-in phone
        User::create(['name' => 'Tasdiqlanmagan', 'telegram_id' => '909003', 'role' => UserRole::CUSTOMER, 'phone' => '+998901110023']);

        $known = $this->loginSendCode('10.2.0.1', '+998901110021')->assertOk();
        $knownCustomer = $this->loginSendCode('10.2.0.2', '+998901110022')->assertOk();
        $unknown = $this->loginSendCode('10.2.0.3', '+998901119999')->assertOk();
        $unproved = $this->loginSendCode('10.2.0.4', '+998901110023')->assertOk();

        $this->assertSame($known->json(), $unknown->json());
        $this->assertSame($known->json(), $unproved->json());
        $this->assertSame($known->json(), $knownCustomer->json());
        $this->assertSame(['+998901110021', '+998901110022'], $this->smsTo);
        $this->assertDatabaseMissing('phone_verifications', ['phone' => '+998901119999']);
        $this->assertDatabaseMissing('phone_verifications', ['phone' => '+998901110023']);

        // The per-phone limits answer the same for both kinds of phone
        $this->assertSame(
            $this->loginSendCode('10.2.0.5', '+998901110021')->status(),
            $this->loginSendCode('10.2.0.6', '+998901119999')->status(),
        );
    }

    public function test_sign_up_by_phone_can_be_switched_on_for_a_customer_app(): void
    {
        config(['auth.phone_login.sms_to_unknown_phones' => true]);

        $this->loginSendCode('10.3.0.1', '+998901118888')->assertOk();

        $this->assertSame(['+998901118888'], $this->smsTo);
    }

    public function test_verifying_a_phone_as_a_signed_in_customer_still_sends_to_any_phone(): void
    {
        $customer = User::create(['name' => 'Mijoz', 'telegram_id' => '909004', 'role' => UserRole::CUSTOMER]);

        $this->actingAs($customer, 'sanctum')->postJson('/api/v1/phone/send-code', ['phone' => '+998901117777'])->assertOk();

        $this->assertSame(['+998901117777'], $this->smsTo);
        $this->assertDatabaseHas('phone_verifications', ['phone' => '+998901117777']);
    }
}
