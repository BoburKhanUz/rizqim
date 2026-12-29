<?php

namespace Tests\Feature;

use App\Enums\CancelReason;
use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\TelegramAction;
use App\Services\Notifications\TelegramNotificationService;
use App\Services\Order\OrderStatusService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** L road 1: the buttons of the staff's card in Telegram. */
class OrderCardButtonsTest extends TestCase
{
    use RefreshDatabase;
    use OrderChatFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpChats();
    }

    /** @return array{text: string, buttons: list<string>, actions: list<string>, plain: bool} the card as sent now */
    private function card(Order $order): array
    {
        app(TelegramNotificationService::class)->sendOrderCreated($order->fresh());

        return $this->lastIn(self::MANAGER_CHAT);
    }

    /** Finding 3: "Olib ketishga tayyor" finished the order, and the customer was told to come for it after that. */
    public function test_a_pickup_goes_ready_and_then_to_the_customer_by_two_buttons(): void
    {
        $order = $this->makeOrder(OrderStatus::PREPARING, ['order_type' => 'pickup']);
        $card = $this->card($order);
        $this->assertSame(['✅ Olib ketishga tayyor', '❌ Bekor qilish'], $card['buttons']);

        $this->assertSame('success', $this->pressToken($card['actions'][0])['status']);
        $this->assertSame(OrderStatus::READY, $order->fresh()->status);
        $this->assertStringContainsString('olib ketishingiz mumkin', $this->lastIn(self::CUSTOMER_CHAT)['text']);
        $card = $this->lastIn(self::MANAGER_CHAT, 'editMessageText');
        $this->assertStringStartsWith("📦 Buyurtma tayyor #{$order->short_code}", $card['text']);
        $this->assertSame(['✅ Mijozga topshirildi', '❌ Bekor qilish'], $card['buttons']);

        $this->assertSame('success', $this->pressToken($card['actions'][0])['status']);
        $this->assertSame(OrderStatus::DELIVERED, $order->fresh()->status);
        $this->assertStringContainsString('Buyurtmangiz topshirildi!', $this->lastIn(self::CUSTOMER_CHAT)['text']);
        $card = $this->lastIn(self::MANAGER_CHAT, 'editMessageText');
        $this->assertStringStartsWith("🎉 Mijozga topshirildi #{$order->short_code}", $card['text']);
        $this->assertSame([], $card['buttons']);
    }

    public function test_the_card_of_a_ready_delivery_hands_it_to_a_courier(): void
    {
        $order = $this->makeOrder(OrderStatus::READY);
        $card = $this->card($order);
        $this->assertSame(['🚚 Yetkazishga berish', '❌ Bekor qilish', '🗺️ Yandex Navigatorda ochish'], $card['buttons']);

        $this->assertSame('success', $this->pressToken($card['actions'][0])['status']);
        $this->assertSame(OrderStatus::COURIER_ASSIGNED, $order->fresh()->status);
    }

    /** The old card's button said "Olib ketishga tayyor" and carried `complete`: it does what it says. */
    public function test_a_card_sent_before_does_what_its_button_says(): void
    {
        $order = $this->makeOrder(OrderStatus::PREPARING, ['order_type' => 'pickup']);
        $this->assertSame('success', $this->pressToken($this->token($order, 'complete'))['status']);
        $this->assertSame(OrderStatus::READY, $order->fresh()->status);
        $this->assertSame('✅ Mijozga topshirildi', $this->lastIn(self::MANAGER_CHAT, 'editMessageText')['buttons'][0]);

        // Another old copy of it, pressed later: it never finishes the order
        $this->assertSame('no_change', $this->pressToken($this->token($order, 'complete'))['status']);
        $this->assertSame(OrderStatus::READY, $order->fresh()->status);

        // A delivery's `complete` ("Yetkazildi") is what it was
        $delivery = $this->makeOrder(OrderStatus::ON_THE_WAY);
        $this->assertSame('success', $this->pressToken($this->token($delivery, 'complete'))['status']);
        $this->assertSame(OrderStatus::DELIVERED, $delivery->fresh()->status);
    }

    public function test_food_called_back_to_the_kitchen_is_not_handed_over_from_an_old_card(): void
    {
        $order = $this->makeOrder(OrderStatus::PREPARING, ['order_type' => 'pickup']);
        $this->assertSame('invalid_transition', $this->pressToken($this->token($order, 'handover'))['status']);
        $this->assertSame(OrderStatus::PREPARING, $order->fresh()->status);
    }

    /** Finding 10: accepted at the till; the card in the chat still read "Yangi buyurtma" with dead buttons. */
    public function test_a_card_answered_elsewhere_is_drawn_again_with_todays_buttons(): void
    {
        $order = $this->makeOrder(OrderStatus::NEW);
        [$accept, $cancel] = $this->card($order)['actions'];
        app(OrderStatusService::class)->transition($order, OrderStatus::ACCEPTED, $this->owner);

        $this->assertSame('no_change', $this->pressToken($accept)['status']);
        $card = $this->lastIn(self::MANAGER_CHAT, 'editMessageText');
        $this->assertStringStartsWith("✅ Buyurtma qabul qilindi #{$order->short_code}", $card['text']);
        $this->assertSame(['🍳 Tayyorlashni boshlash', '❌ Bekor qilish'], array_slice($card['buttons'], 0, 2));

        // Pressed again (the redraw was slow): the spent button draws it too, and "Rad etish" of the old card
        $this->assertSame('Already used', $this->pressToken($accept)['message']);
        $this->assertSame('cannot_cancel', $this->pressToken($cancel)['status']);
        $this->assertCount(3, $this->chat(self::MANAGER_CHAT, 'editMessageText'));
        $this->assertSame(OrderStatus::ACCEPTED, $order->fresh()->status);

        // The new button works
        $this->assertSame('success', $this->pressToken($card['actions'][0])['status']);
        $this->assertSame(OrderStatus::PREPARING, $order->fresh()->status);

        // Finished meanwhile: no button is left
        app(OrderStatusService::class)->transition($order->fresh(), OrderStatus::CANCELED, $this->owner, ['cancel_reason' => CancelReason::OUT_OF_STOCK]);
        $this->assertSame('no_change', $this->pressToken($cancel)['status']);
        $this->assertStringStartsWith('❌ Bekor qilindi', $this->lastIn(self::MANAGER_CHAT, 'editMessageText')['text']);
        $this->assertSame(['🗺️ Yandex Navigatorda ochish'], $this->lastIn(self::MANAGER_CHAT, 'editMessageText')['buttons']);
    }

    public function test_a_day_old_card_is_drawn_again_and_its_new_button_works(): void
    {
        $order = $this->makeOrder(OrderStatus::NEW);
        $accept = $this->card($order)['actions'][0];
        $this->travel(25)->hours();

        $this->assertSame('Expired token', $this->pressToken($accept)['message']);
        $this->assertSame(OrderStatus::NEW, $order->fresh()->status);
        $this->assertSame('success', $this->pressToken($this->lastIn(self::MANAGER_CHAT, 'editMessageText')['actions'][0])['status']);
        $this->assertSame(OrderStatus::ACCEPTED, $order->fresh()->status);
    }

    public function test_nobody_who_may_not_see_the_order_is_drawn_its_card(): void
    {
        $order = $this->makeOrder(OrderStatus::ACCEPTED, ['notes' => 'Eshik kodi 4411']);
        $token = $this->token($order, 'accept');
        TelegramAction::where('token', $token)->update(['used_at' => now()]);

        // A stranger, the customer, a courier it is not assigned to, a manager of another branch
        $this->manager->update(['branch_id' => $this->otherBranch->id]);
        foreach (['999', self::CUSTOMER_CHAT, self::COURIER_CHAT, self::MANAGER_CHAT] as $chat) {
            $this->assertSame('Already used', $this->pressToken($token, $chat)['message']);
            $this->assertSame([], $this->chat($chat, 'editMessageText'), $chat);
        }
    }

    /** A finished delivery keeps no customer in the courier's own chat, drawn again or not (wave X, R4). */
    public function test_a_couriers_old_card_of_a_finished_order_is_drawn_without_the_customer(): void
    {
        $order = $this->makeOrder(OrderStatus::ON_THE_WAY, ['courier_id' => $this->courier->id]);
        $token = $this->token($order, 'complete');
        app(OrderStatusService::class)->transition($order, OrderStatus::DELIVERED, $this->owner);

        $this->assertSame('no_change', $this->pressToken($token, self::COURIER_CHAT)['status']);
        $card = $this->lastIn(self::COURIER_CHAT, 'editMessageText');
        $this->assertStringContainsString("Mijoz ma'lumotlari yetkazish tugagach ko'rsatilmaydi.", $card['text']);
        $this->assertStringNotContainsString($this->customer->name, $card['text']);
    }

    public function test_the_card_names_the_branch_only_where_there_are_several(): void
    {
        $order = $this->makeOrder(OrderStatus::NEW);
        $this->assertStringContainsString("🏢 Filial: {$this->branch->name}\n", $this->card($order)['text']);

        $this->otherBranch->delete();
        $this->assertStringNotContainsString('Filial', $this->card($order)['text']);
    }
}
