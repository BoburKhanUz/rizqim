<?php

namespace Tests\Feature\Auth\CustomerApp;

use App\Domain\CustomerApp\Identity\DeviceAccountLink;
use App\Domain\Customers\CustomerTelegramLookup;
use App\Enums\NotificationType;
use App\Models\RefreshToken;
use App\Models\User;
use App\Services\Auth\AccountLinkingService;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Mockery\MockInterface;
use Tests\TestCase;

/**
 * Phase 9, the third review of the customer app's server side: the small findings (m2, m3, m6).
 */
class ThirdReviewTest extends TestCase
{
    use CustomerAppFlow;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCustomerApp();
    }

    private function refresh(array $session): TestResponse
    {
        return $this->anonymous('/auth/refresh', ['refresh_token' => $session['refresh_token'], 'device_uuid' => $session['device']['uuid']]);
    }

    private function known(User $user): bool
    {
        return DeviceAccountLink::where('user_id', $user->id)->whereNull('revoked_at')->exists();
    }

    /** m2: what config/customer_app.php and docs/API.md say of the switch */
    public function test_m2_the_customer_branch_of_the_phone_sign_in_is_closed_while_the_app_is_off(): void
    {
        $user = $this->customer();
        $code = $this->codeFor();
        config(['customer_app.enabled' => false]);

        $this->verify(self::PHONE, null, $code)->assertStatus(403)->assertJsonPath('data.reason', 'customer_app_off');
        $this->anonymous('/auth/phone/verify', ['phone' => self::PHONE, 'code' => $code])->assertStatus(422)->assertJsonPath('data.reason', 'device_required');
        $this->assertSame(0, DB::table('personal_access_tokens')->where('tokenable_id', $user->id)->count());
    }

    /** m3: the app was closed for longer than the refresh token lives, and asked twice */
    public function test_m3_a_refresh_token_that_ran_out_and_is_retried_does_not_forget_the_install(): void
    {
        $user = $this->customer();
        $session = $this->signInAsMine();
        $this->travelTo(RefreshToken::where('user_id', $user->id)->sole()->expires_at->copy()->addDay());

        $this->refresh($session)->assertStatus(401)->assertJsonPath('data.reason', 'refresh_expired');
        $this->refresh($session)->assertStatus(401)->assertJsonPath('data.reason', 'refresh_invalid');

        $this->assertTrue($this->known($user));
        $user->refresh()->forceFill(['phone_verified_at' => now()])->save();
        $this->verify()->assertOk()->assertJsonPath('data.user.id', $user->id);
    }

    public function test_m3_reuse_and_a_real_revocation_still_forget_it(): void
    {
        $user = $this->customer();
        $session = $this->signInAsMine();
        $this->refresh($session)->assertOk();
        $this->travel(2)->minutes();
        // Nothing of the new pair was used: the answer was lost, and the app repeats (RefreshLostAnswerTest)
        $next = $this->refresh($session)->assertOk()->json('data.token');
        $this->assertTrue($this->known($user), 'a lost answer');
        // The new pair was used: a copy
        $this->as($next, 'GET', '/user')->assertOk();
        $this->refresh($session)->assertStatus(401)->assertJsonPath('data.reason', 'refresh_reused');
        $this->assertFalse($this->known($user), 'reuse');

        $second = $this->signInAsMine();
        $this->assertTrue($this->known($user));
        // Presented with another device's uuid: the family is revoked before its time
        $this->refresh(['device' => ['uuid' => self::OTHER_DEVICE]] + $second)->assertStatus(401)->assertJsonPath('data.reason', 'refresh_invalid');
        $this->assertFalse($this->known($user), 'a foreign device');

        $third = $this->signInAsMine();
        RefreshToken::where('user_id', $user->id)->whereNull('revoked_at')->update(['revoked_at' => now()]);
        $this->refresh($third)->assertStatus(401);
        $this->assertFalse($this->known($user), 'revoked');
    }

    /** m6: a proof whose way is not recorded is a proof, and not one made with a contact */
    public function test_m6_a_proof_without_a_recorded_way_ranks_as_an_sms_proof(): void
    {
        $lookup = app(CustomerTelegramLookup::class);
        $unrecorded = $this->customer(self::PHONE, '7801');
        DB::table('users')->where('id', $unrecorded->id)->update(['phone_verified_via' => null]);
        $this->customer(self::PHONE, '7802', User::PHONE_VIA_TELEGRAM);

        foreach ([false, true] as $enabled) {
            config(['customer_app.enabled' => $enabled]);
            $this->assertSame($unrecorded->id, $lookup->find(1, self::PHONE, NotificationType::ORDER_UPDATES)?->id);
        }
    }

    public function test_m6_deleting_a_device_finds_its_rows_by_an_index(): void
    {
        foreach (['device_account_links', 'sign_in_notices'] as $table) {
            $leading = collect(DB::select('select indexdef from pg_indexes where tablename = ?', [$table]))->filter(fn ($index) => str_contains($index->indexdef, '(device_id)'));
            $this->assertCount(1, $leading, $table);
        }
    }

    private function wrong(string $phone = self::PHONE): TestResponse
    {
        $right = array_slice($this->sms[$phone] ?? [], -2);
        $code = collect(['111111', '222222', '333333'])->first(fn (string $code) => !in_array($code, $right, true));

        return $this->verify($phone, null, $code)->assertStatus(422);
    }

    /** A wrong code and one that can fit no more are told apart for the app */
    public function test_a_wrong_code_and_an_expired_one_have_their_own_reasons(): void
    {
        $this->customer();
        $code = $this->codeFor();
        $this->assertMatchesFixture('verify.422.code.json', $this->wrong()->assertJsonPath('data.reason', 'code_invalid'));

        $this->travel(301)->seconds();
        $this->assertMatchesFixture('verify.422.code_expired.json', $this->verify(self::PHONE, null, $code)->assertStatus(422)->assertJsonPath('data.reason', 'code_expired'));

        // A new code starts over, and a success leaves nothing behind
        $code = $this->codeFor();
        $this->wrong()->assertJsonPath('data.reason', 'code_invalid');
        $this->verify(self::PHONE, null, $code)->assertStatus(202);
        $this->travel(10)->minutes();
        $this->wrong()->assertJsonPath('data.reason', 'code_invalid');
    }

    public function test_a_code_whose_tries_are_used_up_is_an_expired_one(): void
    {
        config(['auth.phone_verification.max_attempts' => 3]);
        $code = $this->codeFor();
        $this->wrong()->assertJsonPath('data.reason', 'code_invalid');
        $this->wrong()->assertJsonPath('data.reason', 'code_invalid');
        $this->wrong()->assertJsonPath('data.reason', 'code_expired');
        $this->verify(self::PHONE, null, $code)->assertStatus(422)->assertJsonPath('data.reason', 'code_expired');
    }

    /** R4: the reasons say what was asked for, never whether the phone holds an account or was texted */
    public function test_the_reasons_do_not_tell_a_phone_with_an_account_from_one_without(): void
    {
        config(['customer_app.unknown_sms.per_day' => 0, 'auth.phone_verification.max_attempts' => 3]);
        $this->customer();
        $stranger = '+998901239999';
        $answers = [];
        foreach ([self::PHONE, $stranger] as $phone) {
            $seen = [$this->wrong($phone)->json()];
            $this->anonymous('/auth/phone/send-code', ['phone' => $phone, 'client' => 'customer_mobile'])->assertOk();
            array_push($seen, $this->wrong($phone)->json(), $this->wrong($phone)->json(), $this->wrong($phone)->json(), $this->wrong($phone)->json());
            $this->anonymous('/auth/phone/send-code', ['phone' => $phone])->assertOk();
            $seen[] = $this->wrong($phone)->json();
            $this->travel(6)->minutes();
            $seen[] = $this->wrong($phone)->json();
            $this->travel(1)->hours();
            $seen[] = $this->wrong($phone)->json();
            $answers[$phone] = $seen;
        }
        $this->assertArrayNotHasKey($stranger, $this->sms, 'the stranger was sent nothing');
        $this->assertSame($answers[self::PHONE], $answers[$stranger]);
        $this->assertSame(['code_invalid', 'code_invalid', 'code_invalid', 'code_expired', 'code_expired', 'code_invalid', 'code_expired', 'code_invalid'], array_column(array_column($answers[$stranger], 'data'), 'reason'));
    }

    /** The reasons do not tell a stranger that somebody signs in with this phone just now */
    public function test_an_address_that_did_not_ask_for_a_code_learns_nothing_from_the_reason(): void
    {
        $this->customer();
        $this->codeFor();
        $this->travel(301)->seconds();

        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.99']);
        $this->wrong()->assertJsonPath('data.reason', 'code_invalid');
        $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1']);
        $this->wrong()->assertJsonPath('data.reason', 'code_expired');
    }

    /** The reviewers' phone answers like any other */
    public function test_the_reviewers_phone_has_the_same_reasons(): void
    {
        config(['auth.phone_verification.max_attempts' => 2, 'customer_app.review.enabled' => true, 'customer_app.review.phone' => '+998901110000', 'customer_app.review.code' => '482913']);
        $this->assertTrue(app(\App\Domain\CustomerApp\Identity\ReviewAccount::class)->appliesTo('+998901110000'));
        $this->anonymous('/auth/phone/send-code', ['phone' => '+998901110000', 'client' => 'customer_mobile'])->assertOk();
        $this->assertArrayNotHasKey('+998901110000', $this->sms);
        $this->wrong('+998901110000')->assertJsonPath('data.reason', 'code_invalid');
        $this->wrong('+998901110000')->assertJsonPath('data.reason', 'code_expired');
    }

    public function test_the_staff_answer_to_a_wrong_code_has_no_reason(): void
    {
        $this->codeFor();
        $this->travel(6)->minutes();
        $this->anonymous('/auth/phone/verify', ['phone' => self::PHONE, 'code' => '111111', 'account' => 'staff', 'device' => ['type' => 'courier', 'uuid' => self::DEVICE]])
            ->assertStatus(422)->assertExactJson(['success' => false, 'message' => \App\Services\Auth\PhoneOtpService::SIGN_IN_REFUSAL, 'data' => []]);
    }

    private function shareContact(int $fromId): TestResponse
    {
        $this->app['auth']->forgetGuards();
        $this->flushHeaders();

        return $this->postJson('/api/v1/telegram/webhook', ['update_id' => random_int(1, 1000000), 'message' => [
            'message_id' => 5,
            'from' => ['id' => $fromId, 'first_name' => 'Vali', 'is_bot' => false],
            'chat' => ['id' => $fromId, 'type' => 'private'],
            'date' => now()->timestamp,
            'contact' => ['phone_number' => ltrim(self::PHONE, '+'), 'first_name' => 'Vali', 'user_id' => $fromId],
        ]], ['X-Telegram-Bot-Api-Secret-Token' => 'customer-app-secret']);
    }

    /** Somebody else's sign-in holds the number's lock for longer than the bot waits */
    private function busyOnce(): void
    {
        $this->partialMock(AccountLinkingService::class, fn (MockInterface $mock) => $mock->shouldReceive('proveByContact')->once()->andThrow(new LockTimeoutException()));
    }

    public function test_m6_a_contact_shared_while_the_number_is_busy_is_no_error_for_telegram(): void
    {
        $existing = User::create(['name' => 'Vali', 'telegram_id' => '7803']);
        $this->busyOnce();

        $this->shareContact(7803)->assertOk()->assertJsonPath('status', 'contact_busy');

        $this->assertNull($existing->refresh()->phone_verified_at);
        $messages = $this->botMessages('7803');
        $this->assertCount(1, $messages, 'nothing says that the number was confirmed');
        $this->assertStringContainsString('yana bir marta', $messages[0]['text']);
        $this->assertTrue($messages[0]['reply_markup']['keyboard'][0][0]['request_contact']);

        // Shared again a minute later
        $this->app->forgetInstance(AccountLinkingService::class);
        $this->app->offsetUnset(AccountLinkingService::class);
        $this->shareContact(7803)->assertOk()->assertJsonPath('status', 'contact_linked');
        $this->assertSame([self::PHONE, User::PHONE_VIA_TELEGRAM], [$existing->refresh()->phone, $existing->phone_verified_via]);
    }

    public function test_m6_a_new_sender_is_registered_all_the_same(): void
    {
        $this->busyOnce();

        $this->shareContact(7804)->assertOk()->assertJsonPath('status', 'contact_busy');

        $this->assertNull(User::where('telegram_id', '7804')->sole()->phone_verified_at);
    }

    /** The real lock, held by somebody else */
    public function test_m6_the_real_lock_of_the_number_is_what_the_bot_waits_for(): void
    {
        $this->customer(self::PHONE, '7805');
        app(AccountLinkingService::class)->withPhoneLock(self::PHONE, function () {
            $this->shareContact(7805)->assertOk()->assertJsonPath('status', 'contact_busy');
        });
    }
}
