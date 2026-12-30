<?php

namespace Tests\Feature\Courier;

use App\Domain\Courier\Enums\CourierShiftEndReason;
use App\Domain\Courier\Models\CourierShift;
use App\Domain\Courier\Models\Delivery;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Review of the courier wave, point 2: an invite of another store releases a blocked seat (InviteSeats), which takes the
 * person off the old store's staff as the owner's delete does. The owner's delete refuses while a delivery of theirs is not
 * over (409 courier_has_deliveries); the invite must not be a way around that.
 */
class CourierInviteSeatTest extends TestCase
{
    use CourierAppFixtures;
    use DispatchRequests;
    use OpenCashFixtures;
    use RefreshDatabase;

    private const BOT_TOKEN = '123456:TEST-bot-token';

    private const BOT_USERNAME = 'rizqim_test_bot';

    private const TELEGRAM_ID = 778101;

    private User $invite;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCourierApp();
        config(['services.telegram.bot_token' => self::BOT_TOKEN, 'services.telegram.bot_username' => self::BOT_USERNAME, 'services.telegram.webhook_secret' => 'test-only']);
        Http::fake(['*' => Http::response(['ok' => true])]);
        $other = Store::create(['name' => 'Inviting', 'slug' => 'inviting', 'commission_rate' => 10, 'status' => 'active', 'is_active' => true]);
        $this->invite = User::create(['name' => 'Taklif', 'telegram_id' => 'temp_1', 'store_id' => $other->id, 'role' => UserRole::COURIER, 'telegram_invite_token' => 'emp_seat']);
        $this->courier->forceFill(['telegram_id' => (string) self::TELEGRAM_ID])->save();
    }

    private function accept(string $way, string $refusal = 'invite_account_in_another_store'): ?TestResponse
    {
        $this->app['auth']->forgetGuards();
        $this->withoutToken();
        if ($way === 'bot') {
            $this->postJson('/api/v1/telegram/webhook', ['update_id' => random_int(1, PHP_INT_MAX), 'message' => [
                'message_id' => 1, 'from' => ['id' => self::TELEGRAM_ID, 'first_name' => 'Tap'], 'chat' => ['id' => self::TELEGRAM_ID, 'type' => 'private'], 'text' => '/start invite_emp_seat',
            ]], ['X-Telegram-Bot-Api-Secret-Token' => 'test-only'])->assertOk();

            return null;
        }
        $fields = ['auth_date' => (string) time(), 'query_id' => 'q', 'start_param' => 'invite_emp_seat', 'user' => json_encode(['id' => self::TELEGRAM_ID, 'first_name' => 'Tap'])];
        ksort($fields);
        $fields['hash'] = hash_hmac('sha256', collect($fields)->map(fn ($value, $key) => "{$key}={$value}")->implode("\n"), hash_hmac('sha256', self::BOT_TOKEN, 'WebAppData', true));
        $answer = $this->postJson('/api/v1/auth/telegram', ['initData' => http_build_query($fields), 'bot_username' => self::BOT_USERNAME]);
        $this->assertContains($answer->status(), [200, 409]);
        if ($answer->status() === 409) {
            $answer->assertJsonPath('data.reason', $refusal);
        }

        return $answer;
    }

    private function block(): void
    {
        $this->courier->forceFill(['blocked_at' => now(), 'blocked_reason' => 'Tekshiruv'])->save();
    }

    private function assertStays(): void
    {
        $seat = $this->courier->refresh();
        $this->assertSame([UserRole::COURIER, (int) $this->store->id, 'emp_seat'], [$seat->role, (int) $seat->store_id, $this->invite->refresh()->telegram_invite_token]);
        $this->assertSame(0, AuditLog::where('action', 'staff.seat_released')->count());
    }

    private function assertReleased(): void
    {
        $this->assertSame([UserRole::CUSTOMER, null], [$this->courier->refresh()->role, $this->courier->store_id]);
        $this->assertSame((string) self::TELEGRAM_ID, $this->invite->refresh()->telegram_id);
    }

    /** @return array<string, array{string}> */
    public static function ways(): array
    {
        return ['mini app' => ['mini app'], 'bot' => ['bot']];
    }

    #[DataProvider('ways')]
    public function test_a_blocked_courier_with_food_on_the_way_keeps_the_seat_until_the_store_has_sorted_it_out(string $way): void
    {
        $phone = $this->phone($this->courier);
        $this->startShift($phone)->assertOk();
        $delivery = $this->bring($phone, $this->assigned(), 'picked_up');
        $this->block();

        $this->accept($way);
        $this->assertStays();

        // Delivered: the customer's cash is with the courier now, and that holds the seat too (I-13)
        $this->setStatus($delivery->order, $this->owner, 'delivered')->assertOk();
        $owed = (string) $delivery->refresh()->cash_to_collect;
        $this->accept($way)?->assertStatus(409)->assertJsonPath('data', ['reason' => 'invite_account_in_another_store', 'cause' => 'courier_has_cash', 'balance' => $owed, 'held' => '0.00']);
        $this->assertStays();

        $this->app['auth']->forgetGuards();
        $this->dispatch($this->manager, 'POST', "cash/{$this->courier->id}/receive", ['counted_amount' => $owed])->assertOk();
        $this->accept($way);
        $this->assertReleased();
    }

    /** Cancelled on the way: no delivery is open and no debt is written, and the food is still out. */
    #[DataProvider('ways')]
    public function test_food_nobody_has_said_a_word_about_keeps_the_seat_and_the_refusal_says_so(string $way): void
    {
        $phone = $this->phone($this->courier);
        $this->startShift($phone)->assertOk();
        $delivery = $this->bring($phone, $this->assigned(), 'picked_up');
        $this->setStatus($delivery->order, $this->owner, 'canceled')->assertOk();
        $this->block();

        $words = "(kuryer qo'lida 50 000 so'mlik buyurtma bor), shuning uchun bu taklif qabul qilinmadi. Avval o'sha restoran qo'lingizdagi buyurtma nima bo'lganini belgilasin";
        $answer = $this->accept($way);
        $this->assertStays();
        if ($answer !== null) {
            $answer->assertStatus(409)->assertJsonPath('data', ['reason' => 'invite_account_in_another_store', 'cause' => 'courier_has_cash', 'balance' => '0.00', 'held' => '50000.00']);
            $this->assertStringContainsString($words, $answer->json('message'));
        } else {
            Http::assertSent(fn ($request) => str_contains((string) json_encode($request->data(), JSON_UNESCAPED_UNICODE), $words));
        }

        $this->app['auth']->forgetGuards();
        $this->dispatch($this->manager, 'POST', "deliveries/{$delivery->uuid}/returned", ['result' => 'received'])->assertOk();
        $this->accept($way);
        $this->assertReleased();
    }

    public function test_so_does_one_who_still_holds_the_food_of_an_order_given_to_somebody_else(): void
    {
        $delivery = $this->assigned();
        $colleague = $this->makeStaff(UserRole::COURIER, $this->branch);
        Delivery::query()->whereKey($delivery->id)->update(['courier_id' => $colleague->id, 'state' => 'picked_up', 'cash_held_by' => $this->courier->id, 'cash_held_amount' => 50000, 'handover_pending' => true]);
        $this->block();

        $this->accept('mini app');
        $this->assertStays();
    }

    /** Nobody is left there to give the order to somebody else: such a seat refused every invite for good (audit S1). */
    public function test_a_store_that_is_gone_holds_nobody(): void
    {
        $this->assigned();
        $this->block();
        $this->store->forceFill(['is_active' => false, 'status' => 'suspended'])->save();
        $this->accept('mini app');
        $this->assertReleased();
    }

    public function test_a_store_without_the_courier_app_releases_a_blocked_seat_as_before(): void
    {
        $this->assigned();
        $this->courierApp(false);
        $this->block();
        $this->accept('bot');
        $this->assertReleased();
    }

    /**
     * K2, I-13: nor is it a way out of the store with its money, or without one's own, whatever the store's flag says.
     */
    #[DataProvider('ways')]
    public function test_a_blocked_courier_keeps_the_seat_until_the_cash_is_settled(string $way): void
    {
        $this->useCashBook();
        $this->block();
        foreach (['70000.00' => 'kuryer restoranga 70 000 so\'m qarz', '-15000.00' => 'restoran kuryerga 15 000 so\'m qarz'] as $balance => $words) {
            $this->balance($this->courier, $balance);
            foreach ([true, false] as $on) {
                $this->courierApp($on);
                $answer = $this->accept($way);
                $this->assertStays();
                if ($answer !== null) {
                    // The reason stays `invite_…`: only then does the Mini App sign the person in without the invite
                    $answer->assertStatus(409)->assertJsonPath('data', ['reason' => 'invite_account_in_another_store', 'cause' => 'courier_has_cash', 'balance' => $balance, 'held' => '0.00']);
                    $this->assertStringContainsString($words, $answer->json('message'));
                } else {
                    Http::assertSent(fn ($request) => str_contains((string) json_encode($request->data(), JSON_UNESCAPED_UNICODE), 'hisob-kitob yopilmagan (' . $words));
                }
            }
        }

        $this->balance($this->courier, '0.00');
        $this->accept($way);
        $this->assertReleased();
    }

    public function test_a_store_that_is_gone_holds_nobody_with_its_cash_and_the_account_stays(): void
    {
        $this->useCashBook();
        $this->balance($this->courier, '70000.00');
        $this->block();
        $this->store->forceFill(['is_active' => false, 'status' => 'suspended'])->save();
        $this->accept('mini app');
        $this->assertReleased();
        $this->assertDatabaseHas('courier_cash_accounts', ['store_id' => $this->store->id, 'courier_id' => $this->courier->id, 'balance' => '70000.00']);
    }

    /** An invite of their own store to another role is a change of the role as the owner makes it (CourierRoleChangeTest). */
    #[DataProvider('ways')]
    public function test_an_invite_of_their_own_store_changes_no_role_while_food_is_in_hand_and_ends_the_shift(string $way): void
    {
        $this->invite->update(['store_id' => $this->store->id, 'branch_id' => $this->branch->id, 'role' => UserRole::COOK]);
        $phone = $this->phone($this->courier);
        $this->startShift($phone)->assertOk();
        $delivery = $this->bring($phone, $this->assigned(), 'picked_up');

        $words = "Qo'lingizda yakunlanmagan yetkazish bor, shuning uchun bu taklif qabul qilinmadi.";
        $answer = $this->accept($way, 'invite_courier_has_deliveries');
        $answer !== null ? $this->assertStringContainsString($words, $answer->assertStatus(409)->json('message'))
            : Http::assertSent(fn ($request) => str_contains((string) json_encode($request->data(), JSON_UNESCAPED_UNICODE), $words));
        $this->assertStays();
        $this->assertNull($this->shiftOf($this->courier)->ended_at);

        $this->applied($phone, $delivery);
        $this->accept($way);
        $this->assertSame([UserRole::COOK, (int) $this->store->id], [$this->courier->refresh()->role, (int) $this->courier->store_id]);
        $shift = CourierShift::query()->where('courier_id', $this->courier->id)->sole();
        $this->assertSame([true, CourierShiftEndReason::FORCED], [$shift->ended_at !== null, $shift->end_reason]);
    }

    /** The same role, another branch: nothing of their work is asked. */
    public function test_an_invite_as_a_courier_again_leaves_the_shift(): void
    {
        $this->invite->update(['store_id' => $this->store->id, 'branch_id' => $this->branch->id]);
        $phone = $this->phone($this->courier);
        $this->startShift($phone)->assertOk();
        $this->bring($phone, $this->assigned(), 'picked_up');
        $this->accept('bot');
        $this->assertNull($this->invite->refresh()->store_id, 'accepted');
        $this->assertSame(UserRole::COURIER, $this->courier->refresh()->role);
        $this->assertNull($this->shiftOf($this->courier)->ended_at);
    }

    private function applied(array $phone, Delivery $delivery): void
    {
        $this->travel(2)->seconds();
        $this->assertSame('applied', $this->act($phone, 'delivered', $delivery)['status']);
    }
}
