<?php

namespace Tests\Feature\Auth\CustomerApp;

use App\Domain\CustomerApp\Identity\DeviceAccountLink;
use App\Domain\CustomerApp\Identity\DeviceInfo;
use App\Enums\UserRole;
use App\Models\PhoneVerification;
use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\TestCase;

/**
 * Phase 9, C0-S1 (PHASE9 plan 3.1, row C0-S1 "Kirish", points 1 to 4 and 8 to 11): POST /auth/phone/verify and
 * /auth/phone/select-account for a customer.
 */
class SignInTest extends TestCase
{
    use CustomerAppFlow;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCustomerApp();
    }

    /** Point 1 */
    public function test_01_without_a_customer_app_device_the_customer_sign_in_is_refused_and_gives_no_token(): void
    {
        $this->customer();
        $code = $this->codeFor();

        $bodies = [
            'no device' => ['phone' => self::PHONE, 'code' => $code],
            'no uuid' => ['phone' => self::PHONE, 'code' => $code, 'device' => ['type' => 'customer_mobile', 'name' => 'Pixel 8']],
            'a web device' => ['phone' => self::PHONE, 'code' => $code, 'device' => ['type' => 'web', 'uuid' => self::DEVICE]],
            'a courier device' => ['phone' => self::PHONE, 'code' => $code, 'account' => 'customer', 'device' => ['type' => 'courier', 'uuid' => self::DEVICE]],
        ];

        foreach ($bodies as $name => $body) {
            $response = $this->anonymous('/auth/phone/verify', $body);
            $response->assertStatus(422)->assertExactJson(\Tests\Feature\CustomerApp\CustomerContractTest::fixture('verify.422.device_required.json'));
            $this->assertStringNotContainsString('token', (string) $response->getContent(), $name);
        }

        $this->assertSame(0, PersonalAccessToken::count());
        // The code was not spent: the app signs in with it
        $this->verify(code: $code)->assertStatus(202);
    }

    /** Point 2 */
    public function test_02_with_the_setting_off_the_customer_sign_in_is_closed_and_the_code_is_not_spent(): void
    {
        $code = $this->codeFor();
        config(['customer_app.enabled' => false]);

        $this->verify(code: $code)->assertStatus(403)
            ->assertExactJson(\Tests\Feature\CustomerApp\CustomerContractTest::fixture('verify.403.customer_app_off.json'));
        $this->assertSame(0, User::where('phone', self::PHONE)->count());
        $this->assertSame(0, PersonalAccessToken::count());
        $this->assertNull(PhoneVerification::where('phone', self::PHONE)->value('verified_at'));
        $this->assertSame(0, (int) PhoneVerification::where('phone', self::PHONE)->value('attempts'));

        // Without a device the answer is the device's, whatever the setting
        $this->anonymous('/auth/phone/verify', ['phone' => self::PHONE, 'code' => $code])->assertStatus(422)->assertJsonPath('data.reason', 'device_required');
        // The choice between accounts is closed too
        $this->anonymous('/auth/phone/select-account', ['selection_token' => 'sel_x', 'ref' => 'Zm9vYmFyYmF6cXV4MTIzNA'])
            ->assertStatus(403)->assertJsonPath('data.reason', 'customer_app_off');

        config(['customer_app.enabled' => true]);
        $this->verify(code: $code)->assertOk();
    }

    /** Point 3 (H2a) */
    public function test_03_a_phone_nobody_holds_opens_a_new_customer_proved_by_sms_on_a_known_device(): void
    {
        $response = $this->verify()->assertOk();
        $this->assertMatchesFixture('verify.200.new.json', $response);

        $user = User::where('phone', self::PHONE)->sole();
        $this->assertSame(UserRole::CUSTOMER, $user->role);
        $this->assertNull($user->telegram_id);
        $this->assertSame(User::PHONE_VIA_SMS, $user->phone_verified_via);
        $this->assertNotNull($user->phone_verified_at);
        $response->assertJsonPath('data.is_new_user', true)->assertJsonPath('data.user.id', $user->id)->assertJsonPath('data.deletion', null);
        $this->assertTrue(DeviceAccountLink::where('user_id', $user->id)->where('device_uuid_hash', DeviceInfo::hash(self::DEVICE))->whereNull('revoked_at')->exists());
        // Only the hash of the install's uuid is kept
        $this->assertSame(0, DeviceAccountLink::where('device_uuid_hash', self::DEVICE)->count());

        // The token is an app session of that account
        $this->as($response->json('data.token'), 'GET', '/me/sign-in-notice')->assertOk();

        // The same install signs in again without being asked (H2b), the answer of a known account
        $again = $this->verify()->assertOk()->assertJsonPath('data.is_new_user', false)->assertJsonPath('data.user.id', $user->id);
        $this->assertMatchesFixture('verify.200.known.json', $again);
        $this->assertSame(1, User::where('phone', self::PHONE)->count());
    }

    /** Point 4 (B2, H2c) */
    public function test_04_a_telegram_account_on_a_new_device_gets_no_session_and_nothing_about_the_account(): void
    {
        $holder = $this->customer(telegramId: '7001');
        $holder->forceFill(['balance' => 15000])->save();

        $response = $this->verify()->assertStatus(202);
        $this->assertMatchesFixture('verify.202.approval_required.json', $response);

        $this->assertSame(['reason', 'approval_token', 'match_code', 'expires_in'], array_keys($response->json('data')));
        $body = (string) $response->getContent();
        foreach (['"user"', '"token"', 'Aziz', '15000', 'opened_month', '7001', '"balance"'] as $leak) {
            $this->assertStringNotContainsString($leak, $body);
        }
        $this->assertMatchesRegularExpression('/^[1-9]\d$/', $response->json('data.match_code'));
        $this->assertSame(600, $response->json('data.expires_in'));
        $this->assertGreaterThanOrEqual(43, strlen($response->json('data.approval_token')));
        $this->assertSame(0, PersonalAccessToken::count());
        $this->assertSame(0, DeviceAccountLink::count());

        // The holder's Telegram got the request: three numbers, one of them the app's, and "Bu men emas"
        $message = $this->botMessages('7001')[0];
        $this->assertStringContainsString("RIZQIM ilovasiga kirish so'rovi.\nQurilma: Pixel 8, android\nVaqt: ", $message['text']);
        $numbers = array_map(fn (array $button) => $button['text'], $message['reply_markup']['inline_keyboard'][0]);
        $this->assertCount(3, array_unique($numbers));
        $this->assertContains($response->json('data.match_code'), $numbers);
        $this->assertSame('Bu men emas', $message['reply_markup']['inline_keyboard'][1][0]['text']);
        foreach ($message['reply_markup']['inline_keyboard'] as $row) {
            foreach ($row as $button) {
                $this->assertLessThan(64, strlen($button['callback_data']));
                $this->assertStringNotContainsString($response->json('data.approval_token'), $button['callback_data']);
            }
        }
    }

    /** Point 8 (H2d, H2b) */
    public function test_08_an_account_without_telegram_on_a_new_device_is_only_named_by_the_month_it_was_opened(): void
    {
        $holder = $this->customer();

        $response = $this->verify()->assertStatus(202);
        $this->assertMatchesFixture('verify.202.existing_account.json', $response);
        $this->assertSame(['reason', 'claim_token', 'opened_month', 'expires_in'], array_keys($response->json('data')));
        $response->assertJsonPath('data.opened_month', '2026-03')->assertJsonPath('data.expires_in', 600);
        $this->assertStringNotContainsString('Aziz', (string) $response->getContent());
        $this->assertSame(0, PersonalAccessToken::count());
        $this->assertSame([], $this->bot);

        // A known install signs in at once
        $this->anonymous('/auth/phone/claim', ['claim_token' => $response->json('data.claim_token'), 'answer' => 'mine'])->assertOk();
        $this->verify()->assertOk()->assertJsonPath('data.user.id', $holder->id)->assertJsonPath('data.is_new_user', false);
        // Another install is asked again
        $this->verify(device: $this->device(self::OTHER_DEVICE))->assertStatus(202)->assertJsonPath('data.reason', 'existing_account');
    }

    /** Point 8: the month is the account's opening in Tashkent time */
    public function test_08_the_opened_month_is_tashkent_time(): void
    {
        // 31 March 20:30 UTC is 1 April in Tashkent
        $this->customer(openedAt: '2026-03-31 20:30:00');

        $this->verify()->assertStatus(202)->assertJsonPath('data.opened_month', '2026-04');
    }

    /** Point 9 (H5) */
    public function test_09_a_proof_older_than_180_days_on_an_account_without_telegram_no_longer_signs_in(): void
    {
        $stale = $this->customer(provedAt: now()->subDays(181));

        $response = $this->verify()->assertOk()->assertJsonPath('data.is_new_user', true);
        $this->assertNotSame($stale->id, $response->json('data.user.id'));

        $stale->refresh();
        $this->assertNull($stale->phone_verified_at);
        $this->assertNull($stale->phone_verified_via);
        $this->assertSame(self::PHONE, $stale->phone, 'the old account keeps the phone as a contact number');
        $this->assertSame(2, User::where('phone', self::PHONE)->count());
    }

    /** Point 9 */
    public function test_09_a_proof_of_179_days_still_names_the_account(): void
    {
        $holder = $this->customer(provedAt: now()->subDays(179));

        $this->verify()->assertStatus(202)->assertJsonPath('data.reason', 'existing_account');
        $this->assertNotNull($holder->refresh()->phone_verified_at);
    }

    /** Point 9: only a proof of holding the phone renews the proof */
    public function test_09_refreshing_the_token_does_not_renew_the_proof(): void
    {
        $session = $this->verify()->assertOk()->json('data');
        $user = User::where('phone', self::PHONE)->sole();
        $proved = $user->phone_verified_at->toIso8601String();

        $this->travel(20)->days();
        $refreshed = $this->anonymous('/auth/refresh', ['refresh_token' => $session['refresh_token'], 'device_uuid' => $session['device']['uuid']])->assertOk();
        $this->as($refreshed->json('data.token'), 'GET', '/me/sign-in-notice')->assertOk();

        $this->assertSame($proved, $user->refresh()->phone_verified_at->toIso8601String());

        // A sign-in with an SMS code does renew it
        $this->verify()->assertOk();
        $this->assertNotSame($proved, $user->refresh()->phone_verified_at->toIso8601String());
    }

    /** Point 9 */
    public function test_09_a_telegram_account_is_a_candidate_however_old_its_proof(): void
    {
        $holder = $this->customer(telegramId: '7002', provedAt: now()->subDays(400));

        $this->verify()->assertStatus(202)->assertJsonPath('data.reason', 'approval_required');
        $this->assertNotNull($holder->refresh()->phone_verified_at);

        // And one proved by its own Telegram contact (H1)
        $contact = $this->customer('+998901234568', '7003', User::PHONE_VIA_TELEGRAM, now()->subDays(400));
        $this->verify('+998901234568')->assertStatus(202)->assertJsonPath('data.reason', 'approval_required');
        $this->assertSame(User::PHONE_VIA_TELEGRAM, $contact->refresh()->phone_verified_via);
    }

    /** Point 10 (H2e) */
    public function test_10_several_accounts_are_listed_by_month_and_the_chosen_one_goes_through_the_same_steps(): void
    {
        $older = $this->customer(openedAt: '2025-11-10 08:00:00');
        $newer = $this->customer(telegramId: '7004', openedAt: '2026-03-04 08:30:00');

        $response = $this->verify()->assertStatus(409);
        $this->assertMatchesFixture('verify.409.account_selection_required.json', $response);
        $response->assertJsonPath('data.selection_expires_in', 300)->assertJsonCount(2, 'data.accounts');
        $accounts = $response->json('data.accounts');
        $this->assertSame(['2025-11', '2026-03'], array_column($accounts, 'opened_month'));
        foreach ($accounts as $account) {
            $this->assertSame(['ref', 'opened_month'], array_keys($account));
            $this->assertMatchesRegularExpression('/^[A-Za-z0-9_-]{22}$/', $account['ref']);
        }
        $this->assertStringNotContainsString('Aziz', (string) $response->getContent());
        $this->assertStringNotContainsString((string) $older->uuid, (string) $response->getContent());

        // The one without Telegram: 202 existing_account
        $picked = $this->anonymous('/auth/phone/select-account', ['selection_token' => $response->json('data.selection_token'), 'ref' => $accounts[0]['ref']]);
        $picked->assertStatus(202)->assertJsonPath('data.reason', 'existing_account')->assertJsonPath('data.opened_month', '2025-11');
        $this->anonymous('/auth/phone/claim', ['claim_token' => $picked->json('data.claim_token'), 'answer' => 'mine'])
            ->assertOk()->assertJsonPath('data.user.id', $older->id);

        // The token was spent by the choice
        $this->anonymous('/auth/phone/select-account', ['selection_token' => $response->json('data.selection_token'), 'ref' => $accounts[1]['ref']])
            ->assertStatus(422)->assertExactJson(\Tests\Feature\CustomerApp\CustomerContractTest::fixture('select-account.422.selection_invalid.json'));

        // The one with Telegram: 202 approval_required
        $second = $this->verify(device: $this->device(self::OTHER_DEVICE))->assertStatus(409);
        $this->anonymous('/auth/phone/select-account', ['selection_token' => $second->json('data.selection_token'), 'ref' => $second->json('data.accounts.1.ref')])
            ->assertStatus(202)->assertJsonPath('data.reason', 'approval_required');

        // On the install that is known to the older account the choice signs in: 200
        $third = $this->verify()->assertStatus(409);
        $this->anonymous('/auth/phone/select-account', ['selection_token' => $third->json('data.selection_token'), 'ref' => $third->json('data.accounts.0.ref')])
            ->assertOk()->assertJsonPath('data.user.id', $older->id);
        $this->assertNotNull($newer->refresh()->phone_verified_at);
    }

    /** Point 10 */
    public function test_10_a_foreign_or_stale_ref_is_refused_and_spends_the_selection(): void
    {
        $this->customer(openedAt: '2025-11-10 08:00:00');
        $this->customer();

        $first = $this->verify()->assertStatus(409);
        $second = $this->verify(device: $this->device(self::OTHER_DEVICE))->assertStatus(409);

        // A ref of another selection
        $this->anonymous('/auth/phone/select-account', ['selection_token' => $first->json('data.selection_token'), 'ref' => $second->json('data.accounts.0.ref')])
            ->assertStatus(422)->assertJsonPath('data.reason', 'selection_invalid');
        // The selection is gone with the wrong guess
        $this->anonymous('/auth/phone/select-account', ['selection_token' => $first->json('data.selection_token'), 'ref' => $first->json('data.accounts.0.ref')])
            ->assertStatus(422)->assertJsonPath('data.reason', 'selection_invalid');

        // Expired
        $this->travel(301)->seconds();
        $this->anonymous('/auth/phone/select-account', ['selection_token' => $second->json('data.selection_token'), 'ref' => $second->json('data.accounts.0.ref')])
            ->assertStatus(422)->assertJsonPath('data.reason', 'selection_invalid');
        $this->assertSame(0, PersonalAccessToken::count());
    }

    /** Point 10: the account lost the phone's proof between the list and the choice */
    public function test_10_a_chosen_account_that_no_longer_holds_the_proof_is_refused(): void
    {
        $older = $this->customer(openedAt: '2025-11-10 08:00:00');
        $this->customer();

        $response = $this->verify()->assertStatus(409);
        $older->forceFill(['phone' => '+998900000001'])->save();

        $this->anonymous('/auth/phone/select-account', ['selection_token' => $response->json('data.selection_token'), 'ref' => $response->json('data.accounts.0.ref')])
            ->assertStatus(422)->assertJsonPath('data.reason', 'selection_invalid');
    }

    /** Point 11 */
    public function test_11_a_staff_or_platform_row_is_never_signed_in_to_through_the_customer_path(): void
    {
        $store = Store::create(['slug' => 'c0s1-store', 'name' => 'Store', 'commission_rate' => 10, 'status' => 'active', 'is_active' => true]);
        $cashier = User::create(['name' => 'Kassir', 'store_id' => $store->id, 'role' => UserRole::CASHIER]);
        $cashier->forceFill(['phone' => self::PHONE, 'phone_verified_at' => now(), 'phone_verified_via' => User::PHONE_VIA_SMS])->save();
        $owner = User::create(['name' => 'Ega', 'store_id' => $store->id, 'role' => UserRole::OWNER, 'telegram_id' => '7005']);
        $owner->forceFill(['phone' => self::PHONE, 'phone_verified_at' => now(), 'phone_verified_via' => User::PHONE_VIA_VOUCHED])->save();

        // A staff member gets a customer account of their own (plan 3.1, "Xodimlar")
        $response = $this->verify()->assertOk()->assertJsonPath('data.is_new_user', true)->assertJsonPath('data.user.role', 'customer');
        $this->assertNotContains($response->json('data.user.id'), [$cashier->id, $owner->id]);
        $this->assertNull($response->json('data.store'));
        $this->assertSame([], $this->botMessages('7005'));

        // A platform account's phone signs nobody in and opens nothing
        $admin = User::create(['name' => 'Admin', 'role' => UserRole::SUPER_ADMIN]);
        $admin->forceFill(['phone' => '+998901234569', 'phone_verified_at' => now(), 'phone_verified_via' => User::PHONE_VIA_SMS])->save();
        $refused = $this->verify('+998901234569')->assertStatus(403);
        $refused->assertExactJson(\Tests\Feature\CustomerApp\CustomerContractTest::fixture('verify.403.platform_account.json'));
        $this->assertSame(1, User::where('phone', '+998901234569')->count());
    }

    /** Point 11: a customer row that joined the platform team is no candidate either */
    public function test_11_a_row_with_a_platform_role_is_no_candidate(): void
    {
        $member = $this->customer();
        $member->forceFill(['platform_role' => \App\Enums\PlatformRole::cases()[1]])->save();
        $this->assertNotSame(UserRole::CUSTOMER, $member->refresh()->role);

        $this->verify()->assertStatus(403)->assertJsonPath('data.reason', 'platform_account');
    }

    /** Point 11: a contact proves a customer row only; once the row becomes staff the proof is gone */
    public function test_11_a_telegram_proof_does_not_become_a_staff_login_phone(): void
    {
        $store = Store::create(['slug' => 'c0s1-store-2', 'name' => 'Store', 'commission_rate' => 10, 'status' => 'active', 'is_active' => true]);
        $row = $this->customer(telegramId: '7006', via: User::PHONE_VIA_TELEGRAM);

        $row->forceFill(['role' => UserRole::CASHIER, 'store_id' => $store->id])->save();

        $this->assertNull($row->refresh()->phone_verified_at, 'the holder of the number now could sign in to this staff account by SMS');
        $this->assertSame(self::PHONE, $row->phone);
    }

    /** A blocked account: as every sign-in answers it, no bot message and no new account for its phone */
    public function test_a_blocked_account_is_refused_before_any_step(): void
    {
        $holder = $this->customer(telegramId: '7007');
        $holder->forceFill(['blocked_at' => now()])->save();

        $this->verify()->assertStatus(403)->assertJsonPath('data.reason', 'account_blocked');
        $this->assertSame([], $this->bot);
        $this->assertSame(1, User::where('phone', self::PHONE)->count());
    }

    /** A wrong code: the one refusal, and nothing about the phone */
    public function test_a_wrong_code_is_the_one_refusal_whoever_holds_the_phone(): void
    {
        $this->customer(telegramId: '7008');
        $right = $this->codeFor();
        $wrong = $right === '111111' ? '222222' : '111111';

        $known = $this->verify(code: $wrong)->assertStatus(422);
        $known->assertExactJson(\Tests\Feature\CustomerApp\CustomerContractTest::fixture('verify.422.code.json'));
        $unknown = $this->anonymous('/auth/phone/verify', ['phone' => '+998901239999', 'code' => $wrong, 'device' => $this->device()]);
        $this->assertSame([$known->status(), $known->json()], [$unknown->status(), $unknown->json()]);
        $this->assertSame([], $this->bot);
    }

    /** Two sign-ins at the same moment for a new phone make one account */
    public function test_two_valid_codes_for_a_new_phone_make_one_account(): void
    {
        $first = $this->codeFor();
        $this->travel(61)->seconds();
        $second = $this->codeFor();
        $this->assertNotSame($first, $second);

        $this->verify(code: $first)->assertOk()->assertJsonPath('data.is_new_user', true);
        // The other live code was spent with it
        $this->verify(device: $this->device(self::OTHER_DEVICE), code: $second)->assertStatus(422);
        $this->assertSame(1, User::where('phone', self::PHONE)->count());
    }
}
