<?php

namespace Tests\Feature\Courier;

use App\Domain\Courier\Cash\CourierCash;
use App\Domain\Courier\Cash\NullCashBook;
use App\Domain\Courier\Contracts\CourierCashBook;
use App\Domain\Courier\Models\CourierCashEntry;
use App\Domain\Courier\Enums\DeliveryEventSource;
use App\Domain\Courier\Models\Delivery;
use App\Domain\Courier\Models\DeliveryEvent;
use App\Domain\Courier\Staff\StaffDeliveries;
use App\Enums\OrderStatus;
use App\Enums\Permission;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\Auth\PermissionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\Support\CourierContract;
use Tests\TestCase;

/**
 * Phase 7, K1-S2 (docs/PHASE7_PLAN.md 7.3, 5.2): what the staff do with a delivery: the list, reassign, pickup, release,
 * a failed delivery, a hand-over without the code, food that came back.
 */
class DispatchDeliveriesTest extends TestCase
{
    use CourierAppFixtures;
    use DispatchRequests;
    use RefreshDatabase;

    private User $second;

    protected function setUp(): void
    {
        parent::setUp();
        $this->freezeSecond();
        $this->setUpCourierApp();
        $this->second = $this->makeStaff(UserRole::COURIER, $this->branch);
    }

    /** @return list<string> */
    private function listed(User $staff, array $query = []): array
    {
        return array_column($this->dispatch($staff, 'GET', 'deliveries' . ($query !== [] ? '?' . http_build_query($query) : ''))->assertOk()->json('data.deliveries'), 'uuid');
    }

    private function move(string $action, Delivery $delivery, array $body = [], ?User $staff = null): TestResponse
    {
        return $this->dispatch($staff ?? $this->manager, 'POST', "deliveries/{$delivery->uuid}/{$action}", $body);
    }

    /** The write's answer is the delivery as it is now, in the fixture's shape and with nothing else in it. */
    private function assertMoved(TestResponse $response, Delivery $delivery, string $state, string $fixture): void
    {
        $response->assertOk();
        CourierContract::assertMatches($fixture, $response->json());
        $delivery->refresh();
        $this->assertSame($state, $delivery->state->value);
        $this->assertSame(['uuid' => $delivery->uuid, 'state' => $state, 'version' => $delivery->version], $response->json('data'));
    }

    /** @return list<string> "type:source:actor" of the journal, from the $skip-th line on */
    private function journal(Delivery $delivery, int $skip = 0): array
    {
        return DeliveryEvent::query()->where('delivery_id', $delivery->id)->orderBy('id')->get()->skip($skip)
            ->map(fn (DeliveryEvent $event) => "{$event->type->value}:{$event->source->value}:{$event->actor_id}")->values()->all();
    }

    private function audited(string $action): AuditLog
    {
        return AuditLog::query()->where('action', $action)->orderByDesc('id')->first() ?? $this->fail("No audit row {$action}");
    }

    // --- the list

    public function test_the_list_is_the_stores_open_deliveries_with_the_customer_newest_first(): void
    {
        $phone = $this->phone($this->courier);
        $this->startShift($phone)->assertOk();
        $offered = $this->assigned();
        $away = $this->bring($phone, $this->assigned(), 'picked_up');
        $released = $this->assigned();
        $this->move('release', $released)->assertOk();
        $done = $this->bring($phone, $this->assigned(), 'picked_up');
        $this->assertSame('applied', $this->act($phone, 'delivered', $done)['status']);

        $answer = $this->dispatch($this->owner, 'GET', 'deliveries')->assertOk();

        CourierContract::assertMatches('dispatch.deliveries', $answer->json());
        $this->assertSame([$released->uuid, $away->uuid, $offered->uuid], array_column($answer->json('data.deliveries'), 'uuid'));
        $this->assertNull($answer->json('data.next_cursor'));
        $this->assertNull($answer->json('data.deliveries.0.courier'));
        $this->assertSame(['id' => $this->courier->id, 'name' => $this->courier->name], $answer->json('data.deliveries.2.courier'));
        // Staff read the customer of an offer as well, which its courier does not
        $this->assertSame($this->customer->phone, $answer->json('data.deliveries.2.customer.phone'));
        $this->assertSame('Amir Temur 1', $answer->json('data.deliveries.2.dropoff.address'));

        $this->assertSame([$done->uuid], $this->listed($this->owner, ['state' => 'delivered']));
        $this->assertSame([$away->uuid], $this->listed($this->owner, ['held' => 1]));
    }

