<?php

namespace Tests\Feature\Auth\CustomerApp;

use App\Domain\CustomerApp\Identity\DeviceAccountLink;
use App\Domain\CustomerApp\Identity\SignInNotice;
use App\Enums\UserRole;
use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Phase 9, C0-S1, the last commit (PHASE9 plan 3.1 H1, H1a, H3, H4; row C0-S1 points 26 to 28): a contact shared in
 * the bot, and the bot's `apv:` and `nme:` buttons, through the webhook.
 */
class BotTest extends TestCase
{
    use CustomerAppFlow;
    use RefreshDatabase;

    private int $updateId = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCustomerApp();
    }

    /**
     * @param  array<string, mixed>  $update
     */
    private function webhook(array $update): TestResponse
    {
        $this->app['auth']->forgetGuards();
        $this->flushHeaders();

        return $this->postJson('/api/v1/telegram/webhook', ['update_id' => ++$this->updateId] + $update, ['X-Telegram-Bot-Api-Secret-Token' => 'customer-app-secret']);
    }

    private function shareContact(int $fromId, string $phone, ?int $contactUserId = null): TestResponse
    {
        return $this->webhook(['message' => [
            'message_id' => 5,
            'from' => ['id' => $fromId, 'first_name' => 'Vali', 'is_bot' => false],
            'chat' => ['id' => $fromId, 'type' => 'private'],
            'date' => now()->timestamp,
            'contact' => ['phone_number' => ltrim($phone, '+'), 'first_name' => 'Vali', 'user_id' => $contactUserId ?? $fromId],
        ]]);
    }

    private function pressButton(int $fromId, string $data, int $messageId = 1001, ?int $chatId = null): TestResponse
    {
        return $this->webhook(['callback_query' => [
            'id' => 'cb-' . $this->updateId,
            'from' => ['id' => $fromId, 'first_name' => 'Vali', 'is_bot' => false],
            'message' => ['message_id' => $messageId, 'chat' => ['id' => $chatId ?? $fromId, 'type' => 'private']],
            'data' => $data,
        ]]);
    }

    /** The callback data of the buttons under the last approval request sent to the chat: [numbers..., "n"]. */
    private function buttons(string $chatId): array
    {
        $id = $this->approvalId($chatId);
        $all = [];
        foreach ($this->botMessages($chatId) as $message) {
            foreach ($message['reply_markup']['inline_keyboard'] ?? [] as $row) {
                foreach ($row as $button) {
                    if (str_starts_with($button['callback_data'], "apv:{$id}:")) {
                        $all[$button['text']] = $button['callback_data'];
                    }
                }
            }
        }

        return $all;
    }

    /** Point 26 (B1) */
    public function test_26_a_contact_of_an_app_accounts_phone_from_another_telegram_account_links_nothing(): void
    {
        $session = $this->verify()->assertOk()->json('data');
        $appAccount = User::where('phone', self::PHONE)->sole();

        // Somebody else's Telegram account sends that phone as its own contact (a resold number, an old SIM)
        $this->shareContact(7500001, self::PHONE)->assertOk()->assertJsonPath('status', 'contact_linked');

        $appAccount->refresh();
        $this->assertNull($appAccount->telegram_id, 'the Telegram account did not move onto the app account');
        $this->assertNotNull($appAccount->phone_verified_at);
        $this->assertSame(User::PHONE_VIA_SMS, $appAccount->phone_verified_via);

        $sender = User::where('telegram_id', '7500001')->sole();
        $this->assertNotSame($appAccount->id, $sender->id);
        $this->assertSame(self::PHONE, $sender->phone, 'a contact number, as before');
        $this->assertNull($sender->phone_verified_at, 'without the proof');
        $this->assertNull($sender->phone_verified_via);
        $this->assertSame(2, User::where('phone', self::PHONE)->count());

        // The app account's session goes on, and the phone still signs in to it alone (no choice between accounts)
        $this->as($session['token'], 'GET', '/me/sign-in-notice')->assertOk();
        $this->verify()->assertOk()->assertJsonPath('data.user.id', $appAccount->id);

        // An existing row of the sender: the same
        $existing = User::create(['name' => 'Bor', 'role' => UserRole::CUSTOMER, 'telegram_id' => '7500002']);
        $this->shareContact(7500002, self::PHONE)->assertOk();
        $this->assertNull($existing->refresh()->phone_verified_at);
        $this->assertSame(self::PHONE, $existing->phone);
        $this->assertNull($appAccount->refresh()->telegram_id);
    }

    /** Point 27 (H1a) */
    public function test_27_a_contact_does_not_replace_a_phone_proved_by_sms(): void
    {
        $row = $this->customer(self::PHONE, '7500003');
        $proved = $row->phone_verified_at->toIso8601String();
        $this->travel(5)->minutes();

        $this->shareContact(7500003, '+998907000001')->assertOk()->assertJsonPath('status', 'contact_linked');

        $row->refresh();
        $this->assertSame(self::PHONE, $row->phone);
        $this->assertSame(User::PHONE_VIA_SMS, $row->phone_verified_via);
        $this->assertSame($proved, $row->phone_verified_at->toIso8601String());

        // The same number shared: still the SMS proof, untouched
        $this->shareContact(7500003, self::PHONE)->assertOk();
        $this->assertSame([User::PHONE_VIA_SMS, $proved], [$row->refresh()->phone_verified_via, $row->phone_verified_at->toIso8601String()]);
    }

    /** Point 27 (H1) */
    public function test_27_a_contact_proves_the_senders_own_row_and_shared_again_renews_the_proof(): void
    {
        $row = User::create(['name' => 'Vali', 'role' => UserRole::CUSTOMER, 'telegram_id' => '7500004']);

        $this->shareContact(7500004, self::PHONE)->assertOk()->assertJsonPath('status', 'contact_linked');

        $row->refresh();
        $this->assertSame(self::PHONE, $row->phone);
        $this->assertSame(User::PHONE_VIA_TELEGRAM, $row->phone_verified_via);
        $first = $row->phone_verified_at;
        $this->assertNotNull($first);

        $this->travel(3)->days();
        $this->shareContact(7500004, self::PHONE)->assertOk();
        $this->assertTrue($row->refresh()->phone_verified_at->greaterThan($first));
        $this->assertSame(User::PHONE_VIA_TELEGRAM, $row->phone_verified_via);

        // A row the bot creates for a new Telegram account is proved the same way
        $this->shareContact(7500005, '+998907000002')->assertOk();
        $new = User::where('telegram_id', '7500005')->sole();
        $this->assertSame([UserRole::CUSTOMER, '+998907000002', User::PHONE_VIA_TELEGRAM], [$new->role, $new->phone, $new->phone_verified_via]);

        // Another number that nobody holds: the row's proof follows the contact
        $this->shareContact(7500004, '+998907000003')->assertOk();
        $this->assertSame(['+998907000003', User::PHONE_VIA_TELEGRAM], [$row->refresh()->phone, $row->phone_verified_via]);
        // A number somebody holds the proof of: a contact number only, the old proof gone with the old phone
        $this->shareContact(7500004, '+998907000002')->assertOk();
        $this->assertSame(['+998907000002', null], [$row->refresh()->phone, $row->phone_verified_at]);
        $this->assertNotNull($new->refresh()->phone_verified_at);

        // The app then asks that row's Telegram before it lets anybody with the SMS code in (H2c)
        $this->verify('+998907000003')->assertOk()->assertJsonPath('data.is_new_user', true);
        $this->verify('+998907000002', $this->device(self::OTHER_DEVICE))->assertStatus(202)->assertJsonPath('data.reason', 'approval_required');
    }

    /** Point 27: a contact proves a customer row only */
    public function test_27_a_contact_is_no_proof_on_a_staff_row_and_a_forwarded_contact_is_ignored(): void
    {
        $store = Store::create(['slug' => 'bot-store', 'name' => 'Store', 'commission_rate' => 10, 'status' => 'active', 'is_active' => true]);
        $cashier = User::create(['name' => 'Kassir', 'store_id' => $store->id, 'role' => UserRole::CASHIER, 'telegram_id' => '7500006']);

        $this->shareContact(7500006, self::PHONE)->assertOk();
        $this->assertSame(self::PHONE, $cashier->refresh()->phone);
        $this->assertNull($cashier->phone_verified_at, 'a staff login phone is proved by SMS or vouched for, never by a contact');

        // Somebody else's contact card
        $row = User::create(['name' => 'Vali', 'role' => UserRole::CUSTOMER, 'telegram_id' => '7500007']);
        $this->shareContact(7500007, '+998907000004', 7500099)->assertOk()->assertJsonPath('status', 'ignored');
        $this->assertNull($row->refresh()->phone);
    }

    /** Second review, n5: with the customer app off the bot does what it did before the app existed */
    public function test_27_with_the_setting_off_a_contact_replaces_a_phone_proved_by_sms_as_before(): void
    {
        $row = $this->customer(self::PHONE, '7500030');
        config(['customer_app.enabled' => false]);

        $this->shareContact(7500030, '+998907000031')->assertOk()->assertJsonPath('status', 'contact_linked');

        $row->refresh();
        $this->assertSame('+998907000031', $row->phone);
        $this->assertContains('✅ Telefon raqamingiz muvaffaqiyatli tasdiqlandi!', array_column($this->botMessages('7500030'), 'text'));
        // The SMS proof went with the old number; what stands now is the contact's own proof (a decision: it is
        // written with the setting off too, and nothing but the customer app reads it)
        $this->assertSame(User::PHONE_VIA_TELEGRAM, $row->phone_verified_via);
    }

    /** Review m2: the bot says "confirmed" only when it wrote something */
    public function test_27_the_bot_does_not_say_confirmed_for_a_row_it_did_not_change(): void
    {
        $store = Store::create(['slug' => 'bot-store-2', 'name' => 'Store', 'commission_rate' => 10, 'status' => 'active', 'is_active' => true]);
        $cashier = User::create(['name' => 'Kassir', 'store_id' => $store->id, 'role' => UserRole::CASHIER, 'telegram_id' => '7500020']);
        $cashier->forceFill(['phone' => self::PHONE, 'phone_verified_at' => now(), 'phone_verified_via' => User::PHONE_VIA_SMS])->save();

        $this->shareContact(7500020, '+998907000009')->assertOk();

        $this->assertSame(self::PHONE, $cashier->refresh()->phone);
        $texts = array_column($this->botMessages('7500020'), 'text');
        $this->assertNotContains('✅ Telefon raqamingiz muvaffaqiyatli tasdiqlandi!', $texts);
        $this->assertContains("Raqamingiz o'zgartirilmadi: hisobingizdagi raqam SMS orqali tasdiqlangan.", $texts);

        // A row that was written is told so, whether or not it got the proof (the answer does not say who else holds
        // the number)
        $this->customer('+998907000010');
        User::create(['name' => 'Vali', 'role' => UserRole::CUSTOMER, 'telegram_id' => '7500021']);
        $this->shareContact(7500021, '+998907000010')->assertOk();
        User::create(['name' => 'Ali', 'role' => UserRole::CUSTOMER, 'telegram_id' => '7500022']);
        $this->shareContact(7500022, '+998907000011')->assertOk();
        $this->assertSame(array_column($this->botMessages('7500021'), 'text'), array_column($this->botMessages('7500022'), 'text'));
        $this->assertContains('✅ Telefon raqamingiz muvaffaqiyatli tasdiqlandi!', array_column($this->botMessages('7500021'), 'text'));
    }

    /** Point 28 */
    public function test_28_the_approval_buttons_count_only_from_the_holders_telegram_account(): void
    {
        $holder = $this->customer(telegramId: '7500010');
        $step = $this->verify()->assertStatus(202)->json('data');
        $buttons = $this->buttons('7500010');
        $this->assertCount(4, $buttons);
        $right = $buttons[$step['match_code']];

        // Another Telegram account presses the right number (a forwarded message, a replayed callback)
        $this->pressButton(7500011, $right)->assertOk()->assertJsonPath('status', 'ignored');
        $this->pressButton(7500011, $buttons['Bu men emas'])->assertOk()->assertJsonPath('status', 'ignored');
        $this->anonymous('/auth/phone/approval', ['approval_token' => $step['approval_token']])->assertOk()->assertJsonPath('data.state', 'pending');
        // The stranger is told only that the request is stale; the holder's message is not edited
        $answers = array_values(array_filter($this->bot, fn (array $call) => $call['method'] === 'answerCallbackQuery'));
        $this->assertSame(["Bu so'rov eskirgan", "Bu so'rov eskirgan"], array_map(fn (array $call) => $call['params']['text'], $answers));
        $this->assertSame([], $this->botMessages('7500010', 'editMessageText'));
        $this->assertSame([], $this->botMessages('7500011', 'editMessageText'));

        // Malformed data of the same family
        foreach (['apv:', 'apv:x:47', "apv:{$this->approvalId('7500010')}", "apv:{$this->approvalId('7500010')}:471", "apv:{$this->approvalId('7500010')}:47:1", 'nme:', 'nme:x'] as $data) {
            $this->pressButton(7500010, $data)->assertOk()->assertJsonPath('status', 'ignored');
        }
        $this->anonymous('/auth/phone/approval', ['approval_token' => $step['approval_token']])->assertOk()->assertJsonPath('data.state', 'pending');

        // The holder
        $this->pressButton(7500010, $right)->assertOk()->assertJsonPath('status', 'success');
        $edits = $this->botMessages('7500010', 'editMessageText');
        $this->assertSame(['✅ Tasdiqlandi.', 1001], [$edits[0]['text'], (int) $edits[0]['message_id']]);
        $this->assertArrayNotHasKey('reply_markup', $edits[0]);
        $approved = $this->anonymous('/auth/phone/approval', ['approval_token' => $step['approval_token']])->assertOk()->assertJsonPath('data.state', 'approved');

        // Pressed again: stale, nothing changes
        $this->pressButton(7500010, $buttons['Bu men emas'])->assertOk()->assertJsonPath('status', 'ignored');
        $this->anonymous('/auth/phone/claim', ['claim_token' => $approved->json('data.claim_token'), 'answer' => 'mine'])
            ->assertOk()->assertJsonPath('data.user.id', $holder->id);
    }

    /** Point 28 */
    public function test_28_a_wrong_number_in_the_bot_denies(): void
    {
        $this->customer(telegramId: '7500012');
        $step = $this->verify()->assertStatus(202)->json('data');
        $buttons = $this->buttons('7500012');
        unset($buttons[$step['match_code']], $buttons['Bu men emas']);

        $this->pressButton(7500012, array_values($buttons)[0])->assertOk()->assertJsonPath('status', 'success');

        $this->assertSame('Rad etildi. Hisobingiz xavfsiz.', $this->botMessages('7500012', 'editMessageText')[0]['text']);
        $this->anonymous('/auth/phone/approval', ['approval_token' => $step['approval_token']])->assertStatus(410)->assertJsonPath('data.reason', 'approval_denied');
    }

    /** Point 28 */
    public function test_28_the_not_me_button_under_a_notice_counts_only_from_the_holder(): void
    {
        $holder = $this->customer(telegramId: '7500013');
        $step = $this->verify()->assertStatus(202)->json('data');
        $this->press('7500013', $step['match_code']);
        $claim = $this->anonymous('/auth/phone/approval', ['approval_token' => $step['approval_token']])->json('data.claim_token');
        $session = $this->anonymous('/auth/phone/claim', ['claim_token' => $claim, 'answer' => 'mine'])->assertOk()->json('data');
        $notice = SignInNotice::sole();

        // From another Telegram account: nothing
        $this->pressButton(7500014, 'nme:' . $notice->public_id)->assertOk()->assertJsonPath('status', 'ignored');
        $this->assertNull($notice->refresh()->answered_at);
        $this->as($session['token'], 'GET', '/me/sign-in-notice')->assertOk();

        // From the holder: every app session ends, every install is forgotten
        $this->pressButton(7500013, 'nme:' . $notice->public_id, 1002)->assertOk()->assertJsonPath('status', 'success');
        $this->assertSame('not_me', $notice->refresh()->answer);
        $this->as($session['token'], 'GET', '/me/sign-in-notice')->assertStatus(401);
        $this->assertSame(0, DeviceAccountLink::where('user_id', $holder->id)->whereNull('revoked_at')->count());
        $edits = $this->botMessages('7500013', 'editMessageText');
        $this->assertSame("Hamma qurilmalar hisobdan chiqarildi. Qayta kirish uchun SMS kod kerak bo'ladi.", end($edits)['text']);

        // Once
        $this->pressButton(7500013, 'nme:' . $notice->public_id, 1002)->assertOk()->assertJsonPath('status', 'ignored');
    }

    /** Point 28: a token of an order button is still what every other callback is read as */
    public function test_28_other_callback_data_still_goes_to_the_order_buttons(): void
    {
        $this->pressButton(7500015, 'not-a-known-token')->assertOk()->assertJsonPath('status', 'error')->assertJsonPath('message', 'Invalid token');
        $this->pressButton(7500015, 'apvx:1')->assertOk()->assertJsonPath('message', 'Invalid token');
    }
}
