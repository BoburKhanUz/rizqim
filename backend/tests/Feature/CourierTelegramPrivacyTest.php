<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Jobs\SendTelegramRequest;
use App\Models\Order;
use App\Models\TelegramAction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Wave X round 2 (R4): what the bot tells couriers about a delivery. A ready order nobody is assigned to is announced
 * to every courier of the branch, who cannot read it in the API (GET /orders lists only their own): the message names
 * the area (the delivery zone, the distance from the branch), never the address, the map point, the customer's name or
 * phone. The assigned courier still gets the full address. Once a courier finishes a delivery from the bot's button,
 * the message it sat under no longer shows the customer, the address or the comment.
 */
class CourierTelegramPrivacyTest extends TestCase
{
    use RefreshDatabase;
    use OrderLifecycleFixtures;

    private const SHIPPING = ['address' => 'Bunyodkor 14, 45-xonadon', 'latitude' => 41.329517, 'longitude' => 69.249733, 'apartment' => '45'];

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.telegram.bot_token' => '123456:courier-privacy-token',
            'services.telegram.webhook_secret' => 'courier-privacy-secret',
        ]);
        Queue::fake([SendTelegramRequest::class]);

        $this->setUpLifecycleStore();
        $this->manager->update(['telegram_id' => '6001']);
        $this->courier->update(['telegram_id' => '6002']);
        $this->owner->update(['telegram_id' => '6003']);
        $this->customer->update(['telegram_id' => '6009']);
    }

    private function delivery(OrderStatus $status, array $attributes = []): Order
    {
        return $this->makeOrder($status, array_merge([
            'shipping_address' => self::SHIPPING,
            'notes' => 'Domofon 45, it bor',
            'delivery_zone_name' => 'Chilonzor zonasi',
        ], $attributes));
    }

    /**
     * @return Collection<int, string> every Telegram call queued for the user's chat so far, as JSON (text and buttons)
     */
    private function sentTo(User $user, string $method = 'sendMessage'): Collection
    {
        return Queue::pushed(SendTelegramRequest::class, fn (SendTelegramRequest $job) => $job->method === $method
            && (string) ($job->params['chat_id'] ?? '') === (string) $user->telegram_id)
            ->map(fn (SendTelegramRequest $job) => (string) json_encode($job->params, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES))
            ->values();
    }

    private function assertNoDeliveryPoint(string $payload): void
    {
        foreach (['Bunyodkor', '45-xonadon', '41.329517', '69.249733', 'yandex', 'Domofon', $this->customer->name, $this->customer->phone] as $leak) {
            $this->assertStringNotContainsString((string) $leak, $payload, "A courier's message carries `{$leak}`.");
        }
    }

    public function test_the_branch_broadcast_of_an_unassigned_order_names_the_area_only(): void
    {
        $order = $this->delivery(OrderStatus::PREPARING);

        $this->actingAs($this->manager, 'sanctum')->postJson("/api/v1/orders/{$order->uuid}/status", ['status' => 'ready'])->assertOk();

        $messages = $this->sentTo($this->courier);
        $this->assertCount(1, $messages);
        $this->assertStringContainsString("#{$order->short_code}", $messages[0]);
        $this->assertStringContainsString('Kuryer biriktirilmagan', $messages[0]);
        $this->assertStringContainsString('Chilonzor zonasi', $messages[0]);
        // About 2.2 km from the branch: a distance, never a direction or a point
        $this->assertMatchesRegularExpression('/filialdan taxminan \d+(,\d)? km/u', $messages[0]);
        $this->assertNoDeliveryPoint($messages[0]);
    }

    public function test_an_unassigned_order_without_a_zone_or_a_point_names_no_area(): void
    {
        $order = $this->delivery(OrderStatus::PREPARING, ['delivery_zone_name' => null, 'shipping_address' => ['address' => 'Bunyodkor 14, 45-xonadon']]);

        $this->actingAs($this->manager, 'sanctum')->postJson("/api/v1/orders/{$order->uuid}/status", ['status' => 'ready'])->assertOk();

        $messages = $this->sentTo($this->courier);
        $this->assertCount(1, $messages);
        $this->assertStringContainsString('Kuryer biriktirilmagan', $messages[0]);
        $this->assertNoDeliveryPoint($messages[0]);
    }

    public function test_the_assigned_courier_still_gets_the_full_address(): void
    {
        $order = $this->delivery(OrderStatus::PREPARING, ['courier_id' => $this->courier->id]);

        $this->actingAs($this->manager, 'sanctum')->postJson("/api/v1/orders/{$order->uuid}/status", ['status' => 'ready'])->assertOk();

        $messages = $this->sentTo($this->courier);
        $this->assertCount(1, $messages);
        $this->assertStringContainsString('Bunyodkor 14, 45-xonadon', $messages[0]);
        $this->assertStringContainsString('yandex', $messages[0]);
    }

    public function test_the_assignment_message_still_carries_the_address(): void
    {
        $order = $this->delivery(OrderStatus::READY);

        $this->actingAs($this->manager, 'sanctum')->postJson("/api/v1/orders/{$order->uuid}/assign-courier", ['courier_id' => $this->courier->id])->assertOk();

        $this->assertStringContainsString('Bunyodkor 14, 45-xonadon', $this->sentTo($this->courier)->implode("\n"));
    }

    public function test_finishing_from_the_bot_button_leaves_no_customer_details_in_the_message(): void
    {
        $order = $this->delivery(OrderStatus::ON_THE_WAY, ['courier_id' => $this->courier->id]);
        $token = Str::random(32);
        TelegramAction::create(['order_id' => $order->id, 'action' => 'complete', 'token' => $token, 'expires_at' => now()->addHour()]);

        $this->postJson('/api/v1/telegram/webhook', ['update_id' => random_int(1, 1000000), 'callback_query' => [
            'id' => 'cb-complete',
            'from' => ['id' => 6002, 'first_name' => 'Kuryer'],
            'message' => ['message_id' => 77, 'chat' => ['id' => 6002]],
            'data' => $token,
        ]], ['X-Telegram-Bot-Api-Secret-Token' => 'courier-privacy-secret'])->assertOk();

        $this->assertSame(OrderStatus::DELIVERED, $order->fresh()->status);
        $edits = $this->sentTo($this->courier, 'editMessageText');
        $this->assertCount(1, $edits);
        $this->assertStringContainsString('"message_id":"77"', $edits[0]);
        $this->assertStringContainsString("#{$order->short_code}", $edits[0]);
        $this->assertStringContainsString('Yetkazildi', $edits[0]);
        $this->assertNoDeliveryPoint($edits[0]);
        // No button is left under a finished delivery
        $this->assertStringNotContainsString('callback_data', $edits[0]);
    }

    /**
     * Round 2 review: the courier is also in the store's staff group and presses the button under the group's card.
     * That message is the staff's, not the courier's own: it keeps the staff card.
     */
    public function test_a_courier_finishing_from_the_store_group_does_not_wipe_the_groups_card(): void
    {
        $order = $this->delivery(OrderStatus::ON_THE_WAY, ['courier_id' => $this->courier->id]);
        $token = Str::random(32);
        TelegramAction::create(['order_id' => $order->id, 'action' => 'complete', 'token' => $token, 'expires_at' => now()->addHour()]);

        $this->postJson('/api/v1/telegram/webhook', ['update_id' => random_int(1, 1000000), 'callback_query' => [
            'id' => 'cb-complete',
            'from' => ['id' => 6002, 'first_name' => 'Kuryer'],
            'message' => ['message_id' => 79, 'chat' => ['id' => -1005001, 'type' => 'supergroup']],
            'data' => $token,
        ]], ['X-Telegram-Bot-Api-Secret-Token' => 'courier-privacy-secret'])->assertOk();

        $this->assertSame(OrderStatus::DELIVERED, $order->fresh()->status);
        $edits = Queue::pushed(SendTelegramRequest::class, fn (SendTelegramRequest $job) => $job->method === 'editMessageText'
            && (string) ($job->params['chat_id'] ?? '') === '-1005001')
            ->map(fn (SendTelegramRequest $job) => (string) json_encode($job->params, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES))->values();
        $this->assertCount(1, $edits);
        $this->assertStringContainsString($this->customer->name, $edits[0]);
        $this->assertStringNotContainsString("ko'rsatilmaydi", $edits[0]);
    }

    public function test_a_manager_finishing_from_the_button_keeps_the_staff_card(): void
    {
        $order = $this->delivery(OrderStatus::ON_THE_WAY);
        $token = Str::random(32);
        TelegramAction::create(['order_id' => $order->id, 'action' => 'complete', 'token' => $token, 'expires_at' => now()->addHour()]);

        $this->postJson('/api/v1/telegram/webhook', ['update_id' => random_int(1, 1000000), 'callback_query' => [
            'id' => 'cb-complete',
            'from' => ['id' => 6001, 'first_name' => 'Menejer'],
            'message' => ['message_id' => 78, 'chat' => ['id' => 6001]],
            'data' => $token,
        ]], ['X-Telegram-Bot-Api-Secret-Token' => 'courier-privacy-secret'])->assertOk();

        $edits = $this->sentTo($this->manager, 'editMessageText');
        $this->assertCount(1, $edits);
        $this->assertStringContainsString($this->customer->name, $edits[0]);
    }
}