    public function test_a_branch_bound_manager_lists_their_branch_and_nobody_lists_another_store(): void
    {
        $here = $this->assigned();
        $courier = $this->makeStaff(UserRole::COURIER, $this->otherBranch);
        $order = $this->deliveryOrder(OrderStatus::READY, ['branch_id' => $this->otherBranch->id]);
        $this->dispatchAssign($order, $courier, $this->owner);
        $there = $this->deliveryOf($order);

        $this->assertSame([$here->uuid], $this->listed($this->manager));
        $this->assertSame([$here->uuid], $this->listed($this->manager, ['branch_id' => $this->branch->id]));
        $this->assertSame([], $this->listed($this->manager, ['branch_id' => $this->otherBranch->id]));
        $this->assertSame([$there->uuid, $here->uuid], $this->listed($this->owner));
        $this->assertSame([$there->uuid], $this->listed($this->owner, ['branch_id' => $this->otherBranch->id]));

        $store = $this->makeStore('Boshqa');
        $this->courierApp(true, $store);
        $stranger = $this->makeStaff(UserRole::OWNER, null, $store);
        $this->assertSame([], $this->listed($stranger));
        $this->assertSame([], $this->listed($stranger, ['branch_id' => $this->branch->id]));
    }

    /** The order's page of the Mini App: its one delivery, whatever became of it. */
    public function test_the_list_of_one_order(): void
    {
        $phone = $this->phone($this->courier);
        $this->startShift($phone)->assertOk();
        $here = $this->assigned();
        $done = $this->bring($phone, $this->assigned(), 'picked_up');
        $this->assertSame('applied', $this->act($phone, 'delivered', $done)['status']);
        $order = $this->deliveryOrder(OrderStatus::READY, ['branch_id' => $this->otherBranch->id]);
        $this->dispatchAssign($order, $this->makeStaff(UserRole::COURIER, $this->otherBranch), $this->owner);
        $there = $this->deliveryOf($order);
        $of = fn (User $staff, string $uuid, array $more = []) => $this->listed($staff, ['order_uuid' => $uuid] + $more);

        CourierContract::assertMatches('dispatch.deliveries', $this->dispatch($this->manager, 'GET', "deliveries?order_uuid={$here->order->uuid}")->assertOk()->assertJsonPath('data.next_cursor', null)->json());
        $this->assertSame([$here->uuid], $of($this->manager, $here->order->uuid));
        $this->assertSame([$done->uuid], $of($this->manager, $done->order->uuid), 'also when it is over');
        $this->assertSame([], $of($this->manager, $done->order->uuid, ['state' => 'offered']), 'together with the other filters');
        $this->assertSame([], $of($this->manager, $this->deliveryOrder(OrderStatus::READY)->uuid), 'an order without a delivery');
        $this->assertSame([], $of($this->manager, $there->order->uuid), 'another branch');
        $this->assertSame([$there->uuid], $of($this->owner, $there->order->uuid));
        $this->dispatch($this->manager, 'GET', 'deliveries?order_uuid=12')->assertStatus(422);

        $store = $this->makeStore('Boshqa');
        $this->courierApp(true, $store);
        $this->assertSame([], $of($this->makeStaff(UserRole::OWNER, null, $store), $here->order->uuid), 'another store');
    }

