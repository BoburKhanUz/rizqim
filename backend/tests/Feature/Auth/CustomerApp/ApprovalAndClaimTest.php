<?php

namespace Tests\Feature\Auth\CustomerApp;

use App\Domain\CustomerApp\Identity\DeviceAccountLink;
use App\Domain\CustomerApp\Identity\DeviceInfo;
use App\Domain\CustomerApp\Identity\SignInApproval;
use App\Domain\CustomerApp\Identity\SignInNotice;
use App\Models\Address;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\Feature\CustomerApp\CustomerContractTest;
use Tests\TestCase;

/**
 * Phase 9, C0-S1 (PHASE9 plan 3.1 H3, H2d; row C0-S1 points 5 to 7 and 12 to 14): the Telegram confirmation of a
 * sign-in on a new device, "mine / not mine", and their limits.
 */
class ApprovalAndClaimTest extends TestCase
{
    use CustomerAppFlow;
    use RefreshDatabase;

    private const CHAT = '7100';

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCustomerApp();
    }

    private function poll(string $token): \Illuminate\Testing\TestResponse
    {
        return $this->anonymous('/auth/phone/approval', ['approval_token' => $token]);
    }

    private function wrongNumber(string $right): string
    {
        return $right === '55' ? '56' : '55';
    }

    /** Point 5 */
    public function test_05_the_right_number_approves_and_hands_the_claim_out_once(): void
    {
        $holder = $this->customer(telegramId: self::CHAT);
        $step = $this->verify()->assertStatus(202)->json('data');

        $pending = $this->poll($step['approval_token'])->assertOk();
        $pending->assertExactJson(CustomerContractTest::fixture('approval.200.pending.json'));

        $this->assertSame(SignInApproval::APPROVED, $this->press(self::CHAT, $step['match_code']));

        $approved = $this->poll($step['approval_token'])->assertOk();
        $this->assertMatchesFixture('approval.200.approved.json', $approved);
        $approved->assertJsonPath('data.state', 'approved')->assertJsonPath('data.opened_month', '2026-03')->assertJsonPath('data.expires_in', 600);
        $this->assertSame(['state', 'claim_token', 'opened_month', 'expires_in'], array_keys($approved->json('data')));
        $this->assertSame(0, PersonalAccessToken::count(), 'approved is not signed in yet: the app still asks "mine / not mine"');

        // Read once: the second read is a 410
        $this->poll($step['approval_token'])->assertStatus(410)->assertExactJson(CustomerContractTest::fixture('approval.410.expired.json'));
        // A button pressed again changes nothing
        $this->assertNull($this->press(self::CHAT, 'n'));

        $this->anonymous('/auth/phone/claim', ['claim_token' => $approved->json('data.claim_token'), 'answer' => 'mine'])
            ->assertOk()->assertJsonPath('data.user.id', $holder->id);
    }

    /** Point 5 */
    public function test_05_a_wrong_number_or_not_me_denies(): void
    {
        $this->customer(telegramId: self::CHAT);

        $step = $this->verify()->assertStatus(202)->json('data');
        $this->assertSame(SignInApproval::DENIED, $this->press(self::CHAT, $this->wrongNumber($step['match_code'])));
        $this->poll($step['approval_token'])->assertStatus(410)->assertExactJson(CustomerContractTest::fixture('approval.410.denied.json'));
        // The right number afterwards does not undo it
        $this->assertNull($this->press(self::CHAT, $step['match_code']));
        $this->poll($step['approval_token'])->assertStatus(410)->assertJsonPath('data.reason', 'approval_denied');

        $other = $this->verify(device: $this->device(self::OTHER_DEVICE))->assertStatus(202)->json('data');
        $this->assertSame(SignInApproval::DENIED, $this->press(self::CHAT, 'n'));
        $this->poll($other['approval_token'])->assertStatus(410)->assertJsonPath('data.reason', 'approval_denied');
        $this->assertSame(0, PersonalAccessToken::count());
    }

    /** Point 5 */
    public function test_05_a_button_pressed_from_another_telegram_account_changes_nothing(): void
    {
        $this->customer(telegramId: self::CHAT);
        $this->customer('+998901234599', '7199');
        $step = $this->verify()->assertStatus(202)->json('data');

        foreach (['7199', '0', '', self::CHAT . '0'] as $stranger) {
            $this->assertNull($this->press(self::CHAT, $step['match_code'], $stranger));
            $this->assertNull($this->press(self::CHAT, 'n', $stranger));
        }
        $this->assertNull(app(SignInApproval::class)->press($this->approvalId(self::CHAT), null, $step['match_code']));
        $this->poll($step['approval_token'])->assertOk()->assertJsonPath('data.state', 'pending');

        // The holder's own press still counts
        $this->assertSame(SignInApproval::APPROVED, $this->press(self::CHAT, $step['match_code']));
    }

    /** Point 5 */
    public function test_05_an_expired_or_unknown_request_is_a_410_and_its_buttons_are_dead(): void
    {
        $this->customer(telegramId: self::CHAT);
        $step = $this->verify()->assertStatus(202)->json('data');

        $this->poll('nobody-issued-this-token')->assertStatus(410)->assertJsonPath('data.reason', 'approval_expired');
        // The public id of the buttons is not the token
        $this->poll($this->approvalId(self::CHAT))->assertStatus(410);

        $this->travel(601)->seconds();
        $this->assertNull($this->press(self::CHAT, $step['match_code']));
        $this->poll($step['approval_token'])->assertStatus(410)->assertJsonPath('data.reason', 'approval_expired');
        $this->anonymous('/auth/phone/approval/decline', ['approval_token' => $step['approval_token']])->assertStatus(410);
        $this->assertSame(1, User::where('phone', self::PHONE)->count());
    }

    /** Point 5: an approval read by two requests at once gives one claim */
    public function test_05_an_approval_is_not_a_session_for_another_device(): void
    {
        $holder = $this->customer(telegramId: self::CHAT);
        $step = $this->verify()->assertStatus(202)->json('data');
        $this->press(self::CHAT, $step['match_code']);

        // Another install with a valid code of the same phone is still new to the account: its own request
        $other = $this->verify(device: $this->device(self::OTHER_DEVICE))->assertStatus(202);
        $other->assertJsonPath('data.reason', 'approval_required');
        $this->assertFalse(DeviceAccountLink::where('user_id', $holder->id)->exists());
    }

    /** Point 6 */
    public function test_06_mine_signs_in_to_the_account_makes_the_device_known_and_leaves_a_notice(): void
    {
        $holder = $this->customer(provedAt: now()->subDays(30));
        $holder->forceFill(['balance' => 15000])->save();
        $step = $this->verify()->assertStatus(202)->json('data');

        $this->travel(5)->seconds();
        $response = $this->anonymous('/auth/phone/claim', ['claim_token' => $step['claim_token'], 'answer' => 'mine'])->assertOk();
        $this->assertMatchesFixture('claim.200.mine.json', $response);
        $response->assertJsonPath('data.is_new_user', false)->assertJsonPath('data.user.id', $holder->id)
            ->assertJsonPath('data.user.balance', '15000.00')->assertJsonPath('data.device.type', 'customer_mobile')->assertJsonPath('data.deletion', null);
        $this->assertArrayNotHasKey('is_app_review', $response->json('data.user'));
        $this->assertArrayNotHasKey('phone_verified_via', $response->json('data.user'));

        $holder->refresh();
        $this->assertSame(User::PHONE_VIA_SMS, $holder->phone_verified_via);
        $this->assertTrue($holder->phone_verified_at->greaterThan(now()->subMinute()), 'the proof is renewed: an SMS code was just checked');
        $this->assertTrue(DeviceAccountLink::where('user_id', $holder->id)->where('device_uuid_hash', DeviceInfo::hash(self::DEVICE))->whereNull('revoked_at')->exists());

        $notice = SignInNotice::where('user_id', $holder->id)->sole();
        $this->assertSame('Pixel 8', $notice->device_name);
        $this->assertSame('android', $notice->platform);
        $this->assertNull($notice->answered_at);
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9_-]{22}$/', $notice->public_id);

        // The claim is spent
        $this->anonymous('/auth/phone/claim', ['claim_token' => $step['claim_token'], 'answer' => 'mine'])
            ->assertStatus(410)->assertExactJson(CustomerContractTest::fixture('claim.410.expired.json'));
        $this->anonymous('/auth/phone/claim', ['claim_token' => $step['claim_token'], 'answer' => 'not_mine'])->assertStatus(410);
        $this->assertSame(1, SignInNotice::count());
    }

    /** Point 6: a Telegram account's holder is told in Telegram, with "Bu men emas" */
    public function test_06_mine_on_a_telegram_account_tells_its_telegram(): void
    {
        $holder = $this->customer(telegramId: self::CHAT);
        $step = $this->verify()->assertStatus(202)->json('data');
        $this->press(self::CHAT, $step['match_code']);
        $claim = $this->poll($step['approval_token'])->json('data.claim_token');

        $this->anonymous('/auth/phone/claim', ['claim_token' => $claim, 'answer' => 'mine'])->assertOk()->assertJsonPath('data.user.id', $holder->id);

        $notice = SignInNotice::where('user_id', $holder->id)->sole();
        $messages = $this->botMessages(self::CHAT);
        $last = end($messages);
        $this->assertStringStartsWith('Hisobingizga yangi qurilmadan kirildi: Pixel 8, android, ', $last['text']);
        $this->assertSame([[['text' => 'Bu men emas', 'callback_data' => 'nme:' . $notice->public_id]]], $last['reply_markup']['inline_keyboard']);
        $this->assertNotNull($notice->refresh()->telegram_message_id);
    }

    /** Point 6: an unknown, expired or wrong claim */
    public function test_06_a_claim_expires_and_cannot_be_guessed(): void
    {
        $this->customer();
        $step = $this->verify()->assertStatus(202)->json('data');

        $this->anonymous('/auth/phone/claim', ['claim_token' => 'nobody-issued-this', 'answer' => 'mine'])->assertStatus(410)->assertJsonPath('data.reason', 'claim_expired');
        $this->travel(601)->seconds();
        $this->anonymous('/auth/phone/claim', ['claim_token' => $step['claim_token'], 'answer' => 'mine'])->assertStatus(410);
        $this->assertSame(0, PersonalAccessToken::count());
    }

    /** Point 6: the account lost the proof between the question and the answer */
    public function test_06_mine_is_refused_once_the_account_no_longer_holds_the_proof(): void
    {
        $holder = $this->customer();
        $first = $this->verify()->assertStatus(202)->json('data');
        $second = $this->verify(device: $this->device(self::OTHER_DEVICE))->assertStatus(202)->json('data');

        // The other install says "not mine": the proof moves to a new account
        $this->anonymous('/auth/phone/claim', ['claim_token' => $second['claim_token'], 'answer' => 'not_mine'])->assertOk();

        $this->anonymous('/auth/phone/claim', ['claim_token' => $first['claim_token'], 'answer' => 'mine'])->assertStatus(410)->assertJsonPath('data.reason', 'claim_expired');
        $this->assertSame(0, PersonalAccessToken::where('tokenable_id', $holder->id)->count());
    }

    /** Point 7 */
    public function test_07_not_mine_opens_a_new_empty_account_and_leaves_the_old_one_without_the_proof(): void
    {
        $holder = $this->customer(telegramId: self::CHAT);
        $holder->forceFill(['balance' => 15000])->save();
        Address::create(['user_id' => $holder->id, 'title' => 'Uy', 'address' => 'Chilonzor 5', 'latitude' => 41.28, 'longitude' => 69.2]);

        $step = $this->verify()->assertStatus(202)->json('data');
        $this->press(self::CHAT, $step['match_code']);
        $claim = $this->poll($step['approval_token'])->json('data.claim_token');

        $response = $this->anonymous('/auth/phone/claim', ['claim_token' => $claim, 'answer' => 'not_mine'])->assertOk();
        $this->assertMatchesFixture('claim.200.not_mine.json', $response);
        $response->assertJsonPath('data.is_new_user', true)->assertJsonPath('data.user.name', 'Mijoz');
        $this->assertNotSame($holder->id, $response->json('data.user.id'));
        $this->assertArrayNotHasKey('balance', $response->json('data.user'));

        $new = User::findOrFail($response->json('data.user.id'));
        $this->assertSame(self::PHONE, $new->phone);
        $this->assertSame(User::PHONE_VIA_SMS, $new->phone_verified_via);
        $this->assertNull($new->telegram_id);
        $this->assertSame(0.0, (float) $new->balance);
        $this->assertTrue(DeviceAccountLink::where('user_id', $new->id)->where('device_uuid_hash', DeviceInfo::hash(self::DEVICE))->exists());

        // The old account: everything but the proof
        $holder->refresh();
        $this->assertNull($holder->phone_verified_at);
        $this->assertSame(self::PHONE, $holder->phone);
        $this->assertSame(self::CHAT, $holder->telegram_id);
        $this->assertSame('15000.00', $holder->balance);
        $this->assertSame(1, Address::where('user_id', $holder->id)->count());
        $this->assertSame(0, SignInNotice::count());

        $messages = $this->botMessages(self::CHAT);
        $this->assertSame("Raqamingiz (…45 67) ilovada boshqa hisobga ulandi. Raqam sizniki bo'lsa, 30 kun ichida Mini App profilida SMS bilan qayta tasdiqlang.", end($messages)['text']);

        // The phone signs in to the new account from now on
        $this->verify()->assertOk()->assertJsonPath('data.user.id', $new->id);
    }

    /** Point 7 */
    public function test_07_decline_works_at_once_without_waiting_for_telegram(): void
    {
        $holder = $this->customer(telegramId: self::CHAT);
        $step = $this->verify()->assertStatus(202)->json('data');

        $response = $this->anonymous('/auth/phone/approval/decline', ['approval_token' => $step['approval_token']])->assertOk();
        $this->assertMatchesFixture('decline.200.json', $response);
        $response->assertJsonPath('data.is_new_user', true);
        $this->assertNotSame($holder->id, $response->json('data.user.id'));

        $holder->refresh();
        $this->assertNull($holder->phone_verified_at);
        $this->assertSame(self::CHAT, $holder->telegram_id);
        $this->assertStringContainsString('ilovada boshqa hisobga ulandi', $this->botMessages(self::CHAT)[1]['text']);
        // The request's message says it no longer counts, and its buttons are dead
        $edits = $this->botMessages(self::CHAT, 'editMessageText');
        $this->assertSame("Bu so'rov eskirdi.", end($edits)['text']);
        $this->assertNull($this->press(self::CHAT, $step['match_code']));

        // Spent: no second account, no later approval
        $this->anonymous('/auth/phone/approval/decline', ['approval_token' => $step['approval_token']])->assertStatus(410);
        $this->poll($step['approval_token'])->assertStatus(410);
        $this->assertSame(2, User::where('phone', self::PHONE)->count());
    }

    /** Point 7: "not mine" on an account without Telegram tells nobody and takes its proof */
    public function test_07_not_mine_on_an_account_without_telegram(): void
    {
        $holder = $this->customer();
        $step = $this->verify()->assertStatus(202)->json('data');

        $response = $this->anonymous('/auth/phone/claim', ['claim_token' => $step['claim_token'], 'answer' => 'not_mine'])->assertOk()->assertJsonPath('data.is_new_user', true);

        $this->assertNull($holder->refresh()->phone_verified_at);
        $this->assertSame([], $this->bot);
        $this->assertSame(1, User::where('phone', self::PHONE)->whereNotNull('phone_verified_at')->count());
        $this->assertNotSame($holder->id, $response->json('data.user.id'));
    }

    /** Point 7: a denied request cannot be declined into a session of the account, only into a new one after a new code */
    public function test_07_a_denied_request_cannot_be_declined(): void
    {
        $holder = $this->customer(telegramId: self::CHAT);
        $step = $this->verify()->assertStatus(202)->json('data');
        $this->press(self::CHAT, 'n');

        $this->anonymous('/auth/phone/approval/decline', ['approval_token' => $step['approval_token']])->assertStatus(410)->assertJsonPath('data.reason', 'approval_denied');
        $this->assertNotNull($holder->refresh()->phone_verified_at);
        $this->assertSame(1, User::where('phone', self::PHONE)->count());
    }

    /** Point 12 */
    public function test_12_the_fourth_request_in_an_hour_sends_no_message_and_answers_the_same(): void
    {
        $this->customer(telegramId: self::CHAT);
        $uuids = ['0190a3b0-0000-7000-8000-0000000000e1', '0190a3b0-0000-7000-8000-0000000000e2', '0190a3b0-0000-7000-8000-0000000000e3', '0190a3b0-0000-7000-8000-0000000000e4'];

        $answers = [];
        foreach ($uuids as $uuid) {
            $answers[] = $this->verify(device: $this->device($uuid))->assertStatus(202);
        }

        $this->assertCount(3, $this->botMessages(self::CHAT), 'three messages an hour');
        foreach ($answers as $answer) {
            $this->assertSame(['reason', 'approval_token', 'match_code', 'expires_in'], array_keys($answer->json('data')));
            $this->assertSame([202, 'Telegram orqali tasdiqlang.', 'approval_required', 600], [$answer->status(), $answer->json('message'), $answer->json('data.reason'), $answer->json('data.expires_in')]);
        }
        // The silent request stays pending until it expires, and did not replace the holder's open one
        $this->poll($answers[3]->json('data.approval_token'))->assertOk()->assertJsonPath('data.state', 'pending');
        $this->poll($answers[2]->json('data.approval_token'))->assertOk()->assertJsonPath('data.state', 'pending');
        $this->assertSame(SignInApproval::APPROVED, $this->press(self::CHAT, $answers[2]->json('data.match_code')));

        // An hour later the bot writes again
        $this->travel(61)->minutes();
        $this->verify(device: $this->device($uuids[3]))->assertStatus(202);
        $this->assertCount(4, $this->botMessages(self::CHAT));
    }

    /** Point 12 */
    public function test_12_the_sixth_request_of_a_day_sends_no_message_either(): void
    {
        $this->customer(telegramId: self::CHAT);

        for ($i = 1; $i <= 6; $i++) {
            // Past the hourly limit each time
            $this->travel(61)->minutes();
            $this->verify(device: $this->device("0190a3b0-0000-7000-8000-00000000f00{$i}"))->assertStatus(202)->assertJsonPath('data.reason', 'approval_required');
        }

        $this->assertCount(5, $this->botMessages(self::CHAT), 'five messages a day');
    }

    /** Point 13 */
    public function test_13_a_new_request_replaces_the_open_one(): void
    {
        $this->customer(telegramId: self::CHAT);

        $first = $this->verify()->assertStatus(202)->json('data');
        $firstId = $this->approvalId(self::CHAT);
        $second = $this->verify(device: $this->device(self::OTHER_DEVICE))->assertStatus(202)->json('data');

        $this->poll($first['approval_token'])->assertStatus(410)->assertJsonPath('data.reason', 'approval_expired');
        // The old message says so, and its buttons are dead
        $edits = $this->botMessages(self::CHAT, 'editMessageText');
        $this->assertSame("Bu so'rov eskirdi.", $edits[0]['text']);
        $this->assertSame(1001, (int) $edits[0]['message_id']);
        $this->assertNull(app(SignInApproval::class)->press($firstId, self::CHAT, $first['match_code']));

        $this->poll($second['approval_token'])->assertOk()->assertJsonPath('data.state', 'pending');
        $this->assertSame(SignInApproval::APPROVED, $this->press(self::CHAT, $second['match_code']));
    }

    /** Point 14 */
    public function test_14_a_device_the_holder_refused_cannot_have_a_message_sent_for_a_day(): void
    {
        $this->customer(telegramId: self::CHAT);
        $step = $this->verify()->assertStatus(202)->json('data');
        $this->press(self::CHAT, 'n');
        $this->assertCount(1, $this->botMessages(self::CHAT));

        // The same install again: the same 202, no message
        $again = $this->verify()->assertStatus(202);
        $this->assertSame(['reason', 'approval_token', 'match_code', 'expires_in'], array_keys($again->json('data')));
        $again->assertJsonPath('data.reason', 'approval_required')->assertJsonPath('message', 'Telegram orqali tasdiqlang.');
        $this->assertCount(1, $this->botMessages(self::CHAT));
        $this->poll($again->json('data.approval_token'))->assertOk()->assertJsonPath('data.state', 'pending');

        // Another install is not held back
        $this->verify(device: $this->device(self::OTHER_DEVICE))->assertStatus(202);
        $this->assertCount(2, $this->botMessages(self::CHAT));

        // A day later the refused install may ask again
        $this->travel(24 * 60 + 1)->minutes();
        $this->verify()->assertStatus(202);
        $this->assertCount(3, $this->botMessages(self::CHAT));
    }

    /** What the holder reads: the install's own words are cut and kept on one line */
    public function test_the_device_name_cannot_write_its_own_lines_into_the_bot_message(): void
    {
        $this->customer(telegramId: self::CHAT);

        $this->verify(device: $this->device(self::DEVICE, "Telefon\n\nVaqt: 00:00\nTo'g'ri son: 47 " . str_repeat('x', 60)))->assertStatus(202);

        $text = $this->botMessages(self::CHAT)[0]['text'];
        $this->assertSame(4, substr_count($text, "\n"));
        $this->assertLessThan(60, mb_strlen(explode("\n", $text)[1]));
    }
}
