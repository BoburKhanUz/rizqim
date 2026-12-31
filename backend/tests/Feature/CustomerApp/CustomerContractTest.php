<?php

namespace Tests\Feature\CustomerApp;

use App\Models\Device;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Phase 9, C0-F (PHASE9 plan 6.1, row C0-F): the customer app's frozen contract. The fixture files of
 * packages/api-spec/fixtures/customer are the answers the app's fake server gives and the shapes C0-S1 / C0-S2 fill
 * in: the eight new routes behind `customer_app.enabled`, and the checkout attempt that the Mini App asks too.
 */
class CustomerContractTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Every fixture file: the HTTP status it is the body of, and its `data.reason` (null: no reason).
     *
     * @var array<string, array{0: int, 1: string|null}>
     */
    public const FIXTURES = [
        'app-config.ok.json' => [200, null],
        'app-config.outdated.json' => [200, null],
        'send-code.200.json' => [200, null],
        // With `channel` in the request: how the code went (H3a)
        'send-code.200.sms.json' => [200, null],
        'send-code.200.telegram.json' => [200, null],
        'verify.200.new.json' => [200, null],
        'verify.200.known.json' => [200, null],
        'verify.202.approval_required.json' => [202, 'approval_required'],
        'verify.202.existing_account.json' => [202, 'existing_account'],
        'verify.409.account_selection_required.json' => [409, 'account_selection_required'],
        'verify.422.device_required.json' => [422, 'device_required'],
        'verify.403.customer_app_off.json' => [403, 'customer_app_off'],
        // A code that does not fit; and one that can fit no more (5 minutes over, or its tries used up): ask for a new one
        'verify.422.code.json' => [422, 'code_invalid'],
        'verify.422.code_expired.json' => [422, 'code_expired'],
        'verify.403.platform_account.json' => [403, 'platform_account'],
        'select-account.422.selection_invalid.json' => [422, 'selection_invalid'],
        'approval.200.pending.json' => [200, null],
        'approval.200.approved.json' => [200, null],
        'approval.410.denied.json' => [410, 'approval_denied'],
        'approval.410.expired.json' => [410, 'approval_expired'],
        'decline.200.json' => [200, null],
        'claim.200.mine.json' => [200, null],
        'claim.200.not_mine.json' => [200, null],
        'claim.410.expired.json' => [410, 'claim_expired'],
        // H9's limit: "not mine" / "I cannot reach Telegram" answered too often on one phone (the days in the text vary)
        'claim.429.new_account_limit.json' => [429, 'new_account_limit'],
        'sign-in-notice.200.none.json' => [200, null],
        'sign-in-notice.200.notice.json' => [200, null],
        'sign-in-notice-answer.200.json' => [200, null],
        'sign-in-notice-answer.404.json' => [404, 'not_found'],
        'sign-in-notice-answer.409.json' => [409, 'already_answered'],
        'phone-change.200.old_phone.json' => [200, null],
        'phone-change.200.telegram.json' => [200, null],
        'phone-change.403.not_app_session.json' => [403, 'not_app_session'],
        'phone-change.422.same_phone.json' => [422, 'same_phone'],
        'phone-change.409.review_account.json' => [409, 'review_account'],
        'phone-change-prove.200.pending.json' => [200, null],
        'phone-change-prove.200.proved.json' => [200, null],
        'phone-change-prove.422.code_invalid.json' => [422, 'code_invalid'],
        'phone-change-prove.410.denied.json' => [410, 'change_denied'],
        'phone-change-prove.410.expired.json' => [410, 'change_expired'],
        'phone-change-finish.200.json' => [200, null],
        'phone-change-finish.409.not_proved.json' => [409, 'not_proved'],
        'phone-change-finish.409.phone_taken.json' => [409, 'phone_taken'],
        'phone-verify-code.403.use_phone_change.json' => [403, 'use_phone_change'],
        'deletion.get.none.json' => [200, null],
        'deletion.get.pending.json' => [200, null],
        'deletion.post.pending.json' => [200, null],
        'deletion.cancel.json' => [200, null],
        'deletion.409.active_orders.json' => [409, 'active_orders'],
        'deletion.422.keshbek_confirmation_required.json' => [422, 'keshbek_confirmation_required'],
        'write.409.deletion_pending.json' => [409, 'deletion_pending'],
        // C0-I1: a held erasure (no date), the off switch, and the refusals the first freeze did not list
        'deletion.get.held.json' => [200, null],
        'deletion.code.json' => [200, null],
        'write.409.deletion_pending.held.json' => [409, 'deletion_pending'],
        'deletion.403.account_deletion_off.json' => [403, 'account_deletion_off'],
        'deletion.409.staff_account.json' => [409, 'staff_account'],
        'deletion.409.not_requested.json' => [409, 'not_requested'],
        'deletion.422.code_invalid.json' => [422, 'code_invalid'],
        'deletion.422.phone_not_verified.json' => [422, 'phone_not_verified'],
        'deletion.403.reauth_required.json' => [403, 'reauth_required'],
        'deletion.503.sms_failed.json' => [503, 'sms_failed'],
        'write.401.account_erased.json' => [401, 'account_erased'],
        'attempts.200.placed.json' => [200, null],
        'attempts.200.in_progress.json' => [200, null],
        'attempts.404.json' => [404, 'not_found'],
        // C0-S2: what POST /orders refuses for who asks (the other refusals are the Mini App's)
        'order.400.idempotency_key_required.json' => [400, 'idempotency_key_required'],
        'order.400.new_device_hold.json' => [400, 'new_device_hold'],
        'order.409.review_account.json' => [409, 'review_account'],
        // The key was asked about (attempts.404.json) before the order came: it places nothing any more
        'order.409.attempt_abandoned.json' => [409, 'attempt_abandoned'],
        'error.501.json' => [501, 'not_implemented'],
        'error.401.json' => [401, null],
    ];

    /**
     * Laravel's own answer to a request without a valid token, as every existing route gives it: the one body outside
     * the {success, message, data} envelope.
     */
    private const BARE = ['error.401.json'];

    /** The sign-in answer ("KJ" of the plan) */
    private const SIGN_IN = ['verify.200.new.json', 'verify.200.known.json', 'decline.200.json', 'claim.200.mine.json', 'claim.200.not_mine.json'];

    private const NOTICE = 'Zm9vYmFyYmF6cXV4MTIzNA';

    private const KEY = '0190a3b0-0000-7000-8000-000000000001';

    /**
     * Routes 2 to 10 of the contract: [method, uri, a valid body, bodies that are refused with 422, needs a token].
     *
     * @return array<string, array{0: string, 1: string, 2: array<string, mixed>, 3: list<array<string, mixed>>, 4: bool}>
     */
    public static function stubs(): array
    {
        $notice = self::NOTICE;
        $key = self::KEY;

        return [
            '2 approval' => ['POST', '/api/v1/auth/phone/approval', ['approval_token' => '<approval-token>'], [[], ['approval_token' => ''], ['approval_token' => ['a']], ['approval_token' => str_repeat('a', 201)]], false],
            '3 approval decline' => ['POST', '/api/v1/auth/phone/approval/decline', ['approval_token' => '<approval-token>'], [[], ['approval_token' => 5]], false],
            '4 claim' => ['POST', '/api/v1/auth/phone/claim', ['claim_token' => '<claim-token>', 'answer' => 'not_mine'], [['claim_token' => '<claim-token>', 'answer' => 'maybe'], ['claim_token' => '<claim-token>'], ['answer' => 'mine']], false],
            '5 sign-in notice' => ['GET', '/api/v1/me/sign-in-notice', [], [], true],
            '6 sign-in notice answer' => ['POST', "/api/v1/me/sign-in-notice/{$notice}/answer", ['answer' => 'not_me'], [['answer' => 'maybe'], []], true],
            '7 phone change' => ['POST', '/api/v1/me/phone-change', ['new_phone' => '+998901234567'], [['new_phone' => '123'], ['new_phone' => '998901234567'], ['new_phone' => '+9989012345678'], []], true],
            '8 phone change prove' => ['POST', '/api/v1/me/phone-change/prove', ['change_token' => '<change-token>', 'code' => '123456'], [['code' => '123456'], ['change_token' => '<change-token>', 'code' => '12345'], ['change_token' => '<change-token>', 'code' => 'abcdef']], true],
            '8 phone change prove, waiting for the bot (no code)' => ['POST', '/api/v1/me/phone-change/prove', ['change_token' => '<change-token>'], [], true],
            '9 phone change finish' => ['POST', '/api/v1/me/phone-change/finish', ['change_token' => '<change-token>', 'code' => '123456'], [['change_token' => '<change-token>'], ['code' => '123456'], ['change_token' => '<change-token>', 'code' => '1234567']], true],
            '10 checkout attempt' => ['GET', "/api/v1/checkout/attempts/{$key}", [], [], true],
        ];
    }

    protected function setUp(): void
    {
        parent::setUp();

        // The limits are not this test's subject (routes 3, 4, 8 and 9 share one bucket of 10 a minute)
        $this->withoutMiddleware(ThrottleRequests::class);
    }

    public function test_every_fixture_of_the_list_exists_and_there_is_no_other(): void
    {
        $this->assertDirectoryExists(self::dir(), 'packages/api-spec/fixtures/customer is missing');

        $files = array_map('basename', glob(self::dir() . '/*') ?: []);
        sort($files);
        $expected = array_keys(self::FIXTURES);
        sort($expected);

        $this->assertSame($expected, $files);
    }

    public function test_every_fixture_is_one_answer_in_the_envelope_with_its_reason(): void
    {
        foreach (self::FIXTURES as $file => [$status, $reason]) {
            $body = self::fixture($file);

            if (in_array($file, self::BARE, true)) {
                $this->assertSame(['message'], array_keys($body), $file);

                continue;
            }

            $this->assertSame(['success', 'message', 'data'], array_keys($body), $file);
            // A 202 is a success too: the sign-in goes on with another step
            $this->assertSame($status < 400, $body['success'], $file);
            $this->assertIsString($body['message'], $file);
            $this->assertIsArray($body['data'], $file);
            $this->assertSame($reason, $body['data']['reason'] ?? null, $file);
            if ($status >= 400 && $reason !== null) {
                $this->assertNotSame('', $body['message'], "$file: a refusal says why");
            }
        }
    }

    public function test_the_samples_carry_no_secret_and_one_phone(): void
    {
        foreach (array_keys(self::FIXTURES) as $file) {
            $raw = (string) file_get_contents(self::dir() . '/' . $file);
            $this->assertStringEndsWith("}\n", $raw, "$file: one JSON object and a final newline");

            $walk = function (array $node, string $path) use (&$walk, $file): void {
                foreach ($node as $key => $value) {
                    if (is_array($value)) {
                        $walk($value, "$path.$key");
                    } elseif (is_string($key) && preg_match('/(^|_)token$/', $key) && $key !== 'has_push_token') {
                        $this->assertMatchesRegularExpression('/^<[a-z-]+>$/', (string) $value, "$file $path.$key: a placeholder, never a token-shaped string");
                    }
                }
            };
            $walk(self::fixture($file), '');

            preg_match_all('/\+998\d{9}/', $raw, $phones);
            $this->assertSame([], array_values(array_diff($phones[0], ['+998901234567', '+998907654321'])), "$file: sample phones only");
        }
    }

    public function test_sign_in_fixtures_have_the_existing_sign_in_shape_plus_deletion(): void
    {
        $user = User::factory()->create(['role' => 'customer'])->fresh();
        $userKeys = array_keys($user->toArray());
        sort($userKeys);
        $device = ['uuid', 'type', 'name', 'platform', 'app_version', 'store_id', 'branch_id', 'user', 'has_push_token', 'last_seen_at', 'revoked_at', 'created_at'];

        foreach (self::SIGN_IN as $file) {
            $data = self::fixture($file)['data'];

            $this->assertSame(
                ['token', 'token_expires_at', 'refresh_token', 'refresh_token_expires_at', 'user', 'store', 'sms_verification_required', 'is_new_user', 'device', 'deletion'],
                array_keys($data), $file,
            );
            $this->assertNull($data['store'], $file);
            $this->assertNull($data['deletion'], "$file: C0-I1 wires the field; null until then");
            $this->assertSame($device, array_keys($data['device']), $file);
            $this->assertSame('customer_mobile', $data['device']['type'], $file);
            $this->assertSame('customer', $data['user']['role'], $file);
            $this->assertNull($data['user']['store_id'] ?? null, $file);

            $keys = array_keys($data['user']);
            sort($keys);
            // A row created in the request carries only what was written; a row read from the table carries it all
            $data['is_new_user']
                ? $this->assertSame([], array_values(array_diff($keys, $userKeys)), "$file: user keys the server never sends")
                : $this->assertSame($userKeys, $keys, "$file: the user as the server serializes a customer");
        }

        $this->assertTrue(self::fixture('verify.200.new.json')['data']['is_new_user']);
        $this->assertFalse(self::fixture('verify.200.known.json')['data']['is_new_user']);
        $this->assertTrue(self::fixture('decline.200.json')['data']['is_new_user']);
        $this->assertFalse(self::fixture('claim.200.mine.json')['data']['is_new_user']);
        $this->assertTrue(self::fixture('claim.200.not_mine.json')['data']['is_new_user']);
        // Money is a decimal string
        $this->assertSame('15000.00', self::fixture('verify.200.known.json')['data']['user']['balance']);
    }

    public function test_step_fixtures_have_the_fields_of_the_contract(): void
    {
        $keys = fn (string $file): array => array_keys(self::fixture($file)['data']);

        $this->assertSame(['code'], $keys('send-code.200.json'));
        $this->assertNull(self::fixture('send-code.200.json')['data']['code']);
        $this->assertSame(['code' => null, 'channel' => 'sms'], self::fixture('send-code.200.sms.json')['data']);
        $this->assertSame(['code' => null, 'channel' => 'telegram', 'bot_url' => 'https://t.me/rizqim_bot'], self::fixture('send-code.200.telegram.json')['data']);
        $this->assertSame(['reason', 'approval_token', 'match_code', 'expires_in'], $keys('verify.202.approval_required.json'));
        $this->assertSame(['reason', 'claim_token', 'opened_month', 'expires_in'], $keys('verify.202.existing_account.json'));
        $this->assertSame(['reason', 'selection_token', 'selection_expires_in', 'accounts'], $keys('verify.409.account_selection_required.json'));
        foreach (self::fixture('verify.409.account_selection_required.json')['data']['accounts'] as $account) {
            // Nothing that names the holder: no id, no name, no balance
            $this->assertSame(['ref', 'opened_month'], array_keys($account));
            $this->assertMatchesRegularExpression('/^[A-Za-z0-9_-]{22}$/', $account['ref']);
            $this->assertMatchesRegularExpression('/^\d{4}-\d{2}$/', $account['opened_month']);
        }
        $this->assertSame(['state'], $keys('approval.200.pending.json'));
        $this->assertSame(['state', 'claim_token', 'opened_month', 'expires_in'], $keys('approval.200.approved.json'));
        $this->assertSame(['notice'], $keys('sign-in-notice.200.none.json'));
        $this->assertNull(self::fixture('sign-in-notice.200.none.json')['data']['notice']);
        $this->assertSame(['id', 'device_name', 'platform', 'signed_in_at'], array_keys(self::fixture('sign-in-notice.200.notice.json')['data']['notice']));
        $this->assertSame(['change_token', 'method', 'expires_in'], $keys('phone-change.200.old_phone.json'));
        $this->assertSame(['change_token', 'method', 'match_code', 'expires_in'], $keys('phone-change.200.telegram.json'));
        $this->assertSame(['user'], $keys('phone-change-finish.200.json'));
        $this->assertSame(['state', 'order_uuid', 'order_number', 'status', 'payment_url', 'payment_expires_at'], $keys('attempts.200.placed.json'));
        $this->assertSame(['state'], $keys('attempts.200.in_progress.json'));
        $this->assertSame(['state', 'execute_after', 'keshbek_at_stake'], $keys('deletion.get.pending.json'));
        $this->assertSame(['state', 'execute_after'], $keys('deletion.post.pending.json'));

        foreach (['verify.202.approval_required.json', 'phone-change.200.telegram.json'] as $file) {
            $this->assertMatchesRegularExpression('/^[1-9]\d$/', self::fixture($file)['data']['match_code'], "$file: 10 to 99, a string");
        }
        // An empty answer is an object, never a list
        foreach (['sign-in-notice-answer.200.json'] as $file) {
            $this->assertMatchesRegularExpression('/"data":\s*\{\s*\}/', (string) file_get_contents(self::dir() . '/' . $file), $file);
        }
    }

    /**
     * The answers the fixtures freeze of today's sign-in routes are today's answers (C0-F changes none of them).
     */
    public function test_fixtures_of_the_existing_routes_are_what_the_server_answers_today(): void
    {
        $this->postJson('/api/v1/auth/phone/send-code', ['phone' => '+998901234567'])
            ->assertOk()->assertExactJson(self::fixture('send-code.200.json'));

        // C0-S1: a customer verify carries the app's device (without it: verify.422.device_required.json)
        $this->postJson('/api/v1/auth/phone/verify', ['phone' => '+998901234567', 'code' => '000000'])
            ->assertStatus(422)->assertExactJson(self::fixture('verify.422.device_required.json'));
        config(['customer_app.enabled' => true]);
        $this->postJson('/api/v1/auth/phone/verify', ['phone' => '+998901234567', 'code' => '000000', 'device' => ['type' => 'customer_mobile', 'uuid' => self::KEY]])
            ->assertStatus(422)->assertExactJson(self::fixture('verify.422.code.json'));
        config(['customer_app.enabled' => false]);

        $this->getJson('/api/v1/me/permissions')
            ->assertStatus(401)->assertExactJson(self::fixture('error.401.json'));
    }

    /**
     * C1-I: what the app sends is one file too (packages/api-spec/fixtures/customer-requests.json). The phone's own tests
     * hold the native code and the page to it; here every body goes to its real route. A made-up token is refused for what
     * it says, never for its shape, and without any one of its fields the body does not pass: no field is a dead letter.
     */
    public function test_the_bodies_the_app_sends_are_the_ones_the_routes_take(): void
    {
        config(['customer_app.enabled' => true]);
        $file = base_path('../packages/api-spec/fixtures/customer-requests.json');
        $requests = json_decode((string) file_get_contents($file), true, 32, JSON_THROW_ON_ERROR);
        $user = User::factory()->create(['role' => 'customer']);
        $device = Device::create(['uuid' => (string) Str::uuid(), 'type' => 'customer_mobile', 'name' => 'Pixel 8', 'platform' => 'android', 'user_id' => $user->id]);

        // The body as it is: [status, reason]; and with a field left out: the reason (`validation` where not named)
        $answers = [
            'POST /auth/phone/verify' => [422, 'code_invalid', ['device' => 'device_required', 'device.uuid' => 'device_required']],
            'POST /auth/phone/select-account' => [422, 'selection_invalid', []],
            'POST /auth/phone/approval' => [410, 'approval_expired', []],
            'POST /auth/phone/approval/decline' => [410, 'approval_expired', []],
            'POST /auth/phone/claim' => [410, 'claim_expired', []],
            'POST /auth/refresh' => [401, null, []],
            'POST /auth/logout' => [200, null, ['refresh_token' => 401]],
            'PUT /devices/{uuid}/push-token' => [200, null, []],
        ];
        // What may be missing: said by the phone when it knows it
        $optional = ['device.name', 'device.platform', 'device.app_version'];
        $this->assertSame(array_keys($answers), array_keys($requests), 'every request of the file, and no other');

        foreach ($requests as $name => $body) {
            [$method, $path] = explode(' ', $name);
            [$status, $reason, $without] = $answers[$name];
            $uri = '/api/v1' . str_replace('{uuid}', $device->uuid, $path);
            $signedIn = str_contains($path, '{uuid}') ? $user : null;

            $response = $this->call501($signedIn, $method, $uri, $body)->assertStatus($status);
            $reason === null || $response->assertJsonPath('data.reason', $reason);
            $this->forgetCaller();

            foreach (array_keys(Arr::dot($body) + $body) as $field) {
                $changed = Arr::except($body, $field);
                if (in_array($field, $optional, true)) {
                    // Looked at all the same: a name the server does not know would pass with anything in it
                    Arr::set($changed, $field, ['not a text']);
                }
                $response = $this->call501($signedIn, $method, $uri, $changed);
                $expected = $without[$field] ?? 'validation';
                is_int($expected)
                    ? $response->assertStatus($expected)
                    : $this->assertSame([422, $expected], [$response->status(), $response->json('data.reason')], "$name without $field");
                $this->forgetCaller();
            }
        }

        $this->assertSame('<push-token>', $device->fresh()->push_token);
    }

    /**
     * C0-I1: the refusals the sign-in steps added after the first freeze are in the API document too (the clients are
     * generated from it): each action's own ApiDocResponse attributes name the status and the reason of its fixture.
     */
    public function test_the_api_document_names_the_later_refusals_of_the_steps(): void
    {
        $steps = \App\Domain\CustomerApp\Identity\Http\SignInStepsController::class;
        foreach ([[$steps, 'decline', 429, 'new_account_limit'], [$steps, 'claim', 429, 'new_account_limit'],
            [\App\Domain\CustomerApp\Identity\Http\PhoneChangeController::class, 'start', 409, 'review_account']] as [$controller, $action, $status, $reason]) {
            $documented = [];
            foreach ((new \ReflectionMethod($controller, $action))->getAttributes(\Dedoc\Scramble\Attributes\Response::class) as $attribute) {
                $documented[$attribute->getArguments()[0]] = $attribute->getArguments()[1] ?? '';
            }
            $this->assertStringContainsString($reason, $documented[$status] ?? '', "{$action} {$status}");
        }
    }

    public function test_the_ten_routes_stand_behind_exactly_the_guards_of_the_contract(): void
    {
        $session = ['auth:sanctum', 'not-staff-session'];
        // C0-I1: a phone change is a write an account waiting for its deletion may not make (REPORT_C0S3 5.4)
        $whilePending = \App\Domain\Account\Deletion\Http\RefuseWhilePendingDeletion::class;
        $expected = [
            'GET api/v1/app/config' => ['api', 'throttle:customer-app-config'],
            'POST api/v1/auth/phone/approval' => ['api', 'customer-app', \App\Domain\CustomerApp\Identity\Http\LimitSignInSteps::class . ':poll'],
            'POST api/v1/auth/phone/approval/decline' => ['api', 'customer-app', \App\Domain\CustomerApp\Identity\Http\LimitSignInSteps::class . ':step'],
            'POST api/v1/auth/phone/claim' => ['api', 'customer-app', \App\Domain\CustomerApp\Identity\Http\LimitSignInSteps::class . ':step'],
            'GET api/v1/me/sign-in-notice' => ['api', 'customer-app', ...$session, 'throttle:api'],
            'POST api/v1/me/sign-in-notice/{id}/answer' => ['api', 'customer-app', ...$session, 'throttle:api'],
            // Not `otp-send` itself: see CustomerAppServiceProvider::PHONE_CHANGE_LIMIT
            'POST api/v1/me/phone-change' => ['api', 'customer-app', ...$session, $whilePending, 'throttle:customer-phone-change'],
            'POST api/v1/me/phone-change/prove' => ['api', 'customer-app', ...$session, $whilePending, 'throttle:otp-verify'],
            'POST api/v1/me/phone-change/finish' => ['api', 'customer-app', ...$session, $whilePending, 'throttle:otp-verify'],
            // C0-S2: open to the Mini App while the app is switched off: no `customer-app`
            'GET api/v1/checkout/attempts/{key}' => ['api', ...$session, 'throttle:checkout-attempts'],
        ];

        $found = [];
        foreach (Route::getRoutes()->getRoutes() as $route) {
            foreach (array_diff($route->methods(), ['HEAD']) as $method) {
                if (isset($expected[$key = "$method {$route->uri()}"])) {
                    $found[$key] = array_values($route->gatherMiddleware());
                }
            }
        }

        $this->assertEquals($expected, $found);
    }

    public function test_with_the_setting_on_every_route_is_built_and_answers_in_the_envelope(): void
    {
        config(['customer_app.enabled' => true]);
        $user = User::factory()->create(['role' => 'customer']);

        foreach (self::stubs() as $name => [$method, $uri, $body, , $signedIn]) {
            $response = $this->call501($signedIn ? $user : null, $method, $uri, $body);
            // C0-S1 (tests/Feature/Auth/CustomerApp) and C0-S2 (CheckoutAttemptTest): the contract's envelope
            $this->assertLessThan(500, $response->status(), $name);
            $response->assertJsonStructure(['success', 'message', 'data']);
            if (str_starts_with($name, '10 ')) {
                $response->assertStatus(404)->assertExactJson(self::fixture('attempts.404.json'));
            }
            $this->forgetCaller();
        }
    }

    public function test_with_the_setting_on_a_wrong_body_is_a_422(): void
    {
        config(['customer_app.enabled' => true]);
        $user = User::factory()->create(['role' => 'customer']);
        $checked = 0;

        foreach (self::stubs() as $name => [$method, $uri, , $wrong, $signedIn]) {
            foreach ($wrong as $i => $body) {
                $this->call501($signedIn ? $user : null, $method, $uri, $body)
                    ->assertStatus(422)->assertJsonPath('success', false)->assertJsonPath('data.reason', 'validation');
                $this->forgetCaller();
                $checked++;
            }
        }

        $this->assertGreaterThan(15, $checked);
    }

    public function test_a_path_that_is_no_key_or_notice_id_is_no_route(): void
    {
        config(['customer_app.enabled' => true]);
        $user = User::factory()->create(['role' => 'customer']);

        $this->actingAs($user, 'sanctum')->getJson('/api/v1/checkout/attempts/not-a-uuid')->assertNotFound();
        $this->actingAs($user, 'sanctum')->postJson('/api/v1/me/sign-in-notice/12/answer', ['answer' => 'me'])->assertNotFound();
        $this->actingAs($user, 'sanctum')->postJson('/api/v1/me/sign-in-notice/' . self::NOTICE . 'x/answer', ['answer' => 'me'])->assertNotFound();
    }

    public function test_without_a_token_the_signed_in_routes_are_a_401(): void
    {
        config(['customer_app.enabled' => true]);
        $checked = 0;

        foreach (self::stubs() as $name => [$method, $uri, $body, , $signedIn]) {
            if ($signedIn) {
                $this->json($method, $uri, $body)->assertStatus(401)->assertExactJson(self::fixture('error.401.json'));
                $checked++;
            }
        }

        $this->assertSame(7, $checked);
    }

    public function test_with_the_setting_off_every_new_route_is_403_customer_app_off(): void
    {
        $this->assertFalse(config('customer_app.enabled'), 'off unless CUSTOMER_APP_ENABLED says otherwise');
        $user = User::factory()->create(['role' => 'customer']);

        foreach (self::stubs() as $name => [$method, $uri, $body, $wrong]) {
            if (str_starts_with($name, '10 ')) {
                // C0-S2: the Mini App asks this one too; it is the only one the switch leaves open
                $this->json($method, $uri)->assertStatus(401);
                $this->actingAs($user, 'sanctum')->json($method, $uri)->assertStatus(404)->assertExactJson(self::fixture('attempts.404.json'));
                $this->forgetCaller();

                continue;
            }
            // Signed in or not, a good body or a bad one: the route is closed before anything else is looked at
            $this->json($method, $uri, $body)->assertStatus(403)->assertExactJson(self::fixture('verify.403.customer_app_off.json'));
            $this->actingAs($user, 'sanctum')->json($method, $uri, $wrong[0] ?? $body)
                ->assertStatus(403)->assertJsonPath('success', false)->assertJsonPath('data.reason', 'customer_app_off');
            $this->forgetCaller();
        }
    }

    /**
     * `otp-send` keys its per-phone bucket on a `phone` input: on this route (`new_phone`) every caller would share one.
     */
    public function test_the_phone_change_limit_is_per_caller_and_per_new_phone_not_one_bucket_for_everybody(): void
    {
        config(['customer_app.enabled' => true]);
        $this->withMiddleware(ThrottleRequests::class);
        [$first, $second, $third] = User::factory()->count(3)->create(['role' => 'customer']);

        // 403 not_app_session: actingAs() is no session of an app install; the limit stands in front of it all the same
        $this->actingAs($first, 'sanctum')->postJson('/api/v1/me/phone-change', ['new_phone' => '+998901234567'])->assertStatus(403);
        // The same caller again within the minute, whatever the phone
        $this->actingAs($first, 'sanctum')->postJson('/api/v1/me/phone-change', ['new_phone' => '+998907654321'])->assertStatus(429);
        $this->forgetCaller();
        // Another caller, another phone: its own buckets
        $this->actingAs($second, 'sanctum')->postJson('/api/v1/me/phone-change', ['new_phone' => '+998907654321'])->assertStatus(403);
        $this->forgetCaller();
        // Another caller asking for a phone somebody just asked for
        $this->actingAs($third, 'sanctum')->postJson('/api/v1/me/phone-change', ['new_phone' => '+998901234567'])->assertStatus(429);
    }

    public function test_the_stubs_cover_routes_two_to_ten(): void
    {
        $covered = [];
        foreach (self::stubs() as [$method, $uri]) {
            $covered["$method " . ltrim(str_replace([self::NOTICE, self::KEY], ['{id}', '{key}'], $uri), '/')] = true;
        }

        $routes = [];
        foreach (Route::getRoutes()->getRoutes() as $route) {
            if (in_array('customer-app', $route->gatherMiddleware(), true)) {
                foreach (array_diff($route->methods(), ['HEAD']) as $method) {
                    $routes["$method {$route->uri()}"] = true;
                }
            }
        }

        // 2 to 9; the tenth (checkout/attempts) is the Mini App's too and stands outside the switch
        $this->assertCount(8, $routes);
        $this->assertArrayNotHasKey('GET api/v1/checkout/attempts/{key}', $routes);
        $this->assertSame([], array_keys(array_diff_key($routes, $covered)));
    }

    /**
     * @param  array<string, mixed>  $body
     */
    private function call501(?User $user, string $method, string $uri, array $body): TestResponse
    {
        return ($user ? $this->actingAs($user, 'sanctum') : $this)->json($method, $uri, $body);
    }

    private function forgetCaller(): void
    {
        $this->app['auth']->forgetGuards();
    }

    public static function dir(): string
    {
        return base_path('../packages/api-spec/fixtures/customer');
    }

    /**
     * @return array<string, mixed>
     */
    public static function fixture(string $file): array
    {
        $decoded = json_decode((string) file_get_contents(self::dir() . '/' . $file), true, 32, JSON_THROW_ON_ERROR);
        self::assertIsArray($decoded, $file);

        return $decoded;
    }
}