    public function test_the_list_is_paged(): void
    {
        $all = [];
        for ($i = 0; $i < StaffDeliveries::PAGE + 2; $i++) {
            $order = $this->makeOrder(OrderStatus::ON_THE_WAY, ['courier_id' => $this->courier->id]);
            $all[] = Delivery::create(['store_id' => $this->store->id, 'branch_id' => $this->branch->id, 'order_id' => $order->id, 'courier_id' => $this->courier->id,
                'state' => 'picked_up', 'confirm_mode' => 'none', 'cash_to_collect' => '0.00'])->refresh()->uuid;
        }
        $first = $this->dispatch($this->manager, 'GET', 'deliveries')->assertOk();
        $second = $this->dispatch($this->manager, 'GET', 'deliveries?cursor=' . $first->json('data.next_cursor'))->assertOk();

        $this->assertCount(StaffDeliveries::PAGE, $first->json('data.deliveries'));
        $this->assertNull($second->json('data.next_cursor'));
        $this->assertSame(array_reverse($all), array_column([...$first->json('data.deliveries'), ...$second->json('data.deliveries')], 'uuid'));
        $this->dispatch($this->manager, 'GET', 'deliveries?cursor=yolgon')->assertStatus(422);
    }

    // --- reassign

    public function test_reassigning_before_the_pickup_offers_the_order_to_the_new_courier(): void
    {
        $phones = [$this->phone($this->courier), $this->phone($this->second)];
        array_map(fn (array $phone) => $this->startShift($phone)->assertOk(), $phones);
        $delivery = $this->bring($phones[0], $this->assigned(), 'accepted');
        $before = DeliveryEvent::query()->where('delivery_id', $delivery->id)->count();

        $this->assertMoved($this->move('reassign', $delivery, ['courier_id' => $this->second->id, 'version' => $delivery->version]), $delivery, 'offered', 'dispatch.reassign');

        $this->assertSame($this->second->id, $delivery->courier_id);
        $this->assertSame($this->second->id, (int) $delivery->order->courier_id);
        $this->assertSame(["reassigned:dispatch:{$this->manager->id}", "offered:dispatch:{$this->manager->id}"], $this->journal($delivery, $before));
        $this->assertSame([], $this->api($phones[0], 'GET', 'deliveries')->assertOk()->json('data.deliveries'));
        $audit = $this->audited('delivery.reassigned');
        $this->assertSame((int) $this->manager->id, (int) $audit->user_id);

        // The same courier again: nothing happens
        $version = $delivery->version;
        $this->assertMoved($this->move('reassign', $delivery, ['courier_id' => $this->second->id]), $delivery, 'offered', 'dispatch.reassign');
        $this->assertSame($version, $delivery->version);
    }

    public function test_a_released_delivery_is_given_to_a_courier(): void
    {
        $delivery = $this->assigned();
        $this->move('release', $delivery)->assertOk();

        $this->assertMoved($this->move('reassign', $delivery, ['courier_id' => $this->second->id]), $delivery, 'accepted', 'dispatch.reassign');
        $this->assertSame('courier_assigned', $delivery->order->refresh()->status->value);
    }

    public function test_reassigning_on_the_way_is_a_hand_over(): void
    {
        foreach (['picked_up', 'at_customer', 'failed'] as $state) {
            $phone = $this->phone($this->courier);
            $this->startShift($phone, ['takeover' => true])->assertOk();
            $delivery = $this->bring($phone, $this->assigned(), $state);

            $this->assertMoved($this->move('reassign', $delivery, ['courier_id' => $this->second->id]), $delivery, 'picked_up', 'dispatch.reassign');

            $this->assertTrue($delivery->handover_pending, $state);
            $this->assertSame([$this->second->id, $this->courier->id], [$delivery->courier_id, $delivery->cash_held_by]);
            $this->assertSame('on_the_way', $delivery->order->refresh()->status->value);
            $listed = collect($this->dispatch($this->manager, 'GET', 'deliveries')->json('data.deliveries'))->firstWhere('uuid', $delivery->uuid);
            $this->assertSame(['role' => 'from', 'name' => $this->courier->name, 'phone' => $this->courier->phone], $listed['handover']);
        }
    }

