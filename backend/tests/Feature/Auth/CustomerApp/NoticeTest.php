<?php

namespace Tests\Feature\Auth\CustomerApp;

use App\Domain\CustomerApp\Identity\DeviceAccountLink;
use App\Domain\CustomerApp\Identity\SignInNotice;
use App\Models\Device;
use App\Models\RefreshToken;
use App\Models\User;
use App\Actions\Auth\GenerateAuthTokenAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\CustomerApp\CustomerContractTest;
use Tests\TestCase;

/**
 * Phase 9, C0-S1 (PHASE9 plan 3.1 H4; row C0-S1 point 18): the notice of a sign-in on a new device and "Bu men emas".
 */
class NoticeTest extends TestCase
{
    use CustomerAppFlow;
    use RefreshDatabase;

    private User $holder;

    /** @var array<string, mixed> the holder's own session, on the first install */
    private array $own;

    /** @var list<array{0: string, 1: string, 2: string, 3: array<string, mixed>}> the pushes FCM was handed */
    private array $pushed = [];

    /** @var array<string, mixed> the session of the new install */
    private array $new;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCustomerApp();
        // Before the first request: the route keeps its controller (and the services it was built with)
        $this->mock(\App\Services\Push\FcmClient::class, function ($mock) {
            $mock->shouldReceive('isConfigured')->andReturn(true);
            $mock->shouldReceive('send')->andReturnUsing(function (\App\Services\Push\PushContent $content, string $token) {
                $this->pushed[] = [$token, $content->title, $content->body, $content->data];

                return new \App\Services\Push\PushOutcome(\App\Services\Push\PushStatus::SENT);
            });
        });

