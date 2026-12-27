<?php

namespace Tests\Feature\Auth;

use App\Enums\UserRole;
use App\Models\User;
use App\Services\Auth\DevicePairingService;
use App\Services\Auth\StaffPhoneLoginService;
use App\Services\Sms\SmsServiceInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Testing\TestResponse;
use Tests\Feature\AccessFixtures;
use Tests\TestCase;

/**
 * Phase 9, C0-I1: with the customer app switched off (the default) and account deletion switched off (the default),
 * the sign-in of the Mini App, the partner panel, the courier app and the till answers as it did before the customer
 * app's server side was wired (commit d06c3a17), except what the plan names (self::NAMED).
 *
 * fixtures/sign_in_answers.d06c3a17.json was recorded by running this very class on a checkout of d06c3a17
 * (SIGN_IN_ANSWERS_RECORD=<file>). Every answer is compared whole: status, message, every key and every value;
 * only what differs from run to run (tokens, ids of random form, times) is replaced by its kind.
 */
class SignInAnswersUnchangedTest extends TestCase
{
    use AccessFixtures;
    use RefreshDatabase;

    private const GOLDEN = __DIR__ . '/fixtures/sign_in_answers.d06c3a17.json';

    private const BOT = 'rizqim_parity_bot';

    private const BOT_TOKEN = '123456:TEST-parity-bot-token';

    /**
     * What the plan changes while both settings are off, answer by answer. Everything else must be identical.
     *
     * (`deletion`, plan 2.6: the Telegram sign-in and GET /user carry the key ONLY for an account whose deletion is
     * waiting, so no answer of an account that does not wait changes: AccountDeletionWiringTest.)
     * - Plan 3.1 (finding 6) and 8: a customer signs in by phone only from the customer app. Without its `device`
     *   the code is not looked at: 422 `device_required`. (No client of ours signed a customer in this way: the
     *   Mini App signs in with Telegram, the partner panel and the courier app with `account: staff`.)
     */
    private const NAMED = [
        'customer.phone_without_app' => 'device_required',
    ];

    /** @var list<string> */
    private array $codes = [];

    /** @var array<string, array{status: int, body: mixed}> */
    private array $answers = [];

    /** @var array<string, TestResponse> */
    private array $kept = [];

    /** @var array<string, TestResponse> the sign-in answers whose sessions signOut() ends */
    private array $sessions = [];

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.telegram.bot_token' => self::BOT_TOKEN, 'services.telegram.bot_username' => self::BOT]);
        // The limits are not the subject (one code a minute would refuse the second scenario)
        $this->withoutMiddleware(ThrottleRequests::class);

        $this->mock(SmsServiceInterface::class)->shouldReceive('send')->andReturnUsing(function (string $phone, string $message) {
            preg_match('/\d{6}/', $message, $match);
            $this->codes[] = $match[0];

            return true;
        });