    public function test_nobody_who_may_not_or_will_not_deliver_is_given_the_order(): void
    {
        $this->settings(['max_active' => 1]);
        $phone = $this->phone($this->courier);
        $this->startShift($phone)->assertOk();
        $other = $this->makeStore('Boshqa');
        $refused = [
            'another store' => $this->makeStaff(UserRole::COURIER, null, $other),
            'another branch' => $this->makeStaff(UserRole::COURIER, $this->otherBranch),
            'a cook' => $this->makeStaff(UserRole::COOK, $this->branch),
            'blocked' => tap($this->makeStaff(UserRole::COURIER, $this->branch), fn (User $user) => $user->forceFill(['blocked_at' => now()])->save()),
            'a customer' => $this->customer,
            'full' => $this->second,
            'declined' => $this->courier,
        ];
        $this->assigned($this->second);
        $delivery = $this->assigned();
        $this->api($phone, 'POST', "deliveries/{$delivery->uuid}/decline", ['reason' => 'too_far'])->assertOk();
        $delivery->refresh();

        foreach ($refused as $why => $courier) {
            $answer = $this->move('reassign', $delivery, ['courier_id' => $courier->id]);
            $this->assertSame(422, $answer->status(), $why);
            $this->assertSame(CourierContract::response('dispatch.reassign.422.courier_unavailable'), $answer->json(), $why);
        }
        $this->assertSame('released', $delivery->refresh()->state->value);
    }

    // --- pickup, release

    public function test_the_staff_mark_an_order_picked_up(): void
    {
        $phone = $this->phone($this->courier);
        $this->startShift($phone)->assertOk();
        $delivery = $this->assigned();

        $this->assertMoved($this->move('pickup', $delivery, ['version' => $delivery->version]), $delivery, 'picked_up', 'dispatch.pickup');

        $this->assertSame('on_the_way', $delivery->order->refresh()->status->value);
        $this->assertSame($this->courier->id, $delivery->cash_held_by);
        $this->assertSame(["picked_up:dispatch:{$this->manager->id}"], $this->journal($delivery, 1));
        $this->move('pickup', $delivery)->assertStatus(409)->assertJsonPath('data.reason', 'invalid_state');
    }

    public function test_a_pickup_waits_for_the_kitchen_only_when_the_store_asks_and_can_say_ready(): void
    {
        $this->settings(['pickup_requires_ready' => true]);
        $order = $this->deliveryOrder(OrderStatus::PREPARING);
        $this->assign($order, $this->courier);
        $delivery = $this->deliveryOf($order);
        $this->kitchenDisplay();

        $answer = $this->move('pickup', $delivery)->assertStatus(409);
        $this->assertSame('not_ready', $answer->json('data.reason'));
        CourierContract::assertMatches('dispatch.pickup.409.not_ready', $answer->json());
        $this->assertSame('accepted', $delivery->refresh()->state->value);
    }

    /** Decision 2: a store where nobody ever says "ready" is not stuck with a setting that waits for it. */
    public function test_a_store_without_a_ready_step_never_waits_for_it(): void
    {
        $this->settings(['pickup_requires_ready' => true]);
        $cooking = function (): Delivery {
            $order = $this->deliveryOrder(OrderStatus::PREPARING);
            $this->assign($order, $this->courier);

            return $this->deliveryOf($order);
        };
        $this->move('pickup', $cooking())->assertOk();

        // A display of another branch, or one that was unpaired, says nothing here
        $display = $this->kitchenDisplay();
        $display->update(['branch_id' => $this->otherBranch->id]);
        $this->move('pickup', $cooking())->assertOk();
        $display->forceFill(['branch_id' => $this->branch->id, 'revoked_at' => now()])->save();
        $this->move('pickup', $cooking())->assertOk();

        // Somebody pressed "ready" in this branch: the step is in use, until nobody has for two weeks
        $this->setStatus($this->deliveryOrder(OrderStatus::PREPARING, [], 'ready'), $this->manager, 'ready')->assertOk();
        $this->move('pickup', $cooking())->assertStatus(409)->assertJsonPath('data.reason', 'not_ready');
        $this->travel(15)->days();
        $this->move('pickup', $cooking())->assertOk();
    }

