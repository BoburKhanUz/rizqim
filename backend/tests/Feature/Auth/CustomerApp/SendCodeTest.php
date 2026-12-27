<?php

namespace Tests\Feature\Auth\CustomerApp;

use App\Models\PhoneVerification;
use App\Models\User;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Testing\TestResponse;
use Tests\Feature\CustomerApp\CustomerContractTest;
use Tests\TestCase;

/**
 * Phase 9, C0-S1 (PHASE9 plan 3.1, 6.1; row C0-S1 points 15 to 17): POST /auth/phone/send-code for the customer app.
 */
class SendCodeTest extends TestCase
{
    use CustomerAppFlow;
    use RefreshDatabase;

    private const KNOWN = '+998901230001';
    private const UNKNOWN = '+998901239999';

    /** @var list<string> `handled` (the response was built) and `sms` in the order they happened */
    private array $timeline = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCustomerApp();
        $this->customer(self::KNOWN);
        Event::listen(RequestHandled::class, function (): void {
            $this->timeline[] = 'handled';
        });
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function sendCode(string $phone, string $ip = '10.9.0.1', array $extra = ['client' => 'customer_mobile']): TestResponse
    {
        $this->app['auth']->forgetGuards();
        $before = count($this->sms[$phone] ?? []);
        $response = $this->withServerVariables(['REMOTE_ADDR' => $ip])->postJson('/api/v1/auth/phone/send-code', ['phone' => $phone] + $extra);
        if (count($this->sms[$phone] ?? []) > $before) {
            $this->timeline[] = 'sms';
        }

        return $response;
    }

    private function smsCount(string $phone): int
    {
        return count($this->sms[$phone] ?? []);
    }

    /** Point 15 */
    public function test_15_without_client_the_route_behaves_as_before(): void
    {
        $this->sendCode(self::KNOWN, extra: [])->assertOk()->assertExactJson(CustomerContractTest::fixture('send-code.200.json'));
        $this->sendCode(self::UNKNOWN, extra: [])->assertOk()->assertExactJson(CustomerContractTest::fixture('send-code.200.json'));

        $this->assertSame(1, $this->smsCount(self::KNOWN));
        $this->assertSame(0, $this->smsCount(self::UNKNOWN), 'no SMS to a phone that holds no account');
        $this->assertSame(0, RateLimiter::attempts('otp-unknown:day'));
    }

    /** Point 15: `client` with the app switched off changes nothing either */
    public function test_15_with_the_setting_off_client_changes_nothing(): void
    {
        config(['customer_app.enabled' => false]);

        $this->sendCode(self::UNKNOWN)->assertOk();
        $this->sendCode(self::KNOWN)->assertOk();

        $this->assertSame(0, $this->smsCount(self::UNKNOWN));
        $this->assertSame(1, $this->smsCount(self::KNOWN));
    }

    /** Point 15: a phone proved only by a Telegram contact is not texted outside the customer app */
    public function test_15_a_telegram_proof_is_an_account_only_for_the_customer_app(): void
    {
        $this->customer('+998901230002', '7201', User::PHONE_VIA_TELEGRAM);

        $this->sendCode('+998901230002', extra: [])->assertOk();
        $this->assertSame(0, $this->smsCount('+998901230002'));

        // The app: texted as an account, not out of the budget for new phones
        $this->sendCode('+998901230002', '10.9.0.2')->assertOk();
        $this->assertSame(1, $this->smsCount('+998901230002'));
        $this->assertSame(0, RateLimiter::attempts('otp-unknown:day'));
    }

    /** Point 15: only the one known client */
    public function test_15_an_unknown_client_is_a_validation_error(): void
    {
        $this->sendCode(self::KNOWN, extra: ['client' => 'something'])->assertStatus(422);
        $this->assertSame(0, $this->smsCount(self::KNOWN));
    }

    /** Point 16 */
    public function test_16_the_app_texts_a_phone_without_an_account_after_the_response(): void
    {
        $this->sendCode(self::UNKNOWN)->assertOk()->assertExactJson(CustomerContractTest::fixture('send-code.200.json'));

        $this->assertSame(['handled', 'sms'], $this->timeline, 'the SMS goes to the gateway once the response is built');
        $this->assertSame(1, PhoneVerification::where('phone', self::UNKNOWN)->count());
        $this->assertSame(1, RateLimiter::attempts('otp-unknown:day'));

        // A phone that holds an account: the same way, and not out of the new phones' budget
        $this->timeline = [];
        $this->sendCode(self::KNOWN, '10.9.0.2')->assertOk();
        $this->assertSame(['handled', 'sms'], $this->timeline);
        $this->assertSame(1, RateLimiter::attempts('otp-unknown:day'));
    }

    /** Point 16 */
    public function test_16_past_the_daily_budget_a_new_phone_is_answered_200_without_an_sms(): void
    {
        config(['customer_app.unknown_sms.per_day' => 2, 'customer_app.unknown_sms.per_minute' => 100, 'customer_app.unknown_sms.per_address_per_day' => 100]);

        foreach (['+998901239901', '+998901239902', '+998901239903', '+998901239904'] as $i => $phone) {
            $this->sendCode($phone, "10.9.1.{$i}")->assertOk()->assertExactJson(CustomerContractTest::fixture('send-code.200.json'));
        }

        $this->assertSame([1, 1, 0, 0], array_map($this->smsCount(...), ['+998901239901', '+998901239902', '+998901239903', '+998901239904']));
        // A phone that holds an account is not touched by that budget
        $this->sendCode(self::KNOWN, '10.9.1.9')->assertOk();
        $this->assertSame(1, $this->smsCount(self::KNOWN));
    }

