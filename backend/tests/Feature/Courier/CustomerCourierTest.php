<?php

namespace Tests\Feature\Courier;

use App\Domain\Courier\Models\Delivery;
use App\Enums\OrderStatus;
use App\Enums\UserRole;
use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Review of K1-S2, minor 6: whom the customer hears of. With the courier app a courier's name is told when it is certain
 * (accepted, or given to them without an offer), a new one once, and never for a mere offer. Without the app: as before.
 */
class CustomerCourierTest extends TestCase
{
    use CourierAppFixtures;
    use DispatchMessageFixtures;
    use DispatchRequests;
    use RefreshDatabase;

    private const CHAT = '5009';

    private User $second;

    /** @var array<int, array{device: \App\Models\Device, token: string, user: User}> by user id */
    private array $phones = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->freezeSecond();
        $this->setUpCourierApp();
        $this->courier->update(['name' => 'Aziz']);
        $this->second = $this->makeStaff(UserRole::COURIER, $this->branch);
        $this->second->update(['name' => 'Botir']);
        $this->customer->update(['telegram_id' => self::CHAT]);
        $this->setUpMessages();
    }

    private function onShift(User ...$couriers): void
    {
        foreach ($couriers as $courier) {
            $this->phones[$courier->id] = $this->phone($courier);
            $this->startShift($this->phones[$courier->id])->assertOk();
        }
    }

    private function auto(): Delivery
    {
        $order = $this->deliveryOrder(OrderStatus::READY);
        $this->setStatus($order, $this->manager, 'courier_assigned')->assertOk();

        return $this->deliveryOf($order) ?? $this->fail('The assignment made no delivery');
    }

    private function answer(User $courier, Delivery $delivery, string $what): void
    {
        $this->api($this->phones[$courier->id], 'POST', "deliveries/{$delivery->uuid}/{$what}", $what === 'decline' ? ['reason' => 'too_far'] : [])->assertOk();
    }

    private function reassign(Delivery $delivery, User $to): void
    {
        $this->dispatch($this->manager, 'POST', "deliveries/{$delivery->uuid}/reassign", ['courier_id' => $to->id])->assertOk();
    }

    /** @return list<string> what the customer was told, in short, since the last look */
    private function told(): array
    {
        $said = array_map(function (array $message) {
            $text = (string) $message['text'];
            $what = match (true) {
                str_contains($text, 'almashdi') => 'changed',
                str_contains($text, 'Kuryer biriktirildi') => 'courier',
                str_contains($text, "yo'lga chiqdi") => 'away',
                str_contains($text, 'yetkazildi') => 'delivered',
                default => $text,
            };

            return $what . (preg_match('/Kuryer:\*? (Aziz|Botir)/u', $text, $name) === 1 ? ":{$name[1]}" : '');
        }, $this->telegram('sendMessage', self::CHAT));
        $this->forgetMessages();

        return $said;
    }

    public function test_an_offer_is_no_news_and_the_name_comes_with_the_accept(): void
    {
        $this->onShift($this->courier, $this->second);
        $delivery = $this->auto();
        $this->assertSame([], $this->told());
        $this->answer($this->courier, $delivery, 'decline');
        $this->assertSame($this->second->id, $delivery->refresh()->courier_id);
        $this->assertSame([], $this->told(), 'offered to the next one');

        $this->answer($this->second, $delivery, 'accept');
        $this->answer($this->second, $delivery, 'accept');
        $this->assertSame(['courier:Botir'], $this->told());
        $this->assertSame('applied', $this->act($this->phones[$this->second->id], 'picked_up', $delivery)['status']);
        $this->assertSame(['away:Botir'], $this->told());
    }

    public function test_the_message_names_the_courier_and_the_phone_and_the_push_says_the_same(): void
    {
        $this->onShift($this->courier);
        $this->courier->update(['phone' => '+998901112233']);
        $device = \App\Models\Device::create(['user_id' => $this->customer->id, 'type' => 'customer_mobile', 'name' => 'Phone', 'platform' => 'android', 'push_token' => 'customer-token', 'last_seen_at' => now()]);
        $delivery = $this->assigned();
        $this->assertSame([], $this->pushesTo((string) $device->push_token));
        $this->forgetMessages();
        $this->answer($this->courier, $delivery, 'accept');
        $code = $delivery->order->short_code;
        $this->assertSame("🚴 Kuryer biriktirildi\n🆔 ID: #{$code}\n👤 Kuryer: Aziz, +998901112233", $this->telegram('sendMessage', self::CHAT)[0]['text']);
        $push = $this->pushesTo('customer-token');
        $this->assertCount(1, $push);
        $this->assertSame(['title' => 'Kuryer tayinlandi', 'body' => "#{$code}: Aziz, +998901112233"], $push[0]['notification']);
        $this->assertSame('courier_assigned', $push[0]['data']['status']);
    }

    public function test_a_courier_chosen_by_hand_without_an_offer_is_named_at_once(): void
    {
        // Off shift: nothing to answer, the order is theirs
        $delivery = $this->assigned();
        $this->assertSame('accepted', $delivery->state->value);
        $this->assertSame(['courier:Aziz'], $this->told());

        // The same in a store that offers nothing
        $this->settings(['offer_mode' => 'assign']);
        $this->onShift($this->second);
        $this->assigned($this->second);
        $this->assertSame(['courier:Botir'], $this->told());
    }

    public function test_a_change_is_told_once_and_only_when_the_new_courier_is_certain(): void
    {
        $this->onShift($this->courier, $this->second);
        $delivery = $this->assigned();
        $this->answer($this->courier, $delivery, 'accept');
        $this->assertSame(['courier:Aziz'], $this->told());

        $this->reassign($delivery, $this->second);
        $this->assertSame([], $this->told(), 'offered to Botir: Aziz is all the customer knows');
        $this->answer($this->second, $delivery, 'accept');
        $this->assertSame(['changed:Botir'], $this->told());

        // To Aziz, who does not want it, and to Botir again: nothing the customer has not heard
        $this->reassign($delivery, $this->courier);
        $this->answer($this->courier, $delivery, 'decline');
        $this->assign($delivery->order->refresh(), $this->second);
        $this->answer($this->second, $delivery, 'accept');
        $this->assertSame([], $this->told());
    }

    public function test_a_courier_who_takes_the_food_without_an_answer_is_named_by_on_the_way_alone(): void
    {
        $this->onShift($this->courier, $this->second);
        $delivery = $this->assigned();
        $this->answer($this->courier, $delivery, 'accept');
        $this->reassign($delivery, $this->second);
        $this->told();
        $this->assertSame('applied', $this->act($this->phones[$this->second->id], 'picked_up', $delivery)['status']);
        $this->assertSame(['away:Botir'], $this->told());

        // Straight on its way, no courier assigned before
        $order = $this->deliveryOrder(OrderStatus::READY);
        $this->setStatus($order, $this->manager, 'on_the_way')->assertOk();
        $this->assertCount(1, $told = $this->told());
        $this->assertStringStartsWith('away:', $told[0]);
    }

    public function test_a_hand_over_on_the_way_is_told_once_and_a_hand_over_undone_too(): void
    {
        $this->onShift($this->courier, $this->second);
        $delivery = $this->bring($this->phones[$this->courier->id], $this->assigned(), 'picked_up');
        $this->told();
        $this->reassign($delivery, $this->second);
        $this->assertSame(['changed:Botir'], $this->told());
        $this->assertSame('applied', $this->act($this->phones[$this->second->id], 'picked_up', $delivery)['status']);
        $this->assertSame([], $this->told(), 'the food in hand is no news');
        $this->reassign($delivery, $this->courier);
        $this->assertSame(['changed:Aziz'], $this->told());
        $this->assertSame('applied', $this->act($this->phones[$this->courier->id], 'delivered', $delivery)['status']);
        $this->assertSame(['delivered'], $this->told());
    }

    /** Two moves in one transaction: the customer hears the last one. */
    public function test_a_courier_named_and_gone_in_one_transaction_is_named_once(): void
    {
        $order = $this->deliveryOrder(OrderStatus::READY);
        $this->statuses()->locked($order, function (Order $order) {
            $this->statuses()->transition($order, OrderStatus::COURIER_ASSIGNED, $this->manager, ['courier_id' => $this->courier->id]);
            $this->statuses()->transition($order, OrderStatus::ON_THE_WAY, $this->manager);
        });
        $this->assertSame(['away:Aziz'], $this->told());
    }

    /** Word for word what the code before the courier app sent (the same test passes on it). */
    public function test_with_the_flag_off_the_customer_hears_what_they_always_did(): void
    {
        $this->courierApp(false);
        $order = $this->deliveryOrder(OrderStatus::READY);
        $this->assign($order, $this->courier);
        $this->assign($order, $this->second);
        $this->setStatus($order, $this->second, 'on_the_way')->assertOk();
        $assigned = "🔔 *Buyurtmangiz holati o'zgardi:* COURIER_ASSIGNED";
        $this->assertSame([$assigned, $assigned, 'away:Botir'], $this->told());
    }
}