    /** Risk X15: the order went to somebody else while the app was off; the staff move what the order says. */
    public function test_a_move_after_a_flag_gap_starts_from_the_order(): void
    {
        $other = $this->makeStaff(UserRole::COURIER, $this->branch);
        $delivery = $this->assigned();
        $this->courierApp(false);
        $this->app['auth']->forgetGuards();
        $this->assign($delivery->order->refresh(), $other);
        $this->courierApp(true);

        $this->move('pickup', $delivery)->assertOk();
        $this->assertSame([(int) $other->id, (int) $other->id, 'picked_up'], [(int) $delivery->refresh()->courier_id, (int) $delivery->cash_held_by, $delivery->state->value]);
    }

    public function test_the_staff_release_an_order_that_waits(): void
    {
        $delivery = $this->assigned();

        $this->assertMoved($this->move('release', $delivery, ['version' => $delivery->version]), $delivery, 'released', 'dispatch.release');
        $this->assertNull($delivery->courier_id);
        $this->assertSame(['ready', null], [$delivery->order->refresh()->status->value, $delivery->order->courier_id]);
        $this->assertSame(["released:dispatch:{$this->manager->id}"], $this->journal($delivery, 1));

        // Pressed again: the same answer
        $version = $delivery->version;
        $this->assertMoved($this->move('release', $delivery), $delivery, 'released', 'dispatch.release');
        $this->assertSame($version, $delivery->version);

        $away = $this->assigned();
        $this->move('pickup', $away)->assertOk();
        $answer = $this->move('release', $away)->assertStatus(409);
        $this->assertSame(CourierContract::response('dispatch.release.409.already_picked_up'), $answer->json());
    }

    // --- a failed delivery

    private function failed(): Delivery
    {
        $phone = $this->phone($this->courier);
        $this->startShift($phone, ['takeover' => true])->assertOk();

        return $this->bring($phone, $this->assigned(), 'failed');
    }

    public function test_the_staff_send_the_courier_again(): void
    {
        $delivery = $this->failed();
        $lines = DeliveryEvent::query()->where('delivery_id', $delivery->id)->count();

        $this->assertMoved($this->move('resolve-failure', $delivery, ['decision' => 'retry', 'version' => $delivery->version]), $delivery, 'picked_up', 'dispatch.resolve_failure');

        $this->assertSame([null, null, null, null], [$delivery->failed_at, $delivery->fail_reason, $delivery->fail_note, $delivery->arrived_at]);
        $this->assertSame($this->courier->id, $delivery->cash_held_by);
        $this->assertSame(["retried:dispatch:{$this->manager->id}"], $this->journal($delivery, $lines));
        $this->audited('delivery.failure_resolved');

        $answer = $this->move('resolve-failure', $delivery, ['decision' => 'retry'])->assertStatus(409);
        $this->assertSame(CourierContract::response('dispatch.resolve_failure.409.not_failed'), $answer->json());
    }

    public function test_the_staff_cancel_a_failed_delivery_and_the_food_comes_back(): void
    {
        $delivery = $this->failed();

        $this->assertMoved($this->move('resolve-failure', $delivery, ['decision' => 'cancel']), $delivery, 'canceled', 'dispatch.resolve_failure.cancel');

        $order = $delivery->order->refresh();
        $this->assertSame(['canceled', 'delivery_failed_absent'], [$order->status->value, $order->cancel_reason->value]);
        $this->assertTrue($delivery->return_pending);
        // The food is waste: nothing goes back to the stock
        $this->assertSame(8, (int) $this->variant->refresh()->stock);

        $named = $this->failed();
        $this->move('resolve-failure', $named, ['decision' => 'cancel', 'cancel_reason' => 'delivery_failed_refused'])->assertOk();
        $this->assertSame('delivery_failed_refused', $named->order->refresh()->cancel_reason->value);
    }

