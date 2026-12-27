<?php

namespace Tests\Feature\Auth;

use App\Models\Device;
use App\Models\RefreshToken;
use App\Models\User;
use App\Services\Auth\StaffPhoneLoginService;
use App\Services\Auth\TokenService;
use App\Services\Sms\SmsServiceInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\PersonalAccessToken;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\OrderLifecycleFixtures;
use Tests\TestCase;

/**
 * Review of C0-S2, m6: a sign-in with a device (the partner panel, the courier's app, the Telegram login) registers the
 * install and issues its session in one transaction, as the customer app's does. A session that could not be issued
 * leaves nothing behind: no devices row, no push token taken from the install that had it, no old install signed out.
 */
class SignInIsOneStepTest extends TestCase
{
    use OrderLifecycleFixtures;
    use RefreshDatabase;

    private const BOT_TOKEN = '123456:TEST-bot-token';

    private const PHONE = '+998901112233';

    private const PUSH = 'push-token-of-this-phone';

    private string $code = '';

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.telegram.bot_token' => self::BOT_TOKEN, 'services.telegram.bot_username' => 'rizqim_test_bot']);
        $this->mock(SmsServiceInterface::class)->shouldReceive('send')->andReturnUsing(function (string $phone, string $message) {
            preg_match('/\d{6}/', $message, $match);
            $this->code = $match[0];

            return true;
        });
        Http::fake();
        $this->setUpLifecycleStore();
    }

    /** @return array<string, array{string, string}> */
    public static function signIns(): array
    {
        return ['partner panel' => ['web', 'owner'], 'partner app' => ['partner_mobile', 'manager'], 'courier app' => ['courier', 'courier'], 'Telegram' => ['customer_mobile', 'customer']];
    }

    private function signIn(User $user, string $type): TestResponse
    {
        $device = ['type' => $type, 'name' => 'Redmi 12', 'platform' => 'android', 'push_token' => self::PUSH];
        if ($user->is($this->customer)) {
            $fields = ['auth_date' => (string) time(), 'user' => json_encode(['id' => (int) $user->telegram_id, 'first_name' => 'Ali'])];
            $fields['hash'] = hash_hmac('sha256', "auth_date={$fields['auth_date']}\nuser={$fields['user']}", hash_hmac('sha256', self::BOT_TOKEN, 'WebAppData', true));

            return $this->postJson('/api/v1/auth/telegram', ['initData' => http_build_query($fields), 'bot_username' => 'rizqim_test_bot', 'device' => $device]);
        }

        return $this->postJson('/api/v1/auth/phone/verify', ['phone' => self::PHONE, 'code' => $this->code, 'account' => 'staff', 'device' => $device]);
    }

    #[DataProvider('signIns')]
    public function test_a_session_that_cannot_be_issued_leaves_nothing_behind(string $type, string $who): void
    {
        config(['auth.tokens.max_devices_per_user' => 1]);
        /** @var User $user */
        $user = $this->{$who};
        if ($who === 'customer') {
            $user->update(['telegram_id' => '880077']);
        } else {
            app(StaffPhoneLoginService::class)->vouch($user, self::PHONE);
            $this->postJson('/api/v1/auth/phone/send-code', ['phone' => self::PHONE])->assertOk();
        }
        // The install in use now, on which somebody else signed in before
        $old = Device::create(['user_id' => $user->id, 'type' => $type, 'name' => 'Eski', 'last_seen_at' => now()->subDay()]);
        app(TokenService::class)->issuePair($user, $old);
        $before = Device::create(['user_id' => $this->makeCustomer()->id, 'type' => $type, 'name' => 'Oldingi egasi', 'push_token' => self::PUSH]);

        $this->partialMock(TokenService::class)->shouldReceive('issuePair')->andReturnUsing(fn () => throw new \RuntimeException('no session'));
        $this->signIn($user, $type)->assertStatus(500);

        $this->assertSame([$old->id, $before->id], Device::orderBy('id')->pluck('id')->all());
        $this->assertSame(self::PUSH, $before->fresh()->push_token);
        $this->assertNull($old->fresh()->revoked_at);
        $this->assertSame([1, 1], [RefreshToken::whereNull('revoked_at')->count(), PersonalAccessToken::count()]);
    }

    #[DataProvider('signIns')]
    public function test_nothing_is_sent_anywhere_while_the_sign_in_is_written(string $type, string $who): void
    {
        $user = $this->{$who};
        if ($who === 'customer') {
            $user->update(['telegram_id' => '880077']);
        } else {
            app(StaffPhoneLoginService::class)->vouch($user, self::PHONE);
            $this->postJson('/api/v1/auth/phone/send-code', ['phone' => self::PHONE])->assertOk();
        }

        $this->signIn($user, $type)->assertOk()->assertJsonPath('data.device.type', $type)->assertJsonPath('data.user.id', $user->id);
        Http::assertNothingSent();
        $this->assertSame(1, Device::where('push_token', self::PUSH)->count());
    }
}
