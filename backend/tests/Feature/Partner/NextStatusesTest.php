<?php

namespace Tests\Feature\Partner;

use App\Domain\Courier\Deliveries\DeliveryWriter;
use App\Domain\Courier\Enums\ConfirmationMode;
use App\Domain\Courier\Models\CourierSettings;
use App\Enums\DeviceType;
use App\Enums\OrderStatus;
use App\Enums\Permission;
use App\Enums\UserRole;
use App\Events\Broadcast\OrderStatusChangedBroadcast;
use App\Events\OrderCancelled;
use App\Events\OrderStatusUpdated;
use App\Features\Features;
use App\Models\Device;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\RolePermissionOverride;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Laravel\Pennant\Feature;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Phase 8, H1: `next_statuses` of GET /staff/orders/{uuid}: the buttons the app draws. What it names is what POST
 * /staff/orders/{uuid}/status (`courier_assigned`: POST /orders/{uuid}/assign-courier) accepts from this very person,
 * found out by really asking for every status: every status
 * an order can have × how it reaches the customer (with and without a courier; the till's orders) × role.
 */
class NextStatusesTest extends TestCase
{
    use PartnerFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpLifecycleStore();
        $this->partnerApp(true);
        $this->withoutMiddleware(ThrottleRequests::class);
        Event::fake([OrderCancelled::class, OrderStatusUpdated::class, OrderStatusChangedBroadcast::class]);
    }

    /**
     * @return array<string, array{0: UserRole}>
     */
    public static function roles(): array
    {
        $roles = [UserRole::OWNER, UserRole::MANAGER, UserRole::CASHIER, UserRole::WAITER, UserRole::COOK];

        return array_combine(array_column($roles, 'value'), array_map(fn (UserRole $role) => [$role], $roles));
    }

    #[DataProvider('roles')]
    public function test_every_status_offered_is_accepted_and_none_that_is_accepted_is_missing(UserRole $role): void
    {
        $person = match ($role) {
            UserRole::OWNER => $this->owner,
            UserRole::MANAGER => $this->manager,
            default => $this->makeStaff($role, $this->branch),
        };
        $offered = 0;
        foreach (OrderStatus::cases() as $turn => $from) {
            $kinds = [
                'delivery, no courier' => ['order_type' => 'delivery'],
                'delivery, a courier' => ['order_type' => 'delivery', 'courier_id' => $this->courier->id],
                'pickup' => ['order_type' => 'pickup', 'shipping_address' => null],
                'dine in' => ['order_type' => 'dine_in', 'shipping_address' => null],
                'till' => ['order_type' => $turn % 2 ? 'dine_in' : 'pickup', 'channel' => $turn % 2 ? 'pos_hall' : 'pos_takeaway', 'shipping_address' => null],
            ];
            foreach ($kinds as $kind => $attributes) {
                $order = $this->makeOrder($from, $attributes);
                $told = $this->told($order, $person);
                $this->assertSame($this->accepted($order, $person), $told, "{$role->value}: {$from->value}, {$kind}");
                $offered += count($told);
            }
        }
        $this->assertGreaterThan(5, $offered);
    }

    /** A right given or taken for one person, and the person who placed the order themself: asked as the write asks. */
    public function test_it_follows_the_rights_of_the_person_not_their_role(): void
    {
        $cashier = $this->makeStaff(UserRole::CASHIER, $this->branch);
        $order = $this->makeOrder(OrderStatus::NEW, ['order_type' => 'pickup', 'shipping_address' => null]);
        $this->assertSame(['accepted'], $this->told($order, $cashier));

        // The store lets its cashiers cancel, and takes it from its managers
        foreach ([[UserRole::CASHIER, true], [UserRole::MANAGER, false]] as [$role, $allowed]) {
            RolePermissionOverride::create(['store_id' => $this->store->id, 'role' => $role->value, 'permission' => Permission::ORDERS_CANCEL->value, 'allowed' => $allowed]);
        }
        foreach ([[$cashier, ['accepted', 'canceled', 'rejected']], [$this->manager, ['accepted']]] as [$person, $told]) {
            $this->assertSame($told, $this->told($order, $person));
            $this->assertSame($told, $this->accepted($order, $person));
        }
        RolePermissionOverride::query()->get()->each->delete();

        $own = $this->makeOrder(OrderStatus::NEW, ['order_type' => 'pickup', 'shipping_address' => null, 'user_id' => $cashier->id, 'payment_status' => 'pending']);
        $this->assertSame(['accepted', 'canceled'], $this->told($own, $cashier), 'their own order, as any customer');
        $this->assertSame($this->accepted($own, $cashier), $this->told($own, $cashier));
    }

    public function test_the_answer_of_the_write_names_them_too_and_a_store_without_the_app_and_the_list_do_not(): void
    {
        $order = $this->makeOrder(OrderStatus::NEW, ['order_type' => 'pickup', 'shipping_address' => null]);
        $this->actingAs($this->manager, 'sanctum');
        $this->postJson("/api/v1/staff/orders/{$order->uuid}/status", ['status' => 'accepted'])->assertOk()->assertJsonPath('data.next_statuses', ['preparing', 'canceled']);
        $this->assertArrayNotHasKey('next_statuses', $this->getJson('/api/v1/staff/orders')->assertOk()->json('data.0'));
        $this->partnerApp(false);
        $this->assertArrayNotHasKey('next_statuses', $this->getJson("/api/v1/staff/orders/{$order->uuid}")->assertOk()->json('data'));
    }

    /**
     * Both apps on: a step the delivery's rules refuse is no button. The kitchen has not finished and the store keeps
     * the food in until it has; the customer's code, asked of the person who carries the order.
     */
    public function test_a_step_the_courier_app_would_refuse_is_not_offered(): void
    {
        Feature::for($this->store)->activate(Features::COURIER_APP);
        CourierSettings::forStore($this->store->id)->fill(['pickup_requires_ready' => true, 'confirmation' => ConfirmationMode::CODE])->save();
        config(['courier.confirmation.code_key' => 'test-only']);
        $this->customer->forceFill(['phone_verified_at' => now()])->save();
        Device::create(['user_id' => $this->manager->id, 'store_id' => $this->store->id, 'branch_id' => $this->branch->id, 'type' => DeviceType::KDS, 'name' => 'Oshxona', 'platform' => 'android']);

        $order = $this->makeOrder(OrderStatus::PREPARING, ['order_type' => 'delivery']);
        $line = OrderItem::create(['order_id' => $order->id, 'product_variant_id' => $this->variant->id, 'product_name' => 'Osh', 'variant_name' => 'Regular', 'quantity' => 1, 'unit_price' => 1000, 'total_price' => 1000, 'kitchen_status' => 'pending']);
        // The owner carries it themself
        $this->actingAs($this->manager, 'sanctum')->postJson("/api/v1/orders/{$order->uuid}/assign-courier", ['courier_id' => $this->owner->id])->assertOk();
        $order->refresh();
        foreach ([$this->owner, $this->manager] as $person) {
            $this->assertSame(['canceled'], $this->told($order, $person), 'not ready: it does not leave');
            $this->assertSame(['canceled'], $this->accepted($order, $person));
        }

        $line->update(['kitchen_status' => 'ready']);
        foreach ([$this->owner, $this->manager] as $person) {
            $this->assertSame(['on_the_way', 'canceled'], $this->told($order, $person));
            $this->assertSame($this->accepted($order, $person), $this->told($order, $person));
        }

        $this->actingAs($this->manager, 'sanctum')->postJson("/api/v1/staff/orders/{$order->uuid}/status", ['status' => 'on_the_way'])->assertOk();
        $order->refresh();
        $this->assertSame(['canceled'], $this->told($order, $this->owner), 'the code is asked of whoever carries it');
        $this->assertSame(['canceled'], $this->accepted($order, $this->owner));
        $this->assertSame(['delivered', 'canceled'], $this->told($order, $this->manager), 'whoever dispatches hands it over without the code');
        $this->assertSame($this->accepted($order, $this->manager), $this->told($order, $this->manager));

        // The app off again: the plain machine
        Feature::for($this->store)->deactivate(Features::COURIER_APP);
        $this->assertSame(['delivered', 'canceled'], $this->told($order, $this->owner));
    }

    /** The whole matrix in a store with both apps and the settings a store starts with, but room for cash (the next test). */
    #[DataProvider('roles')]
    public function test_with_the_courier_app_too_the_buttons_are_what_the_routes_take(UserRole $role): void
    {
        config(['courier.settings.cash_limit' => '100000000.00']);
        Feature::for($this->store)->activate(Features::COURIER_APP);
        $this->test_every_status_offered_is_accepted_and_none_that_is_accepted_is_missing($role);
    }

    /**
     * The one step that is a button and may be refused (docs/PHASE7_K2_PLAN.md, row 3): the courier's cash limit, 0 in a store that
     * set none. The staff see how much the courier has to hand in first, instead of a button that is gone without a word.
     */
    public function test_the_cash_limit_takes_no_button_away_and_the_route_says_what_is_due(): void
    {
        Feature::for($this->store)->activate(Features::COURIER_APP);
        $order = $this->makeOrder(OrderStatus::COURIER_ASSIGNED, ['order_type' => 'delivery', 'courier_id' => $this->courier->id]);
        $this->assertSame(['on_the_way', 'canceled'], $this->told($order, $this->manager));
        $this->postJson("/api/v1/staff/orders/{$order->uuid}/status", ['status' => 'on_the_way'])
            ->assertStatus(409)
            ->assertJsonPath('data.reason', 'cash_limit')
            ->assertJsonPath('data.due', DeliveryWriter::cashToCollect($order->refresh())->toString())
            ->assertJsonPath('data.courier_id', $this->courier->id);
        $this->assertSame(OrderStatus::COURIER_ASSIGNED, $order->refresh()->status);
    }

    /**
     * @return list<string>
     */
    private function told(Order $order, User $person): array
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs($person, 'sanctum')->getJson("/api/v1/staff/orders/{$order->uuid}")->assertOk()->json('data.next_statuses');
    }

    /**
     * What the route really does with every status there is, in the order the statuses are declared. Nothing of it stays.
     *
     * @return list<string>
     */
    private function accepted(Order $order, User $person): array
    {
        $accepted = [];
        foreach (OrderStatus::cases() as $to) {
            if ($to === $order->status) {
                continue; // The unchanged 200: no button
            }
            foreach ($to->isCancellation() ? ['customer_request', 'other'] : [null] as $reason) {
                DB::beginTransaction();
                $this->app['auth']->forgetGuards();
                $this->actingAs($person, 'sanctum');
                $answer = $to === OrderStatus::COURIER_ASSIGNED
                    ? $this->postJson("/api/v1/orders/{$order->uuid}/assign-courier", ['courier_id' => $this->courier->id])
                    : $this->postJson("/api/v1/staff/orders/{$order->uuid}/status", array_filter(['status' => $to->value, 'reason' => $reason]));
                DB::rollBack();
                $this->assertContains($answer->status(), [200, 403, 409, 422], $answer->content());
                if ($answer->status() === 200) {
                    $accepted[] = $to->value;
                }
            }
        }

        return array_values(array_unique($accepted));
    }
}