    public function test_each_decision_needs_its_own_permission(): void
    {
        $delivery = $this->failed();
        $permissions = app(PermissionService::class);
        $permissions->setOverride($this->store, UserRole::MANAGER, Permission::ORDERS_CANCEL, false);

        $answer = $this->move('resolve-failure', $delivery, ['decision' => 'cancel'])->assertStatus(403);
        $this->assertEquals(CourierContract::response('dispatch.resolve_failure.403.forbidden'), $answer->json());
        $this->assertSame('{}', json_encode(json_decode($answer->getContent())->data));
        $this->assertSame('failed', $delivery->refresh()->state->value);

        $permissions->setOverride($this->store, UserRole::MANAGER, Permission::ORDERS_CANCEL, true);
        $permissions->setOverride($this->store, UserRole::MANAGER, Permission::ORDERS_ASSIGN_COURIER, false);
        $this->move('resolve-failure', $delivery, ['decision' => 'retry'])->assertStatus(403);
        $this->assertSame('failed', $delivery->refresh()->state->value);
        $this->move('resolve-failure', $delivery, ['decision' => 'cancel'])->assertOk();
    }

    public function test_food_that_is_back_is_not_sent_again_only_cancelled(): void
    {
        $phone = $this->phone($this->courier);
        $this->startShift($phone)->assertOk();
        $delivery = $this->bring($phone, $this->assigned(), 'returned');

        $answer = $this->move('resolve-failure', $delivery, ['decision' => 'retry'])->assertStatus(409);
        $this->assertSame(CourierContract::response('dispatch.resolve_failure.409.already_returned'), $answer->json());

        $this->move('resolve-failure', $delivery, ['decision' => 'cancel'])->assertOk();
        $this->assertSame([false, 'canceled'], [$delivery->refresh()->return_pending, $delivery->state->value]);
    }

    // --- without the code

    public function test_an_order_is_handed_over_without_the_code_with_a_reason(): void
    {
        $this->codeMode();
        $delivery = $this->assigned();
        $this->move('override-confirm', $delivery, ['reason' => 'Mijoz kodni topa olmadi'])->assertStatus(409)->assertJsonPath('data.reason', 'invalid_state');
        $this->move('pickup', $delivery)->assertOk();
        $delivery->refresh();

        $this->assertMoved($this->move('override-confirm', $delivery, ['reason' => 'Mijoz kodni topa olmadi', 'version' => $delivery->version]), $delivery, 'delivered', 'dispatch.override_confirm');

        $this->assertSame(['override', 'delivered'], [$delivery->confirm_result->value, $delivery->order->refresh()->status->value]);
        $audit = $this->audited('delivery.override_confirmed');
        $this->assertSame('Mijoz kodni topa olmadi', $audit->payload_json['reason']);
        $answer = $this->move('override-confirm', $delivery, ['reason' => 'Yana bir marta'])->assertStatus(409);
        $this->assertSame(CourierContract::response('dispatch.override_confirm.409.final_state'), $answer->json());
        $this->move('reassign', $delivery, ['courier_id' => $this->second->id])->assertStatus(409)->assertExactJson(CourierContract::response('dispatch.reassign.409.final_state'));
        $this->move('release', $delivery)->assertStatus(409)->assertJsonPath('data.reason', 'final_state');
    }

    // --- food that came back

