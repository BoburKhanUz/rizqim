<?php

namespace Tests\Feature\Auth\CustomerApp;

use App\Domain\CustomerApp\Identity\IdentityServiceProvider;
use App\Domain\CustomerApp\Identity\SignInApproval;
use App\Enums\UserRole;
use App\Models\User;
use App\Services\Sms\SmsServiceInterface;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\Feature\CustomerApp\CustomerContractTest;

/**
 * Phase 9, C0-S1: what the customer app's sign-in tests share: the app switched on, an SMS gateway that keeps the
 * codes, a Telegram that keeps the bot's calls, and the requests of the flow.
 */
trait CustomerAppFlow
{
    /** @var array<string, list<string>> the codes texted to each phone, oldest first */
    protected array $sms = [];

    /** @var list<array{method: string, params: array<string, mixed>}> every Bot API call, in order */
    protected array $bot = [];

    /** @var (\Closure(array<string, mixed>): mixed)|null what Telegram answers a sendMessage instead of "sent" */
    protected ?\Closure $telegramAnswer = null;

    protected const PHONE = '+998901234567';
    protected const DEVICE = '0190a3b0-0000-7000-8000-0000000000d1';
    protected const OTHER_DEVICE = '0190a3b0-0000-7000-8000-0000000000d2';
    protected const THIRD_DEVICE = '0190a3b0-0000-7000-8000-0000000000d3';

    protected function setUpCustomerApp(bool $enabled = true): void
    {
        config([
            'customer_app.enabled' => $enabled,
            'services.telegram.bot_token' => '123456:customer-app-test',
            'services.telegram.webhook_secret' => 'customer-app-secret',
        ]);
        $this->app->register(IdentityServiceProvider::class);

        // The limits of the routes are not these tests' subject (the sign-in steps share ten requests a minute)
        $this->withoutMiddleware(ThrottleRequests::class);

        $this->mock(SmsServiceInterface::class)->shouldReceive('send')->andReturnUsing(function (string $phone, string $message) {
            preg_match('/\d{6}/', $message, $match);
            $this->sms[$phone][] = $match[0];

            return true;
        });

        $messageId = 1000;
        Http::fake(['api.telegram.org/*' => function (HttpRequest $request) use (&$messageId) {
            $params = $request->data();
            if (isset($params['reply_markup']) && is_string($params['reply_markup'])) {
                $params['reply_markup'] = json_decode($params['reply_markup'], true);
            }
            $this->bot[] = ['method' => basename((string) parse_url($request->url(), PHP_URL_PATH)), 'params' => $params];
            if ($this->telegramAnswer !== null && end($this->bot)['method'] === 'sendMessage') {
                return ($this->telegramAnswer)($params);
            }

            return Http::response(['ok' => true, 'result' => ['message_id' => ++$messageId]]);
        }]);
    }

    /**
     * @param  array<string, mixed>  $body
     */
    protected function anonymous(string $uri, array $body): TestResponse
    {
        $this->app['auth']->forgetGuards();
        $this->flushHeaders();

        return $this->postJson('/api/v1' . $uri, $body);
    }

    /**
     * @param  array<string, mixed>  $body
     */
    protected function as(string $token, string $method, string $uri, array $body = []): TestResponse
    {
        $this->app['auth']->forgetGuards();
        $this->flushHeaders();

        return $this->withToken($token)->json($method, '/api/v1' . $uri, $body);
    }

    /**
     * @return array<string, mixed>
     */
    protected function device(string $uuid = self::DEVICE, string $name = 'Pixel 8'): array
    {
        return ['type' => 'customer_mobile', 'uuid' => $uuid, 'name' => $name, 'platform' => 'android', 'app_version' => '1.4.0'];
    }

    /**
     * Asks for a code as the app does and returns it.
     */
    protected function codeFor(string $phone = self::PHONE): string
    {
        $before = count($this->sms[$phone] ?? []);
        $this->anonymous('/auth/phone/send-code', ['phone' => $phone, 'client' => 'customer_mobile'])->assertOk();
        $this->assertCount($before + 1, $this->sms[$phone] ?? [], 'no SMS was sent to the phone');

        return end($this->sms[$phone]);
    }

    /**
     * @param  array<string, mixed>|null  $device
     */
    protected function verify(string $phone = self::PHONE, ?array $device = null, ?string $code = null): TestResponse
    {
        return $this->anonymous('/auth/phone/verify', ['phone' => $phone, 'code' => $code ?? $this->codeFor($phone), 'device' => $device ?? $this->device()]);
    }

