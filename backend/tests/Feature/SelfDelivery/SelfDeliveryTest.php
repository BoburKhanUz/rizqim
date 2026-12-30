<?php

namespace Tests\Feature\SelfDelivery;

use App\Domain\Courier\Enums\ConfirmationMode;
use App\Domain\Courier\Enums\DeliveryState;
use App\Domain\Courier\Models\CourierCashAccount;
use App\Domain\Courier\Models\CourierCashEntry;
use App\Domain\Courier\Models\Delivery;
use App\Domain\Courier\Tracking\Gps;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\UserRole;
use App\Features\Features;
use App\Models\Order;
use App\Models\OrderStatusHistory;
use App\Models\User;
use App\Services\Order\OrderStatusService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Laravel\Pennant\Feature;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Courier\CourierAppFixtures;
use Tests\TestCase;

/**
 * Delivery stage 1 (docs/PHASE8_COURIERS_PLAN.md 4.2): whoever of the staff sends a delivery order without a courier on its
 * way carries it. With the courier app and without it, and with the flag off nothing of it.
 */
class SelfDeliveryTest extends TestCase
{
    use CourierAppFixtures;
    use RefreshDatabase;
    use SelfDeliveryFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();
        $this->setUpCourierApp();
        $this->hands();
        $this->selfDelivery();
    }

    /** @return array<string, array{0: bool}> */
    public static function modules(): array
    {
        return ['courier app on' => [true], 'courier app off' => [false]];
    }

    #[DataProvider('modules')]
    public function test_two_presses_and_the_order_is_delivered_by_whoever_pressed(bool $app): void
    {
        $this->courierApp($app);
        foreach ([$this->owner, $this->manager, $this->cashier, $this->waiter] as $person) {
            $order = $this->ready();
            $this->actingAs($person, 'sanctum')->getJson("/api/v1/staff/orders/{$order->uuid}")->assertOk()->assertJsonPath('data.can_send_out', true);

            $this->press($order, $person)->assertOk()->assertJsonPath('data.status', 'on_the_way')->assertJsonPath('data.can_send_out', false)
                ->assertJsonPath('message', 'Buyurtma holati yangilandi.');
            $this->assertSame([$person->id, OrderStatus::ON_THE_WAY], [(int) $order->refresh()->courier_id, $order->status]);
            $this->press($order, $person)->assertOk()->assertJsonPath('message', 'Buyurtma allaqachon shu holatda.');

            $this->press($order, $person, 'delivered')->assertOk()->assertJsonPath('data.status', 'delivered');
            $this->assertSame([$person->id, OrderStatus::DELIVERED], [(int) $order->refresh()->courier_id, $order->status]);
            // As a hand-over by a courier leaves it: cash is not a payment row
            $this->assertNotSame(PaymentStatus::PAID, $order->payment_status);

            $delivery = $this->deliveryOf($order);
            $this->assertSame($app, $delivery !== null);
            if ($delivery !== null) {
                $this->assertSame([true, DeliveryState::DELIVERED, null], [$delivery->self, $delivery->state, $delivery->cash_held_by]);
                $this->assertNotContains((string) $delivery->earning_amount, ['1', '10000.00']);
            }
        }
        // Nobody owes the couriers' cash anything, whatever the rate and the limit
        $this->assertSame(0, CourierCashAccount::query()->where('store_id', $this->store->id)->where('balance', '!=', 0)->count());
    }

    public function test_cash_is_taken_and_handed_over_at_once_with_no_limit_code_or_pay(): void
    {
        $this->settings(['cash_limit' => '0', 'pay_per_delivery' => '10000']);
        config(['courier.settings.cash_limit' => '0']);
        $order = $this->ready();
        $this->press($order, $this->waiter)->assertOk();
        $delivery = $this->deliveryOf($order);
        $this->assertSame([$this->waiter->id, '0.00', '50000.00', 'none'], [$delivery->cash_held_by, $delivery->cash_held_amount, $delivery->cash_to_collect, $delivery->confirm_mode->value]);
        // They are asked nothing more to be taken off the staff than any courier with food out
        $this->press($order, $this->waiter, 'delivered')->assertOk();

        $this->assertSame([['collected', '50000.00'], ['handover', '-50000.00']], CourierCashEntry::query()->where('store_id', $this->store->id)->orderBy('id')->get()
            ->map(fn (CourierCashEntry $line) => [$line->type->value, (string) $line->amount])->all());
        $this->assertSame('0.00', (string) CourierCashAccount::query()->where('courier_id', $this->waiter->id)->value('balance'));
        $this->assertContains((string) $delivery->refresh()->earning_amount, ['', '0.00']);
        // Among the people of the couriers' cash there is nobody new
        $people = $this->actingAs($this->owner, 'sanctum')->getJson('/api/v1/dispatch/cash')->assertOk()->json('data');
        $this->assertStringNotContainsString('Nodir', (string) json_encode($people, JSON_UNESCAPED_UNICODE));
    }

    #[DataProvider('modules')]
    public function test_paid_online_and_keshbek_orders_go_the_same_way(bool $app): void
    {
        $this->courierApp($app);
        $paid = $this->payThroughPaylov($this->ready());
        $keshbek = $this->ready(['payment_method' => 'keshbek', 'payment_status' => 'paid']);
        foreach ([$paid, $keshbek] as $order) {
            $this->press($order, $this->cashier)->assertOk();
            $this->press($order, $this->cashier, 'delivered')->assertOk();
            $this->assertSame(OrderStatus::DELIVERED, $order->refresh()->status);
        }
        $this->assertSame(0, CourierCashEntry::query()->where('store_id', $this->store->id)->count());
    }

    #[DataProvider('modules')]
    public function test_the_second_of_two_reads_who_took_it(bool $app): void
    {
        $this->courierApp($app);
        $order = $this->ready();
        $this->press($order, $this->cashier)->assertOk();
        $this->press($order, $this->manager)->assertOk()->assertJsonPath('message', 'Buyurtmani Dilshod olib ketdi.')->assertJsonPath('data.courier.name', 'Dilshod');
        $this->assertSame($this->cashier->id, (int) $order->refresh()->courier_id);
        $this->assertSame(1, OrderStatusHistory::query()->where('order_id', $order->id)->where('status', 'on_the_way')->count());

        // Delivered already: a stale screen changes nothing
        $this->press($order, $this->cashier, 'delivered')->assertOk();
        $this->press($order, $this->manager)->assertStatus(422);
    }

    #[DataProvider('modules')]
    public function test_an_order_with_a_courier_is_the_couriers(bool $app): void
    {
        $this->courierApp($app);
        $order = $this->ready();
        $this->assign($order, $this->courier);
        $this->press($order, $this->cashier)->assertForbidden(); // orders.assign_courier
        $this->press($order, $this->manager)->assertOk();
        $this->assertSame($this->courier->id, (int) $order->refresh()->courier_id);
        $this->assertFalse((bool) $this->deliveryOf($order)?->self);
    }

    public function test_an_order_its_courier_gave_back_may_be_carried_by_the_staff(): void
    {
        $order = $this->ready();
        $this->assign($order, $this->courier);
        app(OrderStatusService::class)->releaseCourier($order->refresh(), $this->manager);
        $this->assertNull($order->refresh()->courier_id);

        $this->press($order, $this->cashier)->assertOk();
        $delivery = $this->deliveryOf($order);
        $this->assertSame([$this->cashier->id, true, DeliveryState::PICKED_UP], [$delivery->courier_id, $delivery->self, $delivery->state]);

        // Handed on to a courier on the way after all: an ordinary delivery again, the cash theirs
        app(OrderStatusService::class)->transition($order->refresh(), OrderStatus::ON_THE_WAY, $this->manager, ['courier_id' => $this->courier->id, 'reassign_on_the_way' => true]);
        $delivery->refresh();
        $this->assertSame([$this->courier->id, false, true], [$delivery->courier_id, $delivery->self, $delivery->handover_pending]);
        $phone = $this->phone($this->courier);
        $this->startShift($phone)->assertOk();
        $this->assertSame('applied', $this->act($phone, 'picked_up', $delivery)['status']);
        $this->assertSame([$this->courier->id, '50000.00'], [$delivery->refresh()->cash_held_by, $delivery->cash_held_amount]);
        $this->travel(5)->minutes();
        $this->assertSame('applied', $this->act($phone, 'delivered', $delivery)['status']);
        $this->assertSame('50000.00', (string) CourierCashAccount::query()->where('courier_id', $this->courier->id)->value('balance'));
    }

    #[DataProvider('modules')]
    public function test_a_cancel_on_the_way_leaves_nothing_open(bool $app): void
    {
        $this->courierApp($app);
        $order = $this->ready();
        $this->press($order, $this->waiter)->assertOk();
        $this->press($order, $this->manager, 'canceled', ['reason' => 'other'])->assertOk();
        $delivery = $this->deliveryOf($order);
        if ($app) {
            $this->assertSame([false, null, DeliveryState::CANCELED], [$delivery->return_pending, $delivery->cash_held_by, $delivery->state]);
        }
        $this->assertFalse(Delivery::unfinishedWith($this->waiter->fresh()));
        $this->assertSame(0, CourierCashEntry::query()->where('store_id', $this->store->id)->count());
    }

    public function test_a_refund_after_it_leaves_no_debt(): void
    {
        $order = $this->ready();
        $this->press($order, $this->cashier)->assertOk();
        $this->press($order, $this->cashier, 'delivered')->assertOk();
        app(OrderStatusService::class)->transition($order->refresh(), OrderStatus::REFUNDED, $this->makeStaff(UserRole::SUPER_ADMIN));
        $this->assertSame(OrderStatus::REFUNDED, $order->refresh()->status);
        $this->assertSame('0.00', (string) (CourierCashAccount::query()->where('courier_id', $this->cashier->id)->value('balance') ?? '0.00'));
    }

    /** Whoever carries it has no app: nobody is asked for a code, and the customer's page draws no map that never moves. */
    public function test_a_store_that_asks_for_a_code_and_shows_a_map_does_neither_for_its_own_staff(): void
    {
        $this->settings(['confirmation' => 'code']);
        config(['courier.gps.enabled' => true, 'courier.gps.ingest_key' => str_repeat('k', Gps::MIN_KEY_LENGTH)]);
        Feature::for($this->store)->activate(Features::COURIER_GPS);
        $order = $this->ready();
        $ask = fn (string $path) => $this->actingAs($this->customer, 'sanctum')->getJson("/api/v1/orders/{$order->uuid}{$path}")->assertOk();
        $this->assertSame('waiting', $ask('/tracking')->json('data.state'));
        $this->press($order, $this->waiter)->assertOk();
        $this->app['auth']->forgetGuards();
        $this->assertSame(['unavailable', null], [$ask('/tracking')->json('data.state'), $ask('/tracking')->json('data.courier')]);
        $this->assertSame(ConfirmationMode::NONE, $this->deliveryOf($order)->confirm_mode);
        $this->press($order, $this->waiter, 'delivered')->assertOk();
    }

    public function test_who_may_not(): void
    {
        $order = $this->ready();
        $cook = $this->makeStaff(UserRole::COOK, $this->branch);
        $elsewhere = $this->makeStaff(UserRole::CASHIER, $this->otherBranch);
        $store = $this->makeStore('Other');
        $stranger = $this->makeStaff(UserRole::MANAGER, $this->makeBranch($store, 'Their'), $store);
        foreach ([$cook, $elsewhere, $stranger, $this->courier, $this->customer] as $person) {
            $this->assertContains($this->press($order, $person)->status(), [403, 404], $person->role->value ?? 'customer');
        }
        $this->assertSame([OrderStatus::READY, null], [$order->refresh()->status, $order->courier_id]);

        // Not ready yet, a pickup, an aggregator's: as before
        $this->press($this->makeOrder(OrderStatus::PREPARING), $this->manager)->assertStatus(422);
        $this->press($this->ready(['order_type' => 'pickup']), $this->manager)->assertStatus(422);
        $this->press($this->ready(['channel' => 'aggregator']), $this->manager)->assertStatus(422)->assertJsonPath('data.reason', 'courier_required');
    }

    public function test_somebody_blocked_or_moved_since_they_pressed_carries_nothing(): void
    {
        $service = app(OrderStatusService::class);
        foreach ([['blocked_at' => now()], ['role' => UserRole::COURIER->value], ['store_id' => null]] as $change) {
            $order = $this->ready();
            $actor = $this->waiter->fresh();
            User::query()->whereKey($actor->id)->update($change);
            try {
                $service->transition($order, OrderStatus::ON_THE_WAY, $actor, ['self_delivery' => true]);
                $this->fail('carried by ' . key($change));
            } catch (\App\Services\Order\OrderTransitionException $e) {
                $this->assertSame('forbidden', $e->reason);
            }
            $this->assertSame([OrderStatus::READY, null], [$order->refresh()->status, $order->courier_id]);
            User::query()->whereKey($actor->id)->update(['blocked_at' => null, 'role' => UserRole::WAITER->value, 'store_id' => $this->store->id]);
        }

        // Gone while out: whoever is there finishes the order, and nothing is owed
        $order = $this->ready();
        $this->press($order, $this->waiter)->assertOk();
        User::query()->whereKey($this->waiter->id)->update(['blocked_at' => now()]);
        $this->press($order, $this->manager, 'delivered')->assertOk();
        $this->assertSame(0, CourierCashAccount::query()->where('store_id', $this->store->id)->where('balance', '!=', 0)->count());
    }

    /** The Mini App's own route: it sent no courier and the server picked one. */
    #[DataProvider('modules')]
    public function test_an_older_app_carries_it_too(bool $app): void
    {
        $this->courierApp($app);
        $send = fn (Order $order, User $person, string $status) => $this->actingAs($person, 'sanctum')->postJson("/api/v1/orders/{$order->uuid}/status", ['status' => $status]);
        foreach ([OrderStatus::PREPARING, OrderStatus::READY] as $from) {
            $order = $this->makeOrder($from);
            $send($order, $this->manager, 'on_the_way')->assertOk();
            $this->assertSame($this->manager->id, (int) $order->refresh()->courier_id);
            $this->assertSame($app ? true : null, $this->deliveryOf($order)?->self);
            $this->assertSame("Buyurtmani {$this->manager->name} olib ketdi.", $send($order, $this->owner, 'on_the_way')->assertOk()->json('message'));
            $send($order, $this->manager, 'delivered')->assertOk();
        }
    }

    public function test_switched_on_and_off_on_the_way_the_courier_app_owes_nothing(): void
    {
        // Sent off without the courier app, delivered with it
        $this->courierApp(false);
        $order = $this->ready();
        $this->press($order, $this->waiter)->assertOk();
        $this->courierApp(true);
        $this->press($order, $this->waiter, 'delivered')->assertOk();
        $delivery = $this->deliveryOf($order);
        $this->assertTrue($delivery === null || $delivery->self);

        // Sent off with it, delivered without
        $order = $this->ready();
        $this->press($order, $this->waiter)->assertOk();
        $this->courierApp(false);
        $this->press($order, $this->waiter, 'delivered')->assertOk();
        $this->courierApp(true);

        // The flag off on the way: it is still theirs
        $order = $this->ready();
        $this->press($order, $this->waiter)->assertOk();
        $this->selfDelivery(false);
        $this->press($order, $this->waiter, 'delivered')->assertOk();
        $this->assertSame(0, CourierCashAccount::query()->where('store_id', $this->store->id)->where('balance', '!=', 0)->count());
    }

    #[DataProvider('modules')]
    public function test_without_the_flag_nothing_is_new(bool $app): void
    {
        $this->courierApp($app);
        $this->selfDelivery(false);
        $order = $this->ready();
        $this->actingAs($this->manager, 'sanctum')->getJson("/api/v1/staff/orders/{$order->uuid}")->assertOk()->assertJsonMissingPath('data.can_send_out');
        $this->press($order, $this->manager)->assertStatus(422)->assertJsonPath('data.reason', 'courier_required');
        $this->press($order, $this->cashier)->assertForbidden();
        $this->assertNull($order->refresh()->courier_id);

        // The older route picks a courier as it did (nobody is on shift with the courier app)
        $answer = $this->actingAs($this->manager, 'sanctum')->postJson("/api/v1/orders/{$order->uuid}/status", ['status' => 'on_the_way']);
        $app ? $answer->assertStatus(409)->assertJsonPath('data.reason', 'courier_unavailable') : $answer->assertOk();
        $this->assertSame($app ? null : $this->courier->id, $order->refresh()->courier_id);
        $this->assertSame(0, DB::table('deliveries')->where('self', true)->count());
        $this->assertFalse(Features::enabledFor(Features::SELF_DELIVERY, $this->store));
        $this->assertArrayNotHasKey('self_delivery', $this->actingAs($this->owner, 'sanctum')->getJson('/api/v1/features')->json('data') ?? []);
    }

    public function test_sent_off_without_the_app_and_the_flag_gone_it_owes_nothing(): void
    {
        $this->courierApp(false);
        $order = $this->ready();
        $this->press($order, $this->waiter)->assertOk();
        $this->selfDelivery(false);
        $this->courierApp(true);
        $this->press($order, $this->waiter, 'delivered')->assertOk();
        $this->assertTrue($this->deliveryOf($order)->self);
        $this->assertSame(0, CourierCashAccount::query()->where('store_id', $this->store->id)->where('balance', '!=', 0)->count());
    }

    #[DataProvider('modules')]
    public function test_nobody_with_food_out_is_taken_off_the_staff(bool $app): void
    {
        $this->courierApp($app);
        $order = $this->ready();
        $this->press($order, $this->waiter)->assertOk();
        $remove = fn () => $this->actingAs($this->owner->fresh(), 'sanctum')->deleteJson("/api/v1/owner/employees/{$this->waiter->id}");
        $this->app['auth']->forgetGuards();
        $remove()->assertStatus(409);
        $this->selfDelivery(false);
        $remove()->assertStatus(409);
        $this->press($order, $this->waiter, 'delivered')->assertOk();
        $this->app['auth']->forgetGuards();
        $remove()->assertOk();
    }

    public function test_given_to_a_courier_and_cancelled_before_they_took_it_nobody_brings_anything_back(): void
    {
        $order = $this->ready();
        $this->press($order, $this->waiter)->assertOk();
        app(OrderStatusService::class)->transition($order->refresh(), OrderStatus::ON_THE_WAY, $this->manager, ['courier_id' => $this->courier->id, 'reassign_on_the_way' => true]);
        $this->assertSame([$this->waiter->id, true], [$this->deliveryOf($order)->cash_held_by, $this->deliveryOf($order)->handover_pending]);
        app(OrderStatusService::class)->transition($order->refresh(), OrderStatus::CANCELED, $this->manager, ['cancel_reason' => 'customer_request']);
        $delivery = $this->deliveryOf($order);
        $this->assertSame([DeliveryState::CANCELED, false, null], [$delivery->state, $delivery->return_pending, $delivery->cash_held_by]);
        $this->assertFalse(Delivery::unfinishedWith($this->waiter->fresh()));
    }

    public function test_given_back_to_the_manager_who_had_sent_it_off_it_is_theirs_again(): void
    {
        $order = $this->ready();
        $this->press($order, $this->manager)->assertOk();
        foreach ([$this->courier, $this->manager] as $to) {
            app(OrderStatusService::class)->transition($order->refresh(), OrderStatus::ON_THE_WAY, $this->owner, ['courier_id' => $to->id, 'reassign_on_the_way' => true]);
        }
        $this->assertSame([true, 'none'], [$this->deliveryOf($order)->self, $this->deliveryOf($order)->confirm_mode->value]);
        $this->press($order, $this->manager, 'delivered')->assertOk();
        $this->assertSame(0, CourierCashAccount::query()->where('store_id', $this->store->id)->where('balance', '!=', 0)->count());
    }

    #[DataProvider('modules')]
    public function test_who_carried_it_themself_is_in_no_figure_of_the_couriers(bool $app): void
    {
        $this->courierApp($app);
        $order = $this->ready();
        $this->press($order, $this->waiter)->assertOk();
        $this->press($order, $this->waiter, 'delivered')->assertOk();
        $byCourier = $this->ready();
        app(OrderStatusService::class)->transition($byCourier, OrderStatus::ON_THE_WAY, $this->manager, ['courier_id' => $this->courier->id]);
        app(OrderStatusService::class)->transition($byCourier->refresh(), OrderStatus::DELIVERED, $this->manager);

        $couriers = $this->actingAs($this->owner, 'sanctum')->getJson('/api/v1/owner/analytics')->assertOk()->json('data.couriers');
        $this->assertSame([$this->courier->id], array_column($couriers, 'id'));
        $day = now('Asia/Tashkent')->toDateString();
        $pay = app(\App\Domain\Courier\Earnings\StoreEarnings::class)->between((int) $this->store->id, \Illuminate\Support\Carbon::parse($day), \Illuminate\Support\Carbon::parse($day));
        $this->assertNotContains($this->waiter->id, array_map(fn (array $row) => $row['courier']['id'], $pay));
        $this->assertContains($this->courier->id, array_map(fn (array $row) => $row['courier']['id'], $pay));
    }
}