    public function test_the_staff_say_they_have_the_food_of_a_cancelled_order(): void
    {
        $delivery = $this->failed();
        $this->move('resolve-failure', $delivery, ['decision' => 'cancel'])->assertOk();
        $lines = DeliveryEvent::query()->where('delivery_id', $delivery->id)->count();

        $this->assertMoved($this->move('returned', $delivery, ['result' => 'received', 'note' => 'Sovuq']), $delivery, 'canceled', 'dispatch.returned');

        $this->assertSame([false, null, null], [$delivery->return_pending, $delivery->cash_held_by, $delivery->cash_held_amount]);
        $this->assertNotNull($delivery->returned_at);
        $this->assertSame(["return_confirmed:dispatch:{$this->manager->id}"], $this->journal($delivery, $lines));
        // The staff's words are in the delivery's journal, where an account erasure reaches them, and not in the security journal
        $this->assertEquals(['result' => 'received', 'note' => 'Sovuq'], DeliveryEvent::query()->where('delivery_id', $delivery->id)->orderByDesc('id')->first()->payload);
        $audit = $this->audited('delivery.returned')->payload_json;
        $this->assertSame(['received', false], [$audit['result'], array_key_exists('note', $audit)]);

        $answer = $this->move('returned', $delivery, ['result' => 'received'])->assertStatus(409);
        $this->assertSame(CourierContract::response('dispatch.returned.409.invalid_state'), $answer->json());
    }

    public function test_the_couriers_own_return_still_waits_for_the_staff_and_a_failed_delivery_can_come_back(): void
    {
        $phone = $this->phone($this->courier);
        $this->startShift($phone)->assertOk();
        $delivery = $this->bring($phone, $this->assigned(), 'returned');
        $at = $delivery->returned_at;
        $this->assertSame($this->courier->id, $delivery->cash_held_by);

        $this->travel(60)->seconds();
        $this->assertMoved($this->move('returned', $delivery, ['result' => 'received']), $delivery, 'failed', 'dispatch.returned');
        $this->assertNull($delivery->cash_held_by);
        $this->assertTrue($at->equalTo($delivery->returned_at), 'When the courier brought it back stays');

        // Nothing holds the shift open any more
        $this->dispatch($this->manager, 'POST', "couriers/{$this->courier->id}/shift/end")->assertOk();
    }

    public function test_only_food_that_is_out_comes_back_and_lost_food_is_a_debt_where_cash_is_kept(): void
    {
        $delivery = $this->assigned();
        $this->move('returned', $delivery, ['result' => 'received'])->assertStatus(409)->assertJsonPath('data.reason', 'invalid_state');
        $this->move('pickup', $delivery)->assertOk();
        $this->move('returned', $delivery, ['result' => 'received'])->assertStatus(409)->assertJsonPath('data.reason', 'invalid_state');

        // Where nobody keeps the couriers' cash it cannot be said; K2-S3 keeps it (Cash/CashLimitTest)
        $failed = $this->failed();
        $this->app->bind(CourierCashBook::class, NullCashBook::class);
        $lost = $this->move('returned', $failed, ['result' => 'lost', 'note' => "Yo'lda tushib qolgan"])->assertStatus(422);
        $this->assertSame(CourierContract::response('dispatch.returned.422.decision_not_allowed'), $lost->json());
        $this->app->bind(CourierCashBook::class, CourierCash::class);
        $this->move('returned', $failed, ['result' => 'lost', 'note' => "Yo'lda tushib qolgan"])->assertOk();
        $this->assertSame('goods_lost', CourierCashEntry::query()->sole()->type->value);
    }

    /** `times.returned_at` is written by both, so the answer says a loss by itself: `food_lost_at` */
    public function test_the_staff_read_whether_the_food_was_lost_or_came_back(): void
    {
        $row = fn (Delivery $delivery) => $this->dispatch($this->manager, 'GET', "deliveries?order_uuid={$delivery->order->uuid}")->assertOk()->json('data.deliveries.0');

        $back = $this->failed();
        $this->assertNull($row($back)['food_lost_at']);
        $this->move('returned', $back, ['result' => 'received'])->assertOk();
        $this->assertNotNull($row($back)['times']['returned_at']);
        $this->assertNull($row($back)['food_lost_at']);

        $lost = $this->failed();
        $this->move('returned', $lost, ['result' => 'lost', 'note' => "Yo'lda tushib qolgan"])->assertOk();
        $this->assertNotNull($row($lost)['times']['returned_at']);
        $this->assertSame($lost->refresh()->food_gone_at->toJSON(), $row($lost)['food_lost_at']);

        // The next courier is sent for new food: the lost one is not what the card is about any more, also when they come back without it
        $this->travel(60)->seconds();
        $this->move('reassign', $lost, ['courier_id' => $this->second->id])->assertOk();
        $this->assertNull($row($lost)['food_lost_at']);
        $lost->refresh()->forceFill(['state' => 'failed', 'failed_at' => now(), 'fail_reason' => 'absent'])->save();
        $this->move('returned', $lost, ['result' => 'received'])->assertOk();
        $this->assertNotNull($lost->refresh()->food_gone_at);
        $this->assertNull($row($lost)['food_lost_at']);
    }