    /**
     * A customer whose phone is proved by SMS, opened $openedAt.
     */
    protected function customer(string $phone = self::PHONE, ?string $telegramId = null, string $via = User::PHONE_VIA_SMS, ?\DateTimeInterface $provedAt = null, string $openedAt = '2026-03-04 08:30:00'): User
    {
        $user = User::create(['name' => 'Aziz', 'role' => UserRole::CUSTOMER, 'telegram_id' => $telegramId]);
        $user->forceFill(['phone' => $phone, 'phone_verified_at' => $provedAt ?? now(), 'phone_verified_via' => $via, 'created_at' => $openedAt])->save();

        return $user->refresh();
    }

    /**
     * Signs in on a new install of an account without Telegram ("mine") and returns the sign-in answer's data.
     *
     * @return array<string, mixed>
     */
    protected function signInAsMine(string $phone = self::PHONE, string $uuid = self::DEVICE): array
    {
        $step = $this->verify($phone, $this->device($uuid))->assertStatus(202)->assertJsonPath('data.reason', 'existing_account');

        return $this->anonymous('/auth/phone/claim', ['claim_token' => $step->json('data.claim_token'), 'answer' => 'mine'])->assertOk()->json('data');
    }

    /**
     * Signs in on a new install of a Telegram account: the holder picks the right number, then "mine".
     *
     * @return array<string, mixed>
     */
    protected function signInWithTelegram(string $chatId, string $phone = self::PHONE, string $uuid = self::DEVICE): array
    {
        $step = $this->verify($phone, $this->device($uuid))->assertStatus(202)->assertJsonPath('data.reason', 'approval_required')->json('data');
        $this->assertSame(SignInApproval::APPROVED, $this->press($chatId, $step['match_code']));
        $claim = $this->anonymous('/auth/phone/approval', ['approval_token' => $step['approval_token']])->assertOk()->json('data.claim_token');

        return $this->anonymous('/auth/phone/claim', ['claim_token' => $claim, 'answer' => 'mine'])->assertOk()->json('data');
    }

    /**
     * The bot's sendMessage calls to a chat.
     *
     * @return list<array<string, mixed>>
     */
    protected function botMessages(string $chatId, string $method = 'sendMessage'): array
    {
        return array_values(array_map(
            fn (array $call) => $call['params'],
            array_filter($this->bot, fn (array $call) => $call['method'] === $method && (string) ($call['params']['chat_id'] ?? '') === $chatId),
        ));
    }

    /**
     * The id of the approval request in the last bot message to the chat (from its buttons' callback data).
     */
    protected function approvalId(string $chatId): string
    {
        $messages = array_values(array_filter(
            $this->botMessages($chatId),
            fn (array $message) => str_starts_with((string) ($message['reply_markup']['inline_keyboard'][0][0]['callback_data'] ?? ''), 'apv:'),
        ));
        $this->assertNotSame([], $messages, 'the bot sent no approval request to the chat');
        $data = (string) end($messages)['reply_markup']['inline_keyboard'][0][0]['callback_data'];
        $this->assertMatchesRegularExpression('/^apv:[A-Za-z0-9_-]{22}:\d{2}$/', $data);

        return explode(':', $data)[1];
    }

    /**
     * The account's holder presses a button of the approval message.
     */
    protected function press(string $chatId, string $choice, ?string $from = null): ?string
    {
        return app(SignInApproval::class)->press($this->approvalId($chatId), $from ?? $chatId, $choice);
    }

    /**
     * The answer has the shape of the frozen fixture: the same keys at every level (lists by their first element),
     * the same `success`, `message` and `data.reason`.
     */
    protected function assertMatchesFixture(string $file, TestResponse $response): void
    {
        $fixture = CustomerContractTest::fixture($file);
        $actual = json_decode((string) $response->getContent(), true, 32, JSON_THROW_ON_ERROR);

        $this->assertSame(CustomerContractTest::FIXTURES[$file][0], $response->status(), $file);
        $this->assertSame($fixture['success'], $actual['success'], $file);
        $this->assertSame($fixture['message'], $actual['message'], $file);
        $this->assertSame($fixture['data']['reason'] ?? null, $actual['data']['reason'] ?? null, $file);
        $this->assertSame(self::shape($fixture), self::shape($actual), "$file: the keys of the answer");
    }

    /**
     * @return array<int|string, mixed>|string
     */
    private static function shape(mixed $value): array|string
    {
        if (!is_array($value)) {
            return $value === null ? 'null' : gettype($value);
        }
        if ($value !== [] && array_is_list($value)) {
            return [self::shape($value[0])];
        }

        $shape = [];
        foreach ($value as $key => $item) {
            // A nullable field is null in one and set in the other: only its presence is compared
            $shape[$key] = is_array($item) ? self::shape($item) : 'value';
        }
        ksort($shape);

        return $shape;
    }
}
