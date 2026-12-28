<?php

namespace Tests\Feature\Courier;

use App\Domain\Courier\Contracts\DeliveryTracker;
use App\Enums\OrderStatus;
use App\Enums\UserRole;
use App\Features\Features;
use App\Models\Store;
use App\Services\Admin\Customers\UserBlocking;
use App\Services\Admin\System\FeatureFlagAdmin;
use App\Services\Auth\DeviceService;
use App\Services\Auth\TokenService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Phase 7, K1-S1: a store with the courier app switched off delivers exactly as before: not a row of the app's tables,
 * not a word of its refusals.
 */
class CourierFlagOffTest extends TestCase
{
    use RefreshDatabase;
    use CourierAppFixtures;
    use ScheduleEntries;

    public function test_with_the_flag_off_a_whole_delivery_writes_nothing_of_the_app(): void
    {
        $this->setUpLifecycleStore();
        // Settings a store left behind when it switched the app off
        $this->settings(['confirmation' => 'code', 'pickup_requires_ready' => true]);
        config(['courier.confirmation.code_key' => 'test-only']);
        $told = $this->notifier();
        $colleague = $this->makeStaff(UserRole::COURIER, $this->branch);

        // Picked automatically, off shift, from the kitchen: allowed as ever
        $auto = $this->deliveryOrder(OrderStatus::PREPARING);
        $this->setStatus($auto, $this->manager, 'on_the_way')->assertOk();
        $this->assertNotNull($auto->refresh()->courier_id);

        $order = $this->assign($this->deliveryOrder(OrderStatus::READY), $this->courier);
        $this->assign($order, $colleague);
        $this->setStatus($order, $colleague, 'on_the_way')->assertOk();
        $this->actingAs($colleague, 'sanctum')->postJson("/api/v1/orders/{$order->uuid}/complete")->assertOk();
        $canceled = $this->assign($this->deliveryOrder(OrderStatus::READY), $this->courier);
        $this->setStatus($canceled, $this->owner, 'canceled')->assertOk();
        $this->statuses()->releaseCourier($this->assign($this->deliveryOrder(OrderStatus::READY), $this->courier), $this->courier);

        foreach (['deliveries', 'delivery_events', 'delivery_declines', 'courier_ops', 'courier_shifts', 'courier_sync_issues'] as $table) {
            $this->assertSame(0, DB::table($table)->count(), $table);
        }
        $this->assertSame([], $told->getArrayCopy());
        $this->assertTrue($this->app->bound(DeliveryTracker::class));
    }

    /**
     * Another store's flag is another store's.
     */
    public function test_the_flag_of_one_store_changes_nothing_in_another(): void
    {
        $this->setUpLifecycleStore();
        $this->courierApp(true, $this->makeStore('Neighbour'));
        $order = $this->assign($this->deliveryOrder(OrderStatus::READY), $this->courier);
        $this->setStatus($order, $this->courier, 'on_the_way')->assertOk();
        $this->assertSame(0, DB::table('deliveries')->count());
    }

    /**
     * The flag is read once per store and request, before the order is locked: an order's move costs a store without the
     * app one indexed read.
     */
    public function test_the_flag_is_read_once_per_request_and_never_under_the_orders_lock(): void
    {
        $this->setUpLifecycleStore();
        $orders = [$this->deliveryOrder(OrderStatus::READY), $this->deliveryOrder(OrderStatus::READY)];
        $elsewhere = $this->makeStore('Neighbour');
        $seen = [];
        DB::listen(function ($query) use (&$seen) {
            if (str_contains($query->sql, 'from "features"')) {
                $seen[] = 'flag';
            } elseif (str_contains($query->sql, 'from "orders"') && str_ends_with($query->sql, 'for update')) {
                $seen[] = 'lock';
            }
        });
        foreach ([false, true] as $on) {
            if ($on) {
                $this->courierApp(true);
            }
            $this->app->forgetScopedInstances();
            $seen = [];
            foreach ([OrderStatus::COURIER_ASSIGNED, OrderStatus::ON_THE_WAY] as $to) {
                // Without a courier named the system looks for one: that asks for the flag too
                $this->statuses()->transition($orders[(int) $on], $to, $this->manager, $to === OrderStatus::COURIER_ASSIGNED ? ['courier_id' => $this->courier->id] : []);
            }
            $this->assertSame('flag', $seen[0]);
            $this->assertSame(1, array_count_values($seen)['flag'], $on ? 'on' : 'off');
            $this->assertGreaterThanOrEqual(2, array_count_values($seen)['lock']);
        }

        // Another store's is its own, and a switch in the same request is seen at once
        $read = fn (?Store $store = null) => Features::enabledInRequest(Features::COURIER_APP, (int) ($store ?? $this->store)->id);
        $this->assertSame([true, false], [$read(), $read($elsewhere)]);
        $this->courierApp(false);
        $this->courierApp(true, $elsewhere);
        $this->assertSame([false, true], [$read(), $read($elsewhere)]);
        app(FeatureFlagAdmin::class)->set($elsewhere, Features::COURIER_APP, false);
        $this->assertFalse($read($elsewhere));
        // And the next request or job reads again
        $this->assertFalse($read());
        DB::table('features')->where('name', Features::COURIER_APP)->update(['value' => 'true']);
        $this->assertFalse($read());
        $this->app->forgetScopedInstances();
        $this->assertTrue($read());
    }