    /** The courier said they brought it back, the staff could not find it: lost, though `returned_at` is the courier's */
    public function test_food_the_courier_said_was_back_can_still_be_lost(): void
    {
        $phone = $this->phone($this->courier);
        $this->startShift($phone)->assertOk();
        $delivery = $this->bring($phone, $this->assigned(), 'returned');
        $this->travel(60)->seconds();
        $this->move('returned', $delivery, ['result' => 'lost', 'note' => "Do'konda yo'q"])->assertOk();

        $this->assertNotNull($this->dispatch($this->manager, 'GET', "deliveries?order_uuid={$delivery->order->uuid}")->json('data.deliveries.0.food_lost_at'));
    }

    // --- every write

    public function test_a_page_that_is_behind_changes_nothing(): void
    {
        $delivery = $this->assigned();
        $seen = $delivery->version;
        $this->move('pickup', $delivery)->assertOk();
        $delivery->refresh();

        foreach ([
            'reassign' => ['courier_id' => $this->second->id], 'pickup' => [], 'release' => [], 'resolve-failure' => ['decision' => 'retry'],
            'override-confirm' => ['reason' => 'Mijoz oldi'], 'returned' => ['result' => 'received'],
        ] as $action => $body) {
            $answer = $this->move($action, $delivery, $body + ['version' => $seen])->assertStatus(409);
            CourierContract::assertMatches('dispatch.delivery.409.version_conflict', $answer->json());
            $this->assertSame(['reason' => 'version_conflict', 'version' => $delivery->version, 'state' => 'picked_up'], $answer->json('data'), $action);
        }
        $this->assertSame('picked_up', $delivery->refresh()->state->value);
    }

    public function test_another_stores_or_branchs_delivery_is_not_found(): void
    {
        $delivery = $this->assigned();
        $store = $this->makeStore('Boshqa');
        $this->courierApp(true, $store);
        $strangers = [$this->makeStaff(UserRole::OWNER, null, $store), $this->makeStaff(UserRole::MANAGER, $this->otherBranch)];

        foreach ($strangers as $stranger) {
            foreach ([
                'reassign' => ['courier_id' => $this->second->id], 'pickup' => [], 'release' => [], 'resolve-failure' => ['decision' => 'cancel'],
                'override-confirm' => ['reason' => 'Mijoz oldi'], 'returned' => ['result' => 'received'],
            ] as $action => $body) {
                $answer = $this->move($action, $delivery, $body, $stranger)->assertStatus(404);
                $this->assertSame(CourierContract::response('dispatch.delivery.404.not_found'), $answer->json(), $action);
            }
        }
        $this->assertSame('accepted', $delivery->refresh()->state->value);
    }

    public function test_the_same_request_twice_is_done_once(): void
    {
        $delivery = $this->assigned();
        $key = ['Idempotency-Key' => 'reassign-1'];
        $body = ['courier_id' => $this->second->id, 'version' => $delivery->version];

        $first = $this->dispatch($this->manager, 'POST', "deliveries/{$delivery->uuid}/reassign", $body, $key)->assertOk();
        $again = $this->dispatch($this->manager, 'POST', "deliveries/{$delivery->uuid}/reassign", $body, $key)->assertOk();

        $this->assertSame($first->json(), $again->json());
        $this->assertSame(1, DeliveryEvent::query()->where('delivery_id', $delivery->id)->where('type', 'reassigned')->where('source', DeliveryEventSource::DISPATCH->value)->count());
    }
}
