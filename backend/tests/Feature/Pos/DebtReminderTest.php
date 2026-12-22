<?php

namespace Tests\Feature\Pos;

use App\Domain\Pos\Accounts\DebtReminderService;
use App\Domain\Pos\Contracts\CustomerAccountLedger;
use App\Enums\UserRole;
use App\Jobs\SendDebtReminder;
use App\Models\AuditLog;
use App\Models\CustomerAccount;
use App\Models\NotificationPreference;
use App\Models\User;
use App\Support\Money;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Wave U-1: the nasiya debt reminder to the customer on Telegram (GET/POST /pos/customer-accounts/{uuid}/reminder):
 * off until the owner switches it on; the preview with the text to copy; sent once, to the matching Telegram customer
 * only, without the customer's name or phone; every refusal (no debt, corporate, no phone, nobody to write to, a
 * blocked or opted-out customer, cooldown, the day's cap, the hours); idempotency; who may send; tenant and branch
 * isolation; the customer's own switch (the inline button, /me/notification-preferences); the audit rows; and that
 * the debt and its payments are never touched.
 */
class DebtReminderTest extends TestCase
{
    use RefreshDatabase;
    use DebtReminderFixtures;

    private const WEBHOOK_SECRET = 'debt-reminder-webhook-test';

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpReminders();
        config(['services.telegram.webhook_secret' => self::WEBHOOK_SECRET]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function press(string $data, string $telegramId, string $id = 'cb-1'): TestResponse
    {
        return $this->postJson('/api/v1/telegram/webhook', ['update_id' => random_int(1, 1000000), 'callback_query' => [
            'id' => $id,
            'from' => ['id' => (int) $telegramId, 'first_name' => 'Mijoz'],
            'message' => ['message_id' => 77, 'chat' => ['id' => (int) $telegramId]],
            'data' => $data,
        ]], ['X-Telegram-Bot-Api-Secret-Token' => self::WEBHOOK_SECRET]);
    }

    private function account(string $uuid): CustomerAccount
    {
        return CustomerAccount::where('uuid', $uuid)->firstOrFail();
    }

    private function sentCount(): int
    {
        return AuditLog::where('action', DebtReminderService::AUDIT_ACTION)->count();
    }

    public function test_off_by_default_the_text_can_still_be_copied_and_nothing_is_sent(): void
    {
        $uuid = $this->debtor();
        $this->botCustomer();

        $this->preview($uuid)->assertOk()
            ->assertJsonPath('data.enabled', false)
            ->assertJsonPath('data.cooldown_days', 3)
            ->assertJsonPath('data.can_send', false)
            ->assertJsonPath('data.reason', 'debt_reminders_disabled')
            ->assertJsonPath('data.channels', ['telegram' => true])
            ->assertJsonPath('data.last_reminded_at', null)
            ->assertJsonPath('data.next_allowed_at', null)
            ->assertJsonPath('data.text', "🧾 Lifecycle Burger\nHurmatli mijoz, nasiya hisobingizda 12 500 so'm qarz bor.\nTo'lovni kassada qilishingiz mumkin. Savollar uchun: +998712000000.\nRahmat!");

        $this->remind($uuid)->assertStatus(403)->assertJsonPath('data.reason', 'debt_reminders_disabled');
        // The owner is refused the same way: the switch is the branch's, not the sender's
        $this->remind($uuid, $this->owner)->assertStatus(403)->assertJsonPath('data.reason', 'debt_reminders_disabled');

        $this->assertSame([], $this->bot->reminders());
        $this->assertNull($this->account($uuid)->last_reminded_at);
        $this->assertSame(0, $this->sentCount());
    }

    public function test_sent_once_to_the_matching_telegram_customer_without_name_or_phone(): void
    {
        $this->switchOn();
        $uuid = $this->debtor('1250000.40');
        $customer = $this->botCustomer('5551');
        // Never used: somebody else's number, another store's customer with this number
        $this->botCustomer('6001', '+998931112233');
        $this->botCustomer('6002', null, (int) $this->foreignStore->id);

        $text = $this->preview($uuid)->assertOk()
            ->assertJsonPath('data.enabled', true)
            ->assertJsonPath('data.can_send', true)
            ->assertJsonPath('data.reason', null)
            ->assertJsonPath('data.reason_text', null)
            ->assertJsonPath('data.channels.telegram', true)
            ->json('data.text');
        $this->assertSame("🧾 Lifecycle Burger\nHurmatli mijoz, nasiya hisobingizda 1 250 000 so'm qarz bor.\nTo'lovni kassada qilishingiz mumkin. Savollar uchun: +998712000000.\nRahmat!", $text);

        $this->remind($uuid)->assertOk()
            ->assertJsonPath('message', 'Eslatma yuborildi.')
            ->assertJsonPath('data.channel', 'telegram')
            ->assertJsonPath('data.last_reminded_at', '2026-12-22T07:00:00.000000Z')
            ->assertJsonPath('data.next_allowed_at', '2026-12-25T07:00:00.000000Z');

        // One message, to that customer's own chat, as plain text with the switch-off button
        $this->assertCount(1, $this->bot->reminders());
        $message = $this->bot->reminders()[0];
        $this->assertSame((string) $customer->telegram_id, $message['chat']);
        $this->assertSame($text, $message['text']);
        $this->assertArrayNotHasKey('parse_mode', $message['options']);
        $this->assertSame(['inline_keyboard' => [[['text' => "🔕 Eslatmalarni o'chirish", 'callback_data' => 'debt_reminders:off']]]], $message['options']['reply_markup']);

        // No name, no phone, in any form
        foreach (['Akmal', 'Karimov', '901112233', '90 111', '111 22 33', '111-22-33', 'Customer'] as $private) {
            $this->assertStringNotContainsString($private, $message['text']);
        }

        $this->assertSame('2026-12-22 07:00:00', $this->account($uuid)->last_reminded_at?->format('Y-m-d H:i:s'));
        $this->api($this->manager, 'GET', "/api/v1/pos/customer-accounts/{$uuid}")->assertOk()
            ->assertJsonPath('data.account.last_reminded_at', '2026-12-22T07:00:00.000000Z')
            // The reminder changes nothing of the debt
            ->assertJsonPath('data.account.balance', '1250000.40');
        $this->api($this->manager, 'GET', '/api/v1/pos/customer-accounts/debtors')->assertOk()
            ->assertJsonPath('data.accounts.0.last_reminded_at', '2026-12-22T07:00:00.000000Z');

        // The audit row: who, which account, how, how much; never the phone, the chat or the text
        $log = AuditLog::where('action', 'customer_account.reminder_sent')->sole();
        $this->assertSame((int) $this->manager->id, (int) $log->user_id);
        $this->assertSame((int) $this->store->id, (int) $log->store_id);
        $this->assertSame((int) $this->branch->id, (int) $log->branch_id);
        $this->assertSame((int) $this->account($uuid)->id, (int) $log->model_id);
        $this->assertSame(['channel' => 'telegram', 'amount' => '1250000.40'], $log->payload_json);
        $raw = json_encode($log->getAttributes(), JSON_UNESCAPED_UNICODE);
        foreach (['901112233', '5551', 'Hurmatli', 'Akmal'] as $private) {
            $this->assertStringNotContainsString($private, (string) $raw);
        }
    }

    public function test_the_branch_phone_line_is_dropped_when_there_is_none(): void
    {
        $this->switchOn();
        \Illuminate\Support\Facades\DB::table('branches')->where('id', $this->branch->id)->update(['phone' => null]);
        $uuid = $this->debtor('99.60');

        $this->preview($uuid)->assertOk()
            ->assertJsonPath('data.text', "🧾 Lifecycle Burger\nHurmatli mijoz, nasiya hisobingizda 100 so'm qarz bor.\nTo'lovni kassada qilishingiz mumkin.\nRahmat!");
    }

    public function test_a_customer_of_no_store_yet_is_written_to_and_the_stores_own_customer_comes_first(): void
    {
        $this->switchOn();
        $uuid = $this->debtor();
        $this->botCustomer('7001', null, false);
        $this->preview($uuid)->assertOk()->assertJsonPath('data.channels.telegram', true);

        $this->botCustomer('7002');
        $this->remind($uuid)->assertOk();
        $this->assertSame(['7002'], array_column($this->bot->reminders(), 'chat'));
    }

    public function test_refused_without_a_debt_for_a_corporate_account_and_without_a_phone(): void
    {
        $this->switchOn();
        $this->botCustomer();

        $paid = $this->debtor('0');
        $this->preview($paid)->assertOk()
            ->assertJsonPath('data.text', null)
            ->assertJsonPath('data.can_send', false)
            ->assertJsonPath('data.reason', 'no_debt')
            ->assertJsonPath('data.channels.telegram', false);
        $this->remind($paid)->assertStatus(422)->assertJsonPath('data.reason', 'no_debt');

        $company = $this->debtor('500000', ['phone' => '+998901112244']);
        $this->botCustomer('5552', '+998901112244');
        CustomerAccount::where('uuid', $company)->update(['kind' => 'corporate']);
        $this->preview($company)->assertOk()
            ->assertJsonPath('data.text', null)
            ->assertJsonPath('data.reason', 'corporate_account')
            ->assertJsonPath('data.channels.telegram', false);
        $this->remind($company)->assertStatus(422)->assertJsonPath('data.reason', 'corporate_account');

        $noPhone = $this->debtor('70000', ['phone' => null]);
        $this->preview($noPhone)->assertOk()
            ->assertJsonPath('data.reason', 'no_phone')
            ->assertJsonPath('data.channels.telegram', false);
        // The text is still there to copy
        $this->assertStringContainsString("70 000 so'm", (string) $this->preview($noPhone)->json('data.text'));
        $this->remind($noPhone)->assertStatus(422)->assertJsonPath('data.reason', 'no_phone');

        $this->assertSame([], $this->bot->reminders());
        $this->assertSame(0, $this->sentCount());
        $this->assertSame(0, CustomerAccount::whereNotNull('last_reminded_at')->count());
    }

    public function test_refused_when_nobody_can_be_written_to(): void
    {
        $this->switchOn();
        $uuid = $this->debtor();

        $refused = function () use ($uuid): void {
            $this->preview($uuid)->assertOk()
                ->assertJsonPath('data.channels.telegram', false)
                ->assertJsonPath('data.can_send', false)
                ->assertJsonPath('data.reason', 'no_telegram');
            $this->remind($uuid)->assertStatus(422)->assertJsonPath('data.reason', 'no_telegram');
        };

        // Nobody with this number in the bot; the number in the bot under another store; another number
        $refused();
        $this->botCustomer('6002', null, (int) $this->foreignStore->id);
        $this->botCustomer('6001', '+998931112233');
        $refused();

        // A placeholder account without a real Telegram chat; a staff account with this number
        $this->botCustomer('temp_abc');
        $this->makeStaff(UserRole::WAITER, $this->branch, null, ['phone' => self::DEBTOR_PHONE, 'telegram_id' => '6100']);
        $refused();

        // Blocked in the control center
        $blocked = $this->botCustomer('6003');
        User::whereKey($blocked->id)->update(['blocked_at' => now()]);
        $refused();

        // Switched debt reminders off (order updates stay on): the store is not told which of the two it is
        $optedOut = $this->botCustomer('6004');
        NotificationPreference::create(['user_id' => $optedOut->id, 'type' => 'debt_reminders', 'channel' => 'telegram', 'enabled' => false]);
        $refused();

        $this->assertSame([], $this->bot->reminders());
        $this->assertNull($this->account($uuid)->last_reminded_at);
        $this->assertSame(0, $this->sentCount());

        // Switching order updates off does not stop a debt reminder (its own type)
        $ok = $this->botCustomer('6005');
        NotificationPreference::create(['user_id' => $ok->id, 'type' => 'order_updates', 'channel' => 'telegram', 'enabled' => false]);
        $this->remind($uuid)->assertOk();
        $this->assertSame(['6005'], array_column($this->bot->reminders(), 'chat'));
    }

    public function test_one_reminder_per_account_in_the_cooldown(): void
    {
        $this->switchOn();
        $uuid = $this->debtor();
        $this->botCustomer();

        $this->remind($uuid)->assertOk();
        $this->remind($uuid)->assertStatus(422)
            ->assertJsonPath('data.reason', 'reminder_cooldown')
            ->assertJsonPath('data.next_allowed_at', '2026-12-25T07:00:00.000000Z')
            ->assertJsonPath('message', 'Bu mijozga yaqinda eslatma yuborilgan. Keyingisi: 25.12, 12:00 dan keyin.');
        $this->preview($uuid)->assertOk()
            ->assertJsonPath('data.can_send', false)
            ->assertJsonPath('data.reason', 'reminder_cooldown')
            ->assertJsonPath('data.last_reminded_at', '2026-12-22T07:00:00.000000Z')
            ->assertJsonPath('data.next_allowed_at', '2026-12-25T07:00:00.000000Z');

        // Another manager, the owner: the cooldown is the account's
        $this->remind($uuid, $this->owner)->assertStatus(422)->assertJsonPath('data.reason', 'reminder_cooldown');

        // One second before the three days are over; then exactly three days later
        $this->tashkent('11:59:59', '2026-12-25');
        $this->remind($uuid)->assertStatus(422)->assertJsonPath('data.reason', 'reminder_cooldown');
        $this->tashkent('12:00:00', '2026-12-25');
        $this->preview($uuid)->assertOk()->assertJsonPath('data.can_send', true)->assertJsonPath('data.next_allowed_at', null);
        $this->remind($uuid)->assertOk()->assertJsonPath('data.next_allowed_at', '2026-12-28T07:00:00.000000Z');

        $this->assertCount(2, $this->bot->reminders());
        $this->assertSame(2, $this->sentCount());

        // The owner's own cooldown: one day
        $this->switchOn(null, ['cooldown_days' => 1]);
        $this->tashkent('11:59:00', '2026-12-26');
        $this->remind($uuid)->assertStatus(422)->assertJsonPath('data.reason', 'reminder_cooldown')
            ->assertJsonPath('data.next_allowed_at', '2026-12-26T07:00:00.000000Z');
        $this->tashkent('12:00:00', '2026-12-26');
        $this->remind($uuid)->assertOk();
        $this->assertCount(3, $this->bot->reminders());

        // Another account is not held back by this one's cooldown
        $other = $this->debtor('30000', ['phone' => '+998901112255']);
        $this->botCustomer('5560', '+998901112255');
        $this->remind($other)->assertOk();
        $this->assertCount(4, $this->bot->reminders());
    }

    public function test_only_between_nine_and_nine_on_the_stores_clock_and_nothing_is_kept_for_later(): void
    {
        $this->switchOn();
        $uuid = $this->debtor();
        $this->botCustomer();

        $quiet = function () use ($uuid): void {
            $this->preview($uuid)->assertOk()->assertJsonPath('data.can_send', false)->assertJsonPath('data.reason', 'quiet_hours')
                ->assertJsonPath('data.reason_text', "Eslatma 09:00-21:00 oralig'ida yuboriladi.");
            $this->remind($uuid)->assertStatus(422)->assertJsonPath('data.reason', 'quiet_hours')
                ->assertJsonPath('message', "Eslatma 09:00-21:00 oralig'ida yuboriladi.");
        };
        $sends = function () use ($uuid): void {
            CustomerAccount::where('uuid', $uuid)->update(['last_reminded_at' => null]);
            $this->preview($uuid)->assertOk()->assertJsonPath('data.can_send', true);
            $this->remind($uuid)->assertOk();
        };

        $this->tashkent('08:59:59');
        $quiet();
        $this->assertSame([], $this->bot->reminders());
        $this->assertNull($this->account($uuid)->last_reminded_at);

        $this->tashkent('09:00:00');
        $sends();
        $this->assertCount(1, $this->bot->reminders());

        $this->tashkent('20:59:59');
        $sends();
        $this->assertCount(2, $this->bot->reminders());

        CustomerAccount::where('uuid', $uuid)->update(['last_reminded_at' => null]);
        $this->tashkent('21:00:00');
        $quiet();
        $this->tashkent('03:00:00', '2026-12-23');
        $quiet();

        // Nothing was queued for the morning: the refused presses left no message, stamp or audit row
        $this->tashkent('09:30:00', '2026-12-23');
        $this->assertCount(2, $this->bot->reminders());
        $this->assertNull($this->account($uuid)->last_reminded_at);
        $this->assertSame(2, $this->sentCount());
    }

    public function test_a_store_sends_at_most_fifty_a_day_counted_by_its_own_calendar_day(): void
    {
        $this->switchOn();
        $uuid = $this->debtor();
        $this->botCustomer();

        $sent = fn (string $at, int $count, ?int $storeId = null) => collect(range(1, $count))->each(fn () => AuditLog::forceCreate([
            'store_id' => $storeId ?? $this->store->id, 'action' => DebtReminderService::AUDIT_ACTION,
            'created_at' => Carbon::parse($at, 'Asia/Tashkent')->utc(),
        ]));

        // Yesterday's (up to 23:59:59 in Tashkent, which is still "today" in UTC) and another store's do not count
        $sent('2026-12-21 23:59:59', 60);
        $sent('2026-12-22 10:00:00', 60, (int) $this->foreignStore->id);
        $sent('2026-12-22 00:00:00', 49);
        $this->preview($uuid)->assertOk()->assertJsonPath('data.can_send', true);

        $sent('2026-12-22 11:00:00', 1);
        $this->preview($uuid)->assertOk()->assertJsonPath('data.can_send', false)->assertJsonPath('data.reason', 'reminder_daily_limit');
        $this->remind($uuid)->assertStatus(422)->assertJsonPath('data.reason', 'reminder_daily_limit');
        $this->assertSame([], $this->bot->reminders());
        $this->assertNull($this->account($uuid)->last_reminded_at);

        // The next calendar day in Tashkent
        $this->tashkent('09:00:00', '2026-12-23');
        $this->remind($uuid)->assertOk();
        $this->assertCount(1, $this->bot->reminders());
    }

    public function test_the_fiftieth_goes_and_the_fifty_first_does_not(): void
    {
        $this->switchOn();
        collect(range(1, 49))->each(fn () => AuditLog::forceCreate(['store_id' => $this->store->id, 'action' => DebtReminderService::AUDIT_ACTION, 'created_at' => now()]));

        $first = $this->debtor();
        $this->botCustomer();
        $second = $this->debtor('40000', ['phone' => '+998901112255']);
        $this->botCustomer('5560', '+998901112255');

        $this->remind($first)->assertOk();
        $this->remind($second)->assertStatus(422)->assertJsonPath('data.reason', 'reminder_daily_limit');
        $this->assertCount(1, $this->bot->reminders());
        $this->assertNull($this->account($second)->last_reminded_at);
    }

    public function test_the_same_idempotency_key_replays_the_first_answer_and_the_key_is_required(): void
    {
        $this->switchOn();
        $uuid = $this->debtor();
        $this->botCustomer();

        $first = $this->remind($uuid, null, 'k-1')->assertOk();
        $this->remind($uuid, null, 'k-1')->assertOk()
            ->assertHeader('Idempotent-Replayed', 'true')
            ->assertJsonPath('data', $first->json('data'));
        $this->assertCount(1, $this->bot->reminders());
        $this->assertSame(1, $this->sentCount());

        // A new key is a new press: the cooldown answers it
        $this->remind($uuid, null, 'k-2')->assertStatus(422)->assertJsonPath('data.reason', 'reminder_cooldown');

        $this->api($this->manager, 'POST', "/api/v1/pos/customer-accounts/{$uuid}/reminder")->assertStatus(400)
            ->assertJsonPath('data.reason', 'idempotency_key_required');
        $this->assertCount(1, $this->bot->reminders());
    }

    public function test_only_who_manages_accounts_sends_or_previews(): void
    {
        $this->switchOn();
        $uuid = $this->debtor();
        $this->botCustomer();
        $waiter = $this->makeStaff(UserRole::WAITER, $this->branch);

        // A cashier reads accounts and takes repayments, but neither previews nor sends a reminder
        $this->api($this->cashier, 'GET', "/api/v1/pos/customer-accounts/{$uuid}")->assertOk();
        foreach ([$this->cashier, $waiter, $this->courier, $this->customer] as $user) {
            $this->preview($uuid, $user)->assertStatus(403);
            $this->remind($uuid, $user)->assertStatus(403);
        }
        $this->app['auth']->forgetGuards();
        $this->flushHeaders();
        $this->getJson("/api/v1/pos/customer-accounts/{$uuid}/reminder")->assertUnauthorized();
        $this->postJson("/api/v1/pos/customer-accounts/{$uuid}/reminder", [], ['Idempotency-Key' => 'anon-1'])->assertUnauthorized();
        $this->assertSame([], $this->bot->reminders());

        // The owner grants cashiers the permission on the permissions page: now they may
        $this->api($this->owner, 'PUT', '/api/v1/owner/permissions', ['role' => 'cashier', 'permission' => 'customer_accounts.manage', 'allowed' => true])->assertOk();
        $this->preview($uuid, $this->cashier->fresh())->assertOk()->assertJsonPath('data.can_send', true);
        $this->remind($uuid, $this->cashier->fresh())->assertOk();
        $this->assertCount(1, $this->bot->reminders());
        $this->assertSame((int) $this->cashier->id, (int) AuditLog::where('action', 'customer_account.reminder_sent')->sole()->user_id);
    }

    public function test_a_manager_on_a_till_sends_through_the_pin_session(): void
    {
        $this->switchOn();
        $uuid = $this->debtor();
        $this->botCustomer();
        $session = $this->terminalSession($this->manager, $this->branch);

        $this->apiToken($session['token'], 'GET', "/api/v1/pos/customer-accounts/{$uuid}/reminder")->assertOk()->assertJsonPath('data.can_send', true);
        $this->apiToken($session['token'], 'POST', "/api/v1/pos/customer-accounts/{$uuid}/reminder", [], ['Idempotency-Key' => 'pin-1'])->assertOk();
        $this->assertCount(1, $this->bot->reminders());
        $this->assertSame($session['device_id'], (int) AuditLog::where('action', 'customer_account.reminder_sent')->sole()->device_id);
    }

    public function test_another_stores_account_is_not_found_and_its_customers_are_never_written_to(): void
    {
        $this->switchOn();
        $uuid = $this->debtor();
        $this->botCustomer();

        $this->preview($uuid, $this->foreignOwner)->assertStatus(404);
        $this->remind($uuid, $this->foreignOwner)->assertStatus(404);
        $this->assertSame([], $this->bot->reminders());
        $this->assertNull($this->account($uuid)->last_reminded_at);

        // The foreign store's own account with the same phone: its switch is its own (off), and when on, only a
        // customer of that store (or of none) is written to, never ours
        $foreign = (string) $this->api($this->foreignOwner, 'POST', '/api/v1/pos/customer-accounts', ['name' => 'Begona', 'phone' => self::DEBTOR_PHONE, 'credit_limit' => '900000'], ['Idempotency-Key' => 'f-open'])->assertCreated()->json('data.uuid');
        app(CustomerAccountLedger::class)->charge($foreign, Money::of('80000'), (string) Str::uuid(), (int) $this->foreignOwner->id);
        $this->remind($foreign, $this->foreignOwner)->assertStatus(403)->assertJsonPath('data.reason', 'debt_reminders_disabled');
        $this->preview($foreign, $this->manager)->assertStatus(404);

        $this->api($this->foreignOwner, 'PUT', "/api/v1/owner/branches/{$this->foreignBranch->id}/pos-settings", ['pos_settings' => ['debt_reminders' => ['enabled' => true]]])->assertOk();
        $this->preview($foreign, $this->foreignOwner)->assertOk()->assertJsonPath('data.channels.telegram', false)->assertJsonPath('data.reason', 'no_telegram');
        $this->remind($foreign, $this->foreignOwner)->assertStatus(422)->assertJsonPath('data.reason', 'no_telegram');
        $this->assertSame([], $this->bot->reminders());

        // Our branch's switch cannot be read through a foreign branch id, nor theirs through ours
        $this->preview($foreign, $this->foreignOwner, ['branch_id' => $this->branch->id])->assertStatus(404);
    }

    public function test_a_branch_manager_cannot_remind_another_branchs_account(): void
    {
        $this->switchOn();
        $this->switchOn($this->otherBranch);
        $uuid = $this->debtor();
        $this->botCustomer();
        $otherManager = $this->makeStaff(UserRole::MANAGER, $this->otherBranch);

        $this->preview($uuid, $otherManager)->assertStatus(404);
        $this->remind($uuid, $otherManager)->assertStatus(404);
        $this->assertSame([], $this->bot->reminders());
        $this->assertNull($this->account($uuid)->last_reminded_at);

        // The owner works store-wide
        $this->remind($uuid, $this->owner)->assertOk();
        $this->assertCount(1, $this->bot->reminders());
    }

    public function test_the_switch_and_the_phone_are_the_branchs(): void
    {
        // On in the second branch only
        $this->switchOn($this->otherBranch);
        \Illuminate\Support\Facades\DB::table('branches')->where('id', $this->otherBranch->id)->update(['phone' => '+998712999999']);
        $this->botCustomer();

        // An account of the first branch: off there, whoever asks
        $mine = $this->debtor();
        $this->preview($mine, $this->owner)->assertOk()->assertJsonPath('data.enabled', false);
        $this->preview($mine, $this->owner, ['branch_id' => $this->otherBranch->id])->assertOk()->assertJsonPath('data.enabled', false);
        $this->remind($mine, $this->owner, null, ['branch_id' => $this->otherBranch->id])->assertStatus(403);

        // A store-wide account (opened by the owner)
        $wide = $this->debtor('64000', ['phone' => '+998901112255'], $this->owner);
        $this->botCustomer('5560', '+998901112255');
        $this->assertNull($this->account($wide)->branch_id);
        // Each branch manager under their own branch's switch, whatever branch they name
        $this->preview($wide, $this->manager)->assertOk()->assertJsonPath('data.enabled', false);
        $this->preview($wide, $this->manager, ['branch_id' => $this->otherBranch->id])->assertOk()->assertJsonPath('data.enabled', false);
        $this->remind($wide, $this->manager, null, ['branch_id' => $this->otherBranch->id])->assertStatus(403)->assertJsonPath('data.reason', 'debt_reminders_disabled');
        $otherManager = $this->makeStaff(UserRole::MANAGER, $this->otherBranch);
        $this->preview($wide, $otherManager)->assertOk()->assertJsonPath('data.enabled', true);

        // The owner on a till acts in the till's branch: that branch's switch
        $session = $this->terminalSession($this->owner, $this->branch);
        $this->apiToken($session['token'], 'GET', "/api/v1/pos/customer-accounts/{$wide}/reminder")->assertOk()->assertJsonPath('data.enabled', false);
        $this->apiToken($session['token'], 'GET', "/api/v1/pos/customer-accounts/{$wide}/reminder?branch_id={$this->otherBranch->id}")->assertOk()->assertJsonPath('data.enabled', false);
        $this->apiToken($session['token'], 'POST', "/api/v1/pos/customer-accounts/{$wide}/reminder", [], ['Idempotency-Key' => 'till-1'])->assertStatus(403)->assertJsonPath('data.reason', 'debt_reminders_disabled');
        $this->flushHeaders();

        // The owner names a branch, or gets the first branch that has reminders on
        $this->preview($wide, $this->owner, ['branch_id' => $this->branch->id])->assertOk()->assertJsonPath('data.enabled', false);
        $this->preview($wide, $this->owner, ['branch_id' => $this->foreignBranch->id])->assertStatus(404);
        $text = (string) $this->preview($wide, $this->owner)->assertOk()->assertJsonPath('data.enabled', true)->json('data.text');
        $this->assertStringContainsString('Savollar uchun: +998712999999.', $text);

        $this->remind($wide, $this->owner)->assertOk();
        $this->assertSame((int) $this->otherBranch->id, (int) AuditLog::where('action', 'customer_account.reminder_sent')->sole()->branch_id);
        $this->assertSame($text, $this->bot->reminders()[0]['text']);
    }

    public function test_the_button_switches_reminders_off_for_that_person_only_and_back_on(): void
    {
        $this->switchOn();
        $uuid = $this->debtor();
        $customer = $this->botCustomer('5551');
        // The same person as a customer of no store yet (the same Telegram account), and somebody else
        $same = $this->botCustomer('5551', '+998935550000', false);
        $other = $this->botCustomer('5560', '+998901112255');
        $otherDebt = $this->debtor('30000', ['phone' => '+998901112255']);

        $this->remind($uuid)->assertOk();
        $this->press('debt_reminders:off', '5551')->assertOk()->assertJsonPath('status', 'debt_reminders_off');

        $this->assertSame([['id' => 'cb-1', 'text' => "Eslatmalar o'chirildi.", 'alert' => true]], $this->bot->answers);
        // The button becomes its opposite, in the same message
        $this->assertSame([['chat' => '5551', 'message' => '77', 'markup' => ['inline_keyboard' => [[['text' => '🔔 Eslatmalarni qayta yoqish', 'callback_data' => 'debt_reminders:on']]]]]], $this->bot->markups);

        $rows = NotificationPreference::orderBy('user_id')->get(['user_id', 'type', 'channel', 'enabled'])->toArray();
        $this->assertEqualsCanonicalizing([
            ['user_id' => $customer->id, 'type' => 'debt_reminders', 'channel' => 'telegram', 'enabled' => false],
            ['user_id' => $same->id, 'type' => 'debt_reminders', 'channel' => 'telegram', 'enabled' => false],
        ], $rows);

        // Order updates of that person and everything of the other one are as they were
        $preferences = app(\App\Services\Notifications\NotificationPreferenceService::class);
        $this->assertTrue($preferences->allows($customer, \App\Enums\NotificationType::ORDER_UPDATES, \App\Enums\NotificationChannel::TELEGRAM));
        $this->assertTrue($preferences->allows($other, \App\Enums\NotificationType::DEBT_REMINDERS, \App\Enums\NotificationChannel::TELEGRAM));

        // The store sees "cannot be written to", with no word on why; even after the cooldown nothing goes
        $this->tashkent('12:00:00', '2026-12-26');
        $this->preview($uuid)->assertOk()->assertJsonPath('data.channels.telegram', false)->assertJsonPath('data.reason', 'no_telegram')
            ->assertJsonPath('data.reason_text', "Mijozga Telegram orqali yozib bo'lmaydi. Matnni nusxalab o'zingiz yuboring.");
        $this->remind($uuid)->assertStatus(422)->assertJsonPath('data.reason', 'no_telegram');
        $this->assertCount(1, $this->bot->reminders());

        // The other person still gets theirs
        $this->remind($otherDebt)->assertOk();
        $this->assertSame(['5551', '5560'], array_column($this->bot->reminders(), 'chat'));

        // Back on with the second button
        $this->press('debt_reminders:on', '5551', 'cb-2')->assertOk()->assertJsonPath('status', 'debt_reminders_on');
        $this->assertSame(['id' => 'cb-2', 'text' => 'Eslatmalar yoqildi.', 'alert' => true], $this->bot->answers[1]);
        $this->assertSame("🔕 Eslatmalarni o'chirish", $this->bot->markups[1]['markup']['inline_keyboard'][0][0]['text']);
        $this->remind($uuid)->assertOk();
        $this->assertCount(3, $this->bot->reminders());
    }

    public function test_the_button_does_nothing_for_someone_who_is_not_a_customer_or_without_the_webhook_secret(): void
    {
        $customer = $this->botCustomer('5551');

        // A staff account's Telegram, an unknown one
        $this->press('debt_reminders:off', (string) $this->manager->telegram_id)->assertOk()->assertJsonPath('status', 'error');
        $this->press('debt_reminders:off', '999000111')->assertOk()->assertJsonPath('status', 'error');
        $this->assertSame(0, NotificationPreference::count());

        // Without Telegram's secret header nobody's setting can be changed from outside
        $this->postJson('/api/v1/telegram/webhook', ['callback_query' => ['id' => 'x', 'from' => ['id' => 5551], 'data' => 'debt_reminders:off']])->assertStatus(403);
        $this->postJson('/api/v1/telegram/webhook', ['callback_query' => ['id' => 'x', 'from' => ['id' => 5551], 'data' => 'debt_reminders:off']], ['X-Telegram-Bot-Api-Secret-Token' => 'wrong'])->assertStatus(403);
        $this->assertSame(0, NotificationPreference::where('user_id', $customer->id)->count());
    }

    public function test_a_customer_who_switched_off_after_the_press_gets_nothing(): void
    {
        $customer = $this->botCustomer('5551');
        $job = new SendDebtReminder(1, (int) $customer->id, 'matn');

        NotificationPreference::create(['user_id' => $customer->id, 'type' => 'debt_reminders', 'channel' => 'telegram', 'enabled' => false]);
        $this->app->call([$job, 'handle']);
        $this->assertSame([], $this->bot->reminders());

        NotificationPreference::where('user_id', $customer->id)->update(['enabled' => true]);
        User::whereKey($customer->id)->update(['blocked_at' => now()]);
        $this->app->call([$job, 'handle']);
        $this->assertSame([], $this->bot->reminders());

        User::whereKey($customer->id)->update(['blocked_at' => null]);
        $this->app->call([$job, 'handle']);
        $this->assertSame(['5551'], array_column($this->bot->reminders(), 'chat'));

        // A customer removed meanwhile: nothing, and no error
        $this->app->call([new SendDebtReminder(1, 987654321, 'matn'), 'handle']);
        $this->assertCount(1, $this->bot->reminders());
    }

    public function test_the_customer_sees_the_type_in_their_own_settings_telegram_only(): void
    {
        $customer = $this->botCustomer('5551');
        $types = fn (User $user) => collect($this->api($user, 'GET', '/api/v1/me/notification-preferences')->assertOk()->json('data.preferences'))->keyBy('type');

        $row = $types($customer)->get('debt_reminders');
        $this->assertSame('Nasiya eslatmalari', $row['label']);
        $this->assertSame([['channel' => 'telegram', 'label' => $row['channels'][0]['label'], 'enabled' => true, 'available' => true]], $row['channels']);
        // Staff are not shown it
        foreach ([$this->owner, $this->manager, $this->cashier, $this->courier] as $staff) {
            $this->assertFalse($types($staff)->has('debt_reminders'));
        }

        $this->api($customer, 'PUT', '/api/v1/me/notification-preferences', ['preferences' => ['debt_reminders' => ['telegram' => false]]])->assertOk();
        $this->assertFalse($types($customer)->get('debt_reminders')['channels'][0]['enabled']);
        // Never a push, and never for staff
        $this->api($customer, 'PUT', '/api/v1/me/notification-preferences', ['preferences' => ['debt_reminders' => ['push' => true]]])->assertStatus(422);
        $this->api($this->owner, 'PUT', '/api/v1/me/notification-preferences', ['preferences' => ['debt_reminders' => ['telegram' => false]]])->assertStatus(422);
    }

    public function test_the_setting_is_off_by_default_validated_and_its_change_audited(): void
    {
        $url = "/api/v1/owner/branches/{$this->branch->id}/pos-settings";
        $this->api($this->owner, 'GET', $url)->assertOk()
            ->assertJsonPath('data.pos_settings.debt_reminders', ['enabled' => false, 'cooldown_days' => 3]);

        $this->api($this->owner, 'PUT', $url, ['pos_settings' => ['debt_reminders' => ['enabled' => true]]])->assertOk()
            ->assertJsonPath('data.pos_settings.debt_reminders', ['enabled' => true, 'cooldown_days' => 3]);
        $log = AuditLog::where('action', 'settings.pos_settings_changed')->sole();
        $this->assertSame((int) $this->owner->id, (int) $log->user_id);
        $this->assertFalse($log->before['pos_settings']['debt_reminders']['enabled']);
        $this->assertTrue($log->after['pos_settings']['debt_reminders']['enabled']);

        // Key by key: the cooldown alone keeps the switch
        $this->api($this->owner, 'PUT', $url, ['pos_settings' => ['debt_reminders' => ['cooldown_days' => 30]]])->assertOk()
            ->assertJsonPath('data.pos_settings.debt_reminders', ['enabled' => true, 'cooldown_days' => 30]);
        // Another key leaves it alone
        $this->api($this->owner, 'PUT', $url, ['pos_settings' => ['queue_numbers' => true]])->assertOk()
            ->assertJsonPath('data.pos_settings.debt_reminders', ['enabled' => true, 'cooldown_days' => 30]);

        foreach ([['cooldown_days' => 0], ['cooldown_days' => 31], ['cooldown_days' => 'tez'], ['enabled' => 'ha'], ['sms' => true]] as $bad) {
            $this->api($this->owner, 'PUT', $url, ['pos_settings' => ['debt_reminders' => $bad]])->assertStatus(422);
        }
        $this->api($this->owner, 'GET', $url)->assertOk()
            ->assertJsonPath('data.pos_settings.debt_reminders', ['enabled' => true, 'cooldown_days' => 30]);

        // A manager does not change settings; the till reads the switch in its bootstrap
        $this->api($this->manager, 'PUT', $url, ['pos_settings' => ['debt_reminders' => ['enabled' => false]]])->assertStatus(403);
        // The other branch and the foreign store are untouched
        $this->api($this->owner, 'GET', "/api/v1/owner/branches/{$this->otherBranch->id}/pos-settings")->assertOk()
            ->assertJsonPath('data.pos_settings.debt_reminders.enabled', false);
        $this->api($this->owner, 'PUT', "/api/v1/owner/branches/{$this->foreignBranch->id}/pos-settings", ['pos_settings' => ['debt_reminders' => ['enabled' => true]]])->assertStatus(404);
    }

    public function test_a_reminder_never_touches_the_debt_or_its_payments(): void
    {
        $this->switchOn();
        $uuid = $this->debtor('300000');
        $this->botCustomer();
        $before = $this->account($uuid);

        $this->remind($uuid)->assertOk();
        $after = $this->account($uuid);
        $this->assertSame('300000.00', $after->balance);
        $this->assertSame(1, $after->entries()->count());
        // Not a change of the account as the tills see it: only the stamp moved
        $this->assertEquals($before->updated_at, $after->updated_at);

        // A charge and a repayment right after, in the cooldown and outside the hours, as always
        $this->tashkent('23:30:00');
        app(CustomerAccountLedger::class)->charge($uuid, Money::of('50000'), (string) Str::uuid(), (int) $this->manager->id);
        $this->api($this->cashier, 'POST', "/api/v1/pos/customer-accounts/{$uuid}/repayments", ['amount' => '350000', 'tender' => 'cash'], ['Idempotency-Key' => 'pay-1'])
            ->assertCreated()->assertJsonPath('data.account.balance', '0.00');

        // Repaid: nothing to remind of, even once the cooldown is over
        $this->tashkent('12:00:00', '2026-12-26');
        $this->preview($uuid)->assertOk()->assertJsonPath('data.reason', 'no_debt')->assertJsonPath('data.text', null);
        $this->remind($uuid)->assertStatus(422)->assertJsonPath('data.reason', 'no_debt');
        $this->assertCount(1, $this->bot->reminders());
    }
}
