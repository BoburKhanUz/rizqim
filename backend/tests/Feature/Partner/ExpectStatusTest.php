<?php

namespace Tests\Feature\Partner;

use App\Domain\Courier\Enums\DeliveryState;
use App\Domain\Courier\Models\Delivery;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\UserRole;
use App\Features\Features;
use App\Models\Order;
use App\Models\OrderStatusHistory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Laravel\Pennant\Feature;
use Tests\Support\PartnerContract;
use Tests\TestCase;

/**
 * Phase 8, H1-S2 (docs/PHASE8_PLAN.md 4.3, 6.2): `expect_status` of POST /staff/orders/{uuid}/status: a decision made
 * on a screen that is out of date changes nothing. Without the field the route is what it was (StaffOrderApiTest and
 * every other test of it, none of which sends the field). Under concurrency: ExpectStatusConcurrencyTest.
 */
class ExpectStatusTest extends TestCase
{
    use PartnerFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpLifecycleStore();
    }

    private function change(Order $order, array $body): TestResponse
    {
        return $this->actingAs($this->manager, 'sanctum')->postJson("/api/v1/staff/orders/{$order->uuid}/status", $body);
    }

    public function test_an_order_that_moved_on_is_409_and_nothing_changes(): void
    {
        $order = $this->payThroughPaylov($this->makeOrder(OrderStatus::ACCEPTED));
        $before = [$order->fresh()->getAttributes(), $order->payments()->sole()->getAttributes(), $this->variant->fresh()->stock];

        $refused = $this->change($order, ['status' => 'canceled', 'reason' => 'out_of_stock', 'expect_status' => 'new'])->assertStatus(409);
        $this->assertSame(PartnerContract::response('orders.status.409.stale'), $refused->json());

        $this->assertEquals($before, [$order->fresh()->getAttributes(), $order->payments()->sole()->getAttributes(), $this->variant->fresh()->stock]);
        $this->assertSame(0, OrderStatusHistory::where('order_id', $order->id)->where('status', 'canceled')->count());
        // The same without the field is what it always was: cancelled, the money on its way back
        $this->change($order, ['status' => 'canceled', 'reason' => 'out_of_stock'])->assertOk();
        $this->assertSame(OrderStatus::CANCELED, $order->fresh()->status);
    }

    public function test_every_status_it_expects_wrongly_is_stale_and_the_right_one_goes_through(): void
    {
        foreach (OrderStatus::cases() as $expected) {
            $order = $this->makeOrder(OrderStatus::ACCEPTED);
            $response = $this->change($order, ['status' => 'preparing', 'expect_status' => $expected->value]);
            if ($expected === OrderStatus::ACCEPTED) {
                $this->assertSame('preparing', $response->assertOk()->json('data.status'));
            } else {
                $response->assertStatus(409)->assertJsonPath('data.reason', 'stale')->assertJsonPath('data.status', 'accepted');
                $this->assertSame(OrderStatus::ACCEPTED, $order->fresh()->status);
            }
        }
    }

    public function test_the_same_request_sent_again_stays_harmless(): void
    {
        $order = $this->makeOrder(OrderStatus::NEW);
        $accept = ['status' => 'accepted', 'expect_status' => 'new'];
        $first = $this->change($order, $accept)->assertOk()->json('message');
        // The answer was lost, or somebody else accepted it a moment earlier: the order is where the person wanted it
        $again = $this->change($order, $accept)->assertOk();
        $this->assertSame(['Buyurtma holati yangilandi.', 'Buyurtma allaqachon shu holatda.'], [$first, $again->json('message')]);
        $this->assertSame(1, OrderStatusHistory::where('order_id', $order->id)->where('status', 'accepted')->count());
    }

    public function test_stale_is_told_before_what_the_move_itself_would_be_refused_for(): void
    {
        $done = $this->makeOrder(OrderStatus::DELIVERED);
        $this->change($done, ['status' => 'canceled', 'reason' => 'other', 'expect_status' => 'ready'])->assertStatus(409)->assertJsonPath('data.status', 'delivered');
        $this->change($done, ['status' => 'canceled', 'reason' => 'other', 'expect_status' => 'delivered'])->assertStatus(422);
        // As every refusal of this route but the 409 and pos_order: no reason, an empty list
        $this->assertSame([], $this->change($done, ['status' => 'canceled', 'reason' => 'other'])->assertStatus(422)->json('data'));
        // Who may not see the order hears nothing of its status
        $elsewhere = $this->makeOrder(OrderStatus::ACCEPTED, ['branch_id' => $this->otherBranch->id]);
        $this->change($elsewhere, ['status' => 'preparing', 'expect_status' => 'new'])->assertNotFound();
    }

    public function test_an_empty_field_compares_nothing_and_an_unknown_status_is_422(): void
    {
        foreach ([null, ''] as $empty) {
            $this->change($this->makeOrder(OrderStatus::NEW), ['status' => 'accepted', 'expect_status' => $empty])->assertOk();
        }
        $order = $this->makeOrder(OrderStatus::NEW);
        foreach (['open', 7, ['new']] as $bad) {
            $this->change($order, ['status' => 'accepted', 'expect_status' => $bad])->assertStatus(422)->assertJsonValidationErrors('expect_status');
        }
        $this->assertSame([OrderStatus::NEW, PaymentStatus::PENDING], [$order->fresh()->status, $order->fresh()->payment_status]);
    }

    public function test_the_detail_names_who_accepted_only_in_a_store_with_the_app(): void
    {
        $order = $this->makeOrder(OrderStatus::NEW);
        $without = $this->change($order, ['status' => 'accepted'])->assertOk()->json('data');
        $this->assertArrayNotHasKey('accepted_by', $without);
        $show = fn (?Order $of = null) => $this->actingAs($this->owner, 'sanctum')->getJson('/api/v1/staff/orders/' . ($of ?? $order)->uuid)->assertOk()->json('data');
        $this->assertArrayNotHasKey('accepted_by', $show());

        $this->partnerApp(true);
        $this->assertSame(['id' => $this->manager->id, 'name' => $this->manager->name], $show()['accepted_by']);
        // The second person's accept: 200, and whose the order is
        $second = $this->actingAs($this->owner, 'sanctum')->postJson("/api/v1/staff/orders/{$order->uuid}/status", ['status' => 'accepted', 'expect_status' => 'new'])->assertOk();
        $this->assertSame($this->manager->name, $second->json('data.accepted_by.name'));
        // Nothing else of the answer differs (next_statuses: NextStatusesTest), and the list does not carry it
        $this->assertSame(array_keys($without), array_values(array_diff(array_keys($show()), ['accepted_by', 'next_statuses'])));
        $this->assertArrayNotHasKey('accepted_by', $this->getJson('/api/v1/staff/orders')->assertOk()->json('data.0'));

        // The system accepted it (paid online), or nobody did: null
        $paid = $this->makeOrder(OrderStatus::NEW);
        $this->assertNull($show($paid)['accepted_by']);
        app(\App\Services\Order\OrderStatusService::class)->transition($paid, OrderStatus::ACCEPTED, null);
        $this->assertNull($show($paid)['accepted_by']);
    }

    /** POST /orders/{uuid}/assign-courier compares the same way; its answer, and what it does without the field, stay. */
    public function test_a_courier_is_assigned_only_to_the_order_the_person_saw(): void
    {
        $assign = fn (Order $order, array $body) => $this->actingAs($this->manager, 'sanctum')->postJson("/api/v1/orders/{$order->uuid}/assign-courier", $body);
        $order = $this->makeOrder(OrderStatus::PREPARING, ['order_type' => 'delivery']);
        $mine = ['courier_id' => $this->courier->id];

        $refused = $assign($order, $mine + ['expect_status' => 'ready'])->assertStatus(409);
        $this->assertSame(['reason' => 'stale', 'status' => 'preparing', 'status_label' => OrderStatus::PREPARING->label()], $refused->json('data'));
        $this->assertSame([OrderStatus::PREPARING, null], [$order->refresh()->status, $order->courier_id]);

        $told = $assign($order, $mine + ['expect_status' => 'preparing'])->assertOk()->json();
        $this->assertSame([OrderStatus::COURIER_ASSIGNED, $this->courier->id], [$order->refresh()->status, (int) $order->courier_id]);
        // The answer was lost: asked again, the order is as the person wanted it
        $again = $assign($order, $mine + ['expect_status' => 'preparing'])->assertOk();
        $this->assertSame(array_keys($told['data']), array_keys($again->json('data')));

        // Another courier for an order somebody else gave away meanwhile: only when the person saw that
        $other = $this->makeStaff(\App\Enums\UserRole::COURIER, $this->branch);
        $assign($order, ['courier_id' => $other->id, 'expect_status' => 'preparing'])->assertStatus(409)->assertJsonPath('data.status', 'courier_assigned');
        $this->assertSame($this->courier->id, (int) $order->refresh()->courier_id);
        $assign($order, ['courier_id' => $other->id, 'expect_status' => 'courier_assigned'])->assertOk();
        $this->assertSame($other->id, (int) $order->refresh()->courier_id);

        // Without the field, or with an empty one, nothing is compared; the answer has the same keys
        foreach ([[], ['expect_status' => null], ['expect_status' => '']] as $nothing) {
            $plain = $assign($this->makeOrder(OrderStatus::READY, ['order_type' => 'delivery']), $mine + $nothing)->assertOk()->json();
            $this->assertSame([array_keys($told), array_keys($told['data'])], [array_keys($plain), array_keys($plain['data'])]);
        }
        $assign($this->makeOrder(OrderStatus::READY, ['order_type' => 'delivery']), $mine + ['expect_status' => 'cooked'])->assertStatus(422)->assertJsonValidationErrors(['expect_status']);
    }
    /** Phase 7 beside it: what is refused as stale gives nobody a delivery, and the lost answer asked again gives one. */
    public function test_with_the_courier_app_a_stale_assignment_makes_no_delivery(): void
    {
        $this->partnerApp(true);
        Feature::for($this->store)->activate(Features::COURIER_APP);
        $assign = fn (Order $order, array $body) => $this->actingAs($this->manager, 'sanctum')->postJson("/api/v1/orders/{$order->uuid}/assign-courier", $body);
        $order = $this->makeOrder(OrderStatus::READY, ['order_type' => 'delivery']);
        $mine = ['courier_id' => $this->courier->id];
        $written = fn () => [Delivery::query()->where('order_id', $order->id)->count(), DB::table('delivery_events')->where('store_id', $this->store->id)->count()];

        $assign($order, $mine + ['expect_status' => 'preparing'])->assertStatus(409)->assertJsonPath('data.reason', 'stale')->assertJsonPath('data.status', 'ready');
        $this->assertSame([0, 0], $written());

        $assign($order, $mine + ['expect_status' => 'ready'])->assertOk();
        // Nobody asks a courier who has no shift open: the delivery is theirs with the assignment
        $delivery = Delivery::query()->where('order_id', $order->id)->sole();
        $this->assertSame([DeliveryState::ACCEPTED, $this->courier->id], [$delivery->state, (int) $delivery->courier_id]);
        $once = $written();
        $assign($order, $mine + ['expect_status' => 'ready'])->assertOk();
        $this->assertSame($once, $written());

        // Somebody else gave it away meanwhile: the first courier keeps it
        $other = $this->makeStaff(UserRole::COURIER, $this->branch);
        $assign($order, ['courier_id' => $other->id, 'expect_status' => 'ready'])->assertStatus(409)->assertJsonPath('data.reason', 'stale');
        $this->assertSame([$once, $this->courier->id], [$written(), (int) $delivery->refresh()->courier_id]);
        $assign($order, ['courier_id' => $other->id, 'expect_status' => 'courier_assigned'])->assertOk();
        $this->assertSame($other->id, (int) $order->refresh()->courier_id);
    }
}
