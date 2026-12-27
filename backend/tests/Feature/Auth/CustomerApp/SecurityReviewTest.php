<?php

namespace Tests\Feature\Auth\CustomerApp;

use App\Actions\Auth\GenerateAuthTokenAction;
use App\Domain\CustomerApp\Identity\DeviceAccountLink;
use App\Domain\CustomerApp\Identity\DeviceInfo;
use App\Domain\CustomerApp\Identity\SignInApproval;
use App\Domain\CustomerApp\Identity\SignInNotice;
use App\Domain\CustomerApp\Identity\Tokens;
use App\Domain\Customers\CustomerTelegramLookup;
use App\Enums\NotificationType;
use App\Enums\PlatformRole;
use App\Enums\UserRole;
use App\Models\Address;
use App\Models\Device;
use App\Models\RefreshToken;
use App\Models\Store;
use App\Models\User;
use App\Services\Admin\Customers\UserBlocking;
use App\Services\Auth\StaffPhoneLoginService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\TestCase;

/**
 * Phase 9, C0-S1: what the independent security review found (B1, M1, M2, m1 to m14), each as the test that was red
 * before its fix.
 */
class SecurityReviewTest extends TestCase
{
    use CustomerAppFlow;
    use RefreshDatabase;

    private const CHAT = '7600';

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCustomerApp();
    }

    private function member(): User
    {
        $member = User::create(['name' => 'Support', 'role' => UserRole::PLATFORM]);
        $member->forceFill(['platform_roles' => [PlatformRole::SUPPORT->value]])->save();

        return $member->refresh();
    }

    /**
     * B1: the ways a customer app session is ended on purpose. After each of them the install is new to the account.
     *
     * @return array<string, array{0: string}>
     */
    public static function waysToEndASession(): array
    {
        return [
            'logout' => ['logout'],
            'logout-all' => ['logout-all'],
            'the device is revoked' => ['revoke'],
            'the account is blocked and unblocked' => ['block'],
            'support closes the sessions' => ['support'],
            'the refresh tokens are revoked by any other path' => ['other'],
        ];
    }

    /**
     * B1
     *
     * @dataProvider waysToEndASession
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('waysToEndASession')]
    public function test_b1_an_install_whose_session_was_ended_on_purpose_is_new_to_the_account(string $way): void
    {
        $holder = $this->customer(telegramId: self::CHAT);
        $session = $this->signInWithTelegram(self::CHAT);
        $this->travel(2)->minutes();

        match ($way) {
            'logout' => $this->as($session['token'], 'POST', '/auth/logout')->assertOk(),
            'logout-all' => $this->as($session['token'], 'POST', '/auth/logout-all')->assertOk(),
            'revoke' => $this->as($session['token'], 'DELETE', '/devices/' . $session['device']['uuid'])->assertOk(),
            'block' => [app(UserBlocking::class)->block($holder, $this->member(), 'tekshiruv'), app(UserBlocking::class)->unblock($holder->refresh())],
            'support' => app(UserBlocking::class)->closeSessions($holder),
            'other' => RefreshToken::where('user_id', $holder->id)->update(['revoked_at' => now()]),
        };
        $this->travel(2)->minutes();
        $messages = count($this->botMessages(self::CHAT));
        $sessions = PersonalAccessToken::where('tokenable_id', $holder->id)->count();

        // One SMS code from the same install: the holder's Telegram is asked again, no session
        $this->verify()->assertStatus(202)->assertJsonPath('data.reason', 'approval_required');
        $this->assertSame($sessions, PersonalAccessToken::where('tokenable_id', $holder->id)->count());
        $this->assertCount($messages + 1, $this->botMessages(self::CHAT));
    }

    /** B1 */
    public function test_b1_the_same_for_an_account_without_telegram(): void
    {
        $session = $this->verify()->assertOk()->json('data');
        $this->travel(2)->minutes();
        $this->as($session['token'], 'POST', '/auth/logout')->assertOk();

        $this->travel(2)->minutes();
        $this->verify()->assertStatus(202)->assertJsonPath('data.reason', 'existing_account');
    }

    /** B1, M3 */
    public function test_b1_the_servers_device_uuid_is_no_key_to_the_account_and_never_takes_a_device_row_over(): void
    {
        $holder = $this->customer(telegramId: self::CHAT);
        $session = $this->signInWithTelegram(self::CHAT);
        $this->travel(2)->minutes();

        // What GET /devices (and the control centre) shows of the holder's install
        $shown = $this->as($session['token'], 'GET', '/devices')->assertOk()->json('data.0.uuid');
        $this->assertSame($session['device']['uuid'], $shown);

        // Somebody who saw it sends it as their install's uuid with an SMS code
        $messages = count($this->botMessages(self::CHAT));
        $this->verify(device: $this->device($shown))->assertStatus(202)->assertJsonPath('data.reason', 'approval_required');
        $this->assertCount($messages + 1, $this->botMessages(self::CHAT));

        // The holder's session goes on, on its own device row
        $this->as($session['token'], 'GET', '/me/sign-in-notice')->assertOk();
        $this->assertSame(1, Device::where('user_id', $holder->id)->count());
    }

    /** B1, M3: only the hash of what the app sent is kept, and that value is in no answer */
    public function test_b1_what_the_app_sent_as_its_uuid_never_leaves_the_server(): void
    {
        $holder = $this->customer(telegramId: self::CHAT);
        $step = $this->verify()->assertStatus(202);
        $this->press(self::CHAT, $step->json('data.match_code'));
        $approved = $this->anonymous('/auth/phone/approval', ['approval_token' => $step->json('data.approval_token')])->assertOk();
        $claimed = $this->anonymous('/auth/phone/claim', ['claim_token' => $approved->json('data.claim_token'), 'answer' => 'mine'])->assertOk();
        $token = $claimed->json('data.token');
        $devices = $this->as($token, 'GET', '/devices')->assertOk();
        $refreshed = $this->anonymous('/auth/refresh', ['refresh_token' => $claimed->json('data.refresh_token'), 'device_uuid' => $claimed->json('data.device.uuid')])->assertOk();

        foreach ([$step, $approved, $claimed, $devices, $refreshed] as $response) {
            $this->assertStringNotContainsStringIgnoringCase(self::DEVICE, (string) $response->getContent());
            $this->assertStringNotContainsString(DeviceInfo::hash(self::DEVICE), (string) $response->getContent());
        }
        $this->assertSame(0, Device::where('uuid', self::DEVICE)->count());

        $this->assertSame([DeviceInfo::hash(self::DEVICE)], DeviceAccountLink::where('user_id', $holder->id)->pluck('device_uuid_hash')->all(),
            'only the hash of what the app sent: not the hash of devices.uuid, which the account and the control centre can read');
    }

    /** B1: what "known" is still for: a session that ran out on the same install */
    public function test_b1_a_known_install_whose_session_expired_gets_in_and_the_holder_is_told(): void
    {
        $holder = $this->customer(telegramId: self::CHAT);
        $session = $this->signInWithTelegram(self::CHAT);
        $notices = SignInNotice::count();
        $messages = count($this->botMessages(self::CHAT));

        // The refresh token ran out, the app tried it, and the nightly prune took the rows
        $this->travel(31)->days();
        $this->anonymous('/auth/refresh', ['refresh_token' => $session['refresh_token'], 'device_uuid' => $session['device']['uuid']])->assertStatus(401);
        $this->travel(2)->days();
        $this->artisan('auth:prune-tokens')->assertExitCode(0);
        $this->assertSame(0, RefreshToken::where('user_id', $holder->id)->count());

        $again = $this->verify()->assertOk()->assertJsonPath('data.user.id', $holder->id)->assertJsonPath('data.is_new_user', false);

        // On the install's own device row
        $this->assertSame($session['device']['uuid'], $again->json('data.device.uuid'));
        $this->assertSame(1, Device::where('user_id', $holder->id)->count());
        // And with a notice: the holder's Telegram hears of every session an SMS code opened without them
        $this->assertSame($notices + 1, SignInNotice::count());
        $told = $this->botMessages(self::CHAT);
        $this->assertCount($messages + 1, $told);
        $this->assertStringStartsWith('Hisobingizga yangi qurilmadan kirildi', end($told)['text']);
    }

    /** M1 */
    public function test_m1_a_notice_is_answered_only_by_an_install_that_signed_in_before_it(): void
    {
        $own = $this->verify()->assertOk()->json('data');
        $this->travel(1)->minutes();
        $first = $this->signInAsMine(uuid: self::OTHER_DEVICE);
        $notice = SignInNotice::sole();
        $this->travel(1)->minutes();
        // A second install of whoever holds the SMS codes, signed in after the notice
        $second = $this->signInAsMine(uuid: self::THIRD_DEVICE);

        // It neither sees nor answers the notice about the first one
        $seen = $this->as($second['token'], 'GET', '/me/sign-in-notice')->assertOk()->json('data.notice.id');
        $this->assertNotSame($notice->public_id, $seen);
        $this->assertNull($seen);
        $this->as($second['token'], 'POST', "/me/sign-in-notice/{$notice->public_id}/answer", ['answer' => 'me'])->assertStatus(404);
        $this->assertNull($notice->refresh()->answered_at);

        $later = SignInNotice::latest('id')->firstOrFail();
        $this->assertNotNull($first['token']);

        // The holder's install, older than both, sees the newest and answers either
        $this->as($own['token'], 'GET', '/me/sign-in-notice')->assertOk()->assertJsonPath('data.notice.id', $later->public_id);
        $this->as($own['token'], 'POST', "/me/sign-in-notice/{$notice->public_id}/answer", ['answer' => 'not_me'])->assertOk();
        $this->as($second['token'], 'GET', '/me/sign-in-notice')->assertStatus(401);
    }

    /** M2 */
    public function test_m2_the_account_that_lost_its_proof_to_not_mine_takes_it_back_from_its_telegram_within_30_days(): void
    {
        $owner = $this->customer(telegramId: self::CHAT);
        $miniApp = app(GenerateAuthTokenAction::class)->execute($owner);

        // One SMS code and no session: "I cannot reach Telegram", and then something in the new account
        $step = $this->verify()->assertStatus(202)->json('data');
        $taken = $this->anonymous('/auth/phone/approval/decline', ['approval_token' => $step['approval_token']])->assertOk()->json('data');
        $new = User::findOrFail($taken['user']['id']);
        Address::create(['user_id' => $new->id, 'title' => 'Uy', 'address' => 'Chilonzor 5', 'latitude' => 41.28, 'longitude' => 69.2]);
        $this->assertNull($owner->refresh()->phone_verified_at);
        $this->assertStringContainsString('30 kun ichida', $this->botMessages(self::CHAT)[1]['text']);

        // The owner does what the bot message says, 29 days later
        $this->travel(29)->days();
        $this->as($miniApp, 'POST', '/phone/send-code', ['phone' => self::PHONE])->assertOk();
        $this->as($miniApp, 'POST', '/phone/verify-code', ['phone' => self::PHONE, 'code' => end($this->sms[self::PHONE])])
            ->assertOk()->assertJsonPath('user.id', $owner->id);

        $owner->refresh();
        $this->assertNotNull($owner->phone_verified_at);
        $this->assertSame(User::PHONE_VIA_SMS, $owner->phone_verified_via);
        $this->assertSame(self::CHAT, $owner->telegram_id);

        // Nothing was merged or taken from the new account: its data, its phone and its session
        $new->refresh();
        $this->assertNull($new->telegram_id);
        $this->assertSame(self::PHONE, $new->phone);
        $this->assertSame(1, Address::where('user_id', $new->id)->count());
        $this->assertSame(0, Address::where('user_id', $owner->id)->count());

        // A genuine new holder of the number loses nothing: at the next sign-in both accounts are offered by month,
        // and theirs opens on their install; the owner's still asks the owner's Telegram
        $this->travel(2)->minutes();
        $choice = $this->verify()->assertStatus(409)->assertJsonPath('data.reason', 'account_selection_required');
        $this->assertCount(2, $choice->json('data.accounts'));
        $this->anonymous('/auth/phone/select-account', ['selection_token' => $choice->json('data.selection_token'), 'ref' => $choice->json('data.accounts.1.ref')])
            ->assertOk()->assertJsonPath('data.user.id', $new->id);
        $choice = $this->verify(device: $this->device(self::OTHER_DEVICE))->assertStatus(409);
        $this->anonymous('/auth/phone/select-account', ['selection_token' => $choice->json('data.selection_token'), 'ref' => $choice->json('data.accounts.0.ref')])
            ->assertStatus(202)->assertJsonPath('data.reason', 'approval_required');
    }

    /** M2 */
    public function test_m2_after_30_days_or_for_another_account_the_verification_is_the_409_of_before(): void
    {
        $owner = $this->customer(telegramId: self::CHAT);
        $stranger = User::create(['name' => 'Begona', 'role' => UserRole::CUSTOMER, 'telegram_id' => '7601']);
        $strangerToken = app(GenerateAuthTokenAction::class)->execute($stranger);

        $step = $this->verify()->assertStatus(202)->json('data');
        $new = User::findOrFail($this->anonymous('/auth/phone/approval/decline', ['approval_token' => $step['approval_token']])->assertOk()->json('data.user.id'));
        Address::create(['user_id' => $new->id, 'title' => 'Uy', 'address' => 'Chilonzor 5', 'latitude' => 41.28, 'longitude' => 69.2]);

        // Another Telegram account never gets the proof this way
        $this->travel(2)->minutes();
        $this->as($strangerToken, 'POST', '/phone/send-code', ['phone' => self::PHONE])->assertOk();
        $this->as($strangerToken, 'POST', '/phone/verify-code', ['phone' => self::PHONE, 'code' => end($this->sms[self::PHONE])])->assertStatus(409);
        $this->assertNull($stranger->refresh()->phone_verified_at);

        // Nor the owner once the 30 days are over
        $this->travel(31)->days();
        $ownerToken = app(GenerateAuthTokenAction::class)->execute($owner);
        $this->as($ownerToken, 'POST', '/phone/send-code', ['phone' => self::PHONE])->assertOk();
        $this->as($ownerToken, 'POST', '/phone/verify-code', ['phone' => self::PHONE, 'code' => end($this->sms[self::PHONE])])->assertStatus(409);
        $this->assertNull($owner->refresh()->phone_verified_at);
        $this->assertNotNull($new->refresh()->phone_verified_at);
    }

    /** M2 */
    public function test_m2_an_account_without_telegram_takes_the_proof_back_through_the_app_session_it_still_has(): void
    {
        $session = $this->verify()->assertOk()->json('data');
        $owner = User::where('phone', self::PHONE)->sole();
        $this->travel(2)->minutes();

        $step = $this->verify(device: $this->device(self::OTHER_DEVICE))->assertStatus(202)->json('data');
        $new = User::findOrFail($this->anonymous('/auth/phone/claim', ['claim_token' => $step['claim_token'], 'answer' => 'not_mine'])->assertOk()->json('data.user.id'));
        Address::create(['user_id' => $new->id, 'title' => 'Uy', 'address' => 'Chilonzor 5', 'latitude' => 41.28, 'longitude' => 69.2]);
        $this->assertNull($owner->refresh()->phone_verified_at);

        $this->travel(2)->minutes();
        $this->as($session['token'], 'POST', '/phone/send-code', ['phone' => self::PHONE])->assertOk();
        $this->as($session['token'], 'POST', '/phone/verify-code', ['phone' => self::PHONE, 'code' => end($this->sms[self::PHONE])])->assertOk();

        $this->assertNotNull($owner->refresh()->phone_verified_at);
        $this->assertNotNull($new->refresh()->phone_verified_at);
        $this->assertSame(1, Address::where('user_id', $new->id)->count());
    }

    /** M2: the record of who lost a proof to whom is kept 30 days */
    public function test_m2_the_record_is_pruned_after_30_days(): void
    {
        $this->customer(telegramId: self::CHAT);
        $step = $this->verify()->assertStatus(202)->json('data');
        $this->anonymous('/auth/phone/approval/decline', ['approval_token' => $step['approval_token']])->assertOk();
        $this->assertDatabaseCount('phone_proof_handovers', 1);

        $this->travel(29)->days();
        $this->artisan('customer-app:prune')->assertExitCode(0);
        $this->assertDatabaseCount('phone_proof_handovers', 1);
        $this->travel(2)->days();
        $this->artisan('customer-app:prune')->assertExitCode(0);
        $this->assertDatabaseCount('phone_proof_handovers', 0);
    }

    /** m1 */
    public function test_m1_a_contact_proof_does_not_put_the_older_sharer_before_the_newer_one(): void
    {
        $lookup = app(CustomerTelegramLookup::class);
        $older = $this->customer(self::PHONE, '7610', User::PHONE_VIA_TELEGRAM, now()->subDays(40));
        $newer = User::create(['name' => 'Yangi', 'role' => UserRole::CUSTOMER, 'telegram_id' => '7611', 'phone' => self::PHONE]);

        foreach ([false, true] as $enabled) {
            config(['customer_app.enabled' => $enabled]);
            $this->assertSame($newer->id, $lookup->find(1, self::PHONE, NotificationType::ORDER_UPDATES)?->id, 'as before the contact proof existed: the newest row');
        }

        // Proved by SMS: with the app off as today (a verified one first, the newest row among them); with it on the
        // newest proof
        $first = $this->customer(self::PHONE, '7612', User::PHONE_VIA_SMS, now()->subDays(1));
        $second = $this->customer(self::PHONE, '7613', User::PHONE_VIA_SMS, now()->subDays(20));
        config(['customer_app.enabled' => false]);
        $this->assertSame($second->id, $lookup->find(1, self::PHONE, NotificationType::ORDER_UPDATES)?->id);
        config(['customer_app.enabled' => true]);
        $this->assertSame($first->id, $lookup->find(1, self::PHONE, NotificationType::ORDER_UPDATES)?->id);
        $this->assertNotNull($older->id);
    }

    /** m2 */
    public function test_m2_a_telegram_proof_is_no_login_phone(): void
    {
        $store = Store::create(['slug' => 'review-m2', 'name' => 'Store', 'commission_rate' => 10, 'status' => 'active', 'is_active' => true]);
        // A row that got the proof as a customer and whose role was changed around the model (a query, an import)
        $row = $this->customer(self::PHONE, '7620', User::PHONE_VIA_TELEGRAM);
        User::whereKey($row->id)->toBase()->update(['role' => UserRole::CASHIER->value, 'store_id' => $store->id]);
        $row->refresh();

        $this->assertNull(StaffPhoneLoginService::loginPhone($row));
        $this->assertSame([], app(StaffPhoneLoginService::class)->accountsFor(self::PHONE)->all());

        $card = app(\App\Services\Admin\Customers\UserCardPresenter::class)->card($row, $this->member());
        $staff = null;
        array_walk_recursive($card, function ($value, $key) use (&$staff): void {
            if ($key === 'login_phone' || $key === 'login_phone_proof') {
                $staff[$key] = $value;
            }
        });
        $this->assertSame(['login_phone' => false, 'login_phone_proof' => null], $staff);
    }

    /** C0-I1: the control centre's card says "SMS bilan tasdiqlangan" beside the phone: a shared contact is not that */
    public function test_a_telegram_proof_is_not_shown_as_proved_by_sms_on_the_control_centre_s_card(): void
    {
        $card = fn (User $user) => app(\App\Services\Admin\Customers\UserCardPresenter::class)->card($user, $this->member())['profile']['phone_verified'];
        $contact = $this->customer(self::PHONE, '7630', User::PHONE_VIA_TELEGRAM);

        $this->assertFalse($card($contact));
        $contact->forceFill(['phone_verified_via' => User::PHONE_VIA_SMS])->save();
        $this->assertTrue($card($contact->refresh()));
    }

    /** C0-I1: what the app is handed when the account that lost the proof took it back (docs/PUSH.md, phone_proof_shared) */
    public function test_the_account_that_took_the_proof_hears_by_push_that_the_phone_is_shared(): void
    {
        $pushed = [];
        $this->mock(\App\Services\Push\FcmClient::class, function ($mock) use (&$pushed) {
            $mock->shouldReceive('isConfigured')->andReturn(true);
            $mock->shouldReceive('send')->andReturnUsing(function (\App\Services\Push\PushContent $content, string $token) use (&$pushed) {
                $pushed[] = [$token, $content->title, $content->body, $content->data];

                return new \App\Services\Push\PushOutcome(\App\Services\Push\PushStatus::SENT);
            });
        });
        $session = $this->verify()->assertOk()->json('data');
        $this->travel(2)->minutes();
        $step = $this->verify(device: $this->device(self::OTHER_DEVICE))->assertStatus(202)->json('data');
        $new = $this->anonymous('/auth/phone/claim', ['claim_token' => $step['claim_token'], 'answer' => 'not_mine'])->assertOk()->json('data.user.id');
        \App\Models\Device::where('user_id', $new)->sole()->forceFill(['push_token' => 'install-of-the-new-account'])->save();
        $pushed = [];

        $this->travel(2)->minutes();
        $this->as($session['token'], 'POST', '/phone/send-code', ['phone' => self::PHONE])->assertOk();
        $this->as($session['token'], 'POST', '/phone/verify-code', ['phone' => self::PHONE, 'code' => end($this->sms[self::PHONE])])->assertOk();

        $this->assertSame([['install-of-the-new-account', 'Raqamingiz haqida', "Bu raqamni oldingi hisob egasi ham qayta tasdiqladi. Hisobingiz va ma'lumotlaringiz joyida.", ['type' => 'phone_proof_shared']]], $pushed);
    }

    /** m3 */
    public function test_m3_two_claims_of_one_account_answered_not_mine_leave_one_holder_of_the_proof(): void
    {
        $holder = $this->customer();
        $first = $this->verify()->assertStatus(202)->json('data');
        $second = $this->verify(device: $this->device(self::OTHER_DEVICE))->assertStatus(202)->json('data');

        $this->anonymous('/auth/phone/claim', ['claim_token' => $first['claim_token'], 'answer' => 'not_mine'])->assertOk();
        $this->anonymous('/auth/phone/claim', ['claim_token' => $second['claim_token'], 'answer' => 'not_mine'])
            ->assertStatus(410)->assertJsonPath('data.reason', 'claim_expired');

        $this->assertSame(2, User::where('phone', self::PHONE)->count());
        $this->assertSame(1, User::where('phone', self::PHONE)->whereNotNull('phone_verified_at')->count());
        $this->assertNull($holder->refresh()->phone_verified_at);
    }

    /** m3: the same through the Telegram path */
    public function test_m3_a_decline_after_the_proof_moved_opens_nothing(): void
    {
        $this->customer(telegramId: self::CHAT);
        $first = $this->verify()->assertStatus(202)->json('data');
        $this->press(self::CHAT, $first['match_code']);
        $claim = $this->anonymous('/auth/phone/approval', ['approval_token' => $first['approval_token']])->json('data.claim_token');
        // A second request (a silent one would do too) of the same phone
        $second = $this->verify(device: $this->device(self::OTHER_DEVICE))->assertStatus(202)->json('data');

        $this->anonymous('/auth/phone/claim', ['claim_token' => $claim, 'answer' => 'not_mine'])->assertOk();
        $this->anonymous('/auth/phone/approval/decline', ['approval_token' => $second['approval_token']])->assertStatus(410);

        $this->assertSame(1, User::where('phone', self::PHONE)->whereNotNull('phone_verified_at')->count());
        $this->assertSame(2, User::where('phone', self::PHONE)->count());
    }

    /** m5 */
    public function test_m5_a_telegram_proof_goes_when_the_role_follows_from_the_platform_roles(): void
    {
        $row = $this->customer(self::PHONE, '7630', User::PHONE_VIA_TELEGRAM);

        $row->forceFill(['platform_roles' => [PlatformRole::SUPPORT->value]])->save();

        $row->refresh();
        $this->assertSame(UserRole::PLATFORM, $row->role);
        $this->assertNull($row->phone_verified_at);
        $this->assertNull($row->phone_verified_via);
    }

    /** m6 */
    public function test_m6_a_row_that_only_typed_the_review_phone_does_not_switch_the_review_account_off(): void
    {
        config(['customer_app.review.enabled' => true, 'customer_app.review.phone' => '+998900000077', 'customer_app.review.code' => '424242']);
        // Anybody can type any number into their Mini App profile
        User::create(['name' => 'Yozgan', 'role' => UserRole::CUSTOMER, 'telegram_id' => '7640', 'phone' => '+998900000077']);

        $this->verify('+998900000077', code: '424242')->assertOk();
        $this->assertSame(1, User::where('is_app_review', true)->count());

        // A row that proved the phone does (point 24)
        $this->customer('+998900000077', '7641');
        $this->verify('+998900000077', $this->device(self::OTHER_DEVICE), '424242')->assertStatus(422);
    }

    /** m7 */
    public function test_m7_the_address_budget_is_spent_alike_by_phones_with_and_without_an_account(): void
    {
        $this->customer('+998901230001');
        $key = 'otp-unknown:' . \App\Domain\ClientErrors\ClientErrorLimits::ipKey('10.7.0.1');

        $this->withServerVariables(['REMOTE_ADDR' => '10.7.0.1'])->postJson('/api/v1/auth/phone/send-code', ['phone' => '+998901239901', 'client' => 'customer_mobile'])->assertOk();
        $this->assertSame(1, RateLimiter::attempts($key));
        $this->withServerVariables(['REMOTE_ADDR' => '10.7.0.1'])->postJson('/api/v1/auth/phone/send-code', ['phone' => '+998901230001', 'client' => 'customer_mobile'])->assertOk();
        $this->assertSame(2, RateLimiter::attempts($key), 'the same count whichever kind of phone was asked about');
        // The budgets of SMS to new phones are not touched by a phone that holds an account
        $this->assertSame(1, RateLimiter::attempts('otp-unknown:day'));
        $this->assertCount(1, $this->sms['+998901230001']);
    }

    /** m7 */
    public function test_m7_every_refusal_of_a_code_costs_the_work_of_checking_one(): void
    {
        config(['auth.phone_verification.max_attempts' => 2, 'auth.phone_verification.max_attempts_per_day' => 4]);
        $hasher = new class(app()) extends \Illuminate\Hashing\HashManager
        {
            public int $work = 0;

            public function make($value, array $options = [])
            {
                $this->work++;

                return parent::make($value, $options);
            }

            public function check($value, $hashedValue, array $options = [])
            {
                $this->work++;

                return parent::check($value, $hashedValue, $options);
            }
        };
        $otp = app(\App\Services\Auth\PhoneOtpService::class);
        $otp->send(self::PHONE);
        $wrong = end($this->sms[self::PHONE]) === '111111' ? '222222' : '111111';
        Hash::swap($hasher);

        $paths = [
            'a wrong code' => [self::PHONE, "Tasdiqlash kodi noto'g'ri."],
            'a second wrong code' => [self::PHONE, "Tasdiqlash kodi noto'g'ri."],
            'the attempts of the code are used up' => [self::PHONE, "Urinishlar soni tugadi. Iltimos, kodni qaytadan so'rang."],
            'the same again' => [self::PHONE, "Urinishlar soni tugadi. Iltimos, kodni qaytadan so'rang."],
            'the attempts of the day are used up' => [self::PHONE, "Bugun urinishlar soni tugadi. Iltimos, keyinroq qayta urinib ko'ring."],
            'no code was sent' => ['+998901239999', "Tasdiqlash kodi muddati tugagan yoki noto'g'ri."],
        ];
        foreach ($paths as $path => [$phone, $answer]) {
            $before = $hasher->work;
            $this->assertSame($answer, $otp->verify($phone, $wrong), $path);
            $this->assertSame(1, $hasher->work - $before, "{$path}: one hash, as a wrong code costs");
        }
    }

    /** m8 */
    public function test_m8_the_device_name_in_a_bot_text_is_short_and_cannot_be_a_link_or_a_number(): void
    {
        $label = fn (string $name, ?string $platform = 'android') => (new DeviceInfo('h', $name, $platform))->label();

        $this->assertSame('Pixel 8, android', $label('Pixel 8'));
        $this->assertSame('SM-A515F (Galaxy A51), android', $label('SM-A515F (Galaxy A51)'));
        $this->assertSame("Vali'ning iPhone 15, ios", $label("Vali'ning iPhone 15", 'ios'));
        $this->assertSame('Redmi Note 12 Про, android', $label('Redmi Note 12 Про'));

        foreach (['rizqim.uz/kirish', 'https://t.me/rizqim_support', '@rizqim_support', 'bot.example.com', 'tg://resolve?domain=x', "Kod: 47\nVaqt 12:00", '+998 90 123 45 67', '998901234567', '#promo /start', '<b>x</b> & [y](z)'] as $evil) {
            $text = $label($evil);
            $this->assertMatchesRegularExpression("/\\A[\\p{L}\\p{N} '()\\-]*, android\\z/u", $text, $evil);
            $this->assertDoesNotMatchRegularExpression('/\d{5}/', preg_replace('/\s/', '', $text), "{$evil}: a run of digits a phone turns into a number to call");
        }
        $this->assertSame(30, mb_strlen(explode(', ', $label(str_repeat('Uzun nom ', 20)))[0]));
        // A platform is one of the two the app is built for, or not named
        $this->assertSame('Pixel 8', $label('Pixel 8', 'rizqim.uz'));
        $this->assertSame('Mijoz ilovasi', $label('...', null));
    }

    /** m10, m14: with the real throttle middleware */
    public function test_m10_the_steps_are_limited_by_their_token_and_one_address_does_not_starve_another_install(): void
    {
        $this->withMiddleware(ThrottleRequests::class);
        $this->customer(telegramId: self::CHAT);
        $this->customer('+998901234568', '7651');
        $this->withoutMiddleware(ThrottleRequests::class);
        $first = $this->verify()->assertStatus(202)->json('data.approval_token');
        $second = $this->verify('+998901234568', $this->device(self::OTHER_DEVICE))->assertStatus(202)->json('data.approval_token');
        $this->withMiddleware(ThrottleRequests::class);

        $poll = function (string $token, string $ip) {
            $this->app['auth']->forgetGuards();

            return $this->withServerVariables(['REMOTE_ADDR' => $ip])->postJson('/api/v1/auth/phone/approval', ['approval_token' => $token]);
        };

        // Two installs behind one address (a carrier's NAT) each poll every two seconds for a minute
        for ($i = 0; $i < 30; $i++) {
            $poll($first, '10.8.0.1')->assertOk();
            $poll($second, '10.8.0.1')->assertOk();
        }

        // One token is limited whatever address asks about it
        $statuses = [];
        for ($i = 0; $i < 20; $i++) {
            $statuses[] = $poll($first, "10.8.1.{$i}")->status();
        }
        $this->assertContains(429, $statuses);
        $this->assertSame(429, end($statuses));
        // ... and the other install is not held back by it
        $poll($second, '10.8.0.1')->assertOk();

        // The steps that spend a token: ten a minute a token, not ten a minute an address
        for ($i = 0; $i < 12; $i++) {
            $this->app['auth']->forgetGuards();
            $this->withServerVariables(['REMOTE_ADDR' => '10.8.0.1'])->postJson('/api/v1/auth/phone/claim', ['claim_token' => "nobody-issued-this-{$i}", 'answer' => 'mine'])->assertStatus(410);
        }
        $statuses = [];
        for ($i = 0; $i < 12; $i++) {
            $this->app['auth']->forgetGuards();
            $statuses[] = $this->withServerVariables(['REMOTE_ADDR' => "10.8.2.{$i}"])->postJson('/api/v1/auth/phone/claim', ['claim_token' => 'one-token', 'answer' => 'mine'])->status();
        }
        $this->assertSame(429, end($statuses));
    }

    /** m14: the limits of the routes themselves, with the throttle middleware the other tests switch off */
    public function test_m14_the_real_throttle_answers_429_on_the_eleventh_code_a_minute_and_opens_nothing(): void
    {
        $this->customer();
        $this->anonymous('/auth/phone/send-code', ['phone' => self::PHONE, 'client' => 'customer_mobile'])->assertOk();
        $code = end($this->sms[self::PHONE]);
        $wrong = $code === '111111' ? '222222' : '111111';
        $this->withMiddleware(ThrottleRequests::class);
        config(['auth.phone_verification.max_attempts' => 50]);

        for ($i = 0; $i < 10; $i++) {
            $this->anonymous('/auth/phone/verify', ['phone' => self::PHONE, 'code' => $wrong, 'device' => $this->device()])->assertStatus(422);
        }
        // The right code, past the limit: refused before anything is checked
        $refused = $this->anonymous('/auth/phone/verify', ['phone' => self::PHONE, 'code' => $code, 'device' => $this->device()])->assertStatus(429);
        $refused->assertJsonPath('success', false)->assertHeader('Retry-After');
        $this->assertSame(0, PersonalAccessToken::count());

        // The steps answer the same way past their own limit
        for ($i = 0; $i < 10; $i++) {
            $this->anonymous('/auth/phone/claim', ['claim_token' => 'one-token-nobody-issued', 'answer' => 'mine'])->assertStatus(410);
        }
        $this->anonymous('/auth/phone/claim', ['claim_token' => 'one-token-nobody-issued', 'answer' => 'mine'])
            ->assertStatus(429)->assertJsonPath('success', false)->assertHeader('Retry-After');
    }

    /** m13 */
    public function test_m13_no_phone_and_no_push_token_in_a_key_or_a_step_entry(): void
    {
        $this->customer(telegramId: self::CHAT);
        $device = $this->device() + ['push_token' => 'fcm-token-of-the-install-0123456789'];

        $step = $this->verify(device: $device)->assertStatus(202)->json('data');
        $this->press(self::CHAT, $step['match_code']);
        $this->anonymous('/auth/phone/approval', ['approval_token' => $step['approval_token']])->assertOk();
        $this->verify(code: '000000')->assertStatus(422);
        $this->customer('+998901234568');
        $this->verify('+998901234568', $device)->assertStatus(202);

        $store = Cache::getStore();
        $entries = (new \ReflectionProperty($store, 'storage'))->getValue($store);
        $this->assertNotEmpty($entries);
        foreach ($entries as $key => $entry) {
            $this->assertStringNotContainsString(ltrim(self::PHONE, '+'), (string) $key, 'a plain phone in a cache, limiter or lock key');
            $this->assertStringNotContainsString('fcm-token-of-the-install', serialize($entry['value'] ?? null), "the push token waits in the step entry {$key}");
        }
    }

    /** m14: a request the bot never showed (past the limits) has no button to press */
    public function test_m14_a_silent_request_cannot_be_approved_by_its_id(): void
    {
        $holder = $this->customer(telegramId: self::CHAT);
        $approvals = app(SignInApproval::class);
        config(['customer_app.approval.per_hour' => 1]);

        $shown = $approvals->open($holder, self::PHONE, new DeviceInfo('a'));
        $silent = $approvals->open($holder, self::PHONE, new DeviceInfo('b'));

        $this->assertNull($approvals->press($silent['id'], self::CHAT, $silent['match_code']));
        $this->assertNull($approvals->press($silent['id'], self::CHAT, 'n'));
        $this->assertSame(SignInApproval::PENDING, $approvals->state($silent['id']));
        $this->anonymous('/auth/phone/approval', ['approval_token' => $silent['token']])->assertOk()->assertJsonPath('data.state', 'pending');
        // The one the bot showed is answered as ever
        $this->assertSame(SignInApproval::APPROVED, $approvals->press($shown['id'], self::CHAT, $shown['match_code']));
    }

    /** m14: the confirmation of a phone change is no sign-in */
    public function test_m14_a_phone_change_request_opens_nothing_on_the_sign_in_routes(): void
    {
        $holder = $this->customer(telegramId: self::CHAT);
        $request = app(SignInApproval::class)->open($holder, self::PHONE, new DeviceInfo('a'), SignInApproval::PHONE_CHANGE, '+998907654321');
        $this->assertSame(SignInApproval::APPROVED, app(SignInApproval::class)->press($request['id'], self::CHAT, $request['match_code']));

        $this->anonymous('/auth/phone/approval', ['approval_token' => $request['token']])->assertStatus(410)->assertJsonPath('data.reason', 'approval_expired');
        $this->anonymous('/auth/phone/approval/decline', ['approval_token' => $request['token']])->assertStatus(410);

        $this->assertSame(1, User::count());
        $this->assertNotNull($holder->refresh()->phone_verified_at);
        $this->assertSame(SignInApproval::APPROVED, app(SignInApproval::class)->state($request['id']), 'the phone change still reads its own answer');
    }

    /** m14: an account blocked between the question and the answer */
    public function test_m14_a_claim_of_an_account_blocked_meanwhile_gives_no_session(): void
    {
        $holder = $this->customer();
        $step = $this->verify()->assertStatus(202)->json('data');

        $holder->forceFill(['blocked_at' => now()])->save();

        $this->anonymous('/auth/phone/claim', ['claim_token' => $step['claim_token'], 'answer' => 'mine'])
            ->assertStatus(403)->assertJsonPath('data.reason', 'account_blocked');
        $this->assertSame(0, PersonalAccessToken::count());
        $this->assertSame(0, Device::count());
    }

    /** m14: only a customer's app session changes a phone here */
    public function test_m14_a_staff_or_platform_row_with_an_app_device_cannot_start_a_phone_change(): void
    {
        $session = $this->verify()->assertOk()->json('data');
        $user = User::where('phone', self::PHONE)->sole();
        $store = Store::create(['slug' => 'review-m14', 'name' => 'Store', 'commission_rate' => 10, 'status' => 'active', 'is_active' => true]);
        $changes = app(\App\Domain\CustomerApp\Identity\PhoneChange::class);
        $device = Device::where('uuid', $session['device']['uuid'])->sole();

        // The row became staff, or joined the platform team, while its app session lived
        foreach ([['role' => UserRole::CASHIER, 'store_id' => $store->id], ['role' => UserRole::CUSTOMER, 'store_id' => null, 'platform_role' => PlatformRole::SUPPORT->value]] as $attributes) {
            $row = (clone $user)->forceFill($attributes);
            try {
                $changes->start($row, $device, '+998907654321');
                $this->fail('a phone change was started for ' . json_encode($attributes));
            } catch (\App\Domain\CustomerApp\Identity\IdentityRefusal $e) {
                $this->assertSame('not_app_session', $e->reason);
            }
        }
        $this->assertSame([], $this->sms['+998907654321'] ?? []);
        $this->assertSame(1, count($this->sms[self::PHONE]), 'no code went to the old phone either');
    }
}
