<?php

namespace Tests\Feature\Fleet;

use App\Domain\Courier\Enums\CourierKind;
use App\Domain\Courier\Models\CourierSyncIssue;
use App\Domain\Courier\Models\Delivery;
use App\Domain\Fleet\Enums\FleetOffer;
use App\Domain\Fleet\FleetAssignments;
use App\Domain\Fleet\Models\FleetEntry;
use App\Domain\Pos\Brands\ChannelRevenueReport;
use App\Enums\OrderStatus;
use App\Enums\UserRole;
use App\Models\Order;
use App\Models\OrderStatusHistory;
use App\Models\Payment;
use App\Models\Store;
use App\Models\User;
use App\Services\Finance\Reports\MonthlyRevenueReport;
use App\Services\Order\OrderStatusService;
use App\Services\Order\OrderTransitionException;
use App\Support\Money;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * An order from the offer to the money, by the routes themselves: 100 000 of food, a fee of 12 000, 10% commission, 85% of the fee the
 * courier's. In a store with the courier app and in one without it: whose courier it is decides, not the store's flag.
 */
class FleetChainTest extends TestCase
{
    use FleetFixtures;
    use FleetLedgerFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->freezeSecond();
        $this->setUpFleet();
    }

    /** @return array<string, array{0: bool}> */
    public static function stores(): array
    {
        return ['with the courier app' => [false], 'without it' => [true]];
    }

    private function priced(bool $elsewhere, OrderStatus $status = OrderStatus::PREPARING): Order
    {
        $order = $this->rizqimOrder($status, $elsewhere, [
            'total_price' => '112000.00', 'delivery_price' => '12000.00', 'commission_rate' => '10.00', 'commission_amount' => '10000.00',
            'commission_channel' => 'rizqim_courier', 'payment_owner' => 'PLATFORM', 'delivery_fee_breakdown' => ['delivery_by' => 'rizqim', 'courier_share' => '85.00'],
        ]);
        Payment::create(['order_id' => $order->id, 'store_id' => $order->store_id, 'provider' => 'click', 'amount' => '112000.00', 'status' => 'paid', 'paid_at' => now()]);

        return $order;
    }

    /** The shop's person of the order's store */
    private function staffOf(bool $elsewhere): User
    {
        return $elsewhere ? $this->otherOwner : $this->owner;
    }

    private function toStore(bool $elsewhere, string $path, array $body = []): TestResponse
    {
        $this->app['auth']->forgetGuards();
        $this->flushHeaders();

        return $this->actingAs($this->staffOf($elsewhere)->fresh(), 'sanctum')->postJson("/api/v1/{$path}", $body, ['Idempotency-Key' => (string) Str::uuid()]);
    }

    private function entry(Order $order): FleetEntry
    {
        return FleetEntry::query()->where('order_id', $order->id)->sole();
    }

    #[DataProvider('stores')]
    public function test_from_the_offer_to_the_money(bool $elsewhere): void
    {
        $order = $this->priced($elsewhere, OrderStatus::READY);
        $delivery = $this->taken($order);
        $this->assertSame(['courier_assigned', 'accepted'], [$order->refresh()->status->value, $delivery->state->value]);
        $this->assertSame('10200.00', $this->fleet($this->rizqimPhone, 'GET', "deliveries/{$delivery->uuid}")->assertOk()->json('data.earning'), 'what the way will bring');
        $delivery = $this->carried($delivery, 'delivered');
        $order->refresh();
        $this->assertSame(['delivered', 'delivered', null, 'fleet'], [$order->status->value, $delivery->state->value, $order->settlement_error, $delivery->courier_kind->value]);
        $this->assertSame(['90000.00', '10200.00', '11800.00'], $this->sides($order));
        $this->assertSame([$this->rizqim->id, FleetEntry::DELIVERY, '10200.00', '1800.00'], [$this->entry($order)->courier_id, $this->entry($order)->type, $delivery->courier_pay, $delivery->platform_part]);
        $this->assertSame('10200.00', $this->fleet($this->rizqimPhone, 'GET', 'deliveries?scope=history')->assertOk()->json('data.deliveries.0.earning'));
    }

    #[DataProvider('stores')]
    public function test_nobody_took_it_at_the_door(bool $elsewhere): void
    {
        $order = $this->priced($elsewhere);
        $delivery = $this->carried($this->taken($order), 'returned');
        $this->assertSame('10200.00', $this->fleet($this->rizqimPhone, 'GET', "deliveries/{$delivery->uuid}")->assertOk()->json('data.earning'));
        if ($elsewhere) {
            // Without the pages of the courier app: the team's console, or the store with a reason of its own
            app(OrderStatusService::class)->transition($order->refresh(), OrderStatus::CANCELED, $this->otherOwner, ['cancel_reason' => 'delivery_failed_absent']);
        } else {
            $this->toStore(false, "dispatch/deliveries/{$delivery->uuid}/resolve-failure", ['decision' => 'cancel'])->assertOk();
        }
        $delivery->refresh();
        $this->assertSame(['canceled', 'canceled'], [$order->refresh()->status->value, $delivery->state->value]);
        $this->assertSame([[], '10200.00', '-10200.00'], [$this->rows($order), $this->earned($order)->toString(), $delivery->platform_part]);
        $this->assertSame([$this->rizqim->id, FleetEntry::FAILED_TRIP], [$this->entry($order)->courier_id, $this->entry($order)->type]);
        $this->assertSame('10200.00', $this->fleet($this->rizqimPhone, 'GET', 'earnings')->assertOk()->json('data.total'));
        $this->assertNull(app(FleetAssignments::class)->live((int) $this->rizqim->id));

        // Another reason, given while the food was on its way: the way was made all the same
        $order = $this->priced($elsewhere);
        $this->carried($this->taken($order), 'picked_up');
        $this->toStore($elsewhere, "orders/{$order->uuid}/status", ['status' => 'canceled', 'reason' => 'other'])->assertOk();
        $this->assertSame([[], '10200.00'], [$this->rows($order), $this->earned($order)->toString()]);
    }

    /** The reasons of the door are of an order somebody brings to a door: RIZQIM's courier does, in any store. */
    public function test_the_reasons_of_the_door_stay_shut_for_a_store_without_the_app(): void
    {
        $order = $this->deliveryOrder(OrderStatus::ON_THE_WAY, ['store_id' => $this->other->id, 'branch_id' => $this->elsewhere->id, 'payment_method' => 'click', 'payment_status' => 'paid']);
        $this->expectException(OrderTransitionException::class);
        app(OrderStatusService::class)->transition($order, OrderStatus::CANCELED, $this->otherOwner, ['cancel_reason' => 'delivery_failed_absent']);
    }

    #[DataProvider('stores')]
    public function test_the_store_does_not_take_over_food_that_is_on_its_way(bool $elsewhere): void
    {
        $own = $this->makeStaff(UserRole::COURIER, $elsewhere ? $this->elsewhere : $this->branch, $elsewhere ? $this->other : $this->store);
        if (!$elsewhere) {
            $this->startShift($this->phone($own))->assertOk();
        }
        $order = $this->priced($elsewhere, OrderStatus::READY);
        $delivery = $this->taken($order);
        foreach ([null, 'picked_up', 'arrived', 'failed'] as $op) {
            if ($op !== null) {
                $this->travel(601)->seconds();
                $this->assertSame('applied', $this->did($this->rizqimPhone, $op, $delivery, $op === 'failed' ? ['reason' => 'absent'] : [])['status']);
            }
            if (!$elsewhere) {
                $answer = $this->toStore(false, "dispatch/deliveries/{$delivery->uuid}/reassign", ['courier_id' => $own->id])->assertStatus(409);
                $this->assertStringContainsString('fleet_courier', (string) $answer->getContent(), $op ?? 'accepted');
            }
            // Of an order on its way this route knows no courier to change to
            $answer = $this->toStore($elsewhere, "orders/{$order->uuid}/assign-courier", ['courier_id' => $own->id]);
            $this->assertContains($answer->getStatusCode(), $op === null ? [409] : [409, 422], (string) $answer->getContent());
            // Whatever way there is or will be: the service all of them go by
            try {
                app(OrderStatusService::class)->transition($order->refresh(), $order->status, $this->staffOf($elsewhere), ['courier_id' => $own->id, 'reassign_on_the_way' => true]);
                $this->fail('taken over: ' . ($op ?? 'accepted'));
            } catch (OrderTransitionException $e) {
                $this->assertSame('fleet_courier', $e->reason, $op ?? 'accepted');
            }
            $this->assertSame([$this->rizqim->id, 'fleet'], [$delivery->refresh()->courier_id, $delivery->courier_kind->value]);
        }
        $this->assertSame(0, FleetEntry::query()->count());
    }

    /** "Delivered by my courier", said of an order that RIZQIM's courier has with them: StaffIssues. */
    public function test_an_issue_does_not_take_it_over_either(): void
    {
        $phone = $this->phone($this->courier);
        $this->startShift($phone)->assertOk();
        $order = $this->priced(false, OrderStatus::READY);
        $this->assign($order, $this->courier);
        $delivery = $this->deliveryOf($order);
        $this->api($phone, 'POST', "deliveries/{$delivery->uuid}/accept")->assertOk();
        $before = now();
        $this->travel(60)->seconds();
        $this->toStore(false, "dispatch/deliveries/{$delivery->uuid}/release")->assertOk();
        $this->carried($this->taken($order->refresh()), 'picked_up');
        $this->act($phone, 'delivered', $delivery, [], $before->addSeconds(30), offline: true);
        $issue = CourierSyncIssue::query()->where('delivery_id', $delivery->id)->sole();

        $answer = $this->toStore(false, "dispatch/issues/{$issue->uuid}/resolve", ['decision' => 'mark_delivered'])->assertStatus(409);
        $this->assertStringContainsString('fleet_courier', (string) $answer->getContent());
        $this->assertSame(['on_the_way', $this->rizqim->id, 0], [$order->refresh()->status->value, $delivery->refresh()->courier_id, FleetEntry::query()->count()]);
        foreach (['arrived', 'delivered'] as $op) {
            $this->assertSame('applied', $this->did($this->rizqimPhone, $op, $delivery)['status']);
        }
        $this->assertSame(['90000.00', '10200.00', '11800.00'], $this->sides($order));
    }

    #[DataProvider('stores')]
    public function test_food_that_came_back_may_be_carried_by_the_store(bool $elsewhere): void
    {
        $own = $this->makeStaff(UserRole::COURIER, $elsewhere ? $this->elsewhere : $this->branch, $elsewhere ? $this->other : $this->store);
        if (!$elsewhere) {
            $this->startShift($this->phone($own))->assertOk();
        }
        foreach (['delivered', 'canceled'] as $end) {
            $order = $this->priced($elsewhere);
            $delivery = $this->carried($this->taken($order), 'returned');
            $this->assertNotNull($delivery->returned_at);
            if (!$elsewhere) {
                // Where the staff can say that they have it, they do
                $this->toStore(false, "dispatch/deliveries/{$delivery->uuid}/reassign", ['courier_id' => $own->id])->assertStatus(409);
                $this->toStore(false, "dispatch/deliveries/{$delivery->uuid}/returned", ['result' => 'received'])->assertOk();
            }
            app(OrderStatusService::class)->transition($order->refresh(), $order->status, $this->staffOf($elsewhere), ['courier_id' => $own->id, 'reassign_on_the_way' => true]);
            $delivery->refresh();
            $this->assertSame([CourierKind::OWN, $own->id, '10200.00', '-10200.00'], [$delivery->courier_kind, $delivery->courier_id, $delivery->courier_pay, $delivery->platform_part]);
            $this->assertSame([$this->rizqim->id, FleetEntry::FAILED_TRIP], [$this->entry($order)->courier_id, $this->entry($order)->type]);

            app(OrderStatusService::class)->transition($order->refresh(), OrderStatus::from($end), $this->staffOf($elsewhere), $end === 'canceled' ? ['cancel_reason' => 'delivery_failed_absent'] : []);
            // The store's fee when it brought it; the first courier is paid once either way
            $this->assertSame($end === 'delivered' ? '102000.00' : '0.00', $this->rowsOf($order->refresh())->toString());
            $this->assertSame([$end, $end, '10200.00'], [$order->status->value, $delivery->refresh()->state->value, $this->earned($order)->toString()]);
            // Free for the next one
            $this->assertNull(app(FleetAssignments::class)->live((int) $this->rizqim->id));
        }
    }

    /** Asked in vain: the store without the app carries it as it always did, and the delivery says so. */
    public function test_a_store_without_the_app_carries_what_nobody_took(): void
    {
        $this->work()->assertOk();
        $own = $this->makeStaff(UserRole::COURIER, $this->elsewhere, $this->other);
        $order = $this->priced(true, OrderStatus::READY);
        $this->assertSame(FleetOffer::OFFERED, $this->offer($order));
        app(FleetAssignments::class)->release($order);
        $this->toStore(true, "orders/{$order->uuid}/assign-courier", ['courier_id' => $own->id])->assertOk();
        foreach (['on_the_way', 'delivered'] as $status) {
            $this->toStore(true, "orders/{$order->uuid}/status", ['status' => $status])->assertOk();
        }
        $delivery = $this->deliveryOf($order);
        $this->assertSame(['delivered', CourierKind::OWN, $own->id, null], [$delivery->state->value, $delivery->courier_kind, $delivery->courier_id, $delivery->courier_pay]);
        $this->assertSame(['102000.00', '0.00', '10000.00'], $this->sides($order->refresh()));

        // Nobody was asked at all: no row is made
        $order = $this->priced(true, OrderStatus::READY);
        $this->toStore(true, "orders/{$order->uuid}/assign-courier", ['courier_id' => $own->id])->assertOk();
        $this->assertNull($this->deliveryOf($order));
    }

    /** Switched off while the food is on its way: the order ends as it began. */
    #[DataProvider('stores')]
    public function test_switched_off_on_the_way(bool $elsewhere): void
    {
        $order = $this->priced($elsewhere);
        $delivery = $this->carried($this->taken($order), 'picked_up');
        config(['fleet.enabled' => false]);
        $this->toStore($elsewhere, "orders/{$order->uuid}/status", ['status' => 'delivered'])->assertOk();
        $this->assertSame('delivered', $delivery->refresh()->state->value);
        $this->assertSame(['90000.00', '10200.00', '11800.00'], $this->sides($order->refresh()));
    }

    // --- What is read of it

    private function net(Store $store): string
    {
        $day = now('Asia/Tashkent')->toDateString();

        return app(ChannelRevenueReport::class)->build($store, null, $day, $day)['totals']['net'];
    }

    /** What the store's own report leaves it is what the ledger does. */
    public function test_the_stores_report_by_channel_knows_whose_the_fee_is(): void
    {
        $order = $this->priced(false);
        $this->carried($this->taken($order), 'delivered');
        $this->assertSame('90000.00', $this->net($this->store));
        $this->giveBack($order->refresh(), '112000', null, true);
        $this->assertSame(['refunded', '90000.00'], [$order->refresh()->status->value, $this->net($this->store)]);

        // As any order given back, the store's: its report counts the commission of one (its ledger does not)
        $order = $this->priced(true);
        $this->carried($this->taken($order), 'delivered');
        $this->giveBack($order->refresh(), '112000');
        $this->assertSame('-10000.00', $this->net($this->other));
    }

    public function test_the_note_a_store_reads_says_nothing_of_rizqims_loss(): void
    {
        foreach ([[['112000', null, true]], [['112000', null, false]], [['50000', 'goods', true], ['62000', null, true]]] as $refunds) {
            $order = $this->priced(false);
            $this->carried($this->taken($order), 'delivered');
            foreach ($refunds as [$amount, $kind, $fault]) {
                $this->giveBack($order->refresh(), $amount, $kind, $fault);
            }
            $this->assertStringNotContainsString('RIZQIM hisobidan', OrderStatusHistory::query()->where('order_id', $order->id)->pluck('notes')->implode("\n"));
        }
        $this->app['auth']->forgetGuards();
        $this->flushHeaders();
        $this->assertStringNotContainsString('RIZQIM hisobidan', (string) $this->actingAs($this->owner->fresh(), 'sanctum')->getJson('/api/v1/orders')->assertOk()->getContent());
    }

    /** However the fault is given back, whole or in parts, RIZQIM's month says what the ledger does. */
    public function test_the_kept_commission_is_the_same_in_the_ledger_and_the_month(): void
    {
        foreach ([[['112000', null, true]], [['100000', 'goods', true], ['12000', 'delivery_fee', true]], [['50000', 'goods', false], ['62000', null, true]],
            [['50000', 'goods', true], ['62000', null, true]], [['50000', 'goods', true], ['62000', null, false]]] as $refunds) {
            $order = $this->priced(false);
            $this->carried($this->taken($order), 'delivered');
            foreach ($refunds as [$amount, $kind, $fault]) {
                $this->giveBack($order->refresh(), $amount, $kind, $fault);
            }
            if ($order->refresh()->status === OrderStatus::DELIVERED) {
                // Everything went back in parts, and the order is closed as refunded after them
                app(OrderStatusService::class)->refund($order, null, 'Yopildi');
            }
            $this->assertSame('refunded', $order->refresh()->status->value);
            $orders[] = $order;
            $this->assertSame(Money::sum(...array_map(fn (Order $one) => $this->platformOf($one), $orders))->toString(),
                app(MonthlyRevenueReport::class)->build(now('Asia/Tashkent')->format('Y-m'))['totals']['net']->toString(), (string) json_encode($refunds));
        }
    }

    // --- GET /fleet/courier/earnings

    public function test_the_couriers_earnings_by_day(): void
    {
        $this->travelTo(\Illuminate\Support\Carbon::parse('2027-03-01 18:30:00', 'UTC'));
        $this->rizqimPhone = $this->phone($this->rizqim);
        $this->carried($this->taken($this->priced(false)), 'delivered');
        $second = $this->phone($this->fleetCourier());
        $this->carried($this->taken($this->priced(false), $second), 'delivered', $second);
        // Midnight in Tashkent is 19:00 UTC
        $this->travelTo(\Illuminate\Support\Carbon::parse('2027-03-01 19:05:00', 'UTC'));
        $this->carried($this->taken($this->priced(true)), 'delivered');
        $failed = $this->priced(true);
        $this->carried($this->taken($failed), 'returned');
        app(OrderStatusService::class)->transition($failed->refresh(), OrderStatus::CANCELED, null, ['cancel_reason' => 'delivery_failed_absent']);

        $this->assertSame([
            'total' => '30600.00', 'paid' => '0.00', 'unpaid' => '30600.00', 'deliveries' => 2, 'cash_collected' => '0.00',
            'days' => [['date' => '2027-03-01', 'deliveries' => 1, 'amount' => '10200.00'], ['date' => '2027-03-02', 'deliveries' => 1, 'amount' => '20400.00']],
        ], $this->fleet($this->rizqimPhone, 'GET', 'earnings')->assertOk()->json('data'));
        $this->assertSame(['20400.00', 1], array_values(array_intersect_key($this->fleet($this->rizqimPhone, 'GET', 'earnings?from=2027-03-02&to=2027-03-02')->assertOk()->json('data'), ['total' => 1, 'deliveries' => 1])));
        $this->assertSame(['total' => '0.00', 'paid' => '0.00', 'unpaid' => '0.00', 'deliveries' => 0, 'cash_collected' => '0.00', 'days' => []], $this->fleet($this->rizqimPhone, 'GET', 'earnings?from=2027-01-01&to=2027-01-02')->assertOk()->json('data'));
        $this->fleet($this->rizqimPhone, 'GET', 'earnings?from=2026-01-01&to=2027-03-02')->assertStatus(422);
        $this->fleet($this->phone($this->fleetCourier(false)), 'GET', 'earnings')->assertStatus(403)->assertJsonPath('data.reason', 'fleet_not_approved');
        config(['fleet.enabled' => false]);
        $this->fleet($this->rizqimPhone, 'GET', 'earnings')->assertNotFound();
    }

    public function test_an_order_cancelled_before_the_pickup_brings_nothing(): void
    {
        $order = $this->priced(false);
        $delivery = $this->taken($order);
        app(OrderStatusService::class)->transition($order->refresh(), OrderStatus::CANCELED, null, ['cancel_reason' => 'other']);
        $this->assertSame([null, 0], [$this->fleet($this->rizqimPhone, 'GET', "deliveries/{$delivery->uuid}")->assertOk()->json('data.earning'), Delivery::query()->whereNotNull('courier_pay')->count()]);
    }
}
