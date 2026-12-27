<?php

namespace Tests\Feature\Auth\CustomerApp;

use App\Actions\Auth\GenerateAuthTokenAction;
use App\Domain\CustomerApp\Identity\DeviceAccountLink;
use App\Domain\CustomerApp\Identity\DeviceInfo;
use App\Domain\CustomerApp\Identity\SignInApproval;
use App\Models\Address;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\CustomerApp\CustomerContractTest;
use Tests\TestCase;

/**
 * Phase 9, C0-S1 (PHASE9 plan 3.1 "Raqamni o'zgartirish"; row C0-S1 points 19 to 23): the phone of an account changes
 * only after its holder is proved: from the app through POST /me/phone-change*, from the Mini App as before.
 */
class PhoneChangeTest extends TestCase
{
    use CustomerAppFlow;
    use RefreshDatabase;

    private const NEW_PHONE = '+998907654321';

    private User $holder;

    /** @var array<string, mixed> */
    private array $session;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCustomerApp();

        $this->session = $this->verify()->assertOk()->json('data');
        $this->holder = User::where('phone', self::PHONE)->sole();
        $this->travel(2)->minutes();
    }

    /** The newest code texted to the phone. */
    private function lastCode(string $phone): string
    {
        $this->assertNotEmpty($this->sms[$phone] ?? [], "no SMS was sent to {$phone}");

        return end($this->sms[$phone]);
    }

    /** A code for a signed-in caller's POST /phone/verify-code. */
    private function profileCode(string $token, string $phone): string
    {
        $this->as($token, 'POST', '/phone/send-code', ['phone' => $phone])->assertOk();

        return $this->lastCode($phone);
    }

    private function wrong(string $code): string
    {
        return $code === '111111' ? '222222' : '111111';
    }

    /** Point 19 */
    public function test_19_an_app_session_cannot_verify_another_phone_through_the_profile_route(): void
    {
        $code = $this->profileCode($this->session['token'], self::NEW_PHONE);

        $this->as($this->session['token'], 'POST', '/phone/verify-code', ['phone' => self::NEW_PHONE, 'code' => $code])
            ->assertStatus(403)->assertExactJson(CustomerContractTest::fixture('phone-verify-code.403.use_phone_change.json'));

        $this->assertSame(self::PHONE, $this->holder->refresh()->phone);
        // Refused before the code was looked at: it is not spent
        $this->assertSame(0, (int) \App\Models\PhoneVerification::where('phone', self::NEW_PHONE)->value('attempts'));
    }

    /** Point 19 */
    public function test_19_an_app_session_renews_the_proof_of_its_own_phone(): void
    {
        $proved = $this->holder->phone_verified_at->toIso8601String();
        $this->travel(160)->days();
        $session = $this->verify()->assertOk()->json('data');
        $this->travel(2)->minutes();

        $code = $this->profileCode($session['token'], self::PHONE);
        $this->as($session['token'], 'POST', '/phone/verify-code', ['phone' => self::PHONE, 'code' => $code])->assertOk();

        $this->holder->refresh();
        $this->assertNotSame($proved, $this->holder->phone_verified_at->toIso8601String());
        $this->assertTrue($this->holder->phone_verified_at->greaterThan(now()->subMinute()));
        // The session goes on
        $this->as($session['token'], 'GET', '/me/sign-in-notice')->assertOk();
    }

    /** Point 19 */
    public function test_19_the_mini_app_session_changes_the_phone_as_before_and_the_app_sessions_end(): void
    {
        $this->holder->forceFill(['telegram_id' => '7401'])->save();
        $miniApp = app(GenerateAuthTokenAction::class)->execute($this->holder);

        $code = $this->profileCode($miniApp, self::NEW_PHONE);
        $this->as($miniApp, 'POST', '/phone/verify-code', ['phone' => self::NEW_PHONE, 'code' => $code])
            ->assertOk()->assertJsonPath('user.phone', self::NEW_PHONE);

        $this->holder->refresh();
        $this->assertSame(self::NEW_PHONE, $this->holder->phone);
        $this->assertNotNull($this->holder->phone_verified_at);
        // The app signs in again with the new phone, as a new device
        $this->as($this->session['token'], 'GET', '/me/sign-in-notice')->assertStatus(401);
        $this->assertSame(0, DeviceAccountLink::where('user_id', $this->holder->id)->whereNull('revoked_at')->count());
        $this->as($miniApp, 'GET', '/me/permissions')->assertOk();
    }

    /** Point 20 */
    public function test_20_without_telegram_the_old_phone_proves_the_holder_and_the_change_ends_the_other_sessions(): void
    {
        $other = $this->signInAsMine(uuid: self::OTHER_DEVICE);
        $this->travel(2)->minutes();
        $smsBefore = count($this->sms[self::PHONE]);

        $start = $this->as($this->session['token'], 'POST', '/me/phone-change', ['new_phone' => self::NEW_PHONE])->assertOk();
        $this->assertMatchesFixture('phone-change.200.old_phone.json', $start);
        $start->assertJsonPath('data.method', 'old_phone')->assertJsonPath('data.expires_in', 900);
        $this->assertSame(['change_token', 'method', 'expires_in'], array_keys($start->json('data')));
        $token = $start->json('data.change_token');
        $this->assertCount($smsBefore + 1, $this->sms[self::PHONE], 'the code goes to the OLD phone');
        $this->assertArrayNotHasKey(self::NEW_PHONE, $this->sms);

        // Finishing without the old phone's code
        $this->as($this->session['token'], 'POST', '/me/phone-change/finish', ['change_token' => $token, 'code' => '123456'])
            ->assertStatus(409)->assertExactJson(CustomerContractTest::fixture('phone-change-finish.409.not_proved.json'));

        // A wrong and a missing code of the old phone
        $oldCode = $this->lastCode(self::PHONE);
        $this->as($this->session['token'], 'POST', '/me/phone-change/prove', ['change_token' => $token, 'code' => $this->wrong($oldCode)])
            ->assertStatus(422)->assertExactJson(CustomerContractTest::fixture('phone-change-prove.422.code_invalid.json'));
        $this->as($this->session['token'], 'POST', '/me/phone-change/prove', ['change_token' => $token])
            ->assertStatus(422)->assertJsonPath('data.reason', 'code_invalid');
        $this->assertArrayNotHasKey(self::NEW_PHONE, $this->sms);

        $this->as($this->session['token'], 'POST', '/me/phone-change/prove', ['change_token' => $token, 'code' => $oldCode])
            ->assertOk()->assertExactJson(CustomerContractTest::fixture('phone-change-prove.200.proved.json'));
        $this->assertCount(1, $this->sms[self::NEW_PHONE], 'proved: the code for the new phone goes out now');

        $newCode = $this->lastCode(self::NEW_PHONE);
        $this->as($this->session['token'], 'POST', '/me/phone-change/finish', ['change_token' => $token, 'code' => $this->wrong($newCode)])
            ->assertStatus(422)->assertJsonPath('data.reason', 'code_invalid');
        $this->assertSame(self::PHONE, $this->holder->refresh()->phone);

        $finish = $this->as($this->session['token'], 'POST', '/me/phone-change/finish', ['change_token' => $token, 'code' => $newCode])->assertOk();
        $this->assertMatchesFixture('phone-change-finish.200.json', $finish);
        $finish->assertJsonPath('data.user.phone', self::NEW_PHONE)->assertJsonPath('data.user.id', $this->holder->id);

        $this->holder->refresh();
        $this->assertSame(self::NEW_PHONE, $this->holder->phone);
        $this->assertSame(User::PHONE_VIA_SMS, $this->holder->phone_verified_via);
        $this->assertTrue($this->holder->phone_verified_at->greaterThan(now()->subMinute()));

        // This session goes on, the other one ends and its install is forgotten
        $this->as($this->session['token'], 'GET', '/me/sign-in-notice')->assertOk();
        $this->as($other['token'], 'GET', '/me/sign-in-notice')->assertStatus(401);
        $this->anonymous('/auth/refresh', ['refresh_token' => $other['refresh_token'], 'device_uuid' => $other['device']['uuid']])->assertStatus(401);
        $refreshed = $this->anonymous('/auth/refresh', ['refresh_token' => $this->session['refresh_token'], 'device_uuid' => $this->session['device']['uuid']])->assertOk();
        $this->assertSame([DeviceInfo::hash(self::DEVICE)],
            DeviceAccountLink::where('user_id', $this->holder->id)->whereNull('revoked_at')->orderBy('id')->pluck('device_uuid_hash')->all());

        // Audited, with the phones masked
        $log = AuditLog::where('action', 'customer.phone_changed')->sole();
        $this->assertStringNotContainsString(self::NEW_PHONE, (string) json_encode($log->toArray()));
        $this->assertStringNotContainsString(self::PHONE, (string) json_encode($log->toArray()));

        // The token is spent
        $this->as($refreshed->json('data.token'), 'POST', '/me/phone-change/finish', ['change_token' => $token, 'code' => $newCode])
            ->assertStatus(410)->assertJsonPath('data.reason', 'change_expired');
        // The old phone no longer signs in to the account
        $this->travel(2)->minutes();
        $this->verify(self::PHONE)->assertOk()->assertJsonPath('data.is_new_user', true);
    }

    /** Point 20 */
    public function test_20_a_new_phone_another_customer_holds_is_refused_only_at_the_end(): void
    {
        $taken = $this->customer(self::NEW_PHONE);

        $start = $this->as($this->session['token'], 'POST', '/me/phone-change', ['new_phone' => self::NEW_PHONE])->assertOk();
        $start->assertJsonPath('data.method', 'old_phone');
        $token = $start->json('data.change_token');

        $this->as($this->session['token'], 'POST', '/me/phone-change/prove', ['change_token' => $token, 'code' => $this->lastCode(self::PHONE)])
            ->assertOk()->assertJsonPath('data.state', 'proved');
        // Until the new phone's code is right nothing says the phone is taken
        $newCode = $this->lastCode(self::NEW_PHONE);
        $this->as($this->session['token'], 'POST', '/me/phone-change/finish', ['change_token' => $token, 'code' => $this->wrong($newCode)])
            ->assertStatus(422)->assertJsonPath('data.reason', 'code_invalid');

        $this->as($this->session['token'], 'POST', '/me/phone-change/finish', ['change_token' => $token, 'code' => $newCode])
            ->assertStatus(409)->assertExactJson(CustomerContractTest::fixture('phone-change-finish.409.phone_taken.json'));

        $this->assertSame(self::PHONE, $this->holder->refresh()->phone);
        $this->assertNotNull($taken->refresh()->phone_verified_at);
        $this->as($this->session['token'], 'GET', '/me/sign-in-notice')->assertOk();
    }

    /** Point 20 */
    public function test_20_the_same_phone_and_an_expired_or_foreign_token(): void
    {
        $this->as($this->session['token'], 'POST', '/me/phone-change', ['new_phone' => self::PHONE])
            ->assertStatus(422)->assertExactJson(CustomerContractTest::fixture('phone-change.422.same_phone.json'));

        $token = $this->as($this->session['token'], 'POST', '/me/phone-change', ['new_phone' => self::NEW_PHONE])->assertOk()->json('data.change_token');
        $oldCode = $this->lastCode(self::PHONE);

        // Another account's session cannot use the token
        $stranger = $this->verify('+998901234560', $this->device(self::THIRD_DEVICE))->assertOk()->json('data');
        $this->as($stranger['token'], 'POST', '/me/phone-change/prove', ['change_token' => $token, 'code' => $oldCode])
            ->assertStatus(410)->assertExactJson(CustomerContractTest::fixture('phone-change-prove.410.expired.json'));
        // Nor the account's other install (a stolen session that learned the token)
        $other = $this->signInAsMine(uuid: self::OTHER_DEVICE);
        $this->as($other['token'], 'POST', '/me/phone-change/prove', ['change_token' => $token, 'code' => $oldCode])->assertStatus(410);

        $this->as($this->session['token'], 'POST', '/me/phone-change/prove', ['change_token' => 'nobody-issued-this', 'code' => $oldCode])
            ->assertStatus(410)->assertJsonPath('data.reason', 'change_expired');

        $this->travel(901)->seconds();
        $fresh = $this->verify()->assertOk()->json('data');
        $this->as($fresh['token'], 'POST', '/me/phone-change/prove', ['change_token' => $token, 'code' => $oldCode])->assertStatus(410);
        $this->as($fresh['token'], 'POST', '/me/phone-change/finish', ['change_token' => $token, 'code' => '123456'])->assertStatus(410);
        $this->assertSame(self::PHONE, $this->holder->refresh()->phone);
    }

    /** Point 21 */
    public function test_21_a_telegram_account_confirms_in_the_bot_and_a_wrong_number_denies(): void
    {
        $this->holder->forceFill(['telegram_id' => '7402'])->save();

        $start = $this->as($this->session['token'], 'POST', '/me/phone-change', ['new_phone' => self::NEW_PHONE])->assertOk();
        $this->assertMatchesFixture('phone-change.200.telegram.json', $start);
        $start->assertJsonPath('data.method', 'telegram')->assertJsonPath('data.expires_in', 900);
        $this->assertMatchesRegularExpression('/^[1-9]\d$/', $start->json('data.match_code'));
        $token = $start->json('data.change_token');

        $message = $this->botMessages('7402')[0];
        $this->assertStringStartsWith("Hisobingiz raqamini …43 21 ga o'zgartirish so'rovi.\nIlova ekranidagi sonni tanlang.", $message['text']);
        $this->assertArrayNotHasKey(self::NEW_PHONE, $this->sms, 'no SMS before the holder confirmed');

        $this->as($this->session['token'], 'POST', '/me/phone-change/prove', ['change_token' => $token])
            ->assertOk()->assertExactJson(CustomerContractTest::fixture('phone-change-prove.200.pending.json'));
        // An SMS code does not replace the bot's answer
        $this->as($this->session['token'], 'POST', '/me/phone-change/prove', ['change_token' => $token, 'code' => '123456'])
            ->assertOk()->assertJsonPath('data.state', 'pending');
        $this->as($this->session['token'], 'POST', '/me/phone-change/finish', ['change_token' => $token, 'code' => '123456'])
            ->assertStatus(409)->assertJsonPath('data.reason', 'not_proved');

        // Somebody else's Telegram cannot confirm
        $this->assertNull($this->press('7402', $start->json('data.match_code'), '7499'));
        $this->assertSame(SignInApproval::DENIED, $this->press('7402', $start->json('data.match_code') === '55' ? '56' : '55'));

        $this->as($this->session['token'], 'POST', '/me/phone-change/prove', ['change_token' => $token])
            ->assertStatus(410)->assertExactJson(CustomerContractTest::fixture('phone-change-prove.410.denied.json'));
        $this->as($this->session['token'], 'POST', '/me/phone-change/finish', ['change_token' => $token, 'code' => '123456'])->assertStatus(410);
        $this->assertArrayNotHasKey(self::NEW_PHONE, $this->sms);
        $this->assertSame(self::PHONE, $this->holder->refresh()->phone);

        // The approval of a phone change is not a sign-in approval: its id opens nothing on the sign-in routes
        $this->anonymous('/auth/phone/approval', ['approval_token' => $this->approvalId('7402')])->assertStatus(410);
    }

    /** Point 21 */
    public function test_21_the_right_number_proves_and_the_change_is_told_in_telegram(): void
    {
        $this->holder->forceFill(['telegram_id' => '7403'])->save();
        $start = $this->as($this->session['token'], 'POST', '/me/phone-change', ['new_phone' => self::NEW_PHONE])->assertOk();
        $token = $start->json('data.change_token');

        $this->assertSame(SignInApproval::APPROVED, $this->press('7403', $start->json('data.match_code')));
        $this->as($this->session['token'], 'POST', '/me/phone-change/prove', ['change_token' => $token])->assertOk()->assertJsonPath('data.state', 'proved');
        // Asked again: still proved, no second SMS
        $this->as($this->session['token'], 'POST', '/me/phone-change/prove', ['change_token' => $token])->assertOk()->assertJsonPath('data.state', 'proved');
        $this->assertCount(1, $this->sms[self::NEW_PHONE]);

        $this->as($this->session['token'], 'POST', '/me/phone-change/finish', ['change_token' => $token, 'code' => $this->lastCode(self::NEW_PHONE)])
            ->assertOk()->assertJsonPath('data.user.phone', self::NEW_PHONE)->assertJsonPath('data.user.telegram_id', '7403');

        $messages = $this->botMessages('7403');
        $this->assertSame("Hisobingiz raqami …43 21 ga o'zgartirildi.", end($messages)['text']);
    }

    /** Point 22 */
    public function test_22_the_mini_app_token_cannot_start_a_phone_change(): void
    {
        $miniApp = app(GenerateAuthTokenAction::class)->execute($this->holder);

        $this->as($miniApp, 'POST', '/me/phone-change', ['new_phone' => self::NEW_PHONE])
            ->assertStatus(403)->assertExactJson(CustomerContractTest::fixture('phone-change.403.not_app_session.json'));
        $this->as($miniApp, 'POST', '/me/phone-change/prove', ['change_token' => 'x', 'code' => '123456'])->assertStatus(410);
        $this->assertSame([], $this->sms[self::NEW_PHONE] ?? []);
    }

    /** Point 23 */
    public function test_23_a_verification_in_the_mini_app_takes_the_proof_back_from_an_empty_account_without_telegram(): void
    {
        // The Mini App customer whose phone an app sign-in took ("not mine")
        $owner = User::create(['name' => 'Egasi', 'role' => 'customer', 'telegram_id' => '7404', 'phone' => self::PHONE]);
        $miniApp = app(GenerateAuthTokenAction::class)->execute($owner);
        $this->assertNull($owner->refresh()->phone_verified_at);

        $code = $this->profileCode($miniApp, self::PHONE);
        $response = $this->as($miniApp, 'POST', '/phone/verify-code', ['phone' => self::PHONE, 'code' => $code])->assertOk();
        $response->assertJsonPath('user.id', $owner->id);
        $this->assertArrayNotHasKey('account_linked', $response->json());

        // The proof is the owner's; the empty app account lost it and its sessions, and nothing was merged
        $this->assertNotNull($owner->refresh()->phone_verified_at);
        $this->assertSame('7404', $owner->telegram_id);
        $this->holder->refresh();
        $this->assertNull($this->holder->phone_verified_at);
        $this->assertNull($this->holder->telegram_id);
        $this->as($this->session['token'], 'GET', '/me/sign-in-notice')->assertStatus(401);
        $this->as($miniApp, 'GET', '/me/permissions')->assertOk();
    }

    /** Point 23 */
    public function test_23_an_account_that_holds_something_keeps_the_proof(): void
    {
        Address::create(['user_id' => $this->holder->id, 'title' => 'Uy', 'address' => 'Chilonzor 5', 'latitude' => 41.28, 'longitude' => 69.2]);
        $owner = User::create(['name' => 'Egasi', 'role' => 'customer', 'telegram_id' => '7405']);
        $miniApp = app(GenerateAuthTokenAction::class)->execute($owner);

        $code = $this->profileCode($miniApp, self::PHONE);
        $this->as($miniApp, 'POST', '/phone/verify-code', ['phone' => self::PHONE, 'code' => $code])
            ->assertStatus(409)->assertJsonPath('data.reason', 'phone_linked_to_another_account');

        $this->assertNotNull($this->holder->refresh()->phone_verified_at);
        $this->assertNull($this->holder->telegram_id, 'the Telegram account is not moved onto the app account (no merging)');
        $this->assertNull($owner->refresh()->phone_verified_at);
        $this->assertSame('7405', $owner->telegram_id);
        $this->as($this->session['token'], 'GET', '/me/sign-in-notice')->assertOk();
    }

    /** Point 23: an empty holder that has a Telegram account of its own keeps the proof too */
    public function test_23_an_empty_account_with_telegram_keeps_the_proof(): void
    {
        $this->holder->forceFill(['telegram_id' => '7406'])->save();
        $owner = User::create(['name' => 'Egasi', 'role' => 'customer', 'telegram_id' => '7407']);
        $miniApp = app(GenerateAuthTokenAction::class)->execute($owner);

        $code = $this->profileCode($miniApp, self::PHONE);
        $this->as($miniApp, 'POST', '/phone/verify-code', ['phone' => self::PHONE, 'code' => $code])->assertStatus(409);

        $this->assertNotNull($this->holder->refresh()->phone_verified_at);
    }
}
