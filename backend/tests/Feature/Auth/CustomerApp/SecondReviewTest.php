<?php

namespace Tests\Feature\Auth\CustomerApp;

use App\Actions\Auth\GenerateAuthTokenAction;
use App\Domain\CustomerApp\Identity\DeviceAccountLink;
use App\Domain\CustomerApp\Identity\SignInNotice;
use App\Domain\CustomerApp\Identity\SignInNotices;
use App\Enums\UserRole;
use App\Models\Address;
use App\Models\RefreshToken;
use App\Models\User;
use App\Services\Admin\PlatformTeamService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\TestCase;

/**
 * Phase 9, C0-S1: the minors of the second, narrow review (n1 to n6), each as the test that was red before its fix.
 */
class SecondReviewTest extends TestCase
{
    use CustomerAppFlow;
    use RefreshDatabase;

    private const CHAT = '7700';

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCustomerApp();
    }

    /** n1 */
    public function test_n1_sign_out_works_with_an_expired_access_token_and_the_sessions_refresh_token(): void
    {
        $session = $this->verify()->assertOk()->json('data');
        // The access token (15 minutes) ran out; the app signs out before it refreshed
        $this->travel(20)->minutes();
        $this->as($session['token'], 'GET', '/me/sign-in-notice')->assertStatus(401);

        $out = $this->as($session['token'], 'POST', '/auth/logout', ['refresh_token' => $session['refresh_token']])->assertOk();
        $out->assertExactJson(['success' => true, 'message' => 'Tizimdan chiqdingiz.', 'data' => null]);

        // The session is over and the install is new to the account
        $this->anonymous('/auth/refresh', ['refresh_token' => $session['refresh_token'], 'device_uuid' => $session['device']['uuid']])->assertStatus(401);
        $this->assertSame(0, DeviceAccountLink::whereNull('revoked_at')->count());
        $this->travel(2)->minutes();
        $this->verify()->assertStatus(202)->assertJsonPath('data.reason', 'existing_account');
    }

    /** n1 */
    public function test_n1_without_a_bearer_the_refresh_token_alone_signs_out_and_an_unknown_one_answers_the_same(): void
    {
        $session = $this->verify()->assertOk()->json('data');
        $other = $this->signInAsMine(uuid: self::OTHER_DEVICE);
        $answer = ['success' => true, 'message' => 'Tizimdan chiqdingiz.', 'data' => null];

        $this->anonymous('/auth/logout', ['refresh_token' => 'nobody-ever-issued-this-refresh-token'])->assertOk()->assertExactJson($answer);
        $this->assertSame(2, RefreshToken::whereNull('revoked_at')->count());

        $this->anonymous('/auth/logout', ['refresh_token' => $session['refresh_token']])->assertOk()->assertExactJson($answer);
        // That session only: its access token too; the other install goes on
        $this->as($session['token'], 'GET', '/me/sign-in-notice')->assertStatus(401);
        $this->as($other['token'], 'GET', '/me/sign-in-notice')->assertOk();
        $this->assertSame(1, DeviceAccountLink::whereNull('revoked_at')->count());

        // Already signed out: the same answer, nothing more
        $this->anonymous('/auth/logout', ['refresh_token' => $session['refresh_token']])->assertOk()->assertExactJson($answer);
        $this->as($other['token'], 'GET', '/me/sign-in-notice')->assertOk();

        // Neither a bearer nor a refresh token: as before
        $this->anonymous('/auth/logout', [])->assertStatus(401);
    }

    /** n1: a refresh token that was already spent is a stolen copy wherever it shows up */
    public function test_n1_a_spent_refresh_token_on_sign_out_ends_the_family_as_on_refresh(): void
    {
        $session = $this->verify()->assertOk()->json('data');
        $this->travel(1)->minutes();
        $next = $this->anonymous('/auth/refresh', ['refresh_token' => $session['refresh_token'], 'device_uuid' => $session['device']['uuid']])->assertOk()->json('data');
        // A second refresh, so the spent token has a successor that was itself used (no "lost answer" case)
        $this->travel(1)->minutes();
        $last = $this->anonymous('/auth/refresh', ['refresh_token' => $next['refresh_token'], 'device_uuid' => $session['device']['uuid']])->assertOk()->json('data');

        $this->anonymous('/auth/logout', ['refresh_token' => $session['refresh_token']])->assertOk()
            ->assertExactJson(['success' => true, 'message' => 'Tizimdan chiqdingiz.', 'data' => null]);

        $this->as($last['token'], 'GET', '/me/sign-in-notice')->assertStatus(401);
        $this->anonymous('/auth/refresh', ['refresh_token' => $last['refresh_token'], 'device_uuid' => $session['device']['uuid']])->assertStatus(401);
        $this->assertSame(0, DeviceAccountLink::whereNull('revoked_at')->count());
    }

    /** n2 */
    public function test_n2_a_family_revoked_for_reuse_is_no_session_that_ran_out_even_after_the_prune(): void
    {
        $session = $this->verify()->assertOk()->json('data');
        $this->travel(1)->minutes();
        $next = $this->anonymous('/auth/refresh', ['refresh_token' => $session['refresh_token'], 'device_uuid' => $session['device']['uuid']])->assertOk()->json('data');
        $this->travel(1)->minutes();
        $this->anonymous('/auth/refresh', ['refresh_token' => $next['refresh_token'], 'device_uuid' => $session['device']['uuid']])->assertOk();
        // The stolen copy is used: the family ends
        $this->anonymous('/auth/refresh', ['refresh_token' => $session['refresh_token'], 'device_uuid' => $session['device']['uuid']])
            ->assertStatus(401)->assertJsonPath('data.reason', 'refresh_reused');
        $this->assertSame(0, DeviceAccountLink::whereNull('revoked_at')->count(), 'the link is closed at once, not left to the refresh rows');

        $this->travel(32)->days();
        $this->artisan('auth:prune-tokens')->assertExitCode(0);
        $this->assertSame(0, RefreshToken::count());

        $this->verify()->assertStatus(202)->assertJsonPath('data.reason', 'existing_account');
    }

    /** n2 */
    public function test_n2_the_team_and_store_paths_that_end_every_session_close_the_links(): void
    {
        $this->verify()->assertOk();
        $user = User::where('phone', self::PHONE)->sole();
        app(PlatformTeamService::class)->endSessions($user);
        $this->assertSame(0, DeviceAccountLink::whereNull('revoked_at')->count());

        $this->travel(2)->minutes();
        $this->signInAsMine();
        $this->assertSame(1, DeviceAccountLink::whereNull('revoked_at')->count());
        $user->refresh()->retireFromStore();
        $this->assertSame(0, DeviceAccountLink::whereNull('revoked_at')->count());
    }

    /** n3 */
    public function test_n3_an_install_under_its_own_unanswered_notice_cannot_say_me_for_another(): void
    {
        $own = $this->verify()->assertOk()->json('data');
        $this->travel(1)->minutes();
        $first = $this->signInAsMine(uuid: self::OTHER_DEVICE);
        $aboutFirst = SignInNotice::sole();
        $this->travel(1)->minutes();
        $this->signInAsMine(uuid: self::THIRD_DEVICE);
        $aboutSecond = SignInNotice::latest('id')->firstOrFail();

        // The first newcomer vouches for the second
        $this->as($first['token'], 'POST', "/me/sign-in-notice/{$aboutSecond->public_id}/answer", ['answer' => 'me'])->assertStatus(404);
        $this->assertNull($aboutSecond->refresh()->answered_at);

        // Once the holder said "me" for the first one, it is an install like the holder's
        $this->as($own['token'], 'POST', "/me/sign-in-notice/{$aboutFirst->public_id}/answer", ['answer' => 'me'])->assertOk();
        $this->as($first['token'], 'POST', "/me/sign-in-notice/{$aboutSecond->public_id}/answer", ['answer' => 'me'])->assertOk();
    }

    /** n3: a sign-in the owner approved in the bot is confirmed already; one entered by SMS alone is not */
    public function test_n3_an_install_approved_in_the_bot_may_say_me_and_the_approval_confirms_that_install_only(): void
    {
        $this->customer(telegramId: self::CHAT);
        $first = $this->signInWithTelegram(self::CHAT);
        $this->travel(1)->minutes();
        $second = $this->signInWithTelegram(self::CHAT, uuid: self::OTHER_DEVICE);
        $aboutSecond = SignInNotice::latest('id')->firstOrFail();

        // The first install came in through the owner's own Telegram: it answers for the second
        $this->as($first['token'], 'POST', "/me/sign-in-notice/{$aboutSecond->public_id}/answer", ['answer' => 'me'])->assertOk();

        // The first install's session runs out, and it comes back with an SMS code alone (a known install): that
        // sign-in is not confirmed by the approval of a month ago
        $this->travel(31)->days();
        $this->anonymous('/auth/refresh', ['refresh_token' => $first['refresh_token'], 'device_uuid' => $first['device']['uuid']])->assertStatus(401);
        $back = $this->verify()->assertOk()->json('data');
        $aboutReturn = SignInNotice::latest('id')->firstOrFail();
        $this->assertNull($aboutReturn->answer);

        $this->travel(1)->minutes();
        $third = $this->signInWithTelegram(self::CHAT, uuid: self::THIRD_DEVICE);
        $aboutThird = SignInNotice::latest('id')->firstOrFail();
        $this->as($back['token'], 'POST', "/me/sign-in-notice/{$aboutThird->public_id}/answer", ['answer' => 'me'])->assertStatus(404);

        // Only the sign-ins that went through the bot carry the mark, each for its own install (the second one's
        // was answered "me" since)
        $this->assertNotNull($second['token']);
        $this->assertSame(
            [$first['device']['uuid'], $third['device']['uuid']],
            SignInNotice::where('answer', SignInNotice::APPROVED)->orderBy('id')->get()->map(fn (SignInNotice $notice) => \App\Models\Device::findOrFail($notice->device_id)->uuid)->all(),
        );
        // They are still open questions to the other installs and to the bot's "Bu men emas"
        $this->assertSame(0, SignInNotice::where('answer', SignInNotice::APPROVED)->whereNotNull('answered_at')->count());
        $this->assertTrue(app(SignInNotices::class)->pressNotMe($aboutThird->public_id, self::CHAT));
        $this->assertSame(SignInNotice::NOT_ME, $aboutThird->refresh()->answer);
    }

    /** n3: whoever enters by SMS alone cannot get that mark */
    public function test_n3_a_sign_in_by_sms_alone_is_never_confirmed_by_itself(): void
    {
        $this->verify()->assertOk();
        $this->travel(1)->minutes();
        // "Mine" on an account without Telegram, twice, from two installs of whoever holds the SMS codes
        $thief = $this->signInAsMine(uuid: self::OTHER_DEVICE);
        $this->travel(1)->minutes();
        $this->signInAsMine(uuid: self::THIRD_DEVICE);
        $aboutSecond = SignInNotice::latest('id')->firstOrFail();

        $this->assertSame(0, SignInNotice::whereNotNull('answer')->count());
        $this->as($thief['token'], 'POST', "/me/sign-in-notice/{$aboutSecond->public_id}/answer", ['answer' => 'me'])->assertStatus(404);

        // Nor does a claim token say so: the mark is set by the server from the bot's approval, not by the request
        $step = $this->verify(device: $this->device('0190a3b0-0000-7000-8000-000000000197'))->assertStatus(202)->json('data');
        $this->anonymous('/auth/phone/claim', ['claim_token' => $step['claim_token'], 'answer' => 'mine', 'approved' => true])->assertOk();
        $this->assertSame(0, SignInNotice::whereNotNull('answer')->count());
    }

    /** n3: "not me" is open to it all the same */
    public function test_n3_such_an_install_may_still_say_not_me(): void
    {
        $this->verify()->assertOk();
        $this->travel(1)->minutes();
        $first = $this->signInAsMine(uuid: self::OTHER_DEVICE);
        $this->travel(1)->minutes();
        $this->signInAsMine(uuid: self::THIRD_DEVICE);
        $aboutSecond = SignInNotice::latest('id')->firstOrFail();

        $this->as($first['token'], 'POST', "/me/sign-in-notice/{$aboutSecond->public_id}/answer", ['answer' => 'not_me'])->assertOk();
        $this->assertSame(0, RefreshToken::whereNull('revoked_at')->count());
    }

    /** n3 */
    public function test_n3_the_bots_not_me_counts_after_an_apps_me_and_never_the_other_way_round(): void
    {
        $holder = $this->customer(telegramId: self::CHAT);
        $own = $this->signInWithTelegram(self::CHAT);
        // (the holder's first install: the notice about it is answered from the Mini App, the account's Telegram)
        $this->as(app(GenerateAuthTokenAction::class)->execute($holder), 'POST', '/me/sign-in-notice/' . SignInNotice::sole()->public_id . '/answer', ['answer' => 'me'])->assertOk();
        $this->travel(1)->minutes();
        $this->signInWithTelegram(self::CHAT, uuid: self::OTHER_DEVICE);
        $notice = SignInNotice::latest('id')->firstOrFail();

        // Somebody with the holder's unlocked phone (or a wrong tap) said "me" in the app
        $this->as($own['token'], 'POST', "/me/sign-in-notice/{$notice->public_id}/answer", ['answer' => 'me'])->assertOk();

        // The holder reads the bot message later: "Bu men emas" still ends every session
        $this->assertFalse(app(SignInNotices::class)->pressNotMe($notice->public_id, '7799'), 'only from the holder');
        $this->assertTrue(app(SignInNotices::class)->pressNotMe($notice->public_id, self::CHAT));
        $this->assertSame(SignInNotice::NOT_ME, $notice->refresh()->answer);
        $this->assertSame(0, RefreshToken::where('user_id', $holder->id)->whereNull('revoked_at')->count());
        $this->assertSame(0, DeviceAccountLink::whereNull('revoked_at')->count());

        // Once: a second press changes nothing; and "not me" is never turned into "me"
        $this->assertFalse(app(SignInNotices::class)->pressNotMe($notice->public_id, self::CHAT));
        $this->travel(2)->minutes();
        $again = $this->signInWithTelegram(self::CHAT);
        $this->as($again['token'], 'POST', "/me/sign-in-notice/{$notice->public_id}/answer", ['answer' => 'me'])->assertStatus(404);
        $this->assertSame(SignInNotice::NOT_ME, $notice->refresh()->answer);
    }

    /**
     * One "not mine" from a new install against whoever holds the proof of the phone now.
     */
    private function notMine(string $uuid): \Illuminate\Testing\TestResponse
    {
        $this->travel(2)->minutes();
        $step = $this->verify(device: $this->device($uuid))->assertStatus(202)->assertJsonPath('data.reason', 'existing_account')->json('data');

        return $this->anonymous('/auth/phone/claim', ['claim_token' => $step['claim_token'], 'answer' => 'not_mine']);
    }

    /** n4 */
    public function test_n4_three_new_accounts_in_thirty_days_for_one_previous_account_then_a_wait(): void
    {
        $owner = $this->customer();
        $uuid = fn (int $n) => sprintf('0190a3b0-0000-7000-8000-0000000001%02d', $n);

        foreach ([1, 2, 3] as $n) {
            $this->travel(1)->days();
            $this->notMine($uuid($n))->assertOk()->assertJsonPath('data.is_new_user', true);
        }
        // The earlier takers were empty: the phone has one holder of its proof, not four
        $this->assertSame(4, User::where('phone', self::PHONE)->count());
        $this->assertSame(1, User::where('phone', self::PHONE)->whereNotNull('phone_verified_at')->count());

        // The fourth, whichever account of the chain the question was about
        $refused = $this->notMine($uuid(4))->assertStatus(429)->assertJsonPath('data.reason', 'new_account_limit');
        $this->assertStringContainsString('28 kundan keyin', (string) $refused->json('message'));
        // The same wait for the app to show in its own words, and to the second for a client that waits
        $this->assertSame(28, $refused->json('data.retry_after_days'));
        $seconds = (int) $refused->headers->get('Retry-After');
        $this->assertGreaterThan(27 * 86400, $seconds);
        $this->assertLessThanOrEqual(28 * 86400, $seconds);
        $this->assertMatchesFixture('claim.429.new_account_limit.json', $refused);
        $this->assertSame(4, User::where('phone', self::PHONE)->count());
        $this->assertSame(0, PersonalAccessToken::where('tokenable_id', '>', User::max('id'))->count());
        $this->assertNull($owner->refresh()->phone_verified_at);

        // "Mine" is still an answer, and the wait ends: nobody is shut out for good
        $this->travel(2)->minutes();
        $step = $this->verify(device: $this->device($uuid(5)))->assertStatus(202)->json('data');
        $this->anonymous('/auth/phone/claim', ['claim_token' => $step['claim_token'], 'answer' => 'mine'])->assertOk();
        $this->travel(28)->days();
        $this->notMine($uuid(6))->assertOk()->assertJsonPath('data.is_new_user', true);
    }

    /** n4 */
    public function test_n4_the_limit_is_a_setting_and_the_180_day_rule_does_not_count(): void
    {
        config(['customer_app.new_account.per_30_days' => 1]);
        $this->customer();

        $this->notMine(self::OTHER_DEVICE)->assertOk();
        $this->notMine(self::THIRD_DEVICE)->assertStatus(429);

        // A proof older than 180 days on an account without Telegram is taken by the rule of before: a new customer,
        // no question and no limit
        User::where('phone', self::PHONE)->whereNotNull('phone_verified_at')->toBase()->update(['phone_verified_at' => now()->subDays(181)]);
        $this->travel(2)->minutes();
        $this->verify(device: $this->device('0190a3b0-0000-7000-8000-000000000199'))->assertOk()->assertJsonPath('data.is_new_user', true);
    }

    /** n4 */
    public function test_n4_a_new_taker_replaces_the_proof_of_an_earlier_empty_taker_and_not_of_one_that_holds_something(): void
    {
        $owner = $this->customer(telegramId: self::CHAT);
        $miniApp = app(GenerateAuthTokenAction::class)->execute($owner);
        $decline = function (string $uuid): User {
            $this->travel(2)->minutes();
            $step = $this->verify(device: $this->device($uuid));
            if ($step->status() === 409) {
                // Several hold the proof: the owner's account is the oldest in the list
                $step = $this->anonymous('/auth/phone/select-account', ['selection_token' => $step->json('data.selection_token'), 'ref' => $step->json('data.accounts.0.ref')]);
            }
            $step->assertStatus(202)->assertJsonPath('data.reason', 'approval_required');

            return User::findOrFail($this->anonymous('/auth/phone/approval/decline', ['approval_token' => $step->json('data.approval_token')])->assertOk()->json('data.user.id'));
        };
        $takeBack = function () use ($miniApp, $owner): void {
            $this->travel(2)->minutes();
            $this->as($miniApp, 'POST', '/phone/send-code', ['phone' => self::PHONE])->assertOk();
            $this->as($miniApp, 'POST', '/phone/verify-code', ['phone' => self::PHONE, 'code' => end($this->sms[self::PHONE])])->assertOk();
            $this->assertNotNull($owner->refresh()->phone_verified_at);
        };

        $first = $decline(self::OTHER_DEVICE);
        $takeBack();
        $this->assertNotNull($first->refresh()->phone_verified_at);

        // Again: the first taker holds nothing, so its proof goes to the second one
        $second = $decline(self::THIRD_DEVICE);
        $this->assertNull($first->refresh()->phone_verified_at);
        $this->assertNotNull($second->refresh()->phone_verified_at);

        // A taker that holds something (a real new owner of the number who ordered) keeps its proof
        Address::create(['user_id' => $second->id, 'title' => 'Uy', 'address' => 'Chilonzor 5', 'latitude' => 41.28, 'longitude' => 69.2]);
        $takeBack();
        $third = $decline('0190a3b0-0000-7000-8000-000000000198');
        $this->assertNotNull($second->refresh()->phone_verified_at);
        $this->assertNotNull($third->refresh()->phone_verified_at);
    }

    /** n6 */
    public function test_n6_no_phone_in_what_the_steps_keep_in_the_cache(): void
    {
        $this->customer(telegramId: self::CHAT);
        $this->customer('+998901234568');
        $this->customer('+998901234569', '7701');
        $this->customer('+998901234569', '7702');

        $step = $this->verify()->assertStatus(202)->json('data');
        $this->verify('+998901234568')->assertStatus(202)->assertJsonPath('data.reason', 'existing_account');
        $this->verify('+998901234569')->assertStatus(409);
        $session = $this->verify('+998901234560')->assertOk()->json('data');
        $this->as($session['token'], 'POST', '/me/phone-change', ['new_phone' => '+998907654321'])->assertOk();

        $store = Cache::getStore();
        $entries = (new \ReflectionProperty($store, 'storage'))->getValue($store);
        $kept = 0;
        foreach ($entries as $key => $entry) {
            if (!str_starts_with((string) $key, 'auth:')) {
                continue;
            }
            $kept++;
            $this->assertDoesNotMatchRegularExpression('/99890\d{7}/', $key . serialize($entry['value'] ?? null), "a phone in the step entry {$key}");
        }
        $this->assertGreaterThanOrEqual(4, $kept);

        // And the steps still know their phone
        $this->press(self::CHAT, $step['match_code']);
        $claim = $this->anonymous('/auth/phone/approval', ['approval_token' => $step['approval_token']])->assertOk()->json('data.claim_token');
        $this->anonymous('/auth/phone/claim', ['claim_token' => $claim, 'answer' => 'mine'])->assertOk()->assertJsonPath('data.user.phone', self::PHONE);
    }

    /** n6 */
    public function test_n6_the_review_number_is_never_texted_by_the_review_accounts_own_requests(): void
    {
        $phone = '+998900000077';
        config(['customer_app.review.enabled' => true, 'customer_app.review.phone' => $phone, 'customer_app.review.code' => '424242']);
        $session = $this->verify($phone, code: '424242')->assertOk()->json('data');

        // A code request for it without the app's `client` (the account exists now, so it "holds an account")
        $this->anonymous('/auth/phone/send-code', ['phone' => $phone])->assertOk();
        // The app's own "confirm your number" and a phone change (which texts the old number first)
        $this->as($session['token'], 'POST', '/phone/send-code', ['phone' => $phone])->assertOk();
        $this->assertMatchesFixture('phone-change.409.review_account.json', $this->as($session['token'], 'POST', '/me/phone-change', ['new_phone' => '+998907654321'])
            ->assertStatus(409)->assertJsonPath('data.reason', 'review_account'));

        $this->assertSame([], $this->sms, 'no SMS to the review number or because of it');
        $this->assertSame($phone, User::where('is_app_review', true)->sole()->phone);
        $this->assertSame(UserRole::CUSTOMER, User::where('is_app_review', true)->sole()->role);
    }
}