        $this->setUpLifecycleStore();
    }

    public function test_with_both_settings_off_every_sign_in_answers_as_before(): void
    {
        $this->assertFalse((bool) config('customer_app.enabled'), 'the customer app is off by default');
        $this->assertFalse((bool) config('account_deletion.enabled'), 'account deletion is off by default');

        $this->miniApp();
        $this->partnerPanelAndCourier();
        $this->till();
        $this->customerByPhone();
        $this->signOut();

        if (($record = (string) getenv('SIGN_IN_ANSWERS_RECORD')) !== '') {
            file_put_contents($record, json_encode($this->answers, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n");
            $this->markTestIncomplete('recorded');
        }

        $golden = json_decode((string) file_get_contents(self::GOLDEN), true, 64, JSON_THROW_ON_ERROR);
        $this->assertSame(array_keys($golden), array_keys($this->answers), 'the scenarios of the recording');

        foreach ($golden as $name => $before) {
            // (the recording holds the ids of the database it was made on)
            $before = ['status' => $before['status'], 'body' => self::stable($before['body'])];
            $this->assertSame($this->expected($name, $before), $this->answers[$name], "$name: the answer changed");
            // Every named difference is a real one: a name left in the list after its difference went would hide the next
            if (isset(self::NAMED[$name])) {
                $this->assertNotSame($before, $this->answers[$name], "$name is listed as changed but answers as before");
            }
        }
    }

    /**
     * The recorded answer with the named change applied.
     *
     * @param  array{status: int, body: mixed}  $before
     * @return array{status: int, body: mixed}
     */
    private function expected(string $name, array $before): array
    {
        return match (self::NAMED[$name] ?? null) {
            'device_required' => ['status' => 422, 'body' => ['success' => false, 'message' => 'Ilovani yangilang va qayta urinib ko\'ring.', 'data' => ['reason' => 'device_required']]],
            default => $before,
        };
    }

    private function miniApp(): void
    {
        $new = $this->keep('miniapp.new', $this->telegram(7200001));
        $this->keep('miniapp.known', $this->telegram(7200001));
        $this->keep('miniapp.owner', $this->telegram((int) $this->owner->telegram_id));
        $this->keep('miniapp.user', $this->bearerJson('GET', '/api/v1/user', $new->json('data.token')));
        $this->keep('miniapp.invalid', $this->withBearer(null)->postJson('/api/v1/auth/telegram', ['initData' => 'hash=00', 'bot_username' => self::BOT]));

        // The Mini App's own phone proof (Profil → telefon): the code, then the answer with the account
        $this->keep('miniapp.phone.send', $this->bearerJson('POST', '/api/v1/phone/send-code', $new->json('data.token'), ['phone' => '+998935550011']));
        $this->keep('miniapp.phone.verify', $this->bearerJson('POST', '/api/v1/phone/verify-code', $new->json('data.token'), ['phone' => '+998935550011', 'code' => end($this->codes)]));
        $this->keep('miniapp.user.proved', $this->bearerJson('GET', '/api/v1/user', $new->json('data.token')));
        $this->sessions['miniapp'] = $new;
    }

    private function partnerPanelAndCourier(): void
    {
        app(StaffPhoneLoginService::class)->vouch($this->owner, '+998901112233');
        app(StaffPhoneLoginService::class)->vouch($this->courier, '+998901112244');
        // One person in two stores: the choice between two accounts
        $other = $this->makeStore('Parity Second');
        $second = $this->makeStaff(UserRole::MANAGER, null, $other);
        app(StaffPhoneLoginService::class)->vouch($this->manager, '+998901112255');
        app(StaffPhoneLoginService::class)->vouch($second, '+998901112255');

        $this->keep('staff.send', $this->sendCode('+998901112233'));
        $web = $this->keep('web.verify', $this->staff('+998901112233', end($this->codes), 'web'));
        $this->keep('web.permissions', $this->bearerJson('GET', '/api/v1/me/permissions', $web->json('data.token')));
        $this->keep('web.user', $this->bearerJson('GET', '/api/v1/user', $web->json('data.token')));
        $this->keep('web.refresh', $this->withBearer(null)->postJson('/api/v1/auth/refresh', ['refresh_token' => $web->json('data.refresh_token'), 'device_uuid' => $web->json('data.device.uuid')]));

        $this->sendCode('+998901112244');
        $this->sessions['courier'] = $this->keep('courier.verify', $this->staff('+998901112244', end($this->codes), 'courier'));
        $this->sessions['web'] = $this->answersOf('web.refresh');

        $this->sendCode('+998901112233');
        $this->sessions['partner_mobile'] = $this->keep('partner_mobile.verify', $this->staff('+998901112233', end($this->codes), 'partner_mobile'));

        $this->sendCode('+998901112233');
        $this->keep('staff.wrong_code', $this->staff('+998901112233', end($this->codes) === '111111' ? '222222' : '111111', 'web'));
        $this->keep('staff.unknown_phone.send', $this->sendCode('+998901119999'));
        $this->keep('staff.unknown_phone.verify', $this->staff('+998901119999', '123456', 'web'));
        $this->keep('staff.no_device', $this->withBearer(null)->postJson('/api/v1/auth/phone/verify', ['phone' => '+998901112233', 'code' => '123456', 'account' => 'staff']));

        $this->sendCode('+998901112255');
        $several = $this->keep('staff.several', $this->staff('+998901112255', end($this->codes), 'web'));
        $this->keep('staff.select', $this->withBearer(null)->postJson('/api/v1/auth/phone/select-account', [
            'selection_token' => $several->json('data.selection_token'),
            'user_id' => $this->manager->id,
            'device' => ['type' => 'web', 'name' => 'Hamkor veb-panel', 'platform' => 'web'],
        ]));
        $this->keep('staff.select.used', $this->withBearer(null)->postJson('/api/v1/auth/phone/select-account', [
            'selection_token' => $several->json('data.selection_token'),
            'user_id' => $this->manager->id,
            'device' => ['type' => 'web', 'name' => 'Hamkor veb-panel', 'platform' => 'web'],
        ]));
    }

    private function till(): void
    {
        $cashier = $this->givePin($this->makeStaff(UserRole::CASHIER, $this->branch));
        $code = app(DevicePairingService::class)->createCode($this->store, $this->branch, \App\Enums\DeviceType::POS, 'Kassa', $this->owner)['code'];

        $paired = $this->keep('till.pair', $this->withBearer(null)->postJson('/api/v1/devices/pair', ['code' => $code, 'platform' => 'android']));
        $token = $paired->json('data.token');
        $uuid = $paired->json('data.device.uuid');
        $this->keep('till.terminal', $this->bearerJson('GET', '/api/v1/terminal', $token));
        $this->keep('till.staff', $this->bearerJson('GET', '/api/v1/terminal/staff', $token));
        $this->keep('till.pin.wrong', $this->bearerJson('POST', "/api/v1/devices/{$uuid}/staff-session", $token, ['user_id' => $cashier->id, 'pin' => '0000']));
        $session = $this->keep('till.pin', $this->bearerJson('POST', "/api/v1/devices/{$uuid}/staff-session", $token, ['user_id' => $cashier->id, 'pin' => '4831']));
        $this->keep('till.session.permissions', $this->bearerJson('GET', '/api/v1/me/permissions', $session->json('data.token')));
        $this->sessions['till'] = $session;
    }

    /**
     * POST /auth/logout as every existing client calls it: with its access token (the route moved out of the
     * `auth:sanctum` group in Phase 9, behind AuthenticateOrRefreshToken).
     */
    private function signOut(): void
    {
        $token = fn (string $client) => $this->sessions[$client]->json('data.token');

        $this->keep('logout.no_token', $this->withBearer(null)->postJson('/api/v1/auth/logout'));
        $this->keep('logout.bad_token', $this->bearerJson('POST', '/api/v1/auth/logout', '1|not-a-token-anybody-was-given'));
        $this->keep('logout.miniapp', $this->bearerJson('POST', '/api/v1/auth/logout', $token('miniapp')));
        $this->keep('logout.miniapp.again', $this->bearerJson('POST', '/api/v1/auth/logout', $token('miniapp')));
        $this->keep('logout.miniapp.after', $this->bearerJson('GET', '/api/v1/user', $token('miniapp')));
        // The apps send their refresh token along
        $this->keep('logout.courier', $this->bearerJson('POST', '/api/v1/auth/logout', $token('courier'), ['refresh_token' => $this->sessions['courier']->json('data.refresh_token')]));
        $this->keep('logout.courier.refresh_after', $this->withBearer(null)->postJson('/api/v1/auth/refresh', [
            'refresh_token' => $this->sessions['courier']->json('data.refresh_token'), 'device_uuid' => $this->sessions['courier']->json('data.device.uuid'),
        ]));
        $this->keep('logout.partner_mobile', $this->bearerJson('POST', '/api/v1/auth/logout', $token('partner_mobile')));
        $this->keep('logout.web', $this->bearerJson('POST', '/api/v1/auth/logout', $token('web')));
        $this->keep('logout.web.after', $this->bearerJson('GET', '/api/v1/me/permissions', $token('web')));
        $this->keep('logout.till_session', $this->bearerJson('POST', '/api/v1/auth/logout', $token('till')));
        $this->keep('logout.till_session.after', $this->bearerJson('GET', '/api/v1/me/permissions', $token('till')));
    }

    private function answersOf(string $name): TestResponse
    {
        return $this->kept[$name];
    }

    private function customerByPhone(): void
    {
        // A customer who proved the phone in the Mini App
        $customer = $this->makeCustomer(0, ['phone' => '+998935550022']);
        $customer->forceFill(['phone_verified_at' => now(), 'phone_verified_via' => User::PHONE_VIA_SMS])->save();

        $this->keep('customer.send', $this->sendCode('+998935550022'));
        $this->keep('customer.phone_without_app', $this->withBearer(null)->postJson('/api/v1/auth/phone/verify', ['phone' => '+998935550022', 'code' => end($this->codes)]));
    }

    private function telegram(int $telegramId): TestResponse
    {
        $fields = ['auth_date' => (string) time(), 'user' => json_encode(['id' => $telegramId, 'first_name' => 'Aziz', 'username' => 'aziz_parity'])];
        ksort($fields);
        $check = collect($fields)->map(fn ($value, $key) => "{$key}={$value}")->implode("\n");
        $fields['hash'] = hash_hmac('sha256', $check, hash_hmac('sha256', self::BOT_TOKEN, 'WebAppData', true));

        return $this->withBearer(null)->postJson('/api/v1/auth/telegram', ['initData' => http_build_query($fields), 'bot_username' => self::BOT]);
    }

    private function sendCode(string $phone): TestResponse
    {
        return $this->withBearer(null)->postJson('/api/v1/auth/phone/send-code', ['phone' => $phone]);
    }

    private function staff(string $phone, string $code, string $device): TestResponse
    {
        return $this->withBearer(null)->postJson('/api/v1/auth/phone/verify', [
            'phone' => $phone, 'code' => $code, 'account' => 'staff',
            'device' => ['type' => $device, 'name' => 'Parity', 'platform' => $device === 'web' ? 'web' : 'android'],
        ]);
    }

    private function keep(string $name, TestResponse $response): TestResponse
    {
        $this->answers[$name] = ['status' => $response->status(), 'body' => self::stable(json_decode((string) $response->getContent(), true))];
        $this->kept[$name] = $response;

        return $response;
    }

    /**
     * What differs from run to run becomes its kind; everything else stays as answered.
     */
    private static function stable(mixed $value, string $key = ''): mixed
    {
        if (is_array($value)) {
            $out = [];
            foreach ($value as $name => $item) {
                $out[$name] = self::stable($item, (string) $name);
            }

            return $out;
        }
        // A row id depends on what the database's sequences counted before this test: it stays "an id"
        if (is_int($value) && ($key === 'id' || str_ends_with($key, '_id'))) {
            return '<id>';
        }
        if (!is_string($value)) {
            return $value;
        }

        return match (true) {
            preg_match('/^\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}:\d{2}/', $value) === 1 => '<time>',
            preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $value) === 1 => '<uuid>',
            preg_match('/^(\d+\|)?[A-Za-z0-9_]{40,}$/', $value) === 1, in_array($key, ['token', 'refresh_token', 'selection_token', 'key'], true) => '<token>',
            in_array($key, ['slug', 'referral_code', 'staff_code'], true) => '<random>',
            default => $value,
        };
    }
}
