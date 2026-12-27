<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthStoreBotLoginTest extends TestCase
{
    use RefreshDatabase;

    private const GLOBAL_TOKEN = '111111:GLOBAL-bot-token';
    private const STORE_TOKEN = '222222:STORE-A-own-bot-token';

    protected Store $storeA;
    protected Store $storeB;

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.telegram.bot_token' => self::GLOBAL_TOKEN, 'services.telegram.bot_username' => 'rizqim_global_bot']);

        $this->storeA = Store::create(['name' => 'Store A', 'slug' => 'store-a', 'commission_rate' => 10, 'status' => 'active', 'is_active' => true]);
        $this->storeA->forceFill(['telegram_bot_username' => 'store_a_bot', 'telegram_bot_token' => self::STORE_TOKEN])->save();
        $this->storeB = Store::create(['name' => 'Store B', 'slug' => 'store-b', 'commission_rate' => 10, 'status' => 'active', 'is_active' => true]);
    }

    private function signedInitData(string $botToken, int $telegramId): string
    {
        $fields = ['auth_date' => (string) time(), 'user' => json_encode(['id' => $telegramId, 'first_name' => 'Forged'])];
        ksort($fields);
        $dataCheckString = collect($fields)->map(fn ($value, $key) => "{$key}={$value}")->implode("\n");
        $fields['hash'] = hash_hmac('sha256', $dataCheckString, hash_hmac('sha256', $botToken, 'WebAppData', true));

        return http_build_query($fields);
    }

    private function loginViaStoreBot(int $telegramId, ?string $startParam = null)
    {
        return $this->postJson('/api/v1/auth/telegram', [
            'initData' => $this->signedInitData(self::STORE_TOKEN, $telegramId),
            'bot_username' => 'store_a_bot',
            'start_param' => $startParam,
        ]);
    }

    public function test_store_bot_token_cannot_log_in_as_super_admin_or_other_stores_staff(): void
    {
        $superAdmin = User::create(['name' => 'Admin', 'telegram_id' => '8800001', 'role' => UserRole::SUPER_ADMIN]);
        User::create(['name' => 'B Manager', 'telegram_id' => '8800002', 'store_id' => $this->storeB->id, 'role' => UserRole::MANAGER]);

        $this->loginViaStoreBot(8800001)->assertForbidden();
        $this->loginViaStoreBot(8800002)->assertForbidden();

        $this->assertSame(1, User::where('telegram_id', '8800001')->count());
        $this->assertSame(UserRole::SUPER_ADMIN, $superAdmin->fresh()->role);
        $this->assertSame(1, User::where('telegram_id', '8800002')->count());
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    /**
     * Audit S2: the store's owner holds its bot token and can sign initData for ANY Telegram id. A sign-in through it
     * returns that store's own staff and nobody else: a global customer account (its token opens every store, with the
     * person's phone, addresses and orders) is neither returned nor created.
     */
    public function test_store_bot_logs_in_its_own_staff_and_never_a_global_customer_account(): void
    {
        User::create(['name' => 'A Courier', 'telegram_id' => '8800003', 'store_id' => $this->storeA->id, 'role' => UserRole::COURIER]);
        $customer = User::create(['name' => 'Customer', 'telegram_id' => '8800004', 'role' => UserRole::CUSTOMER, 'phone' => '+998901112233', 'address' => 'Home street 1']);

        // Staff of another store who also has a customer account
        User::create(['name' => 'B Courier', 'telegram_id' => '8800005', 'store_id' => $this->storeB->id, 'role' => UserRole::COURIER]);
        User::create(['name' => 'B Courier As Customer', 'telegram_id' => '8800005', 'role' => UserRole::CUSTOMER]);

        $this->loginViaStoreBot(8800003)->assertOk()->assertJsonPath('data.user.role', UserRole::COURIER->value);
        $this->assertDatabaseCount('personal_access_tokens', 1);

        $refused = $this->loginViaStoreBot(8800004)->assertForbidden();
        $this->assertNull($refused->json('data.token'));
        $this->assertNull($refused->json('data.user'));
        $this->assertSame('Customer', $customer->fresh()->name, 'the forged first_name was not written to the account');
        $this->loginViaStoreBot(8800005)->assertForbidden();
        // Nobody holds this id: no account is created through a store's bot
        $this->loginViaStoreBot(8800006)->assertForbidden();
        $this->assertDatabaseMissing('users', ['telegram_id' => '8800006']);
        $this->assertDatabaseCount('personal_access_tokens', 1);

        // The same customer on the global bot signs in as before
        $this->app['auth']->forgetGuards();
        $this->postJson('/api/v1/auth/telegram', [
            'initData' => $this->signedInitData(self::GLOBAL_TOKEN, 8800004),
            'bot_username' => 'rizqim_global_bot',
        ])->assertOk()->assertJsonPath('data.user.id', $customer->id);
    }

    public function test_store_bot_cannot_claim_another_stores_invite_or_touch_other_stores_accounts(): void
    {
        $invite = User::create([
            'name' => 'Invited to B',
            'telegram_id' => 'temp_' . uniqid(),
            'store_id' => $this->storeB->id,
            'role' => UserRole::MANAGER,
            'telegram_invite_token' => 'emp_storeBinvite',
        ]);
        $seatInB = User::create(['name' => 'Seat in B', 'telegram_id' => '8800007', 'store_id' => $this->storeB->id, 'role' => UserRole::COURIER]);
        $inviteA = User::create([
            'name' => 'Invited to A',
            'telegram_id' => 'temp_' . uniqid(),
            'store_id' => $this->storeA->id,
            'role' => UserRole::COURIER,
            'telegram_invite_token' => 'emp_storeAinvite',
        ]);

        $this->loginViaStoreBot(8800008, 'invite_emp_storeBinvite')->assertForbidden();
        $this->assertSame('emp_storeBinvite', $invite->fresh()->telegram_invite_token);
        $this->assertDatabaseMissing('users', ['telegram_id' => '8800008']);

        // Review of S1/S2: the store's owner holds its bot token and can sign initData for ANY Telegram id, so its own
        // invite is not applied through it either (it would bind a person who never opened the link, and release
        // their stale seats elsewhere). Nobody is bound, nothing is released, the invite stays
        $this->loginViaStoreBot(8800007, 'invite_emp_storeAinvite')->assertForbidden();
        $this->assertSame('8800007', $seatInB->fresh()->telegram_id);
        $this->loginViaStoreBot(8800010, 'invite_emp_storeAinvite')->assertForbidden();
        $this->assertDatabaseMissing('users', ['telegram_id' => '8800010']);
        $this->assertSame('emp_storeAinvite', $inviteA->fresh()->telegram_invite_token);
        $this->assertStringStartsWith('temp_', (string) $inviteA->fresh()->telegram_id);
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    /**
     * The same invite is accepted where Telegram itself says who the person is: /start on the platform bot (the
     * webhook), which is where the invite links of every store point.
     */
    public function test_a_store_with_its_own_bot_still_onboards_staff_through_the_platform_bots_start(): void
    {
        config(['services.telegram.webhook_secret' => 'fx1-webhook-secret']);
        \Illuminate\Support\Facades\Http::fake(['*' => \Illuminate\Support\Facades\Http::response(['ok' => true])]);
        $owner = User::create(['name' => 'A Owner', 'telegram_id' => '8800020', 'store_id' => $this->storeA->id, 'role' => UserRole::OWNER]);

        $branch = \App\Models\Branch::create(['store_id' => $this->storeA->id, 'name' => 'A filial', 'address' => 'Asaka']);

        $created = $this->actingAs($owner, 'sanctum')
            ->postJson('/api/v1/owner/employees/invite', ['name' => 'Yangi kuryer', 'role' => 'courier', 'branch_id' => $branch->id])
            ->assertSuccessful();
        $link = (string) $created->json('data.invite_link');
        $this->assertStringStartsWith('https://t.me/rizqim_global_bot?start=invite_', $link);
        $payload = substr($link, strlen('https://t.me/rizqim_global_bot?start='));

        $this->postJson('/api/v1/telegram/webhook', ['update_id' => 1, 'message' => [
            'message_id' => 1,
            'from' => ['id' => 8800021, 'first_name' => 'Kuryer'],
            'chat' => ['id' => 8800021, 'type' => 'private'],
            'text' => "/start {$payload}",
        ]], ['X-Telegram-Bot-Api-Secret-Token' => 'fx1-webhook-secret'])->assertOk();

        $seat = User::where('telegram_id', '8800021')->sole();
        $this->assertSame($this->storeA->id, (int) $seat->store_id);
        $this->assertSame(UserRole::COURIER, $seat->role);
        $this->assertNull($seat->telegram_invite_token);
    }

    public function test_global_bot_no_longer_logs_in_super_admin(): void
    {
        User::create(['name' => 'Admin', 'telegram_id' => '8800009', 'role' => UserRole::SUPER_ADMIN]);

        $this->postJson('/api/v1/auth/telegram', [
            'initData' => $this->signedInitData(self::GLOBAL_TOKEN, 8800009),
            'bot_username' => 'rizqim_global_bot',
        ])->assertForbidden()->assertJsonPath('data.reason', 'platform_account');

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }
}
