<?php

namespace Tests\Feature\Courier;

use App\Domain\Courier\Models\Delivery;
use App\Domain\Courier\Notify\StaffNotices;
use App\Enums\Permission;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\TelegramAction;
use App\Models\User;
use App\Services\Auth\PermissionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Phase 7, K1-S2: the two buttons under "could not be delivered" in Telegram decide as POST
 * /dispatch/deliveries/{uuid}/resolve-failure does, and only for whoever may.
 */
class DispatchTelegramButtonsTest extends TestCase
{
    use CourierAppFixtures;
    use DispatchMessageFixtures;
    use DispatchRequests;
    use RefreshDatabase;

    private Delivery $delivery;

    /** @var array{device: \App\Models\Device, token: string, user: User} */
    private array $phone;

    protected function setUp(): void
    {
        parent::setUp();
        $this->freezeSecond();
        $this->setUpCourierApp();
        $this->setUpMessages();
        $this->phone = $this->phone($this->courier);
        $this->startShift($this->phone)->assertOk();
        $this->delivery = $this->bring($this->phone, $this->assigned(), 'failed');
        $this->forgetMessages();
    }

    private function press(string $action, User $who): string
    {
        $token = (string) TelegramAction::query()->where('order_id', $this->delivery->order_id)->where('action', $action)->orderByDesc('id')->value('token');
        $this->app['auth']->forgetGuards();

        return (string) $this->postJson('/api/v1/telegram/webhook', ['update_id' => random_int(1, 1000000), 'callback_query' => [
            'id' => 'cb-' . Str::random(8),
            'from' => ['id' => (int) $who->telegram_id, 'first_name' => 'Tester'],
            'message' => ['message_id' => 42, 'chat' => ['id' => (int) $who->telegram_id]],
            'data' => $token,
        ]], ['X-Telegram-Bot-Api-Secret-Token' => 'hook'])->assertOk()->json('status');
    }

    public function test_the_manager_sends_the_courier_again_and_the_buttons_are_spent(): void
    {
        $this->assertSame('success', $this->press(StaffNotices::RETRY, $this->manager));

        $this->assertSame('picked_up', $this->delivery->refresh()->state->value);
        $this->assertSame((int) $this->manager->id, (int) AuditLog::query()->where('action', 'delivery.failure_resolved')->sole()->user_id);
        $this->assertSame([], json_decode($this->telegram('editMessageReplyMarkup', $this->manager->telegram_id)[0]['reply_markup'], true)['inline_keyboard']);

        // The other button of the same notice, and the same one again
        $this->press(StaffNotices::CANCEL, $this->manager);
        $this->press(StaffNotices::RETRY, $this->manager);
        $this->assertSame(['picked_up', 'on_the_way'], [$this->delivery->refresh()->state->value, $this->delivery->order->refresh()->status->value]);
    }

    public function test_the_manager_cancels_the_order(): void
    {
        $this->assertSame('success', $this->press(StaffNotices::CANCEL, $this->manager));

        $this->assertSame(['canceled', true], [$this->delivery->refresh()->state->value, $this->delivery->return_pending]);
        $this->assertSame('delivery_failed_absent', $this->delivery->order->refresh()->cancel_reason->value);
    }

    public function test_nobody_else_decides(): void
    {
        $permissions = app(PermissionService::class);
        $permissions->setOverride($this->store, UserRole::MANAGER, Permission::ORDERS_CANCEL, false);
        $blocked = $this->makeStaff(UserRole::MANAGER, $this->branch);
        $blocked->forceFill(['blocked_at' => now()])->save();

        foreach ([$this->courier, $this->makeStaff(UserRole::MANAGER, $this->otherBranch), $this->makeStaff(UserRole::OWNER, null, $this->makeStore('Boshqa')), $blocked] as $who) {
            $this->assertSame('forbidden', $this->press(StaffNotices::RETRY, $who));
        }
        $this->assertSame('forbidden', $this->press(StaffNotices::CANCEL, $this->manager));
        $this->assertSame('failed', $this->delivery->refresh()->state->value);
        $this->assertSame(2, TelegramAction::query()->where('order_id', $this->delivery->order_id)->whereIn('action', [StaffNotices::RETRY, StaffNotices::CANCEL])->whereNull('used_at')->count());
    }

    /** Nobody is sent again with food that is off the courier's hands; the order itself can go out again. */
    public function test_once_the_food_is_back_the_button_says_that_the_order_can_go_again(): void
    {
        $this->dispatch($this->manager, 'POST', "deliveries/{$this->delivery->uuid}/returned", ['result' => 'received'])->assertOk();
        $this->forgetMessages();

        $this->assertSame('invalid_transition', $this->press(StaffNotices::RETRY, $this->manager));
        $this->assertSame("Ovqat endi kuryerda emas. Hamkor paneli yoki Mini App'da buyurtmani yana jo'nating yoki bekor qiling.", $this->telegram('answerCallbackQuery')[0]['text']);
        $this->assertSame('failed', $this->delivery->refresh()->state->value);
    }

    public function test_a_press_that_comes_too_late_says_why_and_with_the_flag_off_does_nothing(): void
    {
        $this->courierApp(false);
        $this->assertSame('invalid_transition', $this->press(StaffNotices::RETRY, $this->manager));
        $this->assertSame('failed', $this->delivery->refresh()->state->value);
        $this->courierApp(true);

        $this->act($this->phone, 'delivered', $this->delivery);
        $this->forgetMessages();
        $this->assertSame('invalid_transition', $this->press(StaffNotices::CANCEL, $this->manager));
        $this->assertStringContainsString('holatida emas', $this->telegram('answerCallbackQuery')[0]['text']);
        $this->assertSame('delivered', $this->delivery->order->refresh()->status->value);
    }
}
