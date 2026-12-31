<?php

namespace Tests\Feature\Auth\CustomerApp;

use App\Domain\Account\Deletion\ErasedAccountMarkers;
use App\Domain\CustomerApp\Identity\BotCode;
use App\Domain\CustomerApp\Identity\DeviceAccountLink;
use App\Domain\CustomerApp\Identity\SignInApproval;
use App\Domain\CustomerApp\Identity\SignInNotice;
use App\Domain\CustomerApp\Identity\SignInNotices;
use App\Enums\UserRole;
use App\Models\PhoneVerification;
use App\Models\User;
use App\Services\Auth\AccountLinkingService;
use App\Services\Auth\PhoneOtpService;
use App\Services\Telegram\TelegramBotApi;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\PersonalAccessToken;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\CustomerApp\CustomerContractTest;
use Tests\Feature\RedisAway\WithoutRedis;
use Tests\TestCase;

/**
 * The owner's rule of 31.12.2026 (PHASE9 plan, H3a): the customer app's sign-in code comes through the Telegram bot, SMS
 * is the fallback. A code from the bot opens the account whole, so most of this file is about when it must not.
 */
class BotCodeTest extends TestCase
{
    use CustomerAppFlow;
    use RefreshDatabase;
    use WithoutRedis;

    private const CHAT = '7300';

    private const OTHER_PHONE = '+998907654321';

    private const SMS_ANSWER = ['success' => true, 'message' => 'Tasdiqlash kodi yuborildi.', 'data' => ['code' => null, 'channel' => 'sms']];

