<?php

namespace Tests\Feature\Fleet;

use App\Domain\Courier\Enums\DeliveryEventType;
use App\Domain\Courier\Models\CourierSyncIssue;
use App\Domain\Courier\Models\DeliveryDecline;
use App\Domain\Fleet\Events\FleetCourierGone;
use App\Domain\Fleet\Enums\FleetOffer;
use App\Domain\Fleet\FleetAssignments;
use App\Domain\Fleet\FleetCouriers;
use App\Domain\Fleet\Models\FleetAssignment;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\UserRole;
use App\Services\Auth\TokenService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Courier\DispatchMessageFixtures;
use Tests\TestCase;

/**
 * Stage 2 of docs/PHASE8_COURIERS_PLAN.md, 5: what whoever looks for a courier calls (FleetAssignments::offer, release, drop,
 * tick), and what the store and a block do to an order that is with one.
 */
class FleetAssignmentsTest extends TestCase
{
    use DispatchMessageFixtures;
    use FleetFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpFleet();
    }

    private function fleetwork(): FleetAssignments
    {
        return app(FleetAssignments::class);
    }

    /** @return array<string, array{array<string, mixed>, 1?: OrderStatus}> */
    public static function notTheirs(): array
    {
        return [
            'cash' => [['payment_method' => 'cash', 'payment_status' => 'pending']],
            'cash, marked paid' => [['payment_method' => 'cash']],
            'online, not paid' => [['payment_status' => 'pending']],
            'paid back' => [['payment_status' => PaymentStatus::REFUNDED]],
            'the store brings it' => [['delivery_by' => null]],
            'collected by the customer' => [['order_type' => 'pickup']],
            'not accepted by the store' => [[], OrderStatus::NEW],
            'over' => [[], OrderStatus::DELIVERED],
            'cancelled' => [[], OrderStatus::CANCELED],
        ];
    }

    /** @param array<string, mixed> $attributes */
    #[DataProvider('notTheirs')]
    public function test_only_a_paid_order_that_rizqim_brings_is_offered(array $attributes, OrderStatus $status = OrderStatus::PREPARING): void
    {
        $this->work()->assertOk();
        $order = $this->rizqimOrder($status, false, array_diff_key($attributes, ['delivery_by' => 1]));
        if (array_key_exists('delivery_by', $attributes)) {
            $order->forceFill($attributes)->save();
        }
        $this->assertSame(FleetOffer::ORDER_REFUSED, $this->offer($order));
        $this->assertSame([0, 'offered'], [FleetAssignment::query()->count(), $this->deliveryOf($order)?->state->value ?? 'offered']);
    }

    /** Unpaid between the offer and the answer (a payment taken back): not theirs any more. */
    public function test_cash_after_the_offer_is_refused_at_the_acceptance(): void
    {
        $this->work()->assertOk();
        $order = $this->rizqimOrder();
        $this->offer($order);
        $order->forceFill(['payment_method' => 'cash'])->save();
        $this->fleet($this->rizqimPhone, 'POST', "deliveries/{$this->deliveryOf($order)->uuid}/accept")->assertStatus(409)->assertJsonPath('data.reason', 'not_assigned');
        $this->assertNull($order->refresh()->courier_id);
    }

    public function test_only_an_approved_courier_on_shift_with_no_order_is_asked(): void
    {
        $order = $this->rizqimOrder();
        $this->assertSame(FleetOffer::COURIER_REFUSED, $this->offer($order), 'not on shift');
        $this->assertSame(FleetOffer::COURIER_REFUSED, $this->offer($order, $this->courier), "a store's own");
        $this->work()->assertOk();
        $this->assertSame(FleetOffer::OFFERED, $this->offer($order));
        $this->assertSame(FleetOffer::ORDER_REFUSED, $this->offer($order), 'asked already');
        $this->assertSame(FleetOffer::COURIER_REFUSED, $this->offer($this->rizqimOrder()), 'busy');
        $this->assertSame(FleetOffer::COURIER_REFUSED, $this->offer($this->rizqimOrder(OrderStatus::PREPARING, true)), 'busy, another store');

        $second = $this->phone($this->fleetCourier());
        $this->work($second)->assertOk();
        $this->travel((int) config('fleet.shift.max_hours'))->hours();
        $this->assertSame(FleetOffer::COURIER_REFUSED, $this->offer($this->rizqimOrder(), $second['user']), 'the hours of a shift are over');
    }

    /** The search takes its offer back, and only its own. */
    public function test_release_withdraws_an_offer_and_nothing_accepted(): void
    {
        Event::fake([FleetCourierGone::class]);
        $told = $this->notifier();
        $this->work()->assertOk();
        $order = $this->rizqimOrder();
        $this->assertFalse($this->fleetwork()->release($order));
        $this->offer($order);
        $delivery = $this->deliveryOf($order);
        $this->assertFalse($this->fleetwork()->release($order, DeliveryEventType::RELEASED, 999999));
        $this->assertTrue($this->fleetwork()->release($order));
        $this->assertSame(['released', null, 'own', ['released']], [$delivery->refresh()->state->value, $delivery->courier_id, $delivery->courier_kind->value, $this->mirrored($delivery)]);
        $this->assertSame(["offered:{$delivery->id}:{$this->rizqim->id}", "released:{$delivery->id}:{$this->rizqim->id}"], $told->getArrayCopy());
        Event::assertDispatched(FleetCourierGone::class, fn (FleetCourierGone $gone) => !$gone->accepted && $gone->courierId === (int) $this->rizqim->id && $gone->orderId === (int) $order->id);

        // Asked again, and accepted: release leaves it, drop does not
        $this->assertSame(FleetOffer::OFFERED, $this->offer($order));
        $this->fleet($this->rizqimPhone, 'POST', "deliveries/{$delivery->uuid}/accept")->assertOk();
        $this->assertFalse($this->fleetwork()->release($order));
        $this->assertTrue($this->fleetwork()->drop($order));
        $this->assertSame([null, 'preparing', ['released', 'released']], [$order->refresh()->courier_id, $order->status->value, $this->mirrored($delivery)]);
        Event::assertDispatched(FleetCourierGone::class, fn (FleetCourierGone $gone) => $gone->accepted);
        $this->assertFalse($this->fleetwork()->drop($order));
    }

    public function test_picked_up_nothing_takes_it_from_them(): void
    {
        $delivery = $this->carried($this->taken(), 'picked_up');
        $this->assertFalse($this->fleetwork()->drop($delivery->order));
        $this->assertFalse($this->fleetwork()->release($delivery->order));
        $this->assertSame(['picked_up', ['carrying']], [$delivery->refresh()->state->value, $this->mirrored($delivery)]);
    }

    public function test_the_clock_ends_an_offer_nobody_answered(): void
    {
        $this->work()->assertOk();
        $order = $this->rizqimOrder();
        $this->offer($order, null, 40);
        $delivery = $this->deliveryOf($order);
        $this->assertSame(0, $this->fleetwork()->tick()['expired']);
        $this->travel(41)->seconds();
        // Before the clock too: too late is too late
        $this->fleet($this->rizqimPhone, 'POST', "deliveries/{$delivery->uuid}/accept")->assertStatus(409)->assertJsonPath('data.reason', 'offer_expired');
        $this->artisan('fleet:tick')->assertSuccessful();
        $this->assertSame(['released', ['released']], [$delivery->refresh()->state->value, $this->mirrored($delivery)]);
        $this->assertSame('no_answer', DeliveryDecline::query()->sole()->reason->value);
        $this->assertSame(['offered', 'offer_expired'], $this->events($delivery));
        $this->assertSame(FleetOffer::COURIER_REFUSED, $this->offer($order));
    }

    /** The phone rings also for a store that has no courier app of its own, and the push names nobody. */
    #[DataProvider('stores')]
    public function test_the_phone_rings_for_an_offer_and_for_its_end(bool $elsewhere): void
    {
        $this->setUpMessages();
        $this->rizqimPhone['device']->update(['push_token' => 'rizqim-phone-token']);
        $this->work()->assertOk();
        $order = $this->rizqimOrder(OrderStatus::PREPARING, $elsewhere);
        $this->offer($order);
        $this->assertSame(['offer'], $this->pushEvents('rizqim-phone-token'));
        $this->assertNamesNoCustomer($order, $this->pushesTo('rizqim-phone-token')[0]);
        $this->travel(46)->seconds();
        // The clock of the stores' own couriers leaves it alone
        $this->artisan('courier:offers-expire')->assertOk();
        $this->assertSame('offered', $this->deliveryOf($order)->state->value);
        $this->artisan('fleet:tick')->assertSuccessful();
        $this->assertSame(['offer', 'released'], $this->pushEvents('rizqim-phone-token'));
        $this->assertSame('released', $this->deliveryOf($order)->state->value);
    }

    /** @return array<string, array{bool}> */
    public static function stores(): array
    {
        return ['a store with the courier app' => [false], 'a store without it' => [true]];
    }

    /** The store may still take it itself while it is only asked about; once accepted it is RIZQIM's. */
    public function test_the_store_takes_an_offer_back_and_not_an_accepted_order(): void
    {
        $this->startShift($this->phone($this->courier))->assertOk();
        $this->work()->assertOk();
        $order = $this->rizqimOrder(OrderStatus::READY);
        $this->offer($order);
        $delivery = $this->deliveryOf($order);
        $this->assign($order, $this->courier);
        $this->assertSame([(int) $this->courier->id, 'own', ['released']], [(int) $order->refresh()->courier_id, $delivery->refresh()->courier_kind->value, $this->mirrored($delivery)]);
        $this->fleet($this->rizqimPhone, 'POST', "deliveries/{$delivery->uuid}/accept")->assertStatus(409)->assertJsonPath('data.reason', 'not_assigned');

        $taken = $this->taken($this->rizqimOrder(OrderStatus::READY));
        $staff = fn (string $path, array $body = []) => $this->actingAs($this->owner, 'sanctum')->postJson("/api/v1/dispatch/deliveries/{$taken->uuid}/{$path}", $body, ['Idempotency-Key' => (string) Str::uuid()]);
        $staff('reassign', ['courier_id' => $this->courier->id])->assertStatus(409)->assertJsonPath('data.reason', 'fleet_courier')->assertJsonPath('message', 'Buyurtmani RIZQIM kuryeri olib ketadi.');
        $staff('release')->assertStatus(409)->assertJsonPath('data.reason', 'fleet_courier');
        $this->assertSame([(int) $this->rizqim->id, 'accepted'], [(int) $taken->order->refresh()->courier_id, $taken->refresh()->state->value]);

        // Cancelled by the store: theirs no more
        $this->setStatus($taken->order, $this->owner, 'canceled')->assertOk();
        $this->assertSame(['canceled'], $this->mirrored($taken));
    }

    /** "Give it to a courier" without a name: the store's own, with the app or without it, and RIZQIM's offer is withdrawn. */
    #[DataProvider('stores')]
    public function test_the_store_that_lets_the_server_choose_gets_its_own_courier(bool $elsewhere): void
    {
        $own = $elsewhere ? $this->makeStaff(UserRole::COURIER, $this->elsewhere, $this->other) : $this->courier;
        $this->work()->assertOk();
        $order = $this->rizqimOrder(OrderStatus::READY, $elsewhere);
        $this->offer($order);
        $owner = $elsewhere ? $this->otherOwner : $this->owner;
        if (!$elsewhere) {
            // Off shift: nobody of the store, and the offer stays
            $this->setStatus($order, $owner, 'courier_assigned')->assertStatus(409);
            $this->assertSame('offered', $this->deliveryOf($order)->state->value);
            $this->startShift($this->phone($own))->assertOk();
        }
        $this->setStatus($order, $owner, 'courier_assigned')->assertOk();
        $this->assertSame([(int) $own->id, 'own', ['released']], [(int) $order->refresh()->courier_id, $this->deliveryOf($order)->courier_kind->value, $this->mirrored($this->deliveryOf($order))]);
    }

    /** The store says that the food is back and sends it again with its own courier: the rest of the order is the store's. */
    public function test_failed_food_that_is_back_is_the_stores_to_send_again(): void
    {
        $this->startShift($this->phone($this->courier))->assertOk();
        $delivery = $this->carried($this->taken($this->rizqimOrder(OrderStatus::READY)), 'returned');
        $staff = fn (string $path, array $body) => $this->actingAs($this->owner, 'sanctum')->postJson("/api/v1/dispatch/deliveries/{$delivery->uuid}/{$path}", $body, ['Idempotency-Key' => (string) Str::uuid()]);
        // The courier says so, the store has not
        $staff('reassign', ['courier_id' => $this->courier->id])->assertStatus(409)->assertJsonPath('data.reason', 'return_not_confirmed')->assertJsonPath('message', 'Avval ovqat qaytganini tasdiqlang.');
        $staff('returned', ['result' => 'received'])->assertOk();
        $staff('reassign', ['courier_id' => $this->courier->id])->assertOk();
        $this->assertSame([(int) $this->courier->id, 'own'], [(int) $delivery->refresh()->courier_id, $delivery->courier_kind->value]);
        $this->assertSame(0, CourierSyncIssue::query()->count());
    }

    /** Food in a RIZQIM courier's hands opens no account with the store: neither a debt nor a limit can be written on them. */
    public function test_a_store_keeps_no_cash_account_of_a_rizqim_courier(): void
    {
        $this->carried($this->taken(), 'picked_up');
        $manager = fn (string $method, string $path, array $body) => $this->actingAs($this->owner, 'sanctum')->json($method, "/api/v1/dispatch/cash/{$path}", $body, ['Idempotency-Key' => (string) Str::uuid()]);
        $this->app['auth']->forgetGuards();
        $this->flushHeaders();
        $manager('PUT', "{$this->rizqim->id}/limit", ['cash_limit' => '100000.00'])->assertNotFound();
        $manager('POST', "{$this->rizqim->id}/charge", ['amount' => '50000.00', 'reason' => 'other', 'note' => 'Ovqat'])->assertNotFound();
        $this->assertSame(0, DB::table('courier_cash_accounts')->where('courier_id', $this->rizqim->id)->count());
        // Their own courier is found
        $manager('PUT', "{$this->courier->id}/limit", ['cash_limit' => '100000.00'])->assertOk();
    }

    /** At once: what was not picked up, and every token; whoever has food, or may have, keeps the session for that (FleetFinishingTest). */
    public function test_a_blocked_courier_is_out_and_their_order_is_the_stores_again(): void
    {
        $delivery = $this->taken();
        app(FleetCouriers::class)->block($this->rizqim, null, 'Shikoyat');
        $this->assertSame([null, 'released'], [$delivery->order->refresh()->courier_id, $delivery->refresh()->state->value]);
        $this->travel(61)->minutes();
        $this->artisan('fleet:tick')->assertSuccessful();
        $this->assertSame('signed_out', $this->fleetShift()->end_reason?->value);
        $this->assertSame(0, DB::table('personal_access_tokens')->where('tokenable_id', $this->rizqim->id)->count());
        $this->fleet($this->rizqimPhone, 'GET', 'me')->assertStatus(401);
        // A token that lived on (a request in flight) opens nothing either
        $again = $this->phone($this->rizqim);
        $this->fleet($again, 'GET', 'me')->assertStatus(401);
        $this->assertSame(FleetOffer::COURIER_REFUSED, $this->offer($delivery->order->refresh()));

        $carrier = $this->phone($this->fleetCourier());
        $carried = $this->carried($this->taken(null, $carrier), 'picked_up', $carrier);
        app(FleetCouriers::class)->block($carrier['user'], null, 'Shikoyat');
        $this->assertSame(['picked_up', (int) $carrier['user']->id, true], [$carried->refresh()->state->value, (int) $carried->courier_id, $this->fleetShift($carrier['user'])->isOpen()]);
        // The store ends it; the shift goes with the clock
        $this->setStatus($carried->order, $this->owner, 'delivered')->assertOk();
        $this->artisan('fleet:tick')->assertSuccessful();
        $this->assertSame([['delivered'], false], [$this->mirrored($carried), $this->fleetShift($carrier['user'])->isOpen()]);
        $this->assertSame(0, DB::table('personal_access_tokens')->where('tokenable_id', $carrier['user']->id)->count());
    }

    /** Signed out everywhere: the same, without a block. */
    public function test_the_last_session_ended_ends_the_shift(): void
    {
        $delivery = $this->taken();
        app(TokenService::class)->revokeAllForUser($this->rizqim);
        $this->assertSame(['released', 'signed_out'], [$delivery->refresh()->state->value, $this->fleetShift()->end_reason->value]);
    }

    /** A store without the courier app cancels: followed all the same, for the order is with RIZQIM. */
    public function test_an_order_of_a_store_without_the_app_is_followed_as_well(): void
    {
        $delivery = $this->taken($this->rizqimOrder(OrderStatus::PREPARING, true));
        $this->setStatus($delivery->order, $this->otherOwner, 'canceled')->assertOk();
        $this->assertSame(['canceled', ['canceled']], [$delivery->refresh()->state->value, $this->mirrored($delivery)]);
        $this->assertSame(FleetOffer::OFFERED, $this->offer($this->rizqimOrder()));
    }
}
