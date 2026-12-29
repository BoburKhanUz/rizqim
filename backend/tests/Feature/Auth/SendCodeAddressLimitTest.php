<?php

namespace Tests\Feature\Auth;

use App\Enums\UserRole;
use App\Models\Alert;
use App\Models\Store;
use App\Models\User;
use App\Services\Admin\Monitoring\AlertEvaluator;
use App\Services\Sms\SmsServiceInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * POST /auth/phone/send-code without a session: many people ask from one address (a mobile operator's, a store's
 * Wi-Fi), so the address has a wide limit and the phone keeps the strict one. The second half attacks that width: many
 * numbers from one address, one number from many addresses, and what either can cost a day.
 */
class SendCodeAddressLimitTest extends TestCase
{
    use RefreshDatabase;

    private const SHARED = '198.51.100.20';

    /** @var list<string> phones an SMS went out to */
    private array $smsTo = [];

    protected function setUp(): void
    {
        parent::setUp();
        config(['customer_app.enabled' => true]);
        $this->freezeTime();
        $this->mock(SmsServiceInterface::class)->shouldReceive('send')->andReturnUsing(function (string $phone) {
            $this->smsTo[] = $phone;

            return true;
        });
    }

    private static function phone(int $n): string
    {
        return '+99890' . str_pad((string) $n, 7, '0', STR_PAD_LEFT);
    }

    /** A new customer in the customer app */
    private function customerAsks(string $phone, string $ip = self::SHARED): TestResponse
    {
        return $this->ask($ip, ['phone' => $phone, 'client' => 'customer_mobile']);
    }

    /** The partner app, the courier app and the partner panel: no `client` */
    private function staffAsks(string $phone, string $ip = self::SHARED): TestResponse
    {
        return $this->ask($ip, ['phone' => $phone]);
    }

