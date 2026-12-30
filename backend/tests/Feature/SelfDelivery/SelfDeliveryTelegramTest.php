<?php

namespace Tests\Feature\SelfDelivery;

use App\Domain\Courier\Models\Delivery;
use App\Domain\Courier\Models\TelegramOrderMessage;
use App\Domain\Courier\Notify\CustomerCourier;
use App\Enums\OrderStatus;
use App\Enums\UserRole;
use App\Features\Features;
use App\Jobs\ReadyWaitingJob;
use App\Models\Order;
use App\Services\Notifications\OrderAlertService;
use App\Services\Notifications\TelegramNotificationService;
use App\Services\Order\OrderStatusService;
use App\Services\Order\OrderTransitionException;
use App\Services\Push\OrderPushMessages;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Pennant\Feature;
use Tests\Feature\OrderChatFixtures;
use Tests\TestCase;

/** Delivery stage 1 in Telegram: "Yo'lga chiqdi" on the card, who hears of a ready order, the one reminder, what the customer reads. */
class SelfDeliveryTelegramTest extends TestCase
{
    use OrderChatFixtures;
    use RefreshDatabase;
    use SelfDeliveryFixtures;

    private const OWNER_CHAT = '5003';

    private const CASHIER_CHAT = '5004';

    private const WAITER_CHAT = '5005';

