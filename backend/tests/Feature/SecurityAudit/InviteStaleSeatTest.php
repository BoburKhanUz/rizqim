<?php

namespace Tests\Feature\SecurityAudit;

use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Review of audit S1: the refusal "you are staff of another store" counted every staff seat, also one nobody can take
 * the person out of any more (a deleted or switched-off store) or one they cannot use (blocked there), so such a
 * person could never accept an invite again. Only a live seat refuses now; the stale ones are released when the
 * invite is applied (the employee-delete path: User::retireFromStore), audited, in the same transaction. An owner's
 * seat is never released, a block stays on the row it was put on, and the row stays for what names it.
 */
class InviteStaleSeatTest extends TestCase
{
    use RefreshDatabase;

    private const BOT_TOKEN = '123456:TEST-bot-token';
    private const BOT_USERNAME = 'rizqim_test_bot';
    private const SECRET = 'x5-webhook-secret';

    private Store $oldStore;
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
        $this->oldStore = Store::create(['name' => 'Old', 'slug' => 'old', 'commission_rate' => 10, 'status' => 'active', 'is_active' => true]);
        $this->invitingStore = Store::create(['name' => 'Inviting', 'slug' => 'inviting', 'commission_rate' => 10, 'status' => 'active', 'is_active' => true]);
    }

    private function miniAppLogin(int $telegramId, ?string $startParam = null)
    {
        $this->app['auth']->forgetGuards();
        $fields = ['auth_date' => (string) time(), 'query_id' => 'AAHdF6IQAAAAAN0XohDhrOrc', 'user' => json_encode(['id' => $telegramId, 'first_name' => 'Tap'])];
        if ($startParam !== null) {
            $fields['start_param'] = $startParam;
        }
        ksort($fields);
        $dataCheckString = collect($fields)->map(fn ($value, $key) => "{$key}={$value}")->implode("\n");
        $fields['hash'] = hash_hmac('sha256', $dataCheckString, hash_hmac('sha256', self::BOT_TOKEN, 'WebAppData', true));

        return $this->postJson('/api/v1/auth/telegram', ['initData' => http_build_query($fields), 'bot_username' => self::BOT_USERNAME]);
    }

    private function botStart(int $fromId, string $payload)
    {
        return $this->postJson('/api/v1/telegram/webhook', ['update_id' => 1, 'message' => [
            'message_id' => 1,
            'from' => ['id' => $fromId, 'first_name' => 'Tap'],
            'chat' => ['id' => $fromId, 'type' => 'private'],
            'text' => "/start {$payload}",
        ]], ['X-Telegram-Bot-Api-Secret-Token' => self::SECRET]);
    }

    private function invite(string $token, UserRole $role = UserRole::COURIER): User
    {
        return User::create(['name' => 'Taklif', 'telegram_id' => 'temp_' . uniqid(), 'store_id' => $this->invitingStore->id, 'role' => $role, 'telegram_invite_token' => $token]);
    }

    private function seat(int $telegramId, UserRole $role = UserRole::CASHIER): User
    {
        return User::create(['name' => 'Seat', 'telegram_id' => (string) $telegramId, 'store_id' => $this->oldStore->id, 'role' => $role, 'staff_code' => '4321']);
    }

    private function assertReleased(User $seat, string $reason): void
    {
        $seat->refresh();
        $this->assertSame(UserRole::CUSTOMER, $seat->role);
        $this->assertNull($seat->store_id);
        $this->assertNull($seat->staff_code);

        $entry = AuditLog::where('action', 'staff.seat_released')->where('model_id', $seat->id)->sole();
        $this->assertSame($this->oldStore->id, (int) $entry->store_id);
        $this->assertSame($reason, $entry->payload_json['reason']);
        $this->assertSame($this->invitingStore->id, (int) $entry->payload_json['invited_to_store_id']);
        $this->assertSame('cashier', $entry->before['role']);
    }

    public function test_a_seat_in_a_deleted_store_does_not_refuse_and_is_released_in_the_mini_app(): void
    {
        $seat = $this->seat(778001);
        // Something that names the old seat: it must stay readable
        $named = AuditLog::create(['user_id' => $seat->id, 'store_id' => $this->oldStore->id, 'action' => 'order.cancelled']);
        $this->oldStore->delete();
        $invite = $this->invite('emp_stale1');

        $this->miniAppLogin(778001, 'invite_emp_stale1')->assertOk()
            ->assertJsonPath('data.user.id', $invite->id)
            ->assertJsonPath('data.user.store_id', $this->invitingStore->id)
            ->assertJsonPath('data.user.role', UserRole::COURIER->value);

        $this->assertSame('778001', $invite->fresh()->telegram_id);
        $this->assertNull($invite->fresh()->telegram_invite_token);
        $this->assertReleased($seat, 'store_inactive');
        $this->assertSame($seat->id, (int) $named->fresh()->user_id);

        // The next ordinary launch signs in as the new seat
        $this->miniAppLogin(778001)->assertOk()->assertJsonPath('data.user.id', $invite->id);
    }

    public function test_a_seat_in_a_switched_off_store_is_released_on_the_bot(): void
    {
        $seat = $this->seat(778002);
        $this->oldStore->forceFill(['is_active' => false, 'status' => 'suspended'])->save();
        $invite = $this->invite('emp_stale2');

        $this->botStart(778002, 'invite_emp_stale2')->assertOk();

        $this->assertSame('778002', $invite->fresh()->telegram_id);
        $this->assertReleased($seat, 'store_inactive');
    }

    public function test_a_blocked_seat_is_released_and_stays_blocked(): void
    {
        $seat = $this->seat(778003);
        $seat->forceFill(['blocked_at' => now(), 'blocked_reason' => 'Firibgarlik'])->save();
        $invite = $this->invite('emp_stale3');

        $this->miniAppLogin(778003, 'invite_emp_stale3')->assertOk()->assertJsonPath('data.user.id', $invite->id);

        $this->assertReleased($seat, 'blocked');
        $this->assertNotNull($seat->fresh()->blocked_at, 'the block was lifted');
        $this->assertSame('Firibgarlik', $seat->fresh()->blocked_reason);
    }

    public function test_an_owners_seat_is_never_released(): void
    {
        $owner = $this->seat(778004, UserRole::OWNER);
        $this->oldStore->delete();
        $invite = $this->invite('emp_stale4');

        $this->miniAppLogin(778004, 'invite_emp_stale4')->assertStatus(409)->assertJsonPath('data.reason', 'invite_account_in_another_store');
        $this->botStart(778004, 'invite_emp_stale4')->assertOk();

        $this->assertSame(UserRole::OWNER, $owner->fresh()->role);
        $this->assertSame($this->oldStore->id, (int) $owner->fresh()->store_id);
        $this->assertSame('emp_stale4', $invite->fresh()->telegram_invite_token);
        $this->assertSame(0, AuditLog::where('action', 'staff.seat_released')->count());
    }

    public function test_a_live_seat_still_refuses_also_next_to_a_stale_one_and_nothing_is_released(): void
    {
        // A store that owes money is not switched off: the till works there
        $live = Store::create(['name' => 'Live', 'slug' => 'live', 'commission_rate' => 10, 'status' => 'payment_required', 'is_active' => true]);
        $liveSeat = User::create(['name' => 'Live seat', 'telegram_id' => '778005', 'store_id' => $live->id, 'role' => UserRole::WAITER]);
        $stale = $this->seat(778005);
        $this->oldStore->delete();
        $invite = $this->invite('emp_stale5');

        $this->miniAppLogin(778005, 'invite_emp_stale5')->assertStatus(409)->assertJsonPath('data.reason', 'invite_account_in_another_store');
        $this->botStart(778005, 'invite_emp_stale5')->assertOk();

        $this->assertSame(UserRole::WAITER, $liveSeat->fresh()->role);
        $this->assertSame(UserRole::CASHIER, $stale->fresh()->role);
        $this->assertSame($this->oldStore->id, (int) $stale->fresh()->store_id);
        $this->assertSame('emp_stale5', $invite->fresh()->telegram_invite_token);
        $this->assertSame(0, AuditLog::where('action', 'staff.seat_released')->count());
    }

    /**
     * Round 2 review: a store waiting to be activated (pending, not switched on yet) or switched off for a while is
     * not gone: its staff keep their seat, one tap on another store's invite must not take it.
     */
    public function test_a_seat_in_a_store_awaiting_activation_or_paused_is_live(): void
    {
        foreach ([['778007', 'pending'], ['778008', 'under_review'], ['778009', 'active']] as $i => [$telegramId, $status]) {
            $store = Store::create(['name' => "Wait {$i}", 'slug' => "wait-{$i}", 'commission_rate' => 10, 'status' => $status, 'is_active' => false]);
            $seat = User::create(['name' => 'Waiting seat', 'telegram_id' => $telegramId, 'store_id' => $store->id, 'role' => UserRole::CASHIER]);
            $invite = $this->invite("emp_wait{$i}");

            $this->miniAppLogin((int) $telegramId, "invite_emp_wait{$i}")->assertStatus(409)->assertJsonPath('data.reason', 'invite_account_in_another_store');
            $this->assertSame(UserRole::CASHIER, $seat->fresh()->role, $status);
            $this->assertSame($store->id, (int) $seat->fresh()->store_id, $status);
            $this->assertSame("emp_wait{$i}", $invite->fresh()->telegram_invite_token);
        }
        $this->assertSame(0, AuditLog::where('action', 'staff.seat_released')->count());
    }

    public function test_a_seat_in_a_rejected_store_is_released(): void
    {
        $seat = $this->seat(778010);
        $this->oldStore->forceFill(['is_active' => false, 'status' => 'rejected'])->save();
        $invite = $this->invite('emp_stale10');

        $this->botStart(778010, 'invite_emp_stale10')->assertOk();
        $this->assertSame('778010', $invite->fresh()->telegram_id);
        $this->assertReleased($seat, 'store_inactive');
    }

    public function test_someone_already_in_the_inviting_store_with_a_stale_seat_elsewhere_gets_the_new_role(): void
    {
        $stale = $this->seat(778006);
        $this->oldStore->delete();
        $here = User::create(['name' => 'Shu yerda', 'telegram_id' => '778006', 'store_id' => $this->invitingStore->id, 'role' => UserRole::WAITER]);
        $this->invite('emp_stale6', UserRole::MANAGER);

        $this->miniAppLogin(778006, 'invite_emp_stale6')->assertOk()->assertJsonPath('data.user.id', $here->id)->assertJsonPath('data.user.role', 'manager');

        $this->assertReleased($stale, 'store_inactive');
    }
}