    /** Point 16 */
    public function test_16_past_the_minute_budget_a_new_phone_is_answered_200_without_an_sms(): void
    {
        config(['customer_app.unknown_sms.per_day' => 100, 'customer_app.unknown_sms.per_minute' => 1, 'customer_app.unknown_sms.per_address_per_day' => 100]);

        $this->sendCode('+998901239901', '10.9.2.1')->assertOk();
        $this->sendCode('+998901239902', '10.9.2.2')->assertOk();
        $this->assertSame([1, 0], [$this->smsCount('+998901239901'), $this->smsCount('+998901239902')]);

        // The next minute it is sent again; the refused request took nothing from the day's budget
        $this->travel(61)->seconds();
        $this->sendCode('+998901239902', '10.9.2.3')->assertOk();
        $this->assertSame(1, $this->smsCount('+998901239902'));
        $this->assertSame(2, RateLimiter::attempts('otp-unknown:day'));
    }

    /** Point 16 */
    public function test_16_past_the_address_budget_a_new_phone_is_answered_200_without_an_sms(): void
    {
        config(['customer_app.unknown_sms.per_address_per_day' => 2]);

        foreach (['+998901239901', '+998901239902', '+998901239903'] as $phone) {
            $this->sendCode($phone, '10.9.3.1')->assertOk()->assertExactJson(CustomerContractTest::fixture('send-code.200.json'));
        }
        $this->assertSame([1, 1, 0], array_map($this->smsCount(...), ['+998901239901', '+998901239902', '+998901239903']));

        // Another address is not held back, and the address past its share took nothing from everybody's budget
        $this->sendCode('+998901239903', '10.9.3.2')->assertOk();
        $this->assertSame(1, $this->smsCount('+998901239903'));
        $this->assertSame(3, RateLimiter::attempts('otp-unknown:day'));
        // The same address still gets the code of a phone that holds an account
        $this->sendCode(self::KNOWN, '10.9.3.1')->assertOk();
        $this->assertSame(1, $this->smsCount(self::KNOWN));
    }

    /** Point 16: with the route's own limits on, what a caller sees of the two kinds of phone is the same */
    public function test_16_the_answers_for_a_new_phone_and_an_account_are_the_same_in_status_body_and_headers(): void
    {
        $this->withMiddleware(ThrottleRequests::class);
        config(['customer_app.unknown_sms.per_address_per_day' => 0]);

        $seen = function (TestResponse $response): array {
            $headers = $response->headers->all();
            unset($headers['date'], $headers['x-request-id']);
            ksort($headers);

            return [$response->status(), $response->json(), $headers];
        };

        $account = $seen($this->sendCode(self::KNOWN, '10.9.4.1')->assertOk());
        $sent = $seen($this->sendCode('+998901239901', '10.9.4.2')->assertOk());
        $this->assertSame($account, $sent);

        // And a new phone past every budget (no SMS)
        config(['customer_app.unknown_sms.per_day' => 0]);
        $silent = $seen($this->sendCode('+998901239902', '10.9.4.3')->assertOk());
        $this->assertSame($account, $silent);
        $this->assertSame(0, $this->smsCount('+998901239902'));
    }

    /** Point 16: the platform's whole budget refuses both kinds alike (the only 429 besides the route's own limit) */
    public function test_16_the_platform_budget_is_the_same_429_for_both(): void
    {
        config(['auth.phone_verification.global_per_minute' => 1]);
        $this->sendCode('+998901230001', '10.9.5.1')->assertOk();

        $this->customer('+998901230003');
        $known = $this->sendCode('+998901230003', '10.9.5.2')->assertStatus(429);
        $unknown = $this->sendCode(self::UNKNOWN, '10.9.5.3')->assertStatus(429);
        config(['customer_app.unknown_sms.per_day' => 0]);
        $silent = $this->sendCode('+998901239998', '10.9.5.4')->assertStatus(429);

        $this->assertSame($known->json(), $unknown->json());
        $this->assertSame($known->json(), $silent->json());
        $this->assertSame($known->headers->get('Retry-After'), $unknown->headers->get('Retry-After'));
    }

    /** Point 17 */
    public function test_17_the_review_phone_is_never_texted_and_spends_no_budget(): void
    {
        config(['customer_app.review.enabled' => true, 'customer_app.review.phone' => '+998900000077', 'customer_app.review.code' => '424242']);

        $this->sendCode('+998900000077')->assertOk()->assertExactJson(CustomerContractTest::fixture('send-code.200.json'));

        $this->assertSame(0, $this->smsCount('+998900000077'));
        $this->assertSame(0, PhoneVerification::where('phone', '+998900000077')->count());
        $this->assertSame(0, RateLimiter::attempts('otp-unknown:day'));
        $this->assertSame(0, RateLimiter::attempts('otp-global:minute'));
        $this->assertSame(0, RateLimiter::attempts('otp-global:day'));

        // With the review switched off the phone is like every other
        config(['customer_app.review.enabled' => false]);
        $this->sendCode('+998900000077', '10.9.6.2')->assertOk();
        $this->assertSame(1, $this->smsCount('+998900000077'));
    }
}