        $this->own = $this->verify()->assertOk()->json('data');
        $this->holder = User::where('phone', self::PHONE)->sole();
        $this->travel(1)->minutes();
        $this->new = $this->signInAsMine(uuid: self::OTHER_DEVICE);
    }

    /** Point 18 */
    public function test_18_the_new_device_sees_no_notice_about_itself_and_the_other_device_sees_it(): void
    {
        $this->as($this->new['token'], 'GET', '/me/sign-in-notice')->assertOk()->assertExactJson(CustomerContractTest::fixture('sign-in-notice.200.none.json'));

        $response = $this->as($this->own['token'], 'GET', '/me/sign-in-notice')->assertOk();
        $this->assertMatchesFixture('sign-in-notice.200.notice.json', $response);
        $notice = SignInNotice::sole();
        $response->assertJsonPath('data.notice.id', $notice->public_id)->assertJsonPath('data.notice.device_name', 'Pixel 8')->assertJsonPath('data.notice.platform', 'android');
        $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/', $response->json('data.notice.signed_in_at'));
        $this->assertSame(['id', 'device_name', 'platform', 'signed_in_at'], array_keys($response->json('data.notice')));
    }

    /** Point 18 */
    public function test_18_answer_me_closes_the_notice(): void
    {
        $id = SignInNotice::sole()->public_id;

        $response = $this->as($this->own['token'], 'POST', "/me/sign-in-notice/{$id}/answer", ['answer' => 'me'])->assertOk();
        $this->assertSame(json_encode(CustomerContractTest::fixture('sign-in-notice-answer.200.json')), json_encode(json_decode((string) $response->getContent(), true)));
        $this->assertMatchesRegularExpression('/"data":\s*\{\s*\}/', (string) $response->getContent());

        $this->assertSame('me', SignInNotice::sole()->answer);
        $this->as($this->own['token'], 'GET', '/me/sign-in-notice')->assertOk()->assertJsonPath('data.notice', null);
        // Both sessions go on
        $this->as($this->new['token'], 'GET', '/me/sign-in-notice')->assertOk();

        // The second answer is a 409
        $this->as($this->own['token'], 'POST', "/me/sign-in-notice/{$id}/answer", ['answer' => 'not_me'])
            ->assertStatus(409)->assertExactJson(CustomerContractTest::fixture('sign-in-notice-answer.409.json'));
        $this->as($this->own['token'], 'GET', '/me/sign-in-notice')->assertOk();
    }

    /** Point 18 */
    public function test_18_not_me_ends_every_app_session_forgets_every_device_and_locks_nothing(): void
    {
        $miniApp = app(GenerateAuthTokenAction::class)->execute($this->holder);
        $id = SignInNotice::sole()->public_id;

        $this->as($this->own['token'], 'POST', "/me/sign-in-notice/{$id}/answer", ['answer' => 'not_me'])->assertOk();

        // Every app session, the caller's too
        $this->as($this->own['token'], 'GET', '/me/sign-in-notice')->assertStatus(401);
        $this->as($this->new['token'], 'GET', '/me/sign-in-notice')->assertStatus(401);
        foreach ([$this->own, $this->new] as $session) {
            $this->anonymous('/auth/refresh', ['refresh_token' => $session['refresh_token'], 'device_uuid' => $session['device']['uuid']])->assertStatus(401);
        }
        $this->assertSame(0, RefreshToken::where('user_id', $this->holder->id)->whereNull('revoked_at')->count());
        $this->assertSame(0, DeviceAccountLink::where('user_id', $this->holder->id)->whereNull('revoked_at')->count());
        $this->assertGreaterThan(0, DeviceAccountLink::where('user_id', $this->holder->id)->count());

        // The Mini App's token is not an app session
        $this->as($miniApp, 'GET', '/me/permissions')->assertOk();

        // No lock: the holder signs in again with an SMS code, as on a new device (H2d here: no Telegram)
        $this->travel(2)->minutes();
        $again = $this->verify()->assertStatus(202)->assertJsonPath('data.reason', 'existing_account');
        $this->anonymous('/auth/phone/claim', ['claim_token' => $again->json('data.claim_token'), 'answer' => 'mine'])
            ->assertOk()->assertJsonPath('data.user.id', $this->holder->id);
        $this->assertNotNull($this->holder->refresh()->phone_verified_at);
    }

    /** Point 18: with Telegram the same answer sends the holder through the Telegram confirmation again (H2c) */
    public function test_18_after_not_me_a_telegram_account_is_confirmed_in_telegram_again(): void
    {
        $this->holder->forceFill(['telegram_id' => '7301'])->save();
        $id = SignInNotice::sole()->public_id;

        $this->as($this->own['token'], 'POST', "/me/sign-in-notice/{$id}/answer", ['answer' => 'not_me'])->assertOk();

        $this->travel(2)->minutes();
        $this->verify()->assertStatus(202)->assertJsonPath('data.reason', 'approval_required');
    }

    /** Point 18 */
    public function test_18_a_foreign_or_unknown_id_is_a_404(): void
    {
        $id = SignInNotice::sole()->public_id;
        $stranger = $this->verify('+998901234560', $this->device(self::THIRD_DEVICE))->assertOk()->json('data');

        foreach (['me', 'not_me'] as $answer) {
            $this->as($stranger['token'], 'POST', "/me/sign-in-notice/{$id}/answer", ['answer' => $answer])
                ->assertStatus(404)->assertExactJson(CustomerContractTest::fixture('sign-in-notice-answer.404.json'));
            $this->as($this->own['token'], 'POST', '/me/sign-in-notice/Zm9vYmFyYmF6cXV4MTIzNA/answer', ['answer' => $answer])
                ->assertStatus(404)->assertJsonPath('data.reason', 'not_found');
        }
        $this->assertNull(SignInNotice::sole()->answered_at);
        $this->as($this->own['token'], 'GET', '/me/sign-in-notice')->assertOk()->assertJsonPath('data.notice.id', $id);
        $this->as($stranger['token'], 'GET', '/me/sign-in-notice')->assertOk()->assertJsonPath('data.notice', null);
    }

    /** Point 18: the install the notice is about cannot answer "me" for itself */
    public function test_18_the_new_device_cannot_answer_its_own_notice(): void
    {
        $id = SignInNotice::sole()->public_id;

        $this->as($this->new['token'], 'POST', "/me/sign-in-notice/{$id}/answer", ['answer' => 'me'])->assertStatus(404);

        $this->assertNull(SignInNotice::sole()->answered_at);
        $this->as($this->own['token'], 'GET', '/me/sign-in-notice')->assertOk()->assertJsonPath('data.notice.id', $id);
    }

    /** Point 18: the account's other installs with a push token are pushed the notice */
    public function test_18_the_other_devices_are_pushed(): void
    {
        Device::where('uuid', $this->own['device']['uuid'])->update(['push_token' => 'push-own']);
        Device::where('uuid', $this->new['device']['uuid'])->update(['push_token' => 'push-new']);

        $this->travel(2)->minutes();
        $this->signInAsMine(uuid: self::THIRD_DEVICE);

        $notice = SignInNotice::latest('id')->firstOrFail();
        $this->assertEqualsCanonicalizing(['push-own', 'push-new'], array_column($this->pushed, 0));
        $this->assertSame(['Yangi qurilmadan kirildi', "Pixel 8, android. Bu siz bo'lmasangiz, ilovani oching.", ['type' => 'new_device_sign_in', 'notice_id' => $notice->public_id]], array_slice($this->pushed[0], 1));
    }
}