    private function ask(string $ip, array $body): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->withServerVariables(['REMOTE_ADDR' => $ip])->postJson('/api/v1/auth/phone/send-code', $body);
    }

    private function staff(string $phone): void
    {
        $store = Store::firstOrCreate(['slug' => 'otp-wifi'], ['name' => 'Wi-Fi store', 'commission_rate' => 10, 'status' => 'active', 'is_active' => true]);
        User::create(['name' => 'Kuryer', 'store_id' => $store->id, 'role' => UserRole::CASHIER])
            ->forceFill(['phone' => $phone, 'phone_verified_at' => now(), 'phone_verified_via' => User::PHONE_VIA_VOUCHED])->save();
    }

    public function test_customers_behind_one_operator_address_do_not_block_each_other(): void
    {
        foreach (range(1, 8) as $n) {
            $this->customerAsks(self::phone($n))->assertOk();
        }

        $this->assertSame(array_map(self::phone(...), range(1, 8)), $this->smsTo);
    }

    public function test_couriers_and_managers_on_one_wifi_do_not_block_each_other(): void
    {
        foreach (range(1, 8) as $n) {
            $this->staff(self::phone($n));
            $this->staffAsks(self::phone($n))->assertOk();
        }

        $this->assertCount(8, $this->smsTo);
    }

    public function test_the_phone_keeps_one_a_minute_and_five_an_hour_whatever_address_asks(): void
    {
        $this->staff(self::phone(1));

        $this->staffAsks(self::phone(1))->assertOk();
        $this->staffAsks(self::phone(1), '203.0.113.9')->assertStatus(429)->assertHeader('Retry-After', 60);
        for ($i = 2; $i <= 5; $i++) {
            $this->travel(61)->seconds();
            $this->staffAsks(self::phone(1), "203.0.113.{$i}")->assertOk();
        }
        $this->travel(61)->seconds();
        $refused = $this->staffAsks(self::phone(1), '203.0.113.10')->assertStatus(429);

        $this->assertCount(5, $this->smsTo);
        $this->assertSame(3600 - 5 * 61, (int) $refused->headers->get('Retry-After'));
        // Somebody else at the first address is not held back by that phone
        $this->staff(self::phone(2));
        $this->staffAsks(self::phone(2))->assertOk();
    }

    public function test_the_address_has_limits_of_its_own_and_the_refusal_says_when_to_try_again(): void
    {
        config([
            'auth.phone_verification.address_per_minute' => 2,
            'auth.phone_verification.address_per_hour' => 4,
            'auth.phone_verification.address_per_day' => 5,
        ]);
        $warnings = [];
        Event::listen(MessageLogged::class, function (MessageLogged $event) use (&$warnings): void {
            $warnings[] = $event->message . json_encode($event->context);
        });

        $this->staffAsks(self::phone(1))->assertOk();
        $this->staffAsks(self::phone(2))->assertOk();
        $this->staffAsks(self::phone(3))->assertStatus(429)->assertHeader('Retry-After', 60)
            ->assertJsonPath('message', "Juda ko'p urinish. Iltimos, 1 daqiqadan so'ng qayta urinib ko'ring.");
        // Another address goes on
        $this->staffAsks(self::phone(4), '203.0.113.9')->assertOk();

        $this->travel(61)->seconds();
        $this->staffAsks(self::phone(3))->assertOk();
        $this->staffAsks(self::phone(5))->assertOk();
        $this->travel(61)->seconds();
        $this->staffAsks(self::phone(6))->assertStatus(429)
            ->assertJsonPath('message', "Juda ko'p urinish. Iltimos, 58 daqiqadan so'ng qayta urinib ko'ring.");
        $this->assertSame([], array_values(array_filter($warnings, fn (string $line) => str_contains($line, 'otp-send'))));

        $this->travel(1)->hours();
        $this->staffAsks(self::phone(6))->assertOk();
        $this->staffAsks(self::phone(7))->assertStatus(429)
            ->assertJsonPath('message', "Juda ko'p urinish. Iltimos, 23 soatdan so'ng qayta urinib ko'ring.");
        $this->staffAsks(self::phone(8))->assertStatus(429);

        // Once a day an address, and never the address itself
        $lines = array_values(array_filter($warnings, fn (string $line) => str_contains($line, 'otp-send')));
        $this->assertCount(1, $lines);
        $this->assertStringNotContainsString(self::SHARED, $lines[0]);
    }

    public function test_a_phone_that_asks_again_and_again_spends_nothing_of_its_neighbours(): void
    {
        config(['auth.phone_verification.address_per_minute' => 2]);

        $this->staffAsks(self::phone(1))->assertOk();
        for ($i = 0; $i < 10; $i++) {
            $this->staffAsks(self::phone(1))->assertStatus(429);
        }

        $this->staffAsks(self::phone(2))->assertOk();
    }

    public function test_a_signed_in_person_keeps_the_strict_limit(): void
    {
        $customer = User::create(['name' => 'Mijoz', 'telegram_id' => '909101', 'role' => UserRole::CUSTOMER]);
        $ask = fn (int $n) => $this->actingAs($customer, 'sanctum')->postJson('/api/v1/phone/send-code', ['phone' => self::phone($n)]);

        $ask(1)->assertOk();
        $ask(2)->assertStatus(429)->assertHeader('Retry-After', 60);
    }

    /** The attack: one address and a new stranger's number each time, as fast as it is let, for a day */
    public function test_attack_one_address_with_many_unknown_numbers_texts_at_most_its_share(): void
    {
        $answered = 0;
        for ($n = 1, $hour = 0; $hour < 24; $hour++) {
            for ($minute = 0; $minute < 8; $minute++) {
                for ($i = 0; $i < 12; $i++) {
                    $answered += $this->customerAsks(self::phone($n++))->status() === 200 ? 1 : 0;
                }
                $this->travel(61)->seconds();
            }
            $this->travelTo(now()->addMinutes(51));
        }

        $this->assertSame(200, $answered, 'requests an address may make a day');
        $this->assertCount(40, $this->smsTo, 'SMS to strangers from one address a day');
    }

    /** The attack: one stranger's phone, from as many addresses as wanted */
    public function test_attack_one_unknown_phone_gets_at_most_five_sms_a_day_and_the_answer_does_not_say_so(): void
    {
        for ($i = 1; $i <= 12; $i++) {
            $this->customerAsks(self::phone(1), "203.0.113.{$i}")->assertOk()->assertExactJson(['success' => true, 'message' => 'Tasdiqlash kodi yuborildi.', 'data' => ['code' => null]]);
            $this->travel(16)->minutes();
        }

        $this->assertCount(5, $this->smsTo);
        // Another new customer is not touched
        $this->customerAsks(self::phone(2))->assertOk();
        $this->assertCount(6, $this->smsTo);
    }

    /** The attack: many addresses. The platform's own budgets hold, and the people on call hear of it */
    public function test_attack_from_many_addresses_stops_at_the_platforms_budget_and_raises_the_alert(): void
    {
        config(['customer_app.unknown_sms.per_day' => 20, 'customer_app.unknown_sms.per_minute' => 100]);

        for ($n = 1; $n <= 22; $n++) {
            $this->customerAsks(self::phone($n), "203.0.113.{$n}")->assertOk();
        }
        $this->assertCount(20, $this->smsTo);
        app(AlertEvaluator::class)->run();
        $this->assertDatabaseMissing('alerts', ['kind' => 'sms_failures']);

        $this->customerAsks(self::phone(23), '203.0.113.23')->assertOk();
        app(AlertEvaluator::class)->run();
        $alert = Alert::where('kind', 'sms_failures')->sole();
        $this->assertSame('critical', $alert->severity);
        $this->assertStringContainsString('chegara', $alert->title);
    }

    /** The whole platform's budget refuses real people: the same alert */
    public function test_a_used_up_platform_budget_raises_the_alert(): void
    {
        config(['auth.phone_verification.global_per_day' => 1]);
        foreach (range(1, 4) as $n) {
            $this->staff(self::phone($n));
            $this->staffAsks(self::phone($n))->assertStatus($n === 1 ? 200 : 429);
        }

        app(AlertEvaluator::class)->run();
        $this->assertStringContainsString('chegara', Alert::where('kind', 'sms_failures')->sole()->title);
    }
}
