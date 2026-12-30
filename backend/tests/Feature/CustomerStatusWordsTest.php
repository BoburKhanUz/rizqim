<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Services\Push\OrderPushMessages;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * L road 1, finding 2: "holati o'zgardi: READY" and "tayyor, olib ketishingiz mumkin" to somebody who had just taken the
 * food. Every step is told in words, the same ones in Telegram, the app push and the feed.
 */
class CustomerStatusWordsTest extends TestCase
{
    use RefreshDatabase;
    use OrderChatFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpChats();
    }

    private function feed(): array
    {
        return $this->actingAs($this->customer->fresh(), 'sanctum')->getJson('/api/v1/notifications')->assertOk()->json('data.items.0') ?? [];
    }

    private function push(Order $order): string
    {
        $push = app(OrderPushMessages::class)->forCustomer($order->fresh());

        return "{$push->title}: {$push->body}";
    }

    public function test_a_pickup_is_called_when_ready_and_thanked_when_taken(): void
    {
        $order = $this->makeOrder(OrderStatus::PREPARING, ['order_type' => 'pickup']);
        $this->setStatus($order, $this->manager, 'ready')->assertOk();
        $text = $this->lastIn(self::CUSTOMER_CHAT)['text'];
        $this->assertStringContainsString("Buyurtmangiz tayyor, olib ketishingiz mumkin!\n🔢 Raqami: #{$order->short_code}", $text);
        $this->assertStringContainsString("🏢 Kafe: Main Branch", $text);
        $this->assertStringContainsString('olib ketishingiz mumkin', $this->push($order));
        $this->assertSame('telegram_customer_ready', $this->feed()['type']);
        $this->assertStringContainsString('tayyor, olib ketishingiz mumkin', $this->feed()['message']);

        $this->setStatus($order, $this->manager, 'delivered')->assertOk();
        $text = $this->lastIn(self::CUSTOMER_CHAT)['text'];
        $this->assertStringContainsString('Buyurtmangiz topshirildi!', $text);
        foreach ([$text, $this->push($order), $this->feed()['message'] . $this->feed()['title']] as $said) {
            $this->assertMatchesRegularExpression('/topshirildi/iu', $said);
            $this->assertDoesNotMatchRegularExpression('/olib ket|tayyor|yetkaz/iu', $said);
        }
    }

    public function test_a_delivery_is_ready_for_its_courier_and_then_has_one(): void
    {
        $order = $this->makeOrder(OrderStatus::PREPARING);
        $this->setStatus($order, $this->manager, 'ready')->assertOk();
        $this->assertSame("📦 Buyurtmangiz tayyor!\n🔢 Raqami: #{$order->short_code}\n🚴 Uni kuryer olib chiqadi.", $this->lastIn(self::CUSTOMER_CHAT)['text']);
        $this->assertStringContainsString('kuryer olib chiqadi', $this->feed()['message']);

        $this->actingAs($this->manager, 'sanctum')->postJson("/api/v1/orders/{$order->uuid}/assign-courier", ['courier_id' => $this->courier->id])->assertOk();
        $this->assertStringStartsWith('🚴 Kuryer biriktirildi!', $this->lastIn(self::CUSTOMER_CHAT)['text']);
        $this->assertSame('Kuryer biriktirildi 🚚', $this->feed()['title']);

        // The courier's own feed speaks to the courier
        $items = $this->actingAs($this->courier->fresh(), 'sanctum')->getJson('/api/v1/notifications')->assertOk()->json('data.items');
        $this->assertSame(["Buyurtma #{$order->short_code} sizga biriktirildi.", "Buyurtma #{$order->short_code} tayyor, uni yetkazish kerak."], array_column($items, 'message'));
    }

    /** @return iterable<string, array{OrderStatus, string}> */
    public static function steps(): iterable
    {
        foreach (OrderStatus::cases() as $status) {
            foreach (['delivery', 'pickup'] as $type) {
                yield "{$status->value} {$type}" => [$status, $type];
            }
        }
    }

    #[DataProvider('steps')]
    public function test_no_message_shows_a_raw_status(OrderStatus $status, string $type): void
    {
        $order = $this->makeOrder($status, ['order_type' => $type]);
        app(\App\Services\Notifications\TelegramNotificationService::class)->sendOrderStatusChanged($order->fresh());
        $said = $this->lastIn(self::CUSTOMER_CHAT)['text'] . "\n" . $this->push($order);
        $this->assertDoesNotMatchRegularExpression('/\b(READY|DELIVERED|COURIER|CANCELED|ON_THE_WAY|DELIVERY|REFUNDED|ACCEPTED)\b/', $said);
        $this->assertStringContainsString($order->short_code, $said);
    }
}