    private const GO = "🚚 Yo'lga chiqdi";

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpChats();
        $this->hands();
        $this->owner->update(['telegram_id' => self::OWNER_CHAT]);
        $this->cashier->update(['telegram_id' => self::CASHIER_CHAT]);
        $this->waiter->update(['telegram_id' => self::WAITER_CHAT]);
        $this->selfDelivery();
    }

    private function courierApp(bool $on): void
    {
        $on ? Feature::for($this->store)->activate(Features::COURIER_APP) : Feature::for($this->store)->deactivate(Features::COURIER_APP);
    }

    private function noCouriers(): void
    {
        $this->courier->forceFill(['blocked_at' => now()])->save();
    }

    /** @return array{text: string, buttons: list<string>, actions: list<string>, plain: bool} */
    private function card(Order $order): array
    {
        app(TelegramNotificationService::class)->sendOrderCreated($order->fresh());

        return $this->lastIn(self::MANAGER_CHAT);
    }

    public function test_from_the_kitchen_to_the_door_on_one_card(): void
    {
        foreach ([false, true] as $app) {
            $this->courierApp($app);
            $app ? $this->courier->forceFill(['blocked_at' => null])->save() : $this->noCouriers(); // with the app: nobody on shift
            $order = $this->makeOrder(OrderStatus::PREPARING);
            $card = $this->card($order);
            $this->assertSame(['✅ Tayyor', '❌ Bekor qilish'], array_slice($card['buttons'], 0, 2));

            $this->assertSame('success', $this->pressToken($card['actions'][0])['status']);
            $this->assertSame(OrderStatus::READY, $order->refresh()->status);
            $card = $this->lastIn(self::MANAGER_CHAT, 'editMessageText');
            $this->assertSame([self::GO, '❌ Bekor qilish'], array_slice($card['buttons'], 0, 2));
            // The owner hears of it too, with the same button; whoever pressed has the card
            $this->assertStringContainsString("Bo'sh kuryer yo'q", $this->lastIn(self::OWNER_CHAT)['text']);
            $this->assertSame(self::GO, $this->lastIn(self::OWNER_CHAT)['buttons'][0]);
            $this->assertStringNotContainsString("Bo'sh kuryer yo'q", $this->lastIn(self::MANAGER_CHAT)['text']);

            $this->assertSame('success', $this->pressToken($card['actions'][0])['status']);
            $this->assertSame([$this->manager->id, OrderStatus::ON_THE_WAY], [(int) $order->refresh()->courier_id, $order->status]);
            $this->assertSame($app ? 1 : 0, Delivery::query()->where('order_id', $order->id)->where('self', true)->count());
            $card = $this->lastIn(self::MANAGER_CHAT, 'editMessageText');
            $this->assertSame('✅ Yetkazildi', $card['buttons'][0]);

            // The owner's button is late: they read who took it, and the message is the order's card now
            $this->assertSame('no_change', $this->pressToken($this->lastIn(self::OWNER_CHAT)['actions'][0], self::OWNER_CHAT)['status']);
            $this->assertStringContainsString("Yo'lga chiqdi", $this->lastIn(self::OWNER_CHAT, 'editMessageText')['text']);
            $this->assertSame("Buyurtmani {$this->manager->name} olib ketdi.", $this->answers()[count($this->answers()) - 1]);
            $this->assertSame($this->manager->id, (int) $order->refresh()->courier_id);

            $this->assertSame('success', $this->pressToken($card['actions'][0])['status']);
            $this->assertSame(OrderStatus::DELIVERED, $order->refresh()->status);
        }
    }

    public function test_the_store_group_a_cashier_and_a_waiter_may_press_it_and_nobody_else_of_no_right(): void
    {
        $this->noCouriers();
        foreach ([[$this->cashier, self::CASHIER_CHAT], [$this->waiter, self::WAITER_CHAT]] as [$person, $chat]) {
            $order = $this->ready();
            $go = $this->card($order)['actions'][0];
            foreach (['999', self::CUSTOMER_CHAT] as $stranger) {
                $this->assertSame('forbidden', $this->pressToken($go, $stranger, self::MANAGER_CHAT)['status']);
            }
            $this->assertSame('success', $this->pressToken($go, $chat, self::MANAGER_CHAT)['status']);
            $this->assertSame($person->id, (int) $order->refresh()->courier_id);
            // Their own message has "Yetkazildi"
            $this->assertSame('success', $this->pressToken(last($this->lastIn($chat)['actions']), $chat)['status']);
            $this->assertSame(OrderStatus::DELIVERED, $order->refresh()->status);
        }
        // The other buttons of the card are the managers' as before
        $order = $this->makeOrder(OrderStatus::NEW);
        $this->assertSame('forbidden', $this->pressToken($this->token($order, 'accept'), self::CASHIER_CHAT)['status']);
    }

    public function test_an_old_button_of_an_order_a_courier_has_does_not_take_it_from_them(): void
    {
        $order = $this->ready();
        $go = $this->token($order, 'go');
        app(OrderStatusService::class)->transition($order, OrderStatus::COURIER_ASSIGNED, $this->manager, ['courier_id' => $this->courier->id]);
        foreach ([self::MANAGER_CHAT, self::CASHIER_CHAT] as $chat) {
            $this->assertSame('invalid_transition', $this->pressToken($go, $chat)['status']);
            $this->assertStringContainsString($this->courier->name, last($this->answers()));
        }
        // The courier's pick-up is not a cashier's to press; the manager marks it as before
        $take = $this->token($order, 'take');
        $this->assertSame('forbidden', $this->pressToken($take, self::CASHIER_CHAT)['status']);
        $this->assertSame(OrderStatus::COURIER_ASSIGNED, $order->refresh()->status);
        $this->assertSame('success', $this->pressToken($take)['status']);
        $this->assertSame($this->courier->id, (int) $order->refresh()->courier_id);
    }

    public function test_the_button_after_the_flag_went_off_draws_the_card_and_moves_nothing(): void
    {
        $order = $this->ready();
        $go = $this->token($order, 'go');
        $this->selfDelivery(false);
        $this->assertSame('invalid_transition', $this->pressToken($go)['status']);
        $this->assertSame([OrderStatus::READY, null], [$order->refresh()->status, $order->courier_id]);
        $this->assertSame('🚚 Yetkazishga berish', $this->lastIn(self::MANAGER_CHAT, 'editMessageText')['buttons'][0]);
        $this->assertSame('forbidden', $this->pressToken($go, self::CASHIER_CHAT)['status']);
    }

    public function test_the_customer_reads_a_name_and_the_stores_number_never_the_persons(): void
    {
        $order = $this->ready();
        $this->press($order, $this->cashier)->assertOk();
        $text = $this->lastIn(self::CUSTOMER_CHAT)['text'];
        $this->assertStringContainsString('Dilshod (+998712000001)', $text);
        $this->assertStringNotContainsString($this->cashier->phone, $text);

        // A courier of the store is shown as before
        $order = $this->ready();
        app(OrderStatusService::class)->transition($order, OrderStatus::ON_THE_WAY, $this->manager, ['courier_id' => $this->courier->id]);
        $this->assertStringContainsString("Kuryer: {$this->courier->name} ({$this->courier->phone})", $this->lastIn(self::CUSTOMER_CHAT)['text']);
    }

    public function test_couriers_who_can_take_a_ready_order_hear_of_it_alone(): void
    {
        $alerts = app(OrderAlertService::class);
        // Without the courier app every courier of the branch may, as before
        $alerts->statusChanged($this->ready(), 'ready');
        $this->assertCount(1, $this->chat(self::COURIER_CHAT));
        $this->assertCount(0, $this->chat(self::OWNER_CHAT));

        // With it: nobody is on shift, so the managers and the owner
        $this->courierApp(true);
        $alerts->statusChanged($this->ready(), 'ready');
        $this->assertCount(1, $this->chat(self::COURIER_CHAT));
        $this->assertCount(1, $this->chat(self::MANAGER_CHAT));
        $this->assertCount(1, $this->chat(self::OWNER_CHAT));

        // With the flag off all the branch's couriers again
        $this->selfDelivery(false);
        $alerts->statusChanged($this->ready(), 'ready');
        $this->assertCount(2, $this->chat(self::COURIER_CHAT));
        $this->assertCount(1, $this->chat(self::OWNER_CHAT));
    }

    public function test_an_order_ready_for_five_minutes_is_told_once_to_the_managers_and_the_owner(): void
    {
        $elsewhere = $this->makeStaff(UserRole::MANAGER, $this->otherBranch, null, ['telegram_id' => '5010']);
        $order = $this->makeOrder(OrderStatus::PREPARING);
        app(OrderStatusService::class)->transition($order, OrderStatus::READY, $this->manager);
        $updated = $order->refresh()->updated_at;
        $said = fn (string $chat) => count(array_filter($this->chat($chat), fn (array $message) => str_contains($message['text'], 'kutib qoldi')));

        $this->travel(4)->minutes();
        dispatch_sync(new ReadyWaitingJob);
        $this->assertSame(0, $said(self::OWNER_CHAT));

        $this->travel(61)->seconds();
        dispatch_sync(new ReadyWaitingJob);
        dispatch_sync(new ReadyWaitingJob);
        $this->travel(10)->minutes();
        dispatch_sync(new ReadyWaitingJob);
        $this->assertSame([1, 1, 0], [$said(self::OWNER_CHAT), $said(self::MANAGER_CHAT), $said((string) $elsewhere->telegram_id)]);
        $this->assertSame(self::GO, $this->lastIn(self::OWNER_CHAT)['buttons'][0]);
        $this->assertTrue($order->refresh()->updated_at->equalTo($updated));
        $this->assertArrayNotHasKey('ready_alert_at', $order->toArray());

        // Its button is a self delivery too
        $this->assertSame('success', $this->pressToken($this->lastIn(self::OWNER_CHAT)['actions'][0], self::OWNER_CHAT)['status']);
        $this->assertSame($this->owner->id, (int) $order->refresh()->courier_id);
    }

    public function test_nobody_is_told_of_an_order_that_is_not_theirs_to_carry(): void
    {
        $ready = function (array $attributes = [], string $status = 'ready'): Order {
            $order = $this->makeOrder(OrderStatus::from($status), $attributes);
            Order::withoutTimestamps(fn () => $order->forceFill(['updated_at' => now()->subMinutes(6)])->save());

            return $order;
        };
        $ready(['courier_id' => $this->courier->id], 'courier_assigned');
        $ready(['order_type' => 'pickup']);
        $ready(['channel' => 'aggregator']);
        $ready([], 'on_the_way');
        $old = $ready();
        Order::withoutTimestamps(fn () => $old->forceFill(['updated_at' => now()->subDays(2)])->save());
        dispatch_sync(new ReadyWaitingJob);
        $this->assertCount(0, $this->chat(self::OWNER_CHAT));

        // Nor in a store without the flag; switched on, not the ones that waited before it
        $this->selfDelivery(false);
        $order = $ready();
        dispatch_sync(new ReadyWaitingJob);
        $this->assertCount(0, $this->chat(self::OWNER_CHAT));
        $this->assertNull($order->refresh()->ready_alert_at);
        $this->selfDelivery();
        dispatch_sync(new ReadyWaitingJob);
        $this->assertCount(0, $this->chat(self::OWNER_CHAT));
    }

    public function test_a_store_that_delivers_nothing_says_how_the_food_gets_home(): void
    {
        $how = "O'zingiz oling yoki taksi yuboring.";
        $say = function (): array {
            $order = $this->makeOrder(OrderStatus::PREPARING, ['order_type' => 'pickup']);
            app(OrderStatusService::class)->transition($order, OrderStatus::READY, $this->manager);

            return [$this->lastIn(self::CUSTOMER_CHAT)['text'], app(OrderPushMessages::class)->forCustomer($order->refresh()->unsetRelations())->body, $order->short_code];
        };
        [$text, $push, $code] = $say();
        $this->assertStringNotContainsString($how, $text);
        $this->assertSame("#{$code} buyurtmangiz tayyor, olib ketishingiz mumkin.", $push);

        $this->store->update(['payment_settings' => ['delivery_enabled' => false] + $this->store->payment_settings]);
        [$text, $push, $code] = $say();
        foreach ([$how, 'Chilonzor 9', '+998712000001'] as $part) {
            $this->assertStringContainsString($part, $text);
        }
        $this->assertSame("#{$code} buyurtmangiz tayyor. Chilonzor 9. +998712000001. {$how}", $push);

        $this->selfDelivery(false);
        [$text, $push, $code] = $say();
        $this->assertStringNotContainsString($how, $text);
        $this->assertSame("#{$code} buyurtmangiz tayyor, olib ketishingiz mumkin.", $push);
    }

    public function test_without_the_flag_the_cards_are_as_before(): void
    {
        $this->selfDelivery(false);
        $this->noCouriers();
        foreach ([OrderStatus::PREPARING, OrderStatus::READY] as $status) {
            $this->assertSame('🚚 Yetkazishga berish', $this->card($this->makeOrder($status))['buttons'][0]);
        }
    }

    /** @return list<string> the pop-up answers to the presses */
    private function answers(): array
    {
        return \Illuminate\Support\Facades\Http::recorded(fn ($request) => str_ends_with($request->url(), '/answerCallbackQuery'))
            ->map(fn (array $pair) => (string) ($pair[0]['text'] ?? ''))->values()->all();
    }

    public function test_an_old_button_makes_the_owner_nobodys_courier(): void
    {
        $this->noCouriers();
        foreach ([[OrderStatus::PREPARING, '✅ Tayyor'], [OrderStatus::READY, self::GO]] as [$status, $button]) {
            $order = $this->makeOrder($status);
            $this->assertSame('invalid_transition', $this->pressToken($this->token($order, 'deliver'))['status']);
            $this->assertSame([$status, null], [$order->refresh()->status, $order->courier_id]);
            $this->assertSame($button, $this->lastIn(self::MANAGER_CHAT, 'editMessageText')['buttons'][0]);
            // Nor by any other way that names nobody
            try {
                app(OrderStatusService::class)->transition($order, OrderStatus::COURIER_ASSIGNED, $this->manager);
                $this->fail('the owner was picked');
            } catch (OrderTransitionException $e) {
                $this->assertSame(422, $e->status);
            }
        }
        // Without the flag the owner stands in as before
        $this->selfDelivery(false);
        $order = $this->ready();
        $this->assertSame('success', $this->pressToken($this->token($order, 'deliver'))['status']);
        $this->assertSame($this->owner->id, (int) $order->refresh()->courier_id);
    }

    public function test_the_flag_off_on_the_way_the_customer_still_reads_the_stores_number(): void
    {
        $order = $this->ready();
        $this->press($order, $this->waiter)->assertOk();
        $this->selfDelivery(false);
        $text = fn () => \Closure::bind(fn () => (string) $this->customerText($order->fresh(), 'on_the_way'), app(TelegramNotificationService::class), TelegramNotificationService::class)();
        $this->assertStringContainsString('998712000001', $text());
        $this->assertStringNotContainsString($this->waiter->phone, $text());
        $this->courierApp(true);
        \Closure::bind(fn () => $this->tell((int) $order->id, (int) $order->fresh()->courier_id, true, true), app(CustomerCourier::class), CustomerCourier::class)();
        $this->assertStringContainsString('998712000001', $this->lastIn(self::CUSTOMER_CHAT)['text']);

        // An owner the older way chose is a courier like any other, whose number was always shown
        $this->courierApp(false);
        $this->noCouriers();
        $this->owner->update(['phone' => '+998901112233']);
        $order = $this->ready();
        app(OrderStatusService::class)->transition($order, OrderStatus::ON_THE_WAY, $this->owner);
        $this->assertStringContainsString("Kuryer: {$this->owner->name} (+998901112233)", $this->lastIn(self::CUSTOMER_CHAT)['text']);
    }

    public function test_the_customer_does_not_stay_in_the_carriers_chat(): void
    {
        $this->customer->update(['name' => 'Malika Mijozova', 'phone' => '+998907654321']);
        foreach ([[$this->waiter, self::WAITER_CHAT], [$this->cashier, self::CASHIER_CHAT]] as [$person, $chat]) {
            foreach ([false, true] as $app) {
                foreach (['bot', 'panel', 'flag off'] as $way) {
                    $this->courierApp($app);
                    $this->selfDelivery();
                    $order = $this->ready();
                    $this->press($order, $person)->assertOk();
                    $card = $this->lastIn($chat);
                    $this->assertStringContainsString('Malika Mijozova', $card['text']);
                    $this->selfDelivery($way !== 'flag off');
                    if ($way === 'bot') {
                        $this->assertSame('success', $this->pressToken(last($card['actions']), $chat)['status']);
                    } else {
                        $this->press($order, $person, 'delivered')->assertOk();
                    }
                    $left = $this->lastIn($chat, 'editMessageText');
                    $this->assertStringContainsString("Yetkazildi #{$order->short_code}", $left['text'], "{$way}, app " . (int) $app);
                    foreach (['Malika', '907654321'] as $detail) {
                        $this->assertStringNotContainsString($detail, $left['text']);
                    }
                }
            }
        }
        // The store's group keeps the staff's card
        $this->selfDelivery();
        $order = $this->ready();
        $this->press($order, $this->waiter)->assertOk();
        $this->pressToken(last($this->lastIn(self::WAITER_CHAT)['actions']), self::WAITER_CHAT, '-100777');
        $this->assertStringContainsString('Malika', $this->lastIn('-100777', 'editMessageText')['text']);
        $this->assertSame(0, TelegramOrderMessage::query()->where('order_id', $order->id)->count());
    }

    public function test_the_flag_off_on_the_way_the_carrier_finishes_in_the_bot(): void
    {
        $order = $this->ready();
        $this->press($order, $this->waiter)->assertOk();
        $done = last($this->lastIn(self::WAITER_CHAT)['actions']);
        $this->selfDelivery(false);
        // Theirs alone: to a cashier who does not carry it the button says no, as before
        $this->assertSame('forbidden', $this->pressToken($done, self::CASHIER_CHAT)['status']);
        $this->assertSame('success', $this->pressToken($done, self::WAITER_CHAT)['status']);
        $this->assertSame(OrderStatus::DELIVERED, $order->refresh()->status);
    }

    public function test_ready_again_after_a_recall_is_told_once(): void
    {
        $this->noCouriers();
        $order = $this->makeOrder(OrderStatus::PREPARING);
        $this->pressToken($this->token($order, 'ready'));
        app(OrderStatusService::class)->transition($order->refresh(), OrderStatus::PREPARING, $this->manager, ['kitchen_recall' => true]);
        $this->assertSame('success', $this->pressToken($this->token($order, 'ready'))['status']);
        $this->assertSame(OrderStatus::READY, $order->refresh()->status);
        $this->assertCount(1, $this->chat(self::OWNER_CHAT));
    }

    public function test_the_reminder_leaves_the_old_ones_alone_and_says_how_long(): void
    {
        $ready = function (int $minutes): Order {
            $order = $this->ready();
            Order::withoutTimestamps(fn () => $order->forceFill(['updated_at' => now()->subMinutes($minutes)])->save());

            return $order;
        };
        // Switched on a while ago: seven minutes are told as seven, three hours not at all
        DB::table('features')->where('name', Features::SELF_DELIVERY)->update(['updated_at' => now()->subDay()]);
        $ready(180);
        $order = $ready(7);
        dispatch_sync(new ReadyWaitingJob);
        $this->assertCount(1, $this->chat(self::OWNER_CHAT));
        $this->assertStringContainsString($order->short_code, $this->lastIn(self::OWNER_CHAT)['text']);
        $this->assertStringContainsString('7 daqiqadan beri', $this->lastIn(self::OWNER_CHAT)['text']);
        // Switched on now: what waited before it is nobody's news
        $ready(20);
        DB::table('features')->where('name', Features::SELF_DELIVERY)->update(['updated_at' => now()->subMinutes(10)]);
        dispatch_sync(new ReadyWaitingJob);
        $this->assertCount(1, $this->chat(self::OWNER_CHAT));
    }
}
