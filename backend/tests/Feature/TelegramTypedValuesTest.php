<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\UserRole;
use App\Jobs\SendOrderReport;
use App\Jobs\SendTelegramRequest;
use App\Models\NotificationLog;
use App\Models\Order;
use App\Models\OrderItem;
use App\Services\Notifications\DeliveryPlace;
use App\Services\Notifications\OrderAlertService;
use App\Services\Notifications\TelegramNotificationService;
use App\Services\Telegram\TelegramBotApi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * L road 1, finding 1: a name, a comment or an address with `_`, `*`, `[` or a backslash made Telegram refuse the whole
 * message (400 "can't parse entities"), and the store never saw the order.
 */
class TelegramTypedValuesTest extends TestCase
{
    use RefreshDatabase;
    use OrderChatFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpChats();
    }

    private function typedOrder(OrderStatus $status, array $attributes = []): Order
    {
        $this->customer->update(['name' => 'ali_07']);
        $this->courier->update(['name' => 'Bek_*']);
        $this->branch->update(['name' => 'Chil_onzor', 'address' => "5-mavze [yonida"]);
        $order = $this->makeOrder($status, $attributes + [
            'notes' => "2-podyezd *domofon\\", 'delivery_zone_name' => 'Zona_1',
            'shipping_address' => ['address' => "Bunyodkor_14 [`kv"],
        ]);
        OrderItem::create(['order_id' => $order->id, 'product_variant_id' => null, 'product_name' => 'Set *2+1', 'quantity' => 1, 'unit_price' => 50000, 'total_price' => 50000, 'modifiers' => [['name' => 'sous_', 'quantity' => 2]]]);

        return $order->fresh();
    }

    public function test_the_new_orders_card_arrives_with_what_the_customer_typed(): void
    {
        app(TelegramNotificationService::class)->sendOrderCreated($this->typedOrder(OrderStatus::NEW));

        $card = $this->lastIn(self::MANAGER_CHAT);
        $this->assertFalse($card['plain']);
        foreach (['ali_07', "2-podyezd *domofon\\", 'Bunyodkor_14 [`kv', '1x Set *2+1 (sous_ x2)'] as $typed) {
            $this->assertStringContainsString($typed, $card['text']);
        }
        $this->assertContains('✅ Qabul qilish', $card['buttons']);
    }

    public function test_the_couriers_and_the_customers_messages_arrive_too(): void
    {
        $order = $this->typedOrder(OrderStatus::PREPARING);
        $alerts = app(OrderAlertService::class);
        $alerts->statusChanged($order, 'ready');
        $this->assertStringContainsString('Zona_1', $this->lastIn(self::COURIER_CHAT)['text']);

        $order->update(['courier_id' => $this->courier->id]);
        $order = $order->fresh();
        $alerts->statusChanged($order, 'ready');
        $alerts->courierAssigned($order, $this->courier);
        $this->assertStringContainsString('Bunyodkor_14 [`kv', $this->lastIn(self::COURIER_CHAT)['text']);

        $order->update(['status' => OrderStatus::ON_THE_WAY]);
        app(TelegramNotificationService::class)->sendOrderStatusChanged($order->fresh());
        $this->assertStringContainsString("2-podyezd *domofon\\", $this->lastIn(self::COURIER_CHAT)['text']);
        $this->assertStringContainsString('Bek_*', $this->lastIn(self::CUSTOMER_CHAT)['text']);

        $pickup = $this->typedOrder(OrderStatus::ACCEPTED, ['order_type' => 'pickup']);
        app(TelegramNotificationService::class)->sendOrderStatusChanged($pickup);
        $this->assertStringContainsString("Kafe: Chil_onzor\n📍 Manzil: 5-mavze [yonida", $this->lastIn(self::CUSTOMER_CHAT)['text']);

        $refused = collect(Http::recorded(fn ($request, $response) => $response->status() === 400));
        $this->assertCount(0, $refused, 'every one is taken the first time');
    }

    public function test_the_bots_replies_and_the_invite_arrive_too(): void
    {
        $this->store->update(['name' => 'Burger_*House']);
        $this->manager->update(['branch_id' => null, 'name' => 'Aziz_']);
        $service = app(TelegramNotificationService::class);
        $this->manager->setRelation('branch', $this->branch->fill(['name' => 'A & <B>']));
        $service->sendEmployeeInvite($this->manager->forceFill(['telegram_invite_token' => 'emp_a_b']), $this->owner->forceFill(['telegram_id' => '5003']));
        $this->assertStringContainsString("Filial: A & <B>\n", $this->lastIn('5003')['text']);

        $start = fn (string $text, int $chat) => $this->postJson('/api/v1/telegram/webhook', ['update_id' => random_int(1, 1000000), 'message' => [
            'message_id' => 1, 'from' => ['id' => 5001], 'chat' => ['id' => $chat, 'type' => $chat < 0 ? 'group' : 'private'], 'text' => $text,
        ]], ['X-Telegram-Bot-Api-Secret-Token' => 'alert-secret'])->assertOk();
        config(['services.telegram.webapp_url' => 'https://app.rizqim.example/']);
        $start('/start', 5001);
        $this->assertStringContainsString('Assalomu alaykum, Aziz_!', $this->lastIn(self::MANAGER_CHAT)['text']);
        $start('/start store_' . $this->store->uuid, -100500);
        $this->assertStringContainsString('Burger_*House restorani', $this->lastIn('-100500')['text']);

        $invited = $this->makeStaff(UserRole::COURIER, $this->branch, null, ['telegram_id' => null, 'telegram_invite_token' => 'emp_new1']);
        $this->postJson('/api/v1/telegram/webhook', ['update_id' => 77, 'message' => [
            'message_id' => 1, 'from' => ['id' => 5077], 'chat' => ['id' => 5077, 'type' => 'private'], 'text' => '/start invite_emp_new1',
        ]], ['X-Telegram-Bot-Api-Secret-Token' => 'alert-secret'])->assertJsonPath('status', 'employee_linked');
        $this->assertSame('5077', $invited->fresh()->telegram_id);
        $this->assertStringContainsString("Restoran: Burger_*House", $this->lastIn('5077')['text']);
    }

    /** A message queued before this server, or a mark nobody foresaw: once more, plain, with its buttons. */
    public function test_a_message_refused_for_its_marks_goes_once_more_as_plain_text_with_its_buttons(): void
    {
        $markup = json_encode(['inline_keyboard' => [[['text' => '✅ Qabul qilish', 'callback_data' => 'tok']]]]);
        $job = new SendTelegramRequest('sendMessage', ['chat_id' => '5001', 'text' => "🆕 *Yangi buyurtma*\n👤 ali_07", 'parse_mode' => 'Markdown', 'reply_markup' => $markup], [
            'user_id' => $this->manager->id, 'order_id' => null, 'type' => 'telegram_manager_new_order',
        ]);
        $job->handle(app(TelegramBotApi::class));

        Http::assertSentCount(2);
        $this->assertSame([['text' => "🆕 Yangi buyurtma\n👤 ali_07", 'buttons' => ['✅ Qabul qilish'], 'actions' => ['tok'], 'plain' => true]], $this->chat('5001'));
        $this->assertSame(['sent'], NotificationLog::where('user_id', $this->manager->id)->pluck('status')->all());
    }

    public function test_another_refusal_is_not_sent_twice(): void
    {
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::fake(['*' => Http::response(['ok' => false, 'error_code' => 400, 'description' => 'Bad Request: chat not found'], 400)]);
        (new SendTelegramRequest('sendMessage', ['chat_id' => '1', 'text' => '*x*', 'parse_mode' => 'Markdown']))->handle(app(TelegramBotApi::class));
        Http::assertSentCount(1);
    }

    public function test_a_report_whose_caption_is_refused_arrives_whole_with_a_plain_one(): void
    {
        $this->store->update(['name' => 'Burger_*House']);
        $this->makeOrder(OrderStatus::DELIVERED, ['short_code' => 'REP1']);
        $bodies = [];
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::fake(function (Request $request) use (&$bodies) {
            $bodies[] = $request->body();

            return count($bodies) === 1
                ? Http::response(['ok' => false, 'error_code' => 400, 'description' => "Bad Request: can't parse entities: Can't find end of the entity"], 400)
                : Http::response(['ok' => true, 'result' => true]);
        });
        dispatch_sync(new SendOrderReport($this->store->id, null, 'today', null, null, '5001', now()->toImmutable()));

        $this->assertCount(2, $bodies);
        $this->assertStringContainsString('parse_mode', $bodies[0]);
        $this->assertStringNotContainsString('parse_mode', $bodies[1]);
        $this->assertStringContainsString('📊 Burger_*House - Hisoboti', $bodies[1]);
        $this->assertStringContainsString('#REP1', $bodies[1], 'the file is there again, not read out');
    }

    /** A wrong address under a button is refused by Telegram as a wrong mark is ("Wrong HTTP URL"). */
    public function test_a_typed_link_opens_from_the_button_only_when_it_is_one(): void
    {
        $of = fn (string $address) => (array) DeliveryPlace::of($address, null);
        $this->assertSame(['text' => 'uy 5', 'url' => 'https://maps.app.goo.gl/a_b?x=1'], $of('📍 Lokatsiya: https://maps.app.goo.gl/a_b?x=1 uy 5'));
        foreach (['https://', "https://uy'5", 'http://*', 'https://localhost/x', 'https://a..uz'] as $typed) {
            $place = $of("Uy {$typed}");
            $this->assertSame("Uy {$typed}", $place['text']);
            $this->assertStringStartsWith('https://yandex.com/maps/?text=Uy+', $place['url']);
        }
        $this->assertLessThan(1500, strlen($of(str_repeat('Ўзбекистон ', 100))['url'] ?? ''));
    }
}