    /** @return array<string, array{string}> */
    public static function ways(): array
    {
        return array_combine($ways = ['logout', 'logout-all', 'login phone', 'block', 'close sessions', 'device', 'removed', 'clock'], array_map(fn (string $way) => [$way], $ways));
    }

    /**
     * Review of K1-S2: a courier who signs out, is blocked, loses the phone or is removed keeps their orders, and so they do
     * when the clock runs. What is compared is the whole of the rows; the same test passes on the code before K1-S2.
     */
    #[DataProvider('ways')]
    public function test_with_the_flag_off_the_orders_stay_where_they_are_whatever_happens_to_the_courier(string $way): void
    {
        $this->setUpLifecycleStore();
        $told = $this->notifier();
        $phone = $this->phone($this->courier);
        $orders = [];
        foreach (['courier_assigned', 'on_the_way', 'delivered'] as $status) {
            $orders[] = $order = $this->assign($this->deliveryOrder(OrderStatus::READY), $this->courier);
            foreach (['on_the_way', 'delivered'] as $step) {
                if ($status !== 'courier_assigned' && ($step === 'on_the_way' || $status === 'delivered')) {
                    $this->setStatus($order, $this->courier, $step)->assertOk();
                }
            }
        }
        $rows = fn () => array_map(fn ($order) => [
            (array) DB::table('orders')->where('id', $order->id)->first(),
            DB::table('order_assignments')->where('order_id', $order->id)->orderBy('id')->get()->map(fn ($row) => (array) $row)->all(),
            DB::table('order_status_histories')->where('order_id', $order->id)->orderBy('id')->get()->map(fn ($row) => (array) $row)->all(),
        ], $orders);
        $before = $rows();
        $this->travel(20)->minutes();
        $this->app['auth']->forgetGuards();

        match ($way) {
            'logout', 'logout-all' => $this->withToken($phone['token'])->postJson("/api/v1/auth/{$way}")->assertOk(),
            'login phone' => app(TokenService::class)->revokeAppSessions($this->courier->refresh()),
            'block' => app(UserBlocking::class)->block($this->courier->refresh(), $this->owner, 'Sinov'),
            'close sessions' => app(UserBlocking::class)->closeSessions($this->courier->refresh()),
            'device' => app(DeviceService::class)->revoke($phone['device']->refresh(), $this->owner),
            'removed' => $this->actingAs($this->owner, 'sanctum')->deleteJson("/api/v1/owner/employees/{$this->courier->id}")
                ->assertOk()->assertExactJson(['success' => true, 'message' => "Xodim tizimdan o'chirildi.", 'data' => null]),
            'clock' => array_map(fn ($event) => $event->run($this->app), $this->scheduled('CheckUnacceptedAssignmentsJob')),
        };

        $this->assertSame($before, $rows());
        $this->assertSame([], $told->getArrayCopy());
        if ($way === 'removed') {
            $this->assertSame([UserRole::CUSTOMER, null, null], [$this->courier->refresh()->role, $this->courier->store_id, $this->courier->branch_id]);
        }
        foreach (['deliveries', 'courier_shifts'] as $table) {
            $this->assertSame(0, DB::table($table)->count(), $table);
        }
    }

    /** The app's own entries of the schedule find nothing to do in a store without it. */
    public function test_the_commands_of_the_app_touch_nothing_of_a_store_without_it(): void
    {
        $this->setUpLifecycleStore();
        $told = $this->notifier();
        $order = $this->assign($this->deliveryOrder(OrderStatus::READY), $this->courier);
        $before = (array) DB::table('orders')->where('id', $order->id)->first();
        $this->travel(20)->hours();
        foreach (['courier:offers-expire', 'courier:cards-sweep', 'courier:shifts-sweep', 'courier:prune'] as $command) {
            $this->artisan($command)->assertSuccessful();
        }
        $this->assertSame($before, (array) DB::table('orders')->where('id', $order->id)->first());
        $this->assertSame([], $told->getArrayCopy());
    }
}
