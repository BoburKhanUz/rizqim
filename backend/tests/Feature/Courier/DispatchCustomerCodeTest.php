<?php

namespace Tests\Feature\Courier;

use App\Domain\Courier\Contracts\DeliveryConfirmation;
use App\Domain\Courier\Models\Delivery;
use App\Enums\OrderStatus;
use App\Enums\UserRole;
use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Phase 7, K1-S2 (docs/PHASE7_PLAN.md 5.3, 7.4): the customer reads their code while the order is on its way, and the Mini
 * App's "delivered" (POST /orders/{uuid}/complete) takes it.
 */
class DispatchCustomerCodeTest extends TestCase
{
    use CourierAppFixtures;
    use DispatchRequests;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->freezeSecond();
        $this->setUpCourierApp();
        $this->codeMode();
    }

    /** @return array<string, mixed> the order in the caller's own list */
    private function read(User $user, Order $order): array
    {
        $this->app['auth']->forgetGuards();

        return collect($this->actingAs($user, 'sanctum')->getJson('/api/v1/orders')->assertOk()->json('data'))->firstWhere('uuid', $order->uuid) ?? $this->fail('The order is not in the list');
    }

    private function complete(Order $order, User $user, array $body = []): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs($user, 'sanctum')->postJson("/api/v1/orders/{$order->uuid}/complete", $body);
    }

    private function away(): Delivery
    {
        $delivery = $this->assigned();
        $this->dispatch($this->manager, 'POST', "deliveries/{$delivery->uuid}/pickup")->assertOk();

        return $delivery->refresh();
    }

    public function test_the_customer_reads_the_code_while_the_order_is_on_its_way_and_nobody_else_ever(): void
    {
        $delivery = $this->assigned();
        $order = $delivery->order;
        $this->assertNull($this->read($this->customer, $order)['delivery_code'], 'waiting');

        $this->dispatch($this->manager, 'POST', "deliveries/{$delivery->uuid}/pickup")->assertOk();
        $code = $this->read($this->customer, $order)['delivery_code'];
        $this->assertSame(app(DeliveryConfirmation::class)->codeFor($order), $code);
        $this->assertMatchesRegularExpression('/^\d{4}$/', $code);

        foreach ([$this->courier, $this->manager, $this->owner] as $staff) {
            $this->assertArrayNotHasKey('delivery_code', $this->read($staff, $order), $staff->role->value);
        }
        $listed = json_encode($this->dispatch($this->manager, 'GET', 'deliveries')->json());
        $this->assertStringNotContainsString("\"{$code}\"", $listed);

        $this->complete($order, $this->courier, ['code' => $code])->assertOk();
        $this->assertNull($this->read($this->customer, $order)['delivery_code'], 'over');
    }

    public function test_there_is_no_code_without_the_mode_or_with_the_flag_off(): void
    {
        $delivery = $this->away();
        $this->assertNotNull($this->read($this->customer, $delivery->order)['delivery_code']);
        $this->courierApp(false);
        $this->assertNull($this->read($this->customer, $delivery->order)['delivery_code']);
        // The old way needs no code
        $this->complete($delivery->order, $this->courier)->assertOk();

        $this->courierApp(true);
        $this->settings(['confirmation' => 'none']);
        $this->assertNull($this->read($this->customer, $this->away()->order)['delivery_code']);
    }

    /**
     * The code is asked for only where the customer can read it: an account of their own that opens the Mini App or the
     * app. An order taken at the till or by phone has none, and with the manager as the courier nobody could confirm it.
     */
    public function test_a_customer_who_cannot_see_a_code_is_not_asked_for_one(): void
    {
        $signedUp = ['telegram_id' => null, 'phone_verified_at' => null];
        $unseen = [
            'taken at the till' => ['channel' => 'pos_takeaway', 'user_id' => $this->manager->id],
            'taken at the till, a customer with an account' => ['channel' => 'pos_takeaway'],
            'of an aggregator' => ['channel' => 'aggregator'],
            'placed by the staff in the Mini App' => ['user_id' => $this->makeStaff(UserRole::CASHIER, $this->branch, null, ['telegram_id' => '5011'])->id],
            'an account nobody ever signed in to' => ['user_id' => $this->makeCustomer(0, $signedUp)->id],
            'a blocked account' => ['user_id' => tap($this->makeCustomer(0, ['telegram_id' => '5012']), fn (User $user) => $user->forceFill(['blocked_at' => now()])->save())->id],
        ];
        foreach ($unseen as $case => $attributes) {
            // The manager carries it, and there is nobody else to hand it over for them. Not over HTTP: a till's order is not
            // moved from there (posOrder) today
            $order = $this->deliveryOrder(OrderStatus::READY, $attributes);
            $this->statuses()->transition($order, OrderStatus::COURIER_ASSIGNED, $this->owner, ['courier_id' => $this->manager->id]);
            $delivery = $this->deliveryOf($order) ?? $this->fail($case);
            $this->assertSame('none', $delivery->confirm_mode->value, $case);
            if ($order->channel->isPos()) {
                continue;
            }
            $this->dispatch($this->manager, 'POST', "deliveries/{$delivery->uuid}/pickup")->assertOk();
            $this->setStatus($order->refresh(), $this->manager, 'delivered')->assertOk();
            $this->assertSame(['delivered', 'none'], [$delivery->refresh()->state->value, $delivery->confirm_result->value], $case);
        }

        foreach (['telegram' => ['telegram_id' => '5013'], 'mobile' => ['phone_verified_at' => now()]] as $channel => $account) {
            $user = tap($this->makeCustomer(), fn (User $user) => $user->forceFill($account)->save());
            $this->assertSame('code', $this->assigned(null, ['channel' => $channel, 'user_id' => $user->id])->confirm_mode->value, $channel);
        }
    }

    /** An order that already had its courier when the store switched the app on (DeliveryAdoption). */
    public function test_an_adopted_order_follows_the_same_rule(): void
    {
        $this->courierApp(false);
        $staffs = $this->assign($this->deliveryOrder(OrderStatus::READY, ['user_id' => $this->manager->id]), $this->courier);
        $app = $this->assign($this->deliveryOrder(OrderStatus::READY), $this->courier);
        $this->courierApp(true);
        foreach ([[$staffs, 'none'], [$app, 'code']] as [$order, $mode]) {
            $this->statuses()->transition($order->refresh(), OrderStatus::ON_THE_WAY, $this->manager);
            $this->assertSame($mode, $this->deliveryOf($order)?->confirm_mode->value);
        }
    }

    public function test_the_mini_app_delivers_with_the_customers_code(): void
    {
        $delivery = $this->away();
        $order = $delivery->order;
        $code = (string) app(DeliveryConfirmation::class)->codeFor($order);
        $wrong = $code === '0000' ? '1111' : '0000';

        $this->assertSame(['reason' => 'confirmation_required'], $this->complete($order, $this->courier)->assertStatus(422)->json('data'));
        $this->assertSame(['reason' => 'code_invalid', 'attempts_left' => 4], $this->complete($order, $this->courier, ['code' => $wrong])->assertStatus(422)->json('data'));
        $this->assertSame('on_the_way', $order->refresh()->status->value);

        $this->complete($order, $this->courier, ['code' => $code])->assertOk();
        $this->assertSame(['delivered', 'code_ok'], [$delivery->refresh()->state->value, $delivery->confirm_result->value]);
    }

    public function test_five_wrong_codes_lock_it_until_the_staff_hand_it_over(): void
    {
        $delivery = $this->away();
        $order = $delivery->order;
        $code = (string) app(DeliveryConfirmation::class)->codeFor($order);
        $wrong = $code === '0000' ? '1111' : '0000';
        foreach (range(1, 5) as $try) {
            $last = $this->complete($order, $this->courier, ['code' => $wrong])->assertStatus(422)->json('data.reason');
        }
        $this->assertSame('code_locked', $last);
        $this->assertSame(['reason' => 'code_locked'], $this->complete($order, $this->courier, ['code' => $code])->assertStatus(422)->json('data'));

        $this->dispatch($this->manager, 'POST', "deliveries/{$delivery->uuid}/override-confirm", ['reason' => 'Mijoz bilan gaplashildi'])->assertOk();
        $this->assertSame('override', $delivery->refresh()->confirm_result->value);
    }

    /** Review, minor 5: `delivery` is the older word for "on its way", and means the same here as everywhere. */
    public function test_the_code_is_shown_under_the_older_name_of_the_status_too(): void
    {
        $delivery = $this->away();
        $delivery->order->forceFill(['status' => OrderStatus::DELIVERY])->saveQuietly();
        $this->assertSame(app(DeliveryConfirmation::class)->codeFor($delivery->order), $this->read($this->customer, $delivery->order)['delivery_code']);
        $list = json_encode($this->actingAs($this->customer, 'sanctum')->getJson('/api/v1/orders?scope=active')->json());
        $this->assertStringNotContainsString('delivery_has_code', $list);
    }

    /** Review, minor 1: one read of the flag however many stores the list is from. */
    public function test_the_list_reads_the_flag_once_for_all_its_stores(): void
    {
        $first = $this->away();
        $second = $this->away();
        $other = $this->makeStore('Neighbour');
        DB::table('orders')->where('id', $second->order_id)->update(['store_id' => $other->id]);
        $reads = 0;
        DB::listen(function ($query) use (&$reads) {
            $reads += (int) str_contains($query->sql, 'from "features"');
        });
        $this->app->forgetScopedInstances();
        $this->assertNotNull($this->read($this->customer, $first->order)['delivery_code']);
        $this->assertSame(1, $reads);
        $this->assertNull($this->read($this->customer, $second->order)['delivery_code'], 'the neighbour has no courier app');
    }

    /** Review, minor 2: the code is looked at after "may you?", and only where the store has the app. */
    public function test_a_malformed_code_is_nobodys_business_before_the_permission_or_without_the_app(): void
    {
        $order = $this->away()->order;
        $bad = ['code' => ['a' => 'b']];
        $stranger = $this->makeStaff(UserRole::COURIER, $this->branch);
        $this->complete($order, $stranger, $bad)->assertStatus(404);
        $this->complete($order, $this->customer, $bad)->assertStatus(403);
        $this->complete($order, $this->courier, $bad)->assertStatus(422)->assertJsonValidationErrors('code');

        $this->courierApp(false);
        $this->complete($order, $this->courier, $bad)->assertOk();
        $this->complete($this->awayWithoutTheApp(), $this->courier, ['code' => str_repeat('1', 50)])->assertOk();
    }

    private function awayWithoutTheApp(): Order
    {
        $order = $this->assign($this->deliveryOrder(OrderStatus::READY), $this->courier);
        $this->setStatus($order, $this->courier, 'on_the_way')->assertOk();

        return $order->refresh();
    }
}
