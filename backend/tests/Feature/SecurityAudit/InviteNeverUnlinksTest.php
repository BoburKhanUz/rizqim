<?php

namespace Tests\Feature\SecurityAudit;

use App\Enums\UserRole;
use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Audit S1 / S6: a staff invite never takes a Telegram id away from an account in another store (an owner tapping a
 * foreign invite link lost their store), never changes an owner's role, and on the bot it binds the SENDER of /start
 * in a private chat, not the chat.
 */
class InviteNeverUnlinksTest extends TestCase
{
    use RefreshDatabase;

    private const BOT_TOKEN = '123456:TEST-bot-token';
    private const BOT_USERNAME = 'rizqim_test_bot';
    private const SECRET = 'x5-webhook-secret';

    private Store $victimStore;
    private Store $invitingStore;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'services.telegram.bot_token' => self::BOT_TOKEN,
            'services.telegram.bot_username' => self::BOT_USERNAME,
            'services.telegram.webhook_secret' => self::SECRET,
        ]);
        Http::fake(['*' => Http::response(['ok' => true])]);
        $this->victimStore = Store::create(['name' => 'Victim', 'slug' => 'victim', 'commission_rate' => 10, 'status' => 'active', 'is_active' => true]);
        $this->invitingStore = Store::create(['name' => 'Inviting', 'slug' => 'inviting', 'commission_rate' => 10, 'status' => 'active', 'is_active' => true]);
    }

    private function signedInitData(array $user, ?string $startParam = null): string
    {
        $fields = ['auth_date' => (string) time(), 'query_id' => 'AAHdF6IQAAAAAN0XohDhrOrc', 'user' => json_encode($user)];
        if ($startParam !== null) {
            $fields['start_param'] = $startParam;
        }
        ksort($fields);
        $dataCheckString = collect($fields)->map(fn ($value, $key) => "{$key}={$value}")->implode("\n");
        $fields['hash'] = hash_hmac('sha256', $dataCheckString, hash_hmac('sha256', self::BOT_TOKEN, 'WebAppData', true));

        return http_build_query($fields);
    }

    private function miniAppLogin(int $telegramId, ?string $startParam = null)
    {
        $this->app['auth']->forgetGuards();

        return $this->postJson('/api/v1/auth/telegram', [
            'initData' => $this->signedInitData(['id' => $telegramId, 'first_name' => 'Tap'], $startParam),
            'bot_username' => self::BOT_USERNAME,
        ]);
    }

    private function botStart(int $fromId, int $chatId, string $payload, ?string $chatType = null)
    {
        return $this->postJson('/api/v1/telegram/webhook', ['update_id' => 1, 'message' => [
            'message_id' => 1,
            'from' => ['id' => $fromId, 'first_name' => 'Tap'],
            'chat' => ['id' => $chatId, 'type' => $chatType ?? ($chatId < 0 ? 'group' : 'private')],
            'text' => "/start {$payload}",
        ]], ['X-Telegram-Bot-Api-Secret-Token' => self::SECRET]);
    }

    private function invite(Store $store, string $token, UserRole $role = UserRole::COURIER): User
    {
        // What POST /owner/employees/invite creates
        return User::create(['name' => 'Taklif', 'telegram_id' => 'temp_' . uniqid(), 'store_id' => $store->id, 'role' => $role, 'telegram_invite_token' => $token]);
    }

    public function test_a_foreign_invite_link_never_unlinks_an_owner_in_the_mini_app(): void
    {
        $owner = User::create(['name' => 'Victim Owner', 'telegram_id' => '777001', 'store_id' => $this->victimStore->id, 'role' => UserRole::OWNER]);
        $invite = $this->invite($this->invitingStore, 'emp_attack');

        $refused = $this->miniAppLogin(777001, 'invite_emp_attack')->assertStatus(409)->assertJsonPath('data.reason', 'invite_account_in_another_store');
        $this->assertStringContainsString("boshqa restoran", (string) $refused->json('message'));

        $this->assertSame('777001', $owner->fresh()->telegram_id, 'the owner account lost its Telegram link');
        $this->assertSame('emp_attack', $invite->fresh()->telegram_invite_token, 'the invite stays for the person it was meant for');
        $this->assertStringStartsWith('temp_', (string) $invite->fresh()->telegram_id);
        $this->assertDatabaseCount('personal_access_tokens', 0);

        // The next ordinary launch: still the owner of their own store
        $this->miniAppLogin(777001)->assertOk()
            ->assertJsonPath('data.user.id', $owner->id)
            ->assertJsonPath('data.user.store_id', $this->victimStore->id)
            ->assertJsonPath('data.user.role', UserRole::OWNER->value);
    }

    /**
     * The link stays in the launch's signed data, so the Mini App signs in once more with `skip_invite`: the person
     * gets in as who they are, and nothing about the invite or their accounts changes.
     */
    public function test_after_a_refusal_the_same_launch_signs_in_without_the_invite(): void
    {
        $owner = User::create(['name' => 'Victim Owner', 'telegram_id' => '777002', 'store_id' => $this->victimStore->id, 'role' => UserRole::OWNER]);
        $invite = $this->invite($this->invitingStore, 'emp_attack2');
        $initData = $this->signedInitData(['id' => 777002, 'first_name' => 'Tap'], 'invite_emp_attack2');

        $this->postJson('/api/v1/auth/telegram', ['initData' => $initData, 'bot_username' => self::BOT_USERNAME])->assertStatus(409);
        $this->app['auth']->forgetGuards();
        $this->postJson('/api/v1/auth/telegram', ['initData' => $initData, 'bot_username' => self::BOT_USERNAME, 'skip_invite' => true])
            ->assertOk()
            ->assertJsonPath('data.user.id', $owner->id)
            ->assertJsonPath('data.user.role', UserRole::OWNER->value);

        $this->assertSame('777002', $owner->fresh()->telegram_id);
        $this->assertSame('emp_attack2', $invite->fresh()->telegram_invite_token);

        // `skip_invite` only ever leaves an invite out: somebody free to accept it is not bound either
        $this->app['auth']->forgetGuards();
        $this->postJson('/api/v1/auth/telegram', [
            'initData' => $this->signedInitData(['id' => 777003, 'first_name' => 'Yangi'], 'invite_emp_attack2'),
            'bot_username' => self::BOT_USERNAME,
            'skip_invite' => true,
        ])->assertOk()->assertJsonPath('data.user.role', UserRole::CUSTOMER->value);
        $this->assertSame('emp_attack2', $invite->fresh()->telegram_invite_token);
    }

    public function test_a_foreign_invite_link_never_unlinks_a_manager_or_other_staff_either(): void
    {
        foreach ([[UserRole::MANAGER, 777010], [UserRole::COURIER, 777011], [UserRole::CASHIER, 777012]] as [$role, $telegramId]) {
            $seat = User::create(['name' => 'Seat', 'telegram_id' => (string) $telegramId, 'store_id' => $this->victimStore->id, 'role' => $role]);
            $invite = $this->invite($this->invitingStore, 'emp_x' . $telegramId);

            $this->miniAppLogin($telegramId, 'invite_emp_x' . $telegramId)->assertStatus(409)->assertJsonPath('data.reason', 'invite_account_in_another_store');

            $this->assertSame((string) $telegramId, $seat->fresh()->telegram_id, "{$role->value} lost the Telegram link");
            $this->assertSame('emp_x' . $telegramId, $invite->fresh()->telegram_invite_token);
        }
    }

    public function test_a_customer_account_and_a_freed_seat_still_accept_an_invite(): void
    {
        $customer = User::create(['name' => 'Mijoz', 'telegram_id' => '777020', 'role' => UserRole::CUSTOMER]);
        $invite = $this->invite($this->invitingStore, 'emp_ok1', UserRole::CASHIER);

        $this->miniAppLogin(777020, 'invite_emp_ok1')->assertOk()->assertJsonPath('data.user.id', $invite->id);
        $this->assertSame('777020', $customer->fresh()->telegram_id);
        $this->assertSame('777020', $invite->fresh()->telegram_id);
    }

    public function test_an_invite_never_changes_the_role_of_the_stores_own_owner(): void
    {
        // A manager who may invite staff sends the owner a courier invite of the owner's own store
        $owner = User::create(['name' => 'Ega', 'telegram_id' => '777030', 'store_id' => $this->invitingStore->id, 'role' => UserRole::OWNER]);
        $invite = $this->invite($this->invitingStore, 'emp_demote');

        $this->miniAppLogin(777030, 'invite_emp_demote')->assertStatus(409)->assertJsonPath('data.reason', 'invite_owner_account');
        $this->botStart(777030, 777030, 'invite_emp_demote')->assertOk()->assertJsonPath('status', 'employee_link_refused');

        $this->assertSame(UserRole::OWNER, $owner->fresh()->role);
        $this->assertNotNull($invite->fresh());
        $this->assertSame('emp_demote', $invite->fresh()->telegram_invite_token);
    }

    public function test_the_bot_start_path_never_unlinks_an_account_in_another_store(): void
    {
        $owner = User::create(['name' => 'Victim Owner', 'telegram_id' => '777040', 'store_id' => $this->victimStore->id, 'role' => UserRole::OWNER]);
        $invite = $this->invite($this->invitingStore, 'emp_bot1');

        $this->botStart(777040, 777040, 'invite_emp_bot1')->assertOk()->assertJsonPath('status', 'employee_link_refused');

        $this->assertSame('777040', $owner->fresh()->telegram_id);
        $this->assertSame('emp_bot1', $invite->fresh()->telegram_invite_token);
        Http::assertSent(fn ($request) => str_contains((string) ($request['text'] ?? ''), "boshqa restoran"));
    }

    public function test_the_bot_binds_the_sender_of_start_and_only_in_a_private_chat(): void
    {
        $invite = $this->invite($this->invitingStore, 'emp_group1');

        // In a group the chat id is the group's: nobody is bound, the invite stays
        $this->botStart(777050, -100555, 'invite_emp_group1')->assertOk()->assertJsonPath('status', 'employee_link_private_only');
        $this->assertSame('emp_group1', $invite->fresh()->telegram_invite_token);
        $this->assertStringStartsWith('temp_', (string) $invite->fresh()->telegram_id);

        // In the private chat the sender is bound
        $this->botStart(777050, 777050, 'invite_emp_group1')->assertOk()->assertJsonPath('status', 'employee_linked');
        $this->assertSame('777050', (string) $invite->fresh()->telegram_id);
        $this->assertNull($invite->fresh()->telegram_invite_token);
    }
}
