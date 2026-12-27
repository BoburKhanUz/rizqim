<?php

namespace Tests\Feature\Courier;

use App\Enums\OrderStatus;
use App\Enums\UserRole;
use App\Models\Order;
use App\Models\OrderStatusHistory;
use App\Services\Admin\Orders\AdminOrderQuery;
use App\Services\Order\OwnerAnalyticsService;
use App\Services\Order\StaffOrderPresenter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Wave K0, review minor 1: a release writes a history row into `preparing` or `ready` (from `courier_assigned`). It is
 * not the moment the order started cooking or became ready: the staff board's kitchen times, the admin's "ready, no
 * courier" clock and the owner's average preparation time keep reading the real one. Only when the release is the
 * order's first `ready` (the kitchen finished while the courier waited) is it that moment.
 */
class HooksReleaseTimesTest extends TestCase
{
    use RefreshDatabase;
    use HooksFixtures;

    private Carbon $start;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpLifecycleStore();
        $this->start = Carbon::parse('2026-03-02 12:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function at(int $minutes): Carbon
    {
        Carbon::setTestNow($this->start->copy()->addMinutes($minutes));

        return Carbon::now();
    }

    /** Accepted at 0, cooking from 5. */
    private function cooking(): Order
    {
        $this->at(0);
        $order = $this->deliveryOrder(OrderStatus::PREPARING);
        OrderStatusHistory::create(['order_id' => $order->id, 'from_status' => 'new', 'status' => 'accepted']);
        $this->at(5);
        OrderStatusHistory::create(['order_id' => $order->id, 'from_status' => 'accepted', 'status' => 'preparing']);

        return $order;
    }

    private function bump(Order $order): void
    {
        $cook = $this->makeStaff(UserRole::COOK, $this->branch);
        $this->actingAs($cook, 'sanctum')->postJson("/api/v1/staff/orders/{$order->uuid}/items/{$order->items()->value('id')}/ready")->assertOk();
    }

    /** @return array<string, string|null> */
    private function boardTimes(Order $order): array
    {
        return array_map(fn ($time) => $time?->format('H:i'), app(StaffOrderPresenter::class)->times($order->fresh()->load('statusHistories')));
    }

    private function slaReadyAt(Order $order): string
    {
        $query = app(AdminOrderQuery::class);
        $row = $query->whereReadyWithoutCourier(Order::query()->whereKey($order->id))->sole();

        return Carbon::parse($row->getAttribute('sla_ready_at'))->format('H:i');
    }

    public function test_a_release_of_a_ready_order_does_not_move_its_ready_time(): void
    {
        $order = $this->cooking();
        $this->at(15);
        $this->bump($order);
        $this->at(20);
        $this->assign($order->refresh(), $this->courier);
        // Forty minutes later the courier gives it back
        $this->at(60);
        $this->statuses()->releaseCourier($order, $this->manager);

        $this->assertSame(OrderStatus::READY, $order->refresh()->status);
        $this->assertSame(['accepted_at' => '12:00', 'preparing_at' => '12:05', 'ready_at' => '12:15', 'closed_at' => null], $this->boardTimes($order));
        // The "ready, no courier" clock runs from when the food was ready, not from the release
        $this->assertSame('12:15', $this->slaReadyAt($order));
    }

    public function test_a_release_back_to_preparing_does_not_move_the_start_of_cooking(): void
    {
        $order = $this->cooking();
        $this->at(10);
        $this->assign($order, $this->courier);
        $this->at(40);
        $this->statuses()->releaseCourier($order, $this->manager);

        $this->assertSame(OrderStatus::PREPARING, $order->refresh()->status);
        $this->assertSame('12:05', $this->boardTimes($order)['preparing_at']);
        // Accepted at 12:00, cooking from 12:05: five minutes, not forty
        $times = app(OwnerAnalyticsService::class)->timesByBranch(\Illuminate\Support\Facades\DB::table('orders')->where('orders.id', $order->id));
        $this->assertSame(300, $times['totals']['average_prep_seconds']);
    }

    public function test_a_release_that_is_the_orders_first_ready_is_its_ready_time(): void
    {
        // The kitchen finished while the courier waited: no `ready` row but the release's
        $order = $this->cooking();
        $this->at(10);
        $this->assign($order, $this->courier);
        $this->at(15);
        $this->bump($order);
        $this->at(40);
        $this->statuses()->releaseCourier($order, $this->manager);

        $this->assertSame(OrderStatus::READY, $order->refresh()->status);
        $this->assertSame('12:40', $this->boardTimes($order)['ready_at']);
        $this->assertSame('12:40', $this->slaReadyAt($order));
    }
}
