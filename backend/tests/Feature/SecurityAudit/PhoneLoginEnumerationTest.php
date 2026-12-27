<?php

namespace Tests\Feature\SecurityAudit;

use App\Enums\UserRole;
use App\Models\Store;
use App\Models\User;
use App\Services\Sms\SmsFailures;
use App\Services\Sms\SmsServiceInterface;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/**
 * Wave X round 2 (R4): POST /auth/phone/send-code sends no SMS to a phone that holds no account (audit S3) and must
 * not say which kind of phone it was asked about: not by its status when the platform's SMS budget is used up, not by
 * the SMS gateway's limit or failure, and not by waiting for the gateway before it answers. POST /auth/phone/verify
 * refuses a wrong code and a code that was never sent with the same words.
 */
class PhoneLoginEnumerationTest extends TestCase
{
    use RefreshDatabase;

    private const KNOWN = '+998901230001';
    private const OTHER_KNOWN = '+998901230002';
    private const UNKNOWN = '+998901239999';

    /** @var list<string> what happened, in order: `handled` (the response was built) and `sms:<phone>` */
    private array $timeline = [];

    private bool $gatewayAnswer = true;

    private ?string $gatewayFailure = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->mock(SmsServiceInterface::class)->shouldReceive('send')->andReturnUsing(function (string $phone) {
            $this->timeline[] = 'sms:' . $phone;
            if ($this->gatewayFailure !== null) {
                app(SmsFailures::class)->record($this->gatewayFailure);
            }

            return $this->gatewayAnswer;
        });
        Event::listen(RequestHandled::class, function (): void {
            $this->timeline[] = 'handled';
        });

        $store = Store::create(['slug' => 'enum-store', 'name' => 'Enum store', 'commission_rate' => 10, 'status' => 'active', 'is_active' => true]);
        foreach ([self::KNOWN, self::OTHER_KNOWN] as $phone) {
            $user = User::create(['name' => 'Kassir', 'store_id' => $store->id, 'role' => UserRole::CASHIER]);
            $user->forceFill(['phone' => $phone, 'phone_verified_at' => now(), 'phone_verified_via' => User::PHONE_VIA_VOUCHED])->save();
        }
    }

    private function sendCode(string $ip, string $phone)
    {
        $this->app['auth']->forgetGuards();

        return $this->withServerVariables(['REMOTE_ADDR' => $ip])->postJson('/api/v1/auth/phone/send-code', ['phone' => $phone]);
    }

    /** @return array{0: int, 1: mixed} what a caller can tell an answer by */
    private function seen(\Illuminate\Testing\TestResponse $response): array
    {
        return [$response->status(), $response->json()];
    }

    public function test_a_used_up_budget_answers_the_same_for_a_phone_without_an_account(): void
    {
        config(['auth.phone_verification.global_per_minute' => 1, 'auth.phone_verification.global_per_day' => 100]);

        // Before the budget is spent a phone without an account is answered 200, and spends none of it
        $this->sendCode('10.3.0.1', '+998901239998')->assertOk();
        $this->sendCode('10.3.0.2', self::OTHER_KNOWN)->assertOk();

        $known = $this->sendCode('10.3.0.3', self::KNOWN)->assertStatus(429);
        $unknown = $this->sendCode('10.3.0.4', self::UNKNOWN);

        $this->assertSame($this->seen($known), $this->seen($unknown));
        $this->assertSame($known->headers->get('Retry-After'), $unknown->headers->get('Retry-After'));
        $this->assertSame(['sms:' . self::OTHER_KNOWN], array_values(array_filter($this->timeline, fn (string $entry) => $entry !== 'handled')));
    }

    public function test_the_gateways_own_limit_does_not_tell_the_phones_apart(): void
    {
        $this->gatewayAnswer = false;
        $this->gatewayFailure = SmsFailures::RATE_LIMITED;

        $known = $this->sendCode('10.3.1.1', self::KNOWN);
        $unknown = $this->sendCode('10.3.1.2', self::UNKNOWN);

        $this->assertSame(200, $unknown->status());
        $this->assertSame($this->seen($unknown), $this->seen($known));
    }

    public function test_a_gateway_failure_does_not_tell_the_phones_apart(): void
    {
        $this->gatewayAnswer = false;
        $this->gatewayFailure = SmsFailures::UNAVAILABLE;

        $known = $this->sendCode('10.3.2.1', self::KNOWN);
        $unknown = $this->sendCode('10.3.2.2', self::UNKNOWN);

        $this->assertSame(200, $unknown->status());
        $this->assertSame($this->seen($unknown), $this->seen($known));
    }

    public function test_the_answer_does_not_wait_for_the_gateway(): void
    {
        $this->sendCode('10.3.3.1', self::KNOWN)->assertOk();

        // The SMS is handed to the gateway once the response is built: the gateway's latency is not in the answer
        $this->assertSame(['handled', 'sms:' . self::KNOWN], $this->timeline);
        $this->assertDatabaseHas('phone_verifications', ['phone' => self::KNOWN]);
    }

    public function test_with_sign_up_by_phone_on_the_gateways_answer_is_still_reported(): void
    {
        // Every phone gets an SMS then, so the answer cannot tell them apart: the caller hears that the SMS failed
        config(['auth.phone_login.sms_to_unknown_phones' => true]);
        $this->gatewayAnswer = false;
        $this->gatewayFailure = SmsFailures::UNAVAILABLE;

        $this->sendCode('10.3.4.1', self::KNOWN)->assertStatus(500);
        $this->sendCode('10.3.4.2', self::UNKNOWN)->assertStatus(500);
        $this->assertSame(['sms:' . self::KNOWN, 'handled', 'sms:' . self::UNKNOWN, 'handled'], $this->timeline);
    }

    public function test_verify_refuses_a_wrong_code_and_a_code_never_sent_with_the_same_words(): void
    {
        $this->sendCode('10.3.5.1', self::KNOWN)->assertOk();
        $this->sendCode('10.3.5.2', self::UNKNOWN)->assertOk();

        $verify = fn (string $phone) => $this->postJson('/api/v1/auth/phone/verify', ['phone' => $phone, 'code' => '000000', 'account' => 'staff', 'device' => ['type' => 'web', 'name' => 'Brauzer']]);

        $known = $verify(self::KNOWN);
        $unknown = $verify(self::UNKNOWN);
        $this->assertSame(422, $known->status());
        $this->assertSame($this->seen($unknown), $this->seen($known));

        // Also once the known phone's code has no guesses left
        config(['auth.phone_verification.max_attempts' => 2]);
        $verify(self::KNOWN);
        $this->assertSame($this->seen($verify(self::UNKNOWN)), $this->seen($verify(self::KNOWN)));
    }
}
