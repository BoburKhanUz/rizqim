<?php

namespace Tests\Feature\Fleet;

use App\Domain\Courier\Models\Delivery;
use App\Domain\Fleet\Fleet;
use App\Domain\Fleet\FleetAssignments;
use App\Domain\Fleet\FleetCouriers;
use App\Domain\Fleet\Models\FleetAssignment;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\User;
use App\Services\Auth\TokenService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * What was begun is finished (docs/PHASE8_COURIERS_PLAN.md, 11.2): FLEET_ENABLED switched off, a courier blocked, or a payment taken
 * back, with a RIZQIM courier on their way. Food that has left the store is brought; what has not goes back to the store.
 */
class FleetFinishingTest extends TestCase
{
    use FleetFixtures;
    use RefreshDatabase;

    private const PAYME = 'platform_payme_key';

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpFleet();
    }

    private function off(): void
    {
        config(['fleet.enabled' => false]);
    }

    /** The courier's phone with a session that can be renewed, as a real one. */
    private function signedIn(?User $courier = null): array
    {
        $phone = $this->phone($courier ?? $this->rizqim);
        $pair = app(TokenService::class)->issuePair($phone['user'], $phone['device']);

        return ['token' => $pair->accessToken, 'refresh' => $pair->refreshToken] + $phone;
    }

    private function renew(array $phone): \Illuminate\Testing\TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->flushHeaders()->postJson('/api/v1/auth/refresh', ['refresh_token' => $phone['refresh'], 'device_uuid' => $phone['device']->uuid]);
    }

    /** The phone after its session was renewed. */
    private function renewed(array $phone): array
    {
        $next = $this->renew($phone)->assertOk()->json('data');

        return ['token' => $next['token'], 'refresh' => $next['refresh_token']] + $phone;
    }

    /** @return array<string, array{bool}> */
    public static function stores(): array
    {
        return ['with the courier app' => [false], 'without it' => [true]];
    }

    // --- switched off

    #[DataProvider('stores')]
    public function test_switched_off_the_food_in_hand_is_delivered(bool $elsewhere): void
    {
        $phone = $this->signedIn();
        $delivery = $this->carried($this->taken($this->rizqimOrder(OrderStatus::PREPARING, $elsewhere), $phone), 'picked_up', $phone);
        $idle = $this->signedIn($this->fleetCourier());
        $this->off();

        // The clock leaves it with them, and their shift
        $this->artisan('fleet:tick')->assertSuccessful();
        $this->assertSame([['carrying'], true], [$this->mirrored($delivery), $this->fleetShift()->isOpen()]);

        $this->fleet($phone, 'GET', 'me')->assertOk()->assertJsonPath('data.shift.state', 'open');
        $this->fleet($phone, 'GET', 'deliveries')->assertOk()->assertJsonPath('data.deliveries.0.uuid', $delivery->uuid);
        $this->fleet($phone, 'GET', "deliveries/{$delivery->uuid}")->assertOk()->assertJsonPath('data.customer.phone', $this->customer->phone);
        $this->fleet($phone, 'POST', 'shift/end')->assertStatus(409)->assertJsonPath('data.reason', 'active_deliveries');
        $this->flushHeaders()->withToken($phone['token'])->putJson("/api/v1/devices/{$phone['device']->uuid}/push-token", ['push_token' => str_repeat('a', 40)])->assertOk();
        // Nothing new, and no sign-out for asking: 404, as switched off
        $this->fleet($phone, 'POST', 'shift/start', ['device_uuid' => $phone['device']->uuid])->assertNotFound()->assertJsonPath('data.reason', 'not_found');
        $this->fleet($phone, 'POST', "deliveries/{$delivery->uuid}/accept")->assertNotFound();
        $this->fleet($phone, 'POST', "deliveries/{$delivery->uuid}/decline", ['reason' => 'busy'])->assertNotFound();
        // Everybody else is refused: another RIZQIM courier, a store's own, nobody
        $this->fleet($idle, 'GET', 'me')->assertStatus(401);
        $this->renew($idle)->assertStatus(401);
        $this->fleet($this->phone($this->courier), 'GET', 'me')->assertStatus(403)->assertJsonPath('data.reason', 'not_courier');
        // And they themself by every store's route
        $this->api($phone, 'GET', 'deliveries')->assertStatus(401);

        // An access token lives for minutes: the session goes on
        $phone = $this->renewed($phone);
        $this->travel(5)->seconds();
        foreach (['arrived', 'delivered'] as $op) {
            $this->assertSame('applied', $this->did($phone, $op, $delivery)['status'], $op);
        }
        $this->assertSame(['delivered', 'delivered', ['delivered']], [$delivery->refresh()->state->value, $delivery->order->refresh()->status->value, $this->mirrored($delivery)]);

        // Over: the routes are gone, the session ends, the clock ends the shift and has no more to do
        $this->fleet($phone, 'GET', 'me')->assertNotFound()->assertJsonPath('data.reason', 'not_found');
        $this->artisan('fleet:tick')->assertSuccessful();
        $this->assertSame(['signed_out', false], [$this->fleetShift()->end_reason->value, Fleet::hasWork()]);
        $this->renew($phone)->assertStatus(401);
    }

    #[DataProvider('stores')]
    public function test_switched_off_food_nobody_took_is_brought_back(bool $elsewhere): void
    {
        $phone = $this->signedIn();
        $delivery = $this->carried($this->taken($this->rizqimOrder(OrderStatus::PREPARING, $elsewhere), $phone), 'at_customer', $phone);
        $this->off();
        $this->travel(601)->seconds();
        $this->assertSame('applied', $this->did($phone, 'failed', $delivery, ['reason' => 'absent'])['status']);
        $this->travel(1201)->seconds();
        $phone = $this->renewed($phone);
        $this->assertSame('applied', $this->did($phone, 'returned', $delivery)['status']);
        $this->assertSame([['returned'], false], [$this->mirrored($delivery), Fleet::finishing()]);

        // Cancelled on the way: the same
        config(['fleet.enabled' => true]);
        $second = $this->signedIn($this->fleetCourier());
        $canceled = $this->carried($this->taken($this->rizqimOrder(OrderStatus::PREPARING, $elsewhere), $second), 'picked_up', $second);
        $this->off();
        $this->setStatus($canceled->order, $elsewhere ? $this->otherOwner : $this->owner, 'canceled')->assertOk();
        $this->assertSame(['returning'], $this->mirrored($canceled));
        $this->assertSame('applied', $this->did($second, 'returned', $canceled)['status']);
        $this->assertSame([['canceled'], false], [$this->mirrored($canceled), Fleet::finishing()]);
    }

    #[DataProvider('stores')]
    public function test_switched_off_what_was_not_picked_up_goes_back_to_the_store(bool $elsewhere): void
    {
        $phone = $this->signedIn();
        $accepted = $this->taken($this->rizqimOrder(OrderStatus::READY, $elsewhere), $phone);
        $this->assertSame((int) $this->rizqim->id, (int) $accepted->order->refresh()->courier_id);
        // Accepted before the kitchen began, and an offer that has time left
        $second = $this->signedIn($this->fleetCourier());
        $early = $this->taken($this->rizqimOrder(OrderStatus::ACCEPTED, $elsewhere), $second);
        $third = $this->signedIn($this->fleetCourier());
        $this->work($third)->assertOk();
        $offered = $this->rizqimOrder(OrderStatus::PREPARING, $elsewhere);
        $this->offer($offered, $third['user'], 3600);
        $idle = $this->signedIn($this->fleetCourier());
        $this->work($idle)->assertOk();

        $this->off();
        $this->assertTrue(Fleet::hasWork());
        $this->fleet($phone, 'GET', 'me')->assertNotFound();
        // The kitchen goes on before the clock runs: nobody is given to it
        $early->order->refresh();
        $this->setStatus($early->order, $elsewhere ? $this->otherOwner : $this->owner, 'preparing')->assertOk();
        $this->artisan('fleet:tick')->assertSuccessful();

        foreach ([[$accepted, 'ready'], [$early, 'preparing'], [$this->deliveryOf($offered), 'preparing']] as [$delivery, $status]) {
            $this->assertSame([null, 'released', null, ['released'], $status],
                [$delivery->order->refresh()->courier_id, $delivery->refresh()->state->value, $delivery->courier_id, $this->mirrored($delivery), $delivery->order->status->value]);
        }
        foreach ([$phone, $second, $third, $idle] as $who) {
            $this->assertSame('signed_out', $this->fleetShift($who['user'])->end_reason?->value);
        }
        $this->assertFalse(Fleet::hasWork());
    }

    public function test_the_clock_runs_until_the_last_order_and_shift_are_over(): void
    {
        $entry = collect(app(\Illuminate\Console\Scheduling\Schedule::class)->events())->first(fn ($event) => str_contains((string) $event->command, 'fleet:tick'));
        $this->off();
        $this->assertFalse($entry->filtersPass($this->app));
        config(['fleet.enabled' => true]);
        $delivery = $this->carried($this->taken(), 'picked_up');
        $this->off();
        $this->assertTrue($entry->filtersPass($this->app));
        $this->setStatus($delivery->order, $this->owner, 'delivered')->assertOk();
        $this->assertTrue($entry->filtersPass($this->app), 'a shift is open');
        $this->artisan('fleet:tick')->assertSuccessful();
        $this->assertFalse($entry->filtersPass($this->app));
    }

    /** Signing out while it is off: what they have accepted is the store's at once, not a minute later. */
    public function test_switched_off_a_sign_out_lets_go(): void
    {
        $phone = $this->signedIn();
        $delivery = $this->taken(null, $phone);
        $this->off();
        app(TokenService::class)->revokeUserDevice($phone['user'], $phone['device']);
        $this->assertSame(['released', 'signed_out'], [$delivery->refresh()->state->value, $this->fleetShift()->end_reason?->value]);
    }

    // --- blocked

    public function test_a_blocked_courier_finishes_the_food_they_have_and_nothing_else(): void
    {
        $phone = $this->signedIn();
        $before = $this->carried($this->taken(null, $phone), 'delivered', $phone);
        $delivery = $this->carried($this->taken(null, $phone), 'picked_up', $phone);
        app(FleetCouriers::class)->block($this->rizqim, null, 'Shikoyat');
        $this->assertSame('blocked', $this->fleet($phone, 'GET', 'me')->assertOk()->json('data.courier.state'));

        // That delivery alone: not the one before it, no history, no new work
        $this->assertSame([$delivery->uuid], array_column($this->fleet($phone, 'GET', 'deliveries')->assertOk()->json('data.deliveries'), 'uuid'));
        $this->assertSame([], $this->fleet($phone, 'GET', 'deliveries?scope=history')->assertOk()->json('data.deliveries'));
        $this->fleet($phone, 'GET', "deliveries/{$before->uuid}")->assertNotFound();
        $this->assertSame(['rejected', 'not_assigned'], array_values(array_intersect_key($this->did($phone, 'arrived', $before), ['status' => 1, 'reason' => 1])));
        $this->fleet($phone, 'POST', 'shift/start', ['device_uuid' => $phone['device']->uuid])->assertNotFound();
        $this->artisan('fleet:tick')->assertSuccessful();

        $phone = $this->renewed($phone);
        $this->travel(5)->seconds();
        foreach (['arrived', 'delivered'] as $op) {
            $this->assertSame('applied', $this->did($phone, $op, $delivery)['status'], $op);
        }
        // Over: out at once, and the clock ends the shift and every token
        $this->fleet($phone, 'GET', 'me')->assertStatus(401);
        $this->artisan('fleet:tick')->assertSuccessful();
        $this->assertSame('signed_out', $this->fleetShift()->end_reason?->value);
        $this->assertSame(0, DB::table('personal_access_tokens')->where('tokenable_id', $this->rizqim->id)->count());
        $this->renew($phone)->assertStatus(401);
    }

    /** Blocked with an order they had accepted: the phone may have an "Oldim" that has not reached us. It is heard for an hour, and nothing else is. */
    public function test_a_blocked_courier_is_heard_for_an_hour_of_what_they_had_accepted(): void
    {
        $phone = $this->signedIn();
        $before = $this->carried($this->taken(null, $phone), 'delivered', $phone);
        $delivery = $this->taken(null, $phone);
        app(FleetCouriers::class)->block($this->rizqim, null, 'Shikoyat');
        // The store has it at once
        $this->assertSame([null, 'released', ['released']], [$delivery->order->refresh()->courier_id, $delivery->refresh()->state->value, $this->mirrored($delivery)]);

        $this->travel(58)->minutes();
        $this->artisan('fleet:tick')->assertSuccessful();
        $phone = $this->renewed($phone);
        $this->fleet($phone, 'GET', 'me')->assertOk()->assertJsonPath('data.courier.state', 'blocked');
        $this->fleet($phone, 'GET', 'deliveries')->assertOk()->assertJsonPath('data.deliveries', []);
        $this->assertSame([], array_intersect([$before->uuid], array_column($this->fleet($phone, 'GET', 'deliveries?scope=history')->assertOk()->json('data.deliveries'), 'uuid')));
        $this->fleet($phone, 'GET', "deliveries/{$before->uuid}")->assertNotFound();
        $this->assertStringNotContainsString((string) $this->customer->phone, (string) $this->fleet($phone, 'GET', "deliveries/{$delivery->uuid}")->getContent());
        $this->fleet($phone, 'POST', "deliveries/{$delivery->uuid}/accept")->assertNotFound();
        $this->fleet($phone, 'POST', "deliveries/{$delivery->uuid}/decline", ['reason' => 'busy'])->assertNotFound();
        $this->fleet($phone, 'POST', 'shift/start', ['device_uuid' => $phone['device']->uuid])->assertNotFound();
        $this->assertSame(\App\Domain\Fleet\Enums\FleetOffer::COURIER_REFUSED, $this->offer($delivery->order->refresh()));
        // Pressed after the block, or with a connection: nothing comes of it
        foreach ([true, false] as $offline) {
            $this->assertSame(['rejected', 'not_assigned'], array_values(array_intersect_key($this->did($phone, 'picked_up', $delivery, [], $offline), ['status' => 1, 'reason' => 1])));
        }
        $this->assertSame([0, 'released'], [Fleet::finishing() ? 1 : 0, $delivery->refresh()->state->value]);

        $this->travel(2)->minutes();
        $this->fleet($phone, 'GET', 'me')->assertStatus(401);
        $this->artisan('fleet:tick')->assertSuccessful();
        $this->assertSame(['signed_out', 0], [$this->fleetShift()->end_reason?->value, DB::table('personal_access_tokens')->where('tokenable_id', $this->rizqim->id)->count()]);
        $this->renew($phone)->assertStatus(401);
    }

    /** The order could not be given back, at the block or ever since: the session ends with the hour all the same. */
    public function test_a_blocked_courier_whose_order_cannot_be_given_back_is_out_after_the_hour(): void
    {
        $phone = $this->signedIn();
        $delivery = $this->taken(null, $phone);
        $this->app->bind(FleetAssignments::class, StuckAssignments::class);
        app(FleetCouriers::class)->block($this->rizqim, null, 'Shikoyat');
        $this->assertSame('accepted', $delivery->refresh()->state->value);

        $this->travel(58)->minutes();
        $this->artisan('fleet:tick')->assertSuccessful();
        $phone = $this->renewed($phone);
        $this->fleet($phone, 'GET', 'me')->assertOk();
        $this->travel(2)->minutes();
        $this->fleet($phone, 'GET', 'me')->assertStatus(401);
        $this->artisan('fleet:tick')->assertSuccessful();
        $this->assertSame(0, DB::table('personal_access_tokens')->where('tokenable_id', $this->rizqim->id)->count());
        $this->renew($phone)->assertStatus(401);

        // Given back at last: no second hour begins
        $this->app->offsetUnset(FleetAssignments::class);
        $this->artisan('fleet:tick')->assertSuccessful();
        $this->assertSame(['released', 'signed_out', false], [$delivery->refresh()->state->value, $this->fleetShift()->end_reason?->value, Fleet::mayFinish((int) $this->rizqim->id)]);
    }

    /** Their shift ended by hand within the hour: nothing is left to say, and the session does not wait for an approval. */
    public function test_a_blocked_courier_who_ends_the_shift_is_out(): void
    {
        $phone = $this->signedIn();
        $this->taken(null, $phone);
        app(FleetCouriers::class)->block($this->rizqim, null, 'Shikoyat');
        $this->fleet($phone, 'POST', 'shift/end')->assertOk()->assertJsonPath('data.shift.end_reason', 'manual');
        $this->assertSame(0, DB::table('personal_access_tokens')->where('tokenable_id', $this->rizqim->id)->count());

        app(FleetCouriers::class)->approve($this->rizqim, null);
        $this->renew($phone)->assertStatus(401);
        $this->fleet($phone, 'GET', 'me')->assertStatus(401);
    }

    /** With nothing accepted there is nothing to hear: out at once, an offer that was on the screen included. */
    public function test_a_blocked_courier_who_had_accepted_nothing_is_out_at_once(): void
    {
        $phone = $this->signedIn();
        $this->work($phone)->assertOk();
        $this->offer($this->rizqimOrder(), null, 3600);
        app(FleetCouriers::class)->block($this->rizqim, null, 'Shikoyat');
        $this->fleet($phone, 'GET', 'me')->assertStatus(401);
        $this->renew($phone)->assertStatus(401);
        $this->assertSame('signed_out', $this->fleetShift()->end_reason?->value);
    }

    /** Everything of the session can still be ended at once: a phone in somebody else's hands. */
    public function test_a_blocked_courier_with_food_can_be_signed_out(): void
    {
        $phone = $this->signedIn();
        $delivery = $this->carried($this->taken(null, $phone), 'picked_up', $phone);
        app(FleetCouriers::class)->block($this->rizqim, null, 'Telefon yo\'qolgan');
        app(TokenService::class)->revokeAllForUser($this->rizqim);
        $this->fleet($phone, 'GET', "deliveries/{$delivery->uuid}")->assertStatus(401);
        $this->renew($phone)->assertStatus(401);
        // Nor is there a way back in
        $this->assertNull(app(FleetCouriers::class)->accountOf((string) $this->rizqim->phone));
    }

    // --- the payment taken back

    private function payme(string $method, array $params): \Illuminate\Testing\TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->flushHeaders()->postJson('/api/v1/payments/payme/webhook', ['jsonrpc' => '2.0', 'id' => 7, 'method' => $method, 'params' => $params],
            ['Authorization' => 'Basic ' . base64_encode('Paycom:' . self::PAYME)]);
    }

    /** An order the customer paid with Payme just now, through its webhook. */
    private function paidWithPayme(OrderStatus $status = OrderStatus::PREPARING): \App\Models\Order
    {
        config(['services.payme.secret_key' => self::PAYME]);
        $order = $this->rizqimOrder($status, false, ['payment_method' => 'payme', 'payment_status' => 'pending', 'payment_owner' => 'PLATFORM']);
        $this->payme('CreateTransaction', ['id' => "trx-{$order->id}", 'time' => (int) now()->getTimestampMs(), 'amount' => (int) round(100 * (float) $order->total_price), 'account' => ['order_id' => $order->uuid]])->assertJsonPath('result.state', 1);
        $this->payme('PerformTransaction', ['id' => "trx-{$order->id}"])->assertJsonPath('result.state', 2);

        return $order->refresh();
    }

    private function takeMoneyBack(\App\Models\Order $order): void
    {
        $this->payme('CancelTransaction', ['id' => "trx-{$order->id}", 'reason' => 5])->assertJsonPath('result.state', -2);
        $this->assertSame(PaymentStatus::PENDING, $order->refresh()->payment_status);
    }

    public function test_a_payment_taken_back_before_the_pickup(): void
    {
        $order = $this->paidWithPayme();
        $delivery = $this->taken($order);
        $this->takeMoneyBack($order);

        $op = $this->op('picked_up', $delivery);
        $answer = $this->fleetSync($this->rizqimPhone, [$op])->assertOk()->json('data.results.0');
        $this->assertSame(['rejected', 'not_assigned', ['cause' => 'payment_canceled', 'message' => "Buyurtma to'lovi bekor bo'lgan. Olib ketmang."], null], [$answer['status'], $answer['reason'], $answer['data'], $answer['delivery']]);
        $this->assertSame([null, 'preparing', 'released', ['released']], [$order->refresh()->courier_id, $order->status->value, $delivery->refresh()->state->value, $this->mirrored($delivery)]);
        // The answer was lost: the same one
        $this->assertSame($answer, $this->fleetSync($this->rizqimPhone, [$op])->assertOk()->json('data.results.0'));
        // Free for the next order, and this one is offered to nobody
        $this->assertSame('order_refused', strtolower($this->offer($order)->name));
        $this->assertSame('offered', strtolower($this->offer($this->rizqimOrder())->name));
    }

    /** Taken while the phone was offline: the food has left, and it is brought. */
    public function test_food_that_left_before_anybody_heard_goes_on(): void
    {
        $order = $this->paidWithPayme();
        $delivery = $this->taken($order);
        $this->takeMoneyBack($order);
        $this->assertSame('applied', $this->did($this->rizqimPhone, 'picked_up', $delivery, [], true)['status']);
        $this->assertSame(['carrying'], $this->mirrored($delivery));
    }

    public function test_a_payment_taken_back_and_the_kitchen_or_the_clock(): void
    {
        // Accepted before the food is ready: when it is, nobody is given to the order
        $order = $this->paidWithPayme(OrderStatus::ACCEPTED);
        $delivery = $this->taken($order);
        $this->takeMoneyBack($order);
        $this->assertFalse(app(FleetAssignments::class)->attach($order->forceFill(['status' => OrderStatus::READY])->refresh()));
        $order->forceFill(['status' => OrderStatus::READY])->save();
        $this->assertFalse(app(FleetAssignments::class)->attach($order));
        $this->assertSame([null, ['released']], [$order->refresh()->courier_id, $this->mirrored($delivery)]);

        // On their way to the store: told within a minute, without being asked
        $told = $this->notifier();
        $second = $this->paidWithPayme();
        $delivery = $this->taken($second);
        $this->takeMoneyBack($second);
        $this->assertSame(1, app(FleetAssignments::class)->tick()['dropped']);
        $this->assertSame([null, ['released']], [$second->refresh()->courier_id, $this->mirrored($delivery)]);
        $this->assertContains("released:{$delivery->id}:{$this->rizqim->id}", $told->getArrayCopy());
    }

    /** The store presses "taken" for them. */
    public function test_the_store_does_not_hand_over_food_nobody_pays_for(): void
    {
        $order = $this->paidWithPayme(OrderStatus::READY);
        $delivery = $this->taken($order);
        $this->takeMoneyBack($order);
        $this->app['auth']->forgetGuards();
        $this->flushHeaders()->actingAs($this->owner, 'sanctum')->postJson("/api/v1/dispatch/deliveries/{$delivery->uuid}/pickup", [], ['Idempotency-Key' => (string) Str::uuid()])
            ->assertStatus(409)->assertJsonPath('data.reason', 'payment_canceled')->assertJsonPath('message', "Buyurtma to'lovi bekor bo'lgan. Olib ketmang.");
        $this->assertSame('accepted', $delivery->refresh()->state->value);
    }

    // --- the customer's data

    /** Back at the store: the customer is hidden two hours later, however long the store takes to say what becomes of the order. */
    public function test_the_customer_of_failed_food_is_hidden_after_two_hours(): void
    {
        $delivery = $this->carried($this->taken(), 'returned');
        $path = "deliveries/{$delivery->uuid}";
        $this->assertNotNull($this->fleet($this->rizqimPhone, 'GET', $path)->assertOk()->json('data.customer'));
        $this->travel(2)->hours();
        foreach ([$this->fleet($this->rizqimPhone, 'GET', $path)->assertOk()->json('data'), $this->fleet($this->rizqimPhone, 'GET', 'deliveries')->assertOk()->json('data.deliveries.0')] as $shape) {
            $this->assertSame([$delivery->uuid, 'failed', null, null], [$shape['uuid'], $shape['state'], $shape['customer'], $shape['dropoff']]);
        }
        $this->assertNull($delivery->refresh()->ended_at);
    }

    /** A store's own courier reads it until the store has decided, as ever. */
    public function test_a_stores_own_courier_reads_it_as_before(): void
    {
        $phone = $this->phone($this->courier);
        $this->startShift($phone)->assertOk();
        $delivery = $this->bring($phone, $this->assigned(), 'returned');
        $this->travel(3)->hours();
        $this->assertNotNull($this->api($phone, 'GET', "deliveries/{$delivery->uuid}")->assertOk()->json('data.customer'));
    }
}

/** Its courier's orders cannot be given back: a lock, a database that is down. */
class StuckAssignments extends FleetAssignments
{
    public function letGo(int $courierId): void
    {
        throw new \RuntimeException('Not now.');
    }
}