    /** Whether the test is about the route's limits; else no request waits for the minute of the one before */
    private bool $minutes = false;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCustomerApp();
        config(['services.telegram.bot_username' => '@rizqim_bot', 'services.links.url' => 'https://links.rizqim.uz']);
    }

    private function ask(string $phone = self::PHONE, ?string $channel = 'auto', string $ip = '10.8.0.1'): TestResponse
    {
        $this->app['auth']->forgetGuards();
        $this->flushHeaders();
        if (!$this->minutes) {
            // As if a minute had passed since the last one
            RateLimiter::clear(md5('otp-sendcooldown:phone:' . $phone));
            RateLimiter::clear(md5('otp-sendcooldown:bot:phone:' . $phone));
        }

        return $this->withServerVariables(['REMOTE_ADDR' => $ip])->postJson('/api/v1/auth/phone/send-code',
            ['phone' => $phone, 'client' => 'customer_mobile'] + ($channel !== null ? ['channel' => $channel] : []));
    }

    /** Asks for a code, gets it from the bot */
    private function botCode(string $phone = self::PHONE, string $chat = self::CHAT): string
    {
        $before = count($this->botCodes($chat));
        $this->ask($phone)->assertOk()->assertJsonPath('data.channel', 'telegram');
        $codes = $this->botCodes($chat);
        $this->assertCount($before + 1, $codes, 'the bot sent no code');

        return end($codes);
    }

    /** @return list<string> the codes in the bot's messages to the chat, oldest first */
    private function botCodes(string $chat = self::CHAT): array
    {
        $codes = [];
        foreach ($this->botMessages($chat) as $message) {
            if (preg_match('/\ARIZQIM kirish kodi: (\d{6})\n/', (string) $message['text'], $match)) {
                $codes[] = $match[1];
            }
        }

        return $codes;
    }

    private function enter(string $code, string $phone = self::PHONE, string $uuid = self::DEVICE, string $ip = '10.8.0.1'): TestResponse
    {
        $this->app['auth']->forgetGuards();
        $this->flushHeaders();

        return $this->withServerVariables(['REMOTE_ADDR' => $ip])->postJson('/api/v1/auth/phone/verify',
            ['phone' => $phone, 'code' => $code, 'channel' => 'telegram', 'device' => $this->device($uuid)]);
    }

    private function other(string $code): string
    {
        return $code === '111111' ? '222222' : '111111';
    }

    private function smsCount(string $phone = self::PHONE): int
    {
        return count($this->sms[$phone] ?? []);
    }

    private function assertRefused(TestResponse $response, string $reason = 'code_invalid'): void
    {
        $response->assertStatus(422)->assertExactJson(CustomerContractTest::fixture($reason === 'code_expired' ? 'verify.422.code_expired.json' : 'verify.422.code.json'));
        $this->assertSame(0, PersonalAccessToken::count(), 'no session');
        $this->assertSame(0, DeviceAccountLink::count(), 'no known install');
    }

    private function telegramSays(int $status, string $description): void
    {
        $this->telegramAnswer = fn () => Http::response(['ok' => false, 'error_code' => $status, 'description' => $description], $status);
    }

    private function blockTheBot(): void
    {
        $this->telegramSays(403, 'Forbidden: bot was blocked by the user');
    }

    /** The last SMS code, typed as an SMS code */
    private function verifySms(string $uuid = self::DEVICE, string $phone = self::PHONE): TestResponse
    {
        return $this->verify($phone, $this->device($uuid), end($this->sms[$phone]));
    }

    // The code comes through the bot

    public function test_the_bot_sends_the_code_and_no_sms_goes(): void
    {
        $this->customer(telegramId: self::CHAT);
        $sentBefore = null;
        Event::listen(RequestHandled::class, function () use (&$sentBefore): void {
            $sentBefore ??= count($this->bot);
        });

        $this->ask()->assertOk()->assertExactJson(CustomerContractTest::fixture('send-code.200.telegram.json'));

        $this->assertSame(1, $sentBefore, 'Telegram took the message before the app was told so');
        $this->assertSame(0, $this->smsCount());
        foreach (['otp-global:minute', 'otp-global:day', 'otp-unknown:day'] as $budget) {
            $this->assertSame(0, RateLimiter::attempts($budget), $budget);
        }

        $text = $this->botMessages(self::CHAT)[0]['text'];
        $this->assertMatchesRegularExpression('/\ARIZQIM kirish kodi: \d{6}\n/', $text);
        foreach (['Hech kimga aytmang', '5 daqiqa', "So'ramagan bo'lsangiz, e'tibor bermang"] as $words) {
            $this->assertStringContainsString($words, $text);
        }
        $this->assertStringNotContainsString(substr(self::PHONE, 4), $text);

        // Kept hashed, apart from the SMS codes
        $kept = PhoneVerification::sole();
        $this->assertNotNull($kept->purpose);
        $this->assertTrue(Hash::check($this->botCodes()[0], $kept->code_hash));
    }

    /** The digits copy themselves when touched, and the one button takes them to the app: in the link's fragment, which no server sees */
    public function test_the_message_copies_the_code_and_goes_back_to_the_app(): void
    {
        $this->customer(telegramId: self::CHAT);
        $code = $this->botCode();

        $message = $this->botMessages(self::CHAT)[0];
        $this->assertArrayNotHasKey('parse_mode', $message);
        $entities = json_decode($message['entities'], true);
        $this->assertSame(['code'], array_column($entities, 'type'));
        // Telegram counts in UTF-16 units
        $utf16 = mb_convert_encoding($message['text'], 'UTF-16LE', 'UTF-8');
        $this->assertSame($code, mb_convert_encoding(substr($utf16, 2 * $entities[0]['offset'], 2 * $entities[0]['length']), 'UTF-8', 'UTF-16LE'));

        $this->assertSame(['inline_keyboard' => [[['text' => 'Ilovaga qaytish', 'url' => "https://links.rizqim.uz/k/#{$code}"]]]], $message['reply_markup']);
        $link = parse_url($message['reply_markup']['inline_keyboard'][0][0]['url']);
        $this->assertSame(['scheme' => 'https', 'host' => 'links.rizqim.uz', 'path' => '/k/', 'fragment' => $code], $link);

        // The host of the payment's way back, whatever it is
        config(['services.links.url' => 'https://links.example.test/']);
        $code = $this->botCode();
        $this->assertSame("https://links.example.test/k/#{$code}", $this->botMessages(self::CHAT)[1]['reply_markup']['inline_keyboard'][0][0]['url']);
    }

    /** @return array<string, array{?string}> */
    public static function noLinkHost(): array
    {
        return ['nothing' => [null], 'empty' => [''], 'not https' => ['http://localhost:8080'], 'no address' => ['https://'], 'a word' => ['links.rizqim.uz']];
    }

    #[DataProvider('noLinkHost')]
    public function test_without_a_link_host_there_is_no_button(?string $url): void
    {
        config(['services.links.url' => $url]);
        $this->customer(telegramId: self::CHAT);
        $code = $this->botCode();

        $this->assertArrayNotHasKey('reply_markup', $this->botMessages(self::CHAT)[0]);
        $this->assertArrayHasKey('entities', $this->botMessages(self::CHAT)[0]);
        $this->enter($code)->assertOk();
    }

    /** @return array<string, array{string}> */
    public static function keyboardRefusals(): array
    {
        return [
            'the link' => ["Bad Request: inline keyboard button URL 'https://links.rizqim.uz/k/#482193' is invalid: Wrong HTTP URL"],
            'the link, in the API\'s own words' => ['Bad Request: BUTTON_URL_INVALID'],
            'the button' => ["Bad Request: can't parse inline keyboard button: Text buttons are unallowed in the inline keyboard"],
            'the whole of it' => ['Bad Request: REPLY_MARKUP_INVALID'],
        ];
    }

    #[DataProvider('keyboardRefusals')]
    public function test_a_keyboard_telegram_refuses_does_not_keep_the_code_back(string $words): void
    {
        $this->customer(telegramId: self::CHAT);
        $this->telegramAnswer = fn (array $params) => isset($params['reply_markup'])
            ? Http::response(['ok' => false, 'error_code' => 400, 'description' => $words], 400)
            : Http::response(['ok' => true, 'result' => ['message_id' => 1]]);

        $this->ask()->assertOk()->assertJsonPath('data.channel', 'telegram');

        [$first, $second] = $this->botMessages(self::CHAT);
        $this->assertCount(2, $this->bot);
        $this->assertSame($first['text'], $second['text']);
        $this->assertArrayNotHasKey('reply_markup', $second);
        $this->assertSame($first['entities'], $second['entities']);
        $this->assertSame(0, $this->smsCount());
        $this->enter($this->botCodes()[1])->assertOk();
    }

    /** @return array<string, array{\Closure(): mixed, string, bool}> what the plain text is answered; the step after the SMS code; whether Telegram is left alone */
    public static function plainRefusals(): array
    {
        $says = fn (int $status, string $words) => fn () => Http::response(['ok' => false, 'error_code' => $status, 'description' => $words], $status);

        return [
            'the keyboard again' => [$says(400, 'Bad Request: BUTTON_URL_INVALID'), 'approval_required', false],
            'blocked' => [$says(403, 'Forbidden: bot was blocked by the user'), 'existing_account', false],
            'down' => [$says(502, 'Bad Gateway'), 'approval_required', true],
            // It had only what was left of the time
            'too slow' => [fn () => throw new ConnectionException('cURL error 28'), 'approval_required', false],
        ];
    }

    #[DataProvider('plainRefusals')]
    public function test_the_plain_text_is_tried_once_and_its_answer_counts(\Closure $answer, string $step, bool $down): void
    {
        $this->customer(telegramId: self::CHAT);
        $this->telegramAnswer = fn (array $params) => isset($params['reply_markup'])
            ? Http::response(['ok' => false, 'error_code' => 400, 'description' => 'Bad Request: BUTTON_URL_INVALID'], 400)
            : $answer();

        $this->ask()->assertOk()->assertExactJson(self::SMS_ANSWER);
        $this->assertCount(2, $this->bot);
        $this->verifySms()->assertStatus(202)->assertJsonPath('data.reason', $step);

        $this->telegramAnswer = null;
        $this->ask()->assertOk()->assertJsonPath('data.channel', $down ? 'sms' : 'telegram');
    }

    /** Both tries together take no longer than one may (customer_app.bot_code.timeout) */
    public function test_the_plain_text_has_what_is_left_of_the_time(): void
    {
        $this->customer(telegramId: self::CHAT);
        $given = [];
        $refuseAfter = 0;
        $this->app->instance(TelegramBotApi::class, new class($given, $refuseAfter) extends TelegramBotApi
        {
            public function __construct(private array &$given, private int &$refuseAfter) {}

            public function isConfigured(): bool
            {
                return true;
            }

            public function call(string $method, array $params, ?array $attachment = null, ?float $timeout = null): Response
            {
                $this->given[] = $timeout;
                usleep($this->refuseAfter);

                return new Response(new \GuzzleHttp\Psr7\Response(isset($params['reply_markup']) ? 400 : 200, [], (string) json_encode(
                    isset($params['reply_markup']) ? ['ok' => false, 'description' => 'Bad Request: BUTTON_URL_INVALID'] : ['ok' => true])));
            }
        });

        $refuseAfter = 300_000;
        $this->ask()->assertOk()->assertJsonPath('data.channel', 'telegram');
        $this->assertCount(2, $given);
        $this->assertSame(2.5, $given[0]);
        $this->assertEqualsWithDelta(2.2, $given[1], 0.1);

        // Too little is left for an answer: the SMS, and nobody takes Telegram for being down
        $given = [];
        $refuseAfter = 1_700_000;
        $this->ask()->assertOk()->assertExactJson(self::SMS_ANSWER);
        $this->assertCount(1, $given);
        $refuseAfter = 0;
        $this->ask()->assertOk()->assertJsonPath('data.channel', 'telegram');
    }

    public function test_without_a_bot_name_there_is_no_link(): void
    {
        config(['services.telegram.bot_username' => null]);
        $this->customer(telegramId: self::CHAT);

        $this->ask()->assertOk()->assertJsonPath('data', ['code' => null, 'channel' => 'telegram', 'bot_url' => null]);
    }

    public function test_the_right_code_signs_in_at_once_and_the_holder_is_told(): void
    {
        $holder = $this->customer(telegramId: self::CHAT);
        $code = $this->botCode();

        $answer = $this->enter($code)->assertOk();
        $this->assertMatchesFixture('verify.200.known.json', $answer);
        $answer->assertJsonPath('data.user.id', $holder->id)->assertJsonPath('data.is_new_user', false);
        $this->as($answer->json('data.token'), 'GET', '/user')->assertOk();

        // The notice, with its button, which closes the session
        $notice = SignInNotice::sole();
        $this->assertNull($notice->answer, 'the install is in question, as after an SMS code: a code can be talked out of somebody');
        $last = $this->botMessages(self::CHAT)[1];
        $this->assertStringContainsString('yangi qurilmadan kirildi', $last['text']);
        $this->assertSame('nme:' . $notice->public_id, $last['reply_markup']['inline_keyboard'][0][0]['callback_data']);
        $this->assertTrue(app(SignInNotices::class)->pressNotMe($notice->public_id, self::CHAT));
        $this->as($answer->json('data.token'), 'GET', '/user')->assertUnauthorized();
    }

    /** What it proved is the account's Telegram, not the phone's SIM */
    public function test_it_does_not_renew_the_proof_of_the_phone(): void
    {
        foreach ([[self::PHONE, self::CHAT, User::PHONE_VIA_SMS], [self::OTHER_PHONE, '7301', User::PHONE_VIA_TELEGRAM]] as [$phone, $chat, $via]) {
            $holder = $this->customer($phone, $chat, $via, now()->subDays(200)->startOfSecond());
            $this->enter($this->botCode($phone, $chat), $phone)->assertOk()->assertJsonPath('data.user.id', $holder->id);

            $after = $holder->fresh();
            $this->assertTrue($after->phone_verified_at->equalTo($holder->phone_verified_at));
            $this->assertSame($via, $after->phone_verified_via);
            $this->assertSame($phone, $after->phone);
        }
    }

    public function test_only_the_marker_of_the_telegram_account_comes_back(): void
    {
        config(['account_deletion.marker_key' => str_repeat('marker-key-of-a-test-', 2)]);
        $holder = $this->customer(telegramId: self::CHAT);
        $markers = app(ErasedAccountMarkers::class);
        foreach (['phone_hmac' => $markers->hmac(self::PHONE), 'telegram_hmac' => $markers->telegramHmac(self::CHAT)] as $key => $hash) {
            DB::table(ErasedAccountMarkers::TABLE)->insert([$key => $hash, 'debt' => '0.00', 'cash_ban_until' => now()->addDays(9), 'promo_ids' => '{}',
                'expires_at' => now()->addDays(9), 'created_at' => now(), 'updated_at' => now()]);
        }

        $this->enter($this->botCode())->assertOk();

        $bound = fn (string $key) => DB::table(ErasedAccountMarkers::TABLE)->whereNotNull($key)->value('applied_user_id');
        $this->assertSame($holder->id, $bound('telegram_hmac'));
        $this->assertNull($bound('phone_hmac'), 'nobody proved the phone');
    }

    public function test_the_install_is_known_afterwards_but_nobody_vouched_for_it(): void
    {
        $this->customer(telegramId: self::CHAT);
        $this->enter($this->botCode())->assertOk();

        $link = DeviceAccountLink::sole();
        $this->assertNull($link->revoked_at);
        $this->assertFalse((bool) $link->vouched, 'keshbek waits its day (KeshbekHold), as after an SMS code');

        // Its session ran out: an SMS code gives it again, as on every known install
        $this->ask(channel: 'sms')->assertOk();
        $this->verifySms()->assertOk();
        // Another install is as new as ever
        $this->ask(channel: 'sms')->assertOk();
        $this->verifySms(self::OTHER_DEVICE)->assertStatus(202)->assertJsonPath('data.reason', 'approval_required');
    }

    // Everything else is an SMS

    /** @return array<string, array{\Closure(self): void}> */
    public static function noBotFor(): array
    {
        return [
            'an account without Telegram' => [function (self $t): void {
                $t->customer();
            }],
            'an unclaimed row' => [function (self $t): void {
                $t->customer(telegramId: 'temp_65a1');
            }],
            'two accounts' => [function (self $t): void {
                $t->customer(telegramId: self::CHAT);
                $t->customer(telegramId: '7301');
            }],
            'two accounts, one with Telegram' => [function (self $t): void {
                $t->customer(telegramId: self::CHAT);
                $t->customer();
            }],
            'a blocked account' => [function (self $t): void {
                $t->customer(telegramId: self::CHAT)->forceFill(['blocked_at' => now()])->save();
            }],
            'an erased account' => [function (self $t): void {
                $t->customer(telegramId: self::CHAT)->forceFill(['erased_at' => now()])->save();
            }],
            'a staff account' => [function (self $t): void {
                User::whereKey($t->customer(telegramId: self::CHAT)->id)->toBase()->update(['role' => UserRole::MANAGER->value]);
            }],
            'a platform account' => [function (self $t): void {
                User::whereKey($t->customer(telegramId: self::CHAT)->id)->toBase()->update(['role' => UserRole::SUPER_ADMIN->value, 'platform_role' => 'superadmin', 'platform_roles' => '["superadmin"]']);
            }],
            'a phone vouched for, not proved' => [function (self $t): void {
                $t->customer(telegramId: self::CHAT, via: User::PHONE_VIA_VOUCHED);
            }],
            'no bot token' => [function (self $t): void {
                $t->customer(telegramId: self::CHAT);
                config(['services.telegram.bot_token' => null]);
            }],
            'the switch off' => [function (self $t): void {
                $t->customer(telegramId: self::CHAT);
                config(['customer_app.bot_code.enabled' => false]);
            }],
        ];
    }

    #[DataProvider('noBotFor')]
    public function test_the_bot_is_not_asked_for(\Closure $given): void
    {
        $given($this);

        $this->ask()->assertOk()->assertExactJson(self::SMS_ANSWER);

        $this->assertSame([], $this->bot);
        $this->assertSame(1, $this->smsCount());
        $this->assertSame(0, PhoneVerification::whereNotNull('purpose')->count());
    }

    public function test_a_phone_that_was_only_typed_reaches_nobodys_telegram(): void
    {
        $planted = $this->customer(telegramId: self::CHAT);
        $planted->forceFill(['phone_verified_at' => null])->save();

        $this->ask()->assertOk()->assertExactJson(self::SMS_ANSWER);
        $this->assertSame([], $this->bot);
    }

    public function test_the_app_switched_off_keeps_the_bot_quiet(): void
    {
        $this->customer(telegramId: self::CHAT);
        $code = $this->botCode();
        config(['customer_app.enabled' => false]);

        $this->ask()->assertOk()->assertExactJson(self::SMS_ANSWER);
        $this->assertCount(1, $this->botCodes());
        $this->enter($code)->assertStatus(403)->assertJsonPath('data.reason', 'customer_app_off');
    }

    public function test_the_reviewers_phones_get_neither(): void
    {
        config(['customer_app.review.enabled' => true, 'customer_app.review.phone' => self::PHONE, 'customer_app.review.code' => '424242']);
        $review = $this->customer(telegramId: self::CHAT);
        $review->forceFill(['is_app_review' => true])->save();

        $this->ask()->assertOk()->assertExactJson(self::SMS_ANSWER);
        $this->assertSame([], $this->bot);
        $this->assertSame(0, $this->smsCount());
        // Their permanent code is no code of the bot
        $this->assertRefused($this->enter('424242'));
    }

    public function test_sms_asked_for_never_goes_through_the_bot(): void
    {
        $this->customer(telegramId: self::CHAT);

        $this->ask(channel: 'sms')->assertOk()->assertExactJson(CustomerContractTest::fixture('send-code.200.sms.json'));
        $this->assertSame([], $this->bot);
        $this->assertSame(1, $this->smsCount());
    }

    public function test_without_the_flag_everything_is_as_before(): void
    {
        $this->customer(telegramId: self::CHAT);

        $this->ask(channel: null)->assertOk()->assertExactJson(CustomerContractTest::fixture('send-code.200.json'));
        $this->anonymous('/auth/phone/send-code', ['phone' => self::PHONE])->assertOk()->assertExactJson(CustomerContractTest::fixture('send-code.200.json'));
        $this->assertSame([], $this->bot);
        $this->assertSame(2, $this->smsCount());

        $this->verifySms()->assertStatus(202)->assertJsonPath('data.reason', 'approval_required');
    }

    public function test_the_flag_belongs_to_the_customer_app(): void
    {
        $this->customer(telegramId: self::CHAT);

        $this->anonymous('/auth/phone/send-code', ['phone' => self::PHONE, 'channel' => 'auto'])->assertStatus(422)->assertJsonValidationErrors('channel');
        $this->ask(channel: 'telegram')->assertStatus(422)->assertJsonValidationErrors('channel');
        $staff = ['phone' => self::PHONE, 'code' => '123456', 'account' => 'staff', 'device' => ['type' => 'web'], 'channel' => 'telegram'];
        $this->anonymous('/auth/phone/verify', $staff)->assertStatus(422)->assertJsonValidationErrors('channel');
        $this->anonymous('/auth/phone/verify', ['phone' => self::PHONE, 'code' => '123456', 'device' => $this->device(), 'channel' => 'sms'])->assertStatus(422)->assertJsonValidationErrors('channel');

        $this->assertSame([], $this->bot);
        $this->assertSame(0, $this->smsCount());
    }

    /** Asking proves nothing, so it changes no account (candidates() takes an old proof away) */
    public function test_asking_takes_no_old_proof_away(): void
    {
        $old = $this->customer(provedAt: now()->subDays(181));

        $this->ask()->assertOk()->assertExactJson(self::SMS_ANSWER);
        $this->assertNotNull($old->fresh()->phone_verified_at);

        // It does not count as a second account either, as at the sign-in itself
        $this->customer(telegramId: self::CHAT);
        $this->botCode();
        $this->assertNotNull($old->fresh()->phone_verified_at);
    }

    public function test_an_unknown_phone_is_answered_like_an_account_without_telegram(): void
    {
        $this->customer();
        $known = $this->ask()->assertOk();
        $unknown = $this->ask(self::OTHER_PHONE)->assertOk();
        config(['customer_app.unknown_sms.per_day' => 0]);
        $silent = $this->ask('+998901239999')->assertOk();

        $this->assertSame($known->getContent(), $unknown->getContent());
        $this->assertSame($known->getContent(), $silent->getContent());
        $this->assertSame(self::SMS_ANSWER, $known->json());
        $this->assertSame([1, 1, 0], [$this->smsCount(), $this->smsCount(self::OTHER_PHONE), $this->smsCount('+998901239999')]);
    }

    /** @return array<string, array{\Closure(): mixed, bool}> what Telegram did; whether it said that nobody can write to this person */
    public static function telegramFailures(): array
    {
        $says = fn (int $status, string $description) => fn () => Http::response(['ok' => false, 'error_code' => $status, 'description' => $description], $status);

        return [
            'blocked' => [$says(403, 'Forbidden: bot was blocked by the user'), true],
            'deactivated' => [$says(403, 'Forbidden: user is deactivated'), true],
            'never started' => [$says(403, "Forbidden: bot can't initiate conversation with a user"), true],
            'chat not found' => [$says(400, 'Bad Request: chat not found'), true],
            'another 400' => [$says(400, 'Bad Request: message text is empty'), false],
            'another 403' => [$says(403, 'Forbidden: something new'), false],
            'bad token' => [$says(401, 'Unauthorized'), false],
            'too many requests' => [$says(429, 'Too Many Requests: retry after 5'), false],
            'down' => [$says(502, 'Bad Gateway'), false],
            'a timeout' => [fn () => throw new ConnectionException('cURL error 28 for https://api.telegram.org/bot123456:customer-app-test/sendMessage'), false],
            'a proxy that says 403' => [fn () => Http::response('<html>bot was blocked by the user</html>', 403), false],
            'the words without Telegram\'s own `ok`' => [fn () => Http::response(['description' => 'Forbidden: bot was blocked by the user'], 403), false],
            '200 and not ok' => [fn () => Http::response(['ok' => false], 200), false],
            '200 of somebody else' => [fn () => Http::response('<html></html>', 200), false],
        ];
    }

    #[DataProvider('telegramFailures')]
    public function test_when_telegram_does_not_take_it_the_code_goes_by_sms(\Closure $answer, bool $unreachable): void
    {
        $holder = $this->customer(telegramId: self::CHAT);
        $this->telegramAnswer = $answer;

        $this->ask()->assertOk()->assertExactJson(self::SMS_ANSWER);
        $this->assertCount(1, $this->botCodes());
        $this->assertSame(1, $this->smsCount());
        $this->assertSame(1, RateLimiter::attempts('otp-global:day'));

        // The code Telegram was given opens nothing, even if it arrives after all
        $this->telegramAnswer = null;
        $this->assertRefused($this->enter($this->botCodes()[0]));

        // The SMS code: the question when Telegram itself said the person cannot be written to, else the confirmation
        $step = $this->verifySms()->assertStatus(202)->assertJsonPath('data.reason', $unreachable ? 'existing_account' : 'approval_required');
        if ($unreachable) {
            $this->assertMatchesFixture('verify.202.existing_account.json', $step);
            $this->anonymous('/auth/phone/claim', ['claim_token' => $step->json('data.claim_token'), 'answer' => 'mine'])
                ->assertOk()->assertJsonPath('data.user.id', $holder->id);
            $this->assertNull(SignInNotice::sole()->answer);
            $this->assertFalse((bool) DeviceAccountLink::sole()->vouched);
        }
    }

    // Telegram is down: a request that waits for it holds a worker of the pool where orders are placed

    /** @return array<string, array{\Closure(): mixed, int}> what Telegram did; for how many seconds it is left alone */
    public static function outages(): array
    {
        $tooMany = fn (mixed $after) => fn () => Http::response(['ok' => false, 'error_code' => 429, 'description' => 'Too Many Requests', 'parameters' => ['retry_after' => $after]], 429);

        return [
            'a timeout' => [fn () => throw new ConnectionException('cURL error 28'), 45],
            '502' => [fn () => Http::response('<html></html>', 502), 45],
            '500 of its own' => [fn () => Http::response(['ok' => false, 'error_code' => 500, 'description' => 'Internal Server Error'], 500), 45],
            'too many requests' => [$tooMany(7), 7],
            'too many requests, for an hour' => [$tooMany(3600), 60],
            'too many requests, nobody knows for how long' => [fn () => Http::response('', 429), 45],
        ];
    }

    #[DataProvider('outages')]
    public function test_while_telegram_is_down_nobody_waits_for_it(\Closure $answer, int $seconds): void
    {
        $this->freezeTime();
        $this->customer(telegramId: self::CHAT);
        $this->customer(self::OTHER_PHONE, '7301');
        $this->telegramAnswer = $answer;
        $this->ask()->assertOk()->assertExactJson(self::SMS_ANSWER);
        $this->assertCount(1, $this->bot);

        // Nobody's request asks it, and no account pays for that
        $this->telegramAnswer = null;
        $this->travel($seconds - 1)->seconds();
        $this->ask()->assertOk()->assertExactJson(self::SMS_ANSWER);
        $this->ask(self::OTHER_PHONE)->assertOk()->assertExactJson(self::SMS_ANSWER);
        $this->assertCount(1, $this->bot);
        $this->assertSame([2, 1], [$this->smsCount(), $this->smsCount(self::OTHER_PHONE)]);

        // An outage says nothing about the holder: the confirmation stays
        $this->verifySms()->assertStatus(202)->assertJsonPath('data.reason', 'approval_required');

        $this->travel(2)->seconds();
        $this->botCode(self::OTHER_PHONE, '7301');
    }

    /** What Telegram said to one person is no outage */
    public function test_a_refusal_for_one_person_keeps_the_bot_for_the_others(): void
    {
        $this->customer(telegramId: self::CHAT);
        $this->customer(self::OTHER_PHONE, '7301');
        foreach ([[403, 'Forbidden: bot was blocked by the user'], [400, 'Bad Request: message text is empty'], [403, 'Forbidden: something new']] as [$status, $words]) {
            $this->telegramSays($status, $words);
            $this->ask()->assertOk()->assertExactJson(self::SMS_ANSWER);
        }
        $this->telegramAnswer = null;
        $this->botCode(self::OTHER_PHONE, '7301');
    }

    // SMS after a blocked bot (rule 6)

    /** A stranger who asks again and again must not use up what says that the holder blocked the bot */
    public function test_what_telegram_refused_does_not_count_against_the_account(): void
    {
        $this->customer(telegramId: self::CHAT);
        $this->blockTheBot();
        foreach (range(1, 12) as $i) {
            $this->ask(ip: "10.8.1.{$i}")->assertOk()->assertExactJson(self::SMS_ANSWER);
            $this->travel($i % 4 === 0 ? 61 : 1)->minutes();
        }

        $this->ask()->assertOk();
        $this->assertCount(13, $this->botCodes());
        $this->verifySms()->assertStatus(202)->assertJsonPath('data.reason', 'existing_account');

        // Let in again, the holder has all of the hour's five
        $this->telegramAnswer = null;
        foreach (range(1, 5) as $i) {
            $this->botCode();
        }
        $this->ask()->assertOk()->assertExactJson(self::SMS_ANSWER);
    }

    public function test_it_lives_as_long_as_the_newest_sms_code(): void
    {
        $this->customer(telegramId: self::CHAT);
        $this->blockTheBot();
        $this->ask()->assertOk();
        $this->travel(240)->seconds();
        $this->ask(channel: 'sms')->assertOk();
        $this->travel(240)->seconds();
        $this->verifySms()->assertStatus(202)->assertJsonPath('data.reason', 'existing_account');

        // The same when the bot was not asked at all
        $this->ask()->assertOk();
        $this->travel(240)->seconds();
        $this->customer(self::OTHER_PHONE, '7301');
        $this->telegramSays(502, 'Bad Gateway');
        $this->ask(self::OTHER_PHONE)->assertOk();
        $this->ask()->assertOk();
        $this->travel(240)->seconds();
        $this->verifySms(self::OTHER_DEVICE)->assertStatus(202)->assertJsonPath('data.reason', 'existing_account');
    }

    public function test_the_question_is_asked_once_and_for_the_life_of_the_code(): void
    {
        $this->customer(telegramId: self::CHAT);
        $this->blockTheBot();

        // Spent with the code it was about
        $this->ask()->assertOk();
        $this->verifySms()->assertStatus(202)->assertJsonPath('data.reason', 'existing_account');
        $this->ask(channel: 'sms')->assertOk();
        $this->verifySms()->assertStatus(202)->assertJsonPath('data.reason', 'approval_required');

        // And gone with it
        $this->ask()->assertOk();
        $this->travel(PhoneOtpService::CODE_TTL_SECONDS + 1)->seconds();
        $this->ask(channel: 'sms')->assertOk();
        $this->verifySms()->assertStatus(202)->assertJsonPath('data.reason', 'approval_required');
    }

    public function test_pressing_sms_oneself_keeps_the_telegram_confirmation(): void
    {
        $this->customer(telegramId: self::CHAT);
        $this->botCode();
        $this->ask(channel: 'sms')->assertOk();

        $this->verifySms()->assertStatus(202)->assertJsonPath('data.reason', 'approval_required');
    }

    public function test_the_newest_word_of_telegram_counts(): void
    {
        $this->customer(telegramId: self::CHAT);

        // Blocked, then no answer, or one about something else: that is no word about the holder. What Telegram said before
        // it still holds, or an outage would leave them with a confirmation in the bot they blocked
        foreach ([fn () => throw new ConnectionException('cURL error 28'), fn () => Http::response('', 502), fn () => Http::response(['ok' => false, 'description' => 'Forbidden: something new'], 403)] as $noWord) {
            $this->blockTheBot();
            $this->ask()->assertOk();
            $this->travel(61)->seconds();
            $this->telegramAnswer = $noWord;
            $this->ask()->assertOk();
            $this->travel(61)->seconds();
            $this->verifySms()->assertStatus(202)->assertJsonPath('data.reason', 'existing_account');
        }

        // Blocked, then let in again: Telegram took a message, so the confirmation comes too
        $this->blockTheBot();
        $this->ask()->assertOk();
        $this->telegramAnswer = null;
        $this->botCode();
        $this->verifySms()->assertStatus(202)->assertJsonPath('data.reason', 'approval_required');
    }

    public function test_it_is_remembered_for_that_account_and_that_telegram_only(): void
    {
        $holder = $this->customer(telegramId: self::CHAT);
        $this->customer(self::OTHER_PHONE, '7301');
        $this->blockTheBot();
        $this->ask()->assertOk();

        $this->telegramAnswer = null;
        $this->ask(self::OTHER_PHONE, 'sms')->assertOk();
        $this->verifySms(phone: self::OTHER_PHONE)->assertStatus(202)->assertJsonPath('data.reason', 'approval_required');

        // The account has another Telegram now: that one can be asked
        $holder->forceFill(['telegram_id' => '7302'])->save();
        $this->verifySms()->assertStatus(202)->assertJsonPath('data.reason', 'approval_required');
    }

    /** "It was not me", and then the bot blocked: whoever has the SMS codes must not be the one who is asked */
    public function test_a_holder_who_refused_a_sign_in_today_is_not_passed_over(): void
    {
        $this->customer(telegramId: self::CHAT);
        $this->ask(channel: 'sms')->assertOk();
        $this->verifySms()->assertStatus(202)->assertJsonPath('data.reason', 'approval_required');
        $this->assertSame(SignInApproval::DENIED, $this->press(self::CHAT, 'n'));

        // Another install id does not help the refused one
        $this->blockTheBot();
        $this->ask()->assertOk();
        $this->verifySms(self::OTHER_DEVICE)->assertStatus(202)->assertJsonPath('data.reason', 'approval_required');

        $this->travel(25)->hours();
        $this->ask()->assertOk();
        $this->verifySms(self::OTHER_DEVICE)->assertStatus(202)->assertJsonPath('data.reason', 'existing_account');
    }

    public function test_a_holder_who_pressed_not_me_under_a_notice_today_is_not_passed_over(): void
    {
        $this->customer(telegramId: self::CHAT);
        $this->enter($this->botCode())->assertOk();
        $this->assertTrue(app(SignInNotices::class)->pressNotMe(SignInNotice::sole()->public_id, self::CHAT));

        $this->blockTheBot();
        $this->ask()->assertOk();
        $this->verifySms()->assertStatus(202)->assertJsonPath('data.reason', 'approval_required');
    }

    public function test_a_chosen_account_of_several_is_confirmed_in_telegram_as_ever(): void
    {
        $this->customer(telegramId: self::CHAT);
        $this->blockTheBot();
        $this->ask()->assertOk();
        // A second account appears before the code is typed
        $this->customer();

        $choice = $this->verifySms()->assertStatus(409)->json('data');
        $this->anonymous('/auth/phone/select-account', ['selection_token' => $choice['selection_token'], 'ref' => $choice['accounts'][0]['ref']])
            ->assertStatus(202)->assertJsonPath('data.reason', 'approval_required');
    }

    // Which code opens what

    public function test_an_sms_code_is_no_code_of_the_bot_and_the_other_way_round(): void
    {
        $this->customer(telegramId: self::CHAT);
        $bot = $this->botCode();
        $this->ask(channel: 'sms')->assertOk();
        $sms = end($this->sms[self::PHONE]);
        if ($bot === $sms) {
            $this->markTestSkipped('one in a million');
        }

        $this->assertRefused($this->enter($sms));
        $this->assertRefused($this->verify(code: $bot));
        // Neither spent the other
        $this->verify(code: $sms)->assertStatus(202)->assertJsonPath('data.reason', 'approval_required');
        $this->enter($bot)->assertOk();
    }

    public function test_the_bots_code_proves_no_phone_and_signs_in_no_employee(): void
    {
        $holder = $this->customer(telegramId: self::CHAT);
        $code = $this->botCode();

        $this->anonymous('/auth/phone/verify', ['phone' => self::PHONE, 'code' => $code, 'account' => 'staff', 'device' => ['type' => 'web', 'uuid' => self::OTHER_DEVICE]])->assertStatus(422);
        $token = $holder->createToken('mini-app')->plainTextToken;
        $this->as($token, 'POST', '/phone/verify-code', ['phone' => self::PHONE, 'code' => $code])->assertStatus(422);

        $this->enter($code)->assertOk();
    }

    public function test_the_code_opens_only_the_account_of_its_phone(): void
    {
        $this->customer(telegramId: self::CHAT);
        $this->customer(self::OTHER_PHONE, '7301');
        $mine = $this->botCode();
        $this->botCode(self::OTHER_PHONE, '7301');

        $this->assertRefused($this->enter($mine, self::OTHER_PHONE));
        $this->assertRefused($this->enter($mine, '+998901239999'));
    }

    /** @return array<string, array{\Closure(self, User): void, 1?: int}> what happens between the message and the typing */
    public static function meanwhile(): array
    {
        return [
            'a second account proves the phone' => [function (self $t): void {
                $t->customer();
            }],
            'the proof moved to a new account' => [function (self $t, User $holder): void {
                app(AccountLinkingService::class)->startAfresh(self::PHONE, $holder);
            }],
            'the phone moved to another account with Telegram' => [function (self $t, User $holder): void {
                $holder->forceFill(['phone_verified_at' => null])->save();
                $t->customer(telegramId: '7302');
            }],
            'the account has another phone' => [function (self $t, User $holder): void {
                app(AccountLinkingService::class)->proveBySms($holder, self::OTHER_PHONE);
            }],
            'the account has another Telegram' => [function (self $t, User $holder): void {
                $holder->forceFill(['telegram_id' => '7303'])->save();
            }],
            'the account has no Telegram' => [function (self $t, User $holder): void {
                $holder->forceFill(['telegram_id' => null])->save();
            }],
            'the same Telegram on another account' => [function (self $t, User $holder): void {
                $holder->forceFill(['phone_verified_at' => null, 'telegram_id' => null])->save();
                $t->customer(telegramId: self::CHAT);
            }],
            'the account is erased' => [function (self $t, User $holder): void {
                $holder->forceFill(['erased_at' => now()])->save();
            }],
            'the account became an employee' => [function (self $t, User $holder): void {
                User::whereKey($holder->id)->toBase()->update(['role' => UserRole::MANAGER->value]);
            }],
            'the reviewers have it' => [function (self $t, User $holder): void {
                $holder->forceFill(['is_app_review' => true])->save();
            }],
        ];
    }

    #[DataProvider('meanwhile')]
    public function test_the_code_is_dead_when(\Closure $happens): void
    {
        $holder = $this->customer(telegramId: self::CHAT);
        $code = $this->botCode();
        $happens($this, $holder);

        $this->assertRefused($this->enter($code));
    }

    /** The same between the check of the code and the session (the account's row is read again under its lock) */
    #[DataProvider('meanwhile')]
    public function test_nothing_is_opened_when_at_the_last_moment(\Closure $happens): void
    {
        $holder = $this->customer(telegramId: self::CHAT);
        $code = $this->botCode();
        $this->app->instance(BotCode::class, new class($this->app->make(PhoneOtpService::class), $this->app->make(AccountLinkingService::class), $this->app->make(TelegramBotApi::class), fn () => $happens($this, $holder)) extends BotCode
        {
            public function __construct(PhoneOtpService $otp, AccountLinkingService $linking, TelegramBotApi $api, private \Closure $then)
            {
                parent::__construct($otp, $linking, $api);
            }

            public function fits(?User $user, string $phone, string $code): bool
            {
                $fits = parent::fits($user, $phone, $code);
                ($this->then)();

                return $fits;
            }
        });

        $this->assertRefused($this->enter($code));
    }

    public function test_an_account_blocked_meanwhile_is_told_so_after_the_right_code_only(): void
    {
        $holder = $this->customer(telegramId: self::CHAT);
        $code = $this->botCode();
        $holder->forceFill(['blocked_at' => now()])->save();

        $this->assertRefused($this->enter($this->other($code)));
        $this->enter($code)->assertStatus(403)->assertJsonPath('data.reason', 'account_blocked');
        $this->assertSame(0, PersonalAccessToken::count());
    }

    public function test_a_code_counts_once(): void
    {
        $this->customer(telegramId: self::CHAT);
        $first = $this->botCode();
        $second = $this->botCode();
        $this->enter($first)->assertOk();

        $this->enter($first, uuid: self::OTHER_DEVICE)->assertStatus(422);
        $this->enter($second, uuid: self::OTHER_DEVICE)->assertStatus(422);
        $this->assertSame(1, PersonalAccessToken::count());
    }

    public function test_the_switch_turned_off_kills_the_codes_on_their_way(): void
    {
        $this->customer(telegramId: self::CHAT);
        $code = $this->botCode();
        config(['customer_app.bot_code.enabled' => false]);

        $this->assertRefused($this->enter($code), 'code_expired');
        $this->assertRefused($this->enter($code, '+998901239999'), 'code_expired');
    }

    public function test_the_switch_turned_off_brings_the_telegram_confirmation_back(): void
    {
        $this->customer(telegramId: self::CHAT);
        $this->blockTheBot();
        $this->ask()->assertOk();
        config(['customer_app.bot_code.enabled' => false]);

        $this->verifySms()->assertStatus(202)->assertJsonPath('data.reason', 'approval_required');
    }

    public function test_an_install_that_says_nothing_of_itself_is_refused_and_spends_nothing(): void
    {
        $this->customer(telegramId: self::CHAT);
        $code = $this->botCode();

        $this->anonymous('/auth/phone/verify', ['phone' => self::PHONE, 'code' => $code, 'channel' => 'telegram'])->assertStatus(422)->assertJsonPath('data.reason', 'device_required');
        $this->enter($code)->assertOk();
    }

    // Guesses

    public function test_a_code_takes_five_guesses(): void
    {
        $this->customer(telegramId: self::CHAT);
        $code = $this->botCode();

        for ($i = 0; $i < 4; $i++) {
            $this->assertRefused($this->enter($this->other($code)));
        }
        $this->assertRefused($this->enter($this->other($code)), 'code_expired');
        $this->assertRefused($this->enter($code), 'code_expired');
    }

    public function test_a_code_lives_five_minutes(): void
    {
        $this->customer(telegramId: self::CHAT);
        $code = $this->botCode();
        $this->travel(PhoneOtpService::CODE_TTL_SECONDS + 1)->seconds();

        $this->assertRefused($this->enter($code), 'code_expired');
    }

    public function test_the_guesses_of_a_day_have_an_end_and_are_not_the_sms_codes(): void
    {
        config(['auth.phone_verification.max_attempts_per_day' => 3]);
        $this->customer(telegramId: self::CHAT);
        $code = $this->botCode();
        foreach (range(1, 3) as $guess) {
            $this->assertRefused($this->enter($this->other($code)));
        }
        $this->assertRefused($this->enter($code));

        // No more codes that cannot fit: the SMS, whose guesses are all there
        $this->ask()->assertOk()->assertExactJson(self::SMS_ANSWER);
        $this->assertCount(1, $this->botCodes());
        $this->verifySms()->assertStatus(202)->assertJsonPath('data.reason', 'approval_required');
    }

    public function test_guesses_at_the_sms_code_take_none_from_the_bots(): void
    {
        config(['auth.phone_verification.max_attempts_per_day' => 3]);
        $this->customer(telegramId: self::CHAT);
        $this->ask(channel: 'sms')->assertOk();
        foreach (range(1, 3) as $guess) {
            $this->verify(code: $this->other(end($this->sms[self::PHONE])))->assertStatus(422);
        }

        $this->enter($this->botCode())->assertOk();
    }

    /** `code_expired` is said from what the caller did, never from what is there */
    public function test_a_stranger_learns_nothing_from_the_refusals(): void
    {
        $this->customer(telegramId: self::CHAT);
        $code = $this->botCode();
        $wrong = $this->other($code);

        $same = $this->enter($wrong, ip: '10.8.9.9')->assertStatus(422)->getContent();
        $this->travel(PhoneOtpService::CODE_TTL_SECONDS + 1)->seconds();
        $this->assertSame($same, $this->enter($wrong, ip: '10.8.9.9')->assertStatus(422)->getContent());
        $this->assertSame($same, $this->enter($wrong, '+998901239999', ip: '10.8.9.9')->assertStatus(422)->getContent());
    }

    // Limits

    public function test_a_stranger_cannot_flood_the_holders_telegram(): void
    {
        config(['customer_app.unknown_sms.per_address_per_day' => 0]);
        $this->customer(telegramId: self::CHAT);
        $channels = fn (int $times) => array_map(fn (int $i) => $this->ask(ip: "10.8.1.{$i}")->assertOk()->json('data.channel'), range(1, $times));

        $this->assertSame([...array_fill(0, 5, 'telegram'), 'sms', 'sms'], $channels(7), 'five an hour');
        $this->travel(61)->minutes();
        $this->assertSame([...array_fill(0, 5, 'telegram'), 'sms'], $channels(6));
        $this->travel(61)->minutes();
        $this->assertSame(['sms'], $channels(1), 'ten a day');
        $this->assertCount(10, $this->botMessages(self::CHAT));
        $this->assertSame(4, $this->smsCount());

        // Past them nothing is known about the bot: the confirmation stays
        $this->verifySms()->assertStatus(202)->assertJsonPath('data.reason', 'approval_required');

        // Another account is not held back
        $this->customer(self::OTHER_PHONE, '7301');
        $this->botCode(self::OTHER_PHONE, '7301');
    }

    /** @return array<string, array{string, int}> */
    public static function ceilings(): array
    {
        return ['a minute' => ['platform_per_minute', 60], 'a day' => ['platform_per_day', 86400]];
    }

    #[DataProvider('ceilings')]
    public function test_the_platforms_codes_have_a_ceiling_and_past_it_the_sms_goes(string $limit, int $seconds): void
    {
        config(["customer_app.bot_code.{$limit}" => 2, 'customer_app.bot_code.per_day' => 3]);
        $warnings = [];
        Event::listen(MessageLogged::class, function (MessageLogged $event) use (&$warnings): void {
            $warnings[] = $event->message;
        });
        $first = $this->customer(telegramId: self::CHAT);
        $this->customer(self::OTHER_PHONE, '7301');
        $this->botCode();
        $this->botCode(self::OTHER_PHONE, '7301');

        foreach (range(1, 4) as $i) {
            $this->ask()->assertOk()->assertExactJson(self::SMS_ANSWER);
        }
        $this->assertCount(2, $this->bot);
        $this->assertSame(1, count(array_filter($warnings, fn (string $line) => str_contains($line, 'customer_app.bot_code') && str_contains($line, 'used up'))), 'said once');
        // Not held against the account, which gets its codes again afterwards
        $this->assertSame(1, RateLimiter::attempts('auth:bot-code:day:' . $first->id));
        $this->travel($seconds + 1)->seconds();
        $this->botCode();
    }

    /** A stranger with a few phones whose holders blocked the bot must not take it from everybody else */
    #[DataProvider('ceilings')]
    public function test_what_telegram_refused_does_not_count_against_the_platform(string $limit): void
    {
        config(["customer_app.bot_code.{$limit}" => 2]);
        $this->freezeTime();
        $this->customer(telegramId: self::CHAT);
        $this->customer(self::OTHER_PHONE, '7301');
        $this->blockTheBot();
        foreach (range(1, 6) as $i) {
            $this->ask()->assertOk()->assertExactJson(self::SMS_ANSWER);
        }
        $this->assertCount(6, $this->bot, 'the bot was asked every time');

        $this->telegramAnswer = null;
        $this->botCode(self::OTHER_PHONE, '7301');
        $this->botCode(self::OTHER_PHONE, '7301');
        $this->ask(self::OTHER_PHONE)->assertOk()->assertExactJson(self::SMS_ANSWER);
    }

    public function test_most_of_the_days_codes_used_is_said_once(): void
    {
        config(['customer_app.bot_code.platform_per_day' => 5]);
        Log::spy();
        $this->customer(telegramId: self::CHAT);
        foreach (range(1, 3) as $i) {
            $this->botCode();
        }
        // The fourth, given back and taken again
        $this->blockTheBot();
        $this->ask()->assertOk();
        $this->ask()->assertOk();
        $this->telegramAnswer = null;
        $this->botCode();
        Log::shouldHaveReceived('warning')->once()->withArgs(fn (string $message) => str_contains($message, '80%'));
    }

    public function test_the_platforms_sms_budget_does_not_hold_the_bot_back_but_the_fallback(): void
    {
        config(['auth.phone_verification.global_per_minute' => 1]);
        $this->ask('+998901239999')->assertOk();
        $this->customer(telegramId: self::CHAT);

        $this->botCode();
        $this->blockTheBot();
        $this->ask()->assertStatus(429);
    }

    // The minute of a phone: one SMS and one code of the bot (OtpSendLimits), with the route's own limits on

    private function withTheLimits(): void
    {
        $this->minutes = true;
        $this->withMiddleware(ThrottleRequests::class);
        $this->freezeTime();
    }

    private function assertWaits(TestResponse $response, int $seconds = 60): void
    {
        $response->assertStatus(429)->assertHeader('Retry-After', $seconds)->assertHeader('X-RateLimit-Remaining', 0)
            ->assertJsonPath('message', "Juda ko'p urinish. Iltimos, " . ($seconds >= 60 ? '1 daqiqadan' : "{$seconds} soniyadan") . " so'ng qayta urinib ko'ring.");
    }

    public function test_after_the_bot_one_sms_can_be_asked_for_at_once(): void
    {
        $this->withTheLimits();
        $this->customer(telegramId: self::CHAT);
        $this->ask()->assertOk()->assertJsonPath('data.channel', 'telegram');

        $this->ask(channel: 'sms', ip: '10.8.0.2')->assertOk()->assertExactJson(self::SMS_ANSWER);
        $this->travel(20)->seconds();
        $this->assertWaits($this->ask(channel: 'sms', ip: '10.8.0.3'), 40);
        $this->assertWaits($this->ask(channel: null), 40);
        $this->assertWaits($this->ask(), 40);
        $this->assertSame([1, 1], [$this->smsCount(), count($this->botCodes())]);

        // Chosen by the person: the holder is still asked in Telegram
        $this->verifySms()->assertStatus(202)->assertJsonPath('data.reason', 'approval_required');

        $this->travel(41)->seconds();
        $this->ask()->assertOk()->assertJsonPath('data.channel', 'telegram');
        $this->ask(channel: 'sms')->assertOk();
        $this->assertSame([2, 2], [$this->smsCount(), count($this->botCodes())]);
    }

    public function test_after_the_bot_there_is_no_second_code_of_the_bot(): void
    {
        $this->withTheLimits();
        $this->customer(telegramId: self::CHAT);
        $this->ask()->assertOk()->assertJsonPath('data.channel', 'telegram');

        $this->assertWaits($this->ask(ip: '10.8.0.2'));
        $this->assertSame([0, 1], [$this->smsCount(), count($this->botCodes())]);
    }

    public function test_an_sms_the_bot_fell_back_to_is_the_sms_of_the_minute(): void
    {
        $this->withTheLimits();
        $this->customer(telegramId: self::CHAT);
        $this->blockTheBot();
        $this->ask()->assertOk()->assertExactJson(self::SMS_ANSWER);

        $this->assertWaits($this->ask(channel: 'sms'));
        $this->assertWaits($this->ask());
        // A caller without `channel`, and a person signed in, count on the same SMS
        $this->assertWaits($this->ask(channel: null));
        $token = $this->customer(self::OTHER_PHONE)->createToken('mini-app')->plainTextToken;
        $this->as($token, 'POST', '/phone/send-code', ['phone' => self::PHONE])->assertStatus(429);
        $this->assertSame(1, $this->smsCount());
    }

    public function test_an_sms_without_channel_is_the_sms_of_the_minute_too(): void
    {
        $this->withTheLimits();
        $this->customer(telegramId: self::CHAT);
        $this->ask(channel: null)->assertOk();
        $this->assertWaits($this->ask(channel: 'sms'));

        // The bot may still send its one; it is no way to a second SMS
        $this->blockTheBot();
        $this->assertWaits($this->ask());
        $this->assertSame(1, $this->smsCount());
    }

    /** The bot's minute began with the refused request: `auto` can be asked again only when both are over */
    public function test_the_refusal_says_when_the_same_request_goes_through(): void
    {
        $this->withTheLimits();
        $this->customer(telegramId: self::CHAT);
        $this->blockTheBot();
        $this->ask(channel: null)->assertOk();
        $this->travel(20)->seconds();
        $this->assertWaits($this->ask());
        $this->assertWaits($this->ask(channel: 'sms'), 40);

        $this->travel(60)->seconds();
        $this->ask()->assertOk()->assertExactJson(self::SMS_ANSWER);
    }

    public function test_a_refused_request_costs_none_of_the_hours_five(): void
    {
        $this->withTheLimits();
        $this->customer(telegramId: self::CHAT);
        $this->blockTheBot();
        foreach (range(1, 5) as $i) {
            $this->ask(channel: null)->assertOk();
            if ($i < 5) {
                $this->assertWaits($this->ask());
            }
            $this->travel(61)->seconds();
        }
        $this->assertSame(5, $this->smsCount());
        $this->assertWaitsLong($this->ask(channel: null));
    }

    /** The word opens nothing on the other route: POST /phone/send-code always ends in an SMS */
    public function test_channel_is_no_way_round_the_minute_of_the_other_route(): void
    {
        $this->withTheLimits();
        $this->customer(telegramId: self::CHAT);
        $this->ask(channel: 'sms')->assertOk();
        $token = $this->customer(self::OTHER_PHONE)->createToken('mini-app')->plainTextToken;

        $this->as($token, 'POST', '/phone/send-code', ['phone' => self::PHONE, 'client' => 'customer_mobile', 'channel' => 'auto'])->assertStatus(429);
        $this->assertSame(1, $this->smsCount());
    }

    public function test_the_hour_of_the_phone_counts_both(): void
    {
        $this->withTheLimits();
        $this->customer(telegramId: self::CHAT);
        foreach (range(1, 2) as $round) {
            $this->ask()->assertOk()->assertJsonPath('data.channel', 'telegram');
            $this->ask(channel: 'sms')->assertOk();
            $this->travel(61)->seconds();
        }
        $this->ask()->assertOk();

        $this->assertWaitsLong($this->ask(channel: 'sms'));
        $this->assertSame([2, 3], [$this->smsCount(), count($this->botCodes())]);
    }

    private function assertWaitsLong(TestResponse $response): void
    {
        $this->assertGreaterThan(3000, (int) $response->assertStatus(429)->headers->get('Retry-After'));
    }

    /** What a caller sees of an unknown phone and of an account without Telegram, request by request */
    public function test_the_minute_says_nothing_about_the_phone(): void
    {
        $this->withTheLimits();
        config(['customer_app.unknown_sms.per_day' => 0]);
        $this->customer();
        $seen = fn (string $phone, string $ip) => array_map(function (string $channel) use ($phone, $ip) {
            $response = $this->ask($phone, $channel, $ip);
            $headers = $response->headers->all();
            unset($headers['date'], $headers['x-request-id']);
            ksort($headers);

            return [$response->status(), $response->getContent(), $headers];
        }, ['auto', 'sms', 'auto']);

        $known = $seen(self::PHONE, '10.8.0.4');
        $this->assertSame([200, 429, 429], array_column($known, 0));
        $this->assertSame($known, $seen(self::OTHER_PHONE, '10.8.0.5'));
        $this->assertSame([1, 0], [$this->smsCount(), $this->smsCount(self::OTHER_PHONE)]);
    }

    /** Every request a process of its own, and nothing in Redis: the limits, the guesses and Telegram's word are kept */
    public function test_with_redis_away_it_goes_on_as_before(): void
    {
        config(['customer_app.bot_code.per_hour' => 2]);
        $this->customer(telegramId: self::CHAT);
        $this->takeRedisAway();

        $code = $this->botCode();
        $this->newProcess();
        $this->assertRefused($this->enter($this->other($code)));
        $this->newProcess();
        $this->enter($code)->assertOk();

        $this->newProcess();
        $this->blockTheBot();
        $this->ask()->assertOk()->assertExactJson(self::SMS_ANSWER);
        $this->newProcess();
        $this->verifySms(self::OTHER_DEVICE)->assertStatus(202)->assertJsonPath('data.reason', 'existing_account');

        $this->newProcess();
        // The refused one was given back
        $this->telegramAnswer = null;
        $this->botCode();
        $this->newProcess();
        $this->ask()->assertOk()->assertExactJson(self::SMS_ANSWER);
        $this->assertCount(3, $this->botCodes(), 'two an hour, and the refused one');
        $this->newProcess();
        $this->telegramSays(502, 'Bad Gateway');
        RateLimiter::clear('auth:bot-code:hour:' . User::sole()->id);
        $this->ask()->assertOk();
        $this->newProcess();
        $this->ask()->assertOk();
        $this->assertCount(4, $this->botCodes(), 'Telegram is known to be down');
        $this->minutes = true;
        $this->newProcess();
        $this->ask(channel: 'sms')->assertStatus(429);
    }

    // Secrets

    public function test_nothing_secret_is_logged(): void
    {
        $logged = '';
        Event::listen(MessageLogged::class, function (MessageLogged $event) use (&$logged): void {
            $logged .= $event->level . ' ' . $event->message . ' ' . json_encode($event->context, JSON_PARTIAL_OUTPUT_ON_ERROR) . "\n";
        });
        $this->customer(telegramId: '7355512345');

        foreach (self::keyboardRefusals() as [$words]) {
            // As Telegram does: with the button's own link, and so the code, in it
            $this->telegramAnswer = fn (array $params) => Http::response(['ok' => false, 'error_code' => 400,
                'description' => $words . ' ' . json_encode($params['reply_markup'] ?? null)], 400);
            $this->ask()->assertOk();
            $quoted = [...$quoted ?? [], ...$this->botCodes('7355512345')];
            RateLimiter::clear('auth:bot-code:hour:' . User::sole()->id);
        }
        $this->assertCount(2 * count(self::keyboardRefusals()), $this->bot);
        $this->bot = [];
        foreach (self::telegramFailures() as [$answer]) {
            RateLimiter::clear('auth:bot-code:hour:' . User::sole()->id);
            RateLimiter::clear('auth:bot-code:day:' . User::sole()->id);
            $this->telegramAnswer = $answer;
            $this->ask()->assertOk();
            $this->travel(61)->seconds();
        }
        $codes = $this->botCodes('7355512345');
        $this->assertCount(count(self::telegramFailures()), $codes);
        $this->telegramAnswer = null;
        $this->enter($this->botCode(chat: '7355512345'))->assertOk();

        $this->assertNotSame('', $logged, 'a failure is heard of');
        foreach ([...$codes, ...$quoted, substr(self::PHONE, 1), '7355512345', 'customer-app-test'] as $secret) {
            $this->assertStringNotContainsString($secret, $logged);
        }
    }

    public function test_the_code_is_told_to_nobody_but_the_chat(): void
    {
        config(['auth.phone_verification.expose_code_in_response' => true]);
        $this->customer(telegramId: self::CHAT);

        $this->ask()->assertOk()->assertJsonPath('data.channel', 'telegram')->assertJsonPath('data.code', null);
    }
}
