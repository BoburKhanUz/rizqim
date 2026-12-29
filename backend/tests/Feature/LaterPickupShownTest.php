<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Services\Admin\Orders\AdminOrderQuery;
use App\Services\Admin\Orders\OrderSla;
use App\Services\Admin\Orders\OrderSlaSettings;
use App\Services\Admin\Orders\OrderSlaWatcher;
use App\Services\Notifications\TelegramNotificationService;
use App\Services\Push\OrderPushMessages;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * A pickup for later: whoever accepts it sees for when it is, the customer is told that time and not "soon", and RIZQIM
 * counts the store's cooking from the kitchen's time, not from an acceptance hours before it.
 */
class LaterPickupShownTest extends TestCase
{
    use OrderLifecycleFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.telegram.bot_token' => '123456:later-token']);
        Http::fake(['*' => Http::response(['ok' => true, 'result' => ['message_id' => 7]])]);
        $this->setUpLifecycleStore();
        $this->customer->update(['telegram_id' => '5009']);
        $this->travelTo(Carbon::parse('2026-12-29 12:00', 'Asia/Tashkent')->utc());
    }

    /** Wanted $hours from now, to be cooked from half an hour before. */
    private function later(float $hours, OrderStatus $status = OrderStatus::NEW): Order
    {
        $order = $this->makeOrder($status, ['order_type' => 'pickup']);
        $at = now()->addMinutes((int) ($hours * 60));
        $order->forceFill(['pickup_at' => $at, 'kitchen_fire_at' => $at->copy()->subMinutes(30)])->save();

        return $order->fresh();
    }

    public function test_the_board_and_the_order_say_when_it_is_wanted_before_it_is_accepted(): void
    {
        $order = $this->later(5);
        $plain = $this->makeOrder(OrderStatus::NEW, ['order_type' => 'pickup']);

        $rows = collect($this->actingAs($this->manager, 'sanctum')->getJson('/api/v1/staff/orders')->assertOk()->json('data'))->keyBy('uuid');
        $this->assertSame('29.12 17:00', $rows[$order->uuid]['pickup']['local_time']);
        $this->assertTrue($rows[$order->uuid]['pickup']['waiting']);
        $this->assertNull($rows[$plain->uuid]['pickup']);

        $this->getJson("/api/v1/staff/orders/{$order->uuid}")->assertOk()
            ->assertJsonPath('data.pickup.pickup_at', '2026-12-29T12:00:00.000000Z')
            ->assertJsonPath('data.pickup.kitchen_fire_at', '2026-12-29T11:30:00.000000Z');
    }

    public function test_the_boards_queries_do_not_grow_with_the_later_pickups(): void
    {
        $count = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->actingAs($this->manager, 'sanctum')->getJson('/api/v1/staff/orders')->assertOk();
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };
        $this->later(3);
        $count();
        $one = $count();
        $this->later(4);
        $this->later(5);

        $this->assertSame($one, $count());
    }

    public function test_the_stores_card_and_push_say_when_it_is_wanted_and_when_to_start(): void
    {
        $order = $this->later(5);
        [$card] = app(TelegramNotificationService::class)->buildMessageAndKeyboard($order);
        $this->assertStringContainsString('🕔 Keyinroq olib ketadi: bugun 17:00 ga', $card);
        $this->assertStringContainsString('Tayyorlashni bugun 16:30 da boshlang', $card);
        $this->assertStringContainsString('bugun 17:00 ga', app(OrderPushMessages::class)->forNewOrder($order)->body);

        [$card] = app(TelegramNotificationService::class)->buildMessageAndKeyboard($this->later(22));
        $this->assertStringContainsString('ertaga 10:00 ga', $card);
        [$card] = app(TelegramNotificationService::class)->buildMessageAndKeyboard($this->later(46));
        $this->assertStringContainsString('31.12, 10:00 ga', $card);

        [$card] = app(TelegramNotificationService::class)->buildMessageAndKeyboard($this->makeOrder(OrderStatus::NEW, ['order_type' => 'pickup'])->fresh());
        $this->assertStringNotContainsString('Keyinroq olib ketadi', $card);
    }

    public function test_the_customer_is_told_the_time_and_not_soon(): void
    {
        $order = $this->later(5);
        $this->setStatus($order, $this->manager, 'accepted')->assertOk();

        $told = collect(Http::recorded())->map(fn ($pair) => $pair[0]->data())
            ->filter(fn ($data) => (string) ($data['chat_id'] ?? '') === '5009')->last()['text'] ?? '';
        $this->assertStringContainsString('Buyurtmangizni bugun 17:00 ga tayyorlaymiz', $told);
        $this->assertStringNotContainsString('tez orada', $told);
        $push = app(OrderPushMessages::class)->forCustomer($order->fresh());
        $this->assertStringContainsString('bugun 17:00 ga tayyorlanadi', $push->body);

        // An order for now as before
        $now = $this->makeOrder(OrderStatus::ACCEPTED, ['order_type' => 'pickup'])->fresh();
        $this->assertStringContainsString('tez orada tayyorlanadi', app(OrderPushMessages::class)->forCustomer($now)->body);
    }

    public function test_the_control_centre_counts_the_cooking_from_the_kitchens_time(): void
    {
        $order = $this->later(5);
        $this->setStatus($order, $this->manager, 'accepted')->assertOk();
        $accepted = now();
        $limit = app(OrderSlaSettings::class)->limits()[OrderSlaSettings::PREPARE];
        $late = fn (): array => app(AdminOrderQuery::class)->whereSla(app(AdminOrderQuery::class)->base(), OrderSla::LATE, app(OrderSlaSettings::class)->limits())
            ->pluck('orders.id')->all();
        $state = fn (): string => app(OrderSla::class)->current($order->fresh(), $accepted, null)['state'];
        $events = fn (): array => DB::table('order_sla_events')->where('order_id', $order->id)->pluck('state')->all();

        // Two hours after the acceptance, two and a half before the kitchen's time
        $this->travel(2)->hours();
        app(OrderSlaWatcher::class)->run();
        $this->assertSame([OrderSla::OK, [], []], [$state(), $late(), $events()]);

        // The kitchen's time and the limit after it
        $this->travelTo($order->kitchen_fire_at->copy()->addMinutes($limit + 5));
        app(OrderSlaWatcher::class)->run();
        $this->assertSame([OrderSla::LATE, [$order->id]], [$state(), $late()]);
        $this->assertContains(OrderSla::LATE, $events());

        // The order's card reads the same, and one cooked before its time was not late
        $this->setStatus($order->fresh(), $this->manager, 'preparing')->assertOk();
        $this->setStatus($order->fresh(), $this->manager, 'ready')->assertOk();
        $stages = collect(app(OrderSla::class)->timeline($order->fresh(), $order->fresh()->statusHistories))->keyBy('stage');
        $this->assertSame($limit + 5, $stages[OrderSlaSettings::PREPARE]['took_minutes']);

        $early = $this->later(5);
        foreach (['accepted', 'preparing', 'ready'] as $status) {
            $this->travel(50)->minutes();
            $this->setStatus($early->fresh(), $this->manager, $status)->assertOk();
        }
        $stages = collect(app(OrderSla::class)->timeline($early->fresh(), $early->fresh()->statusHistories))->keyBy('stage');
        $this->assertSame([0, OrderSla::OK], [$stages[OrderSlaSettings::PREPARE]['took_minutes'], $stages[OrderSlaSettings::PREPARE]['state']]);
    }
}
