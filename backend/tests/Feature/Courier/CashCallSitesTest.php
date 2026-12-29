<?php

namespace Tests\Feature\Courier;

use App\Domain\Courier\Cash\CourierCash;
use App\Domain\Courier\Cash\NullCashBook;
use App\Domain\Courier\Cash\RetryCourierCashBookings;
use App\Domain\Courier\Contracts\CourierCashBook;
use App\Domain\Courier\Contracts\CourierEarningsBook;
use App\Domain\Courier\Deliveries\DeliveryAdoption;
use App\Domain\Courier\Deliveries\DeliveryOp;
use App\Domain\Courier\Earnings\EarningsBook;
use App\Domain\Courier\Earnings\NullEarningsBook;
use App\Domain\Courier\Enums\CashBooking;
use App\Domain\Courier\Enums\CourierIssueDecision;
use App\Domain\Courier\Enums\CourierIssueReason;
use App\Domain\Courier\Enums\CourierOpType;
use App\Domain\Courier\Enums\DeliveryState;
use App\Domain\Courier\Events\CourierCashChanged;
use App\Domain\Courier\Models\CourierOp;
use App\Domain\Courier\Models\CourierSyncIssue;
use App\Domain\Courier\Models\Delivery;
use App\Enums\OrderStatus;
use App\Enums\Permission;
use App\Enums\UserRole;
use App\Models\Branch;
use App\Models\Order;
use App\Models\User;
use App\Services\Order\OrderStatusService;
use App\Services\Order\OrderTransitionException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\CourierContract;
use Tests\TestCase;

/**
 * Phase 7, K2-S0 (docs/PHASE7_K2_PLAN.md 2.4): the calls of CourierCashBook and CourierEarningsBook in the code of wave K1, seen by
 * a book that writes down what it is asked and refuses what it is told to: each named call site calls, in the
 * move's transaction, before the courier's shift is locked. With the Null books nothing is read and nothing refused. The real
 * book: Cash/.
 */
class CashCallSitesTest extends TestCase
{
    use CourierAppFixtures;
    use DispatchRequests;
    use RefreshDatabase;

    private User $second;

    /** @var array{device: \App\Models\Device, token: string, user: User} */
    private array $phone;

    /** @var array{device: \App\Models\Device, token: string, user: User} */
    private array $theirs;

    protected function setUp(): void
    {
        parent::setUp();
        $this->freezeSecond();
        $this->setUpCourierApp();
        $this->second = $this->makeStaff(UserRole::COURIER, $this->branch);
        $this->phone = $this->phone($this->courier);
        $this->theirs = $this->phone($this->second);
        $this->startShift($this->phone)->assertOk();
        $this->startShift($this->theirs)->assertOk();
    }

    /**
     * Binds a book that keeps the cash: `$book->told` the calls, `$book->refuse` the reason beforePickup() refuses with
     * unless it may not (a filled or an offline step, an override).
     */
    private function book(): object
    {
        $book = new class implements CourierCashBook
        {
            /** @var list<string> */
            public array $told = [];

            public ?string $refuse = null;

            /** @var array{balance: string, held: string}|null */
            public ?array $open = null;

            /** @var list<string> what must never be: a call outside the move's own transaction */
            public array $loose = [];

            private function tell(string $call): void
            {
                $this->told[] = $call;
                // RefreshDatabase holds the first
                if (DB::transactionLevel() < 2) {
                    $this->loose[] = $call;
                }
            }

            public function active(): bool { return true; }

            public function beforePickup(Order $order, Delivery $delivery, int $courierId, ?DeliveryOp $op, bool $override): void
            {
                $how = $op === null ? 'staff' : ($op->filled ? 'filled' : ($op->offline ? 'offline' : 'online'));
                $this->tell("beforePickup:{$courierId}:{$how}" . ($override ? ':override' : '') . ':held=' . ($delivery->cash_held_by ?? '-'));
                if ($this->refuse !== null && !$override && in_array($how, ['staff', 'online'], true)) {
                    throw new OrderTransitionException("Kuryer avval kassaga pul to'lashi kerak.", 409, $this->refuse, $this->refuse === self::CASH_LIMIT ? ['due' => '50000.00'] : []);
                }
            }

            public function moved(Delivery $delivery, ?int $from, ?int $to): void { $this->tell('moved:' . ($from ?? '-') . ':' . ($to ?? '-')); }

            public function delivered(Order $order, Delivery $delivery, ?User $actor, bool $writtenOff = false): void
            {
                $this->tell("delivered:{$delivery->courier_id}:{$delivery->cash_to_collect}:held=" . ($delivery->cash_held_by ?? '-'));
                $delivery->update(['cash_booking' => CashBooking::BOOKED, 'cash_booked_at' => now()]);
            }

            public function closedUnseen(Delivery $delivery, int $holder, string $amount): void { $this->tell("closedUnseen:{$holder}:{$amount}"); }

            public function lost(Delivery $delivery, User $staff, ?string $note): void { $this->tell("lost:{$delivery->cash_held_by}:{$delivery->cash_held_amount}:{$note}"); }

            public function settledIssue(CourierSyncIssue $issue, CourierIssueDecision $decision, User $staff): void { $this->tell("settledIssue:{$decision->value}:" . ($issue->resolved_at === null ? 'open' : 'closed')); }

            public function summary(int $storeId, int $courierId): ?array { return ['balance' => '-15000.00', 'held' => '0.00', 'limit' => '200000.00']; }

            public function dueAtPickup(Order $order, Delivery $delivery, int $courierId): string { return '50000.00'; }

            public function outstanding(int $courierId, ?int $storeId = null): ?array { return $this->open; }

            public function balances(int $storeId, array $courierIds): array { return array_fill_keys($courierIds, '70000.00'); }
        };
        $this->app->instance(CourierCashBook::class, $book);

        return $book;
    }

    /** @return list<string> what the book was told since the last time */
    private function told(object $book): array
    {
        $this->assertSame([], $book->loose, 'a call outside the transaction of the move');
        $told = $book->told;
        $book->told = [];

        return $told;
    }

    private function without(Permission $permission, UserRole $role): void
    {
        $this->actingAs($this->owner, 'sanctum')->putJson('/api/v1/owner/permissions', ['role' => $role->value, 'permission' => $permission->value, 'allowed' => false])->assertOk();
    }

    private function cash(array $more = []): array
    {
        return $more + ['payment_method' => 'cash', 'total_price' => 50000];
    }

    // --- the calls

    public function test_the_whole_way_of_a_cash_order(): void
    {
        $id = $this->courier->id;
        $delivery = $this->bring($this->phone, $this->assigned(null, $this->cash()), 'accepted');
        $book = $this->book();
        $this->assertSame('applied', $this->act($this->phone, 'picked_up', $delivery)['status']);
        // The row says nobody has the food yet: that is when the book may still refuse
        $this->assertSame(["beforePickup:{$id}:online:held=-", "moved:-:{$id}"], $this->told($book));

        $this->assertSame('applied', $this->act($this->phone, 'delivered', $delivery)['status']);
        $this->assertSame(["moved:{$id}:-", "delivered:{$id}:50000.00:held=-"], $this->told($book));
        // What was booked is on the shift; nothing earned: earnings stay
        $shift = $this->shiftOf($this->courier);
        $this->assertSame([1, '50000.00', '0.00'], [$shift->deliveries_count, $shift->cash_collected, $shift->earnings]);
    }

    public function test_the_book_is_asked_before_the_couriers_shift_is_locked(): void
    {
        $delivery = $this->bring($this->phone, $this->assigned(null, $this->cash()), 'accepted');
        $book = $this->book();
        DB::listen(function ($query) use ($book) {
            if (str_contains($query->sql, '"courier_shifts"') && preg_match('/ for (no key )?update/', $query->sql) === 1) {
                $book->told[] = 'shift locked';
            }
        });
        foreach (['picked_up', 'delivered'] as $op) {
            $this->act($this->phone, $op, $delivery);
            $told = $this->told($book);
            $this->assertContains('shift locked', $told, $op);
            $last = max(array_keys(array_filter($told, fn (string $call) => $call !== 'shift locked')));
            $this->assertGreaterThan($last, array_search('shift locked', $told, true), "{$op}: " . implode(' | ', $told));
        }
    }

    public function test_a_step_nobody_told_us_of_is_asked_about_and_never_refused(): void
    {
        $id = $this->courier->id;
        $book = $this->book();
        $book->refuse = CourierCashBook::CASH_LIMIT;

        // The pickup was skipped: by the app, and by the staff on the general route
        $delivery = $this->bring($this->phone, $this->assigned(null, $this->cash()), 'accepted');
        $this->told($book);
        $this->assertSame('applied', $this->act($this->phone, 'delivered', $delivery, [], null, true)['status']);
        $this->assertContains("beforePickup:{$id}:filled:held=-", $this->told($book));
        $this->assertSame(DeliveryState::DELIVERED, $delivery->refresh()->state);

        // Offline: the food left already
        $offline = $this->bring($this->phone, $this->assigned(null, $this->cash()), 'accepted');
        $this->told($book);
        $this->assertSame('applied', $this->act($this->phone, 'picked_up', $offline, [], null, true)['status']);
        $this->assertSame(["beforePickup:{$id}:offline:held=-", "moved:-:{$id}"], $this->told($book));

        // Cancelled, and the courier had taken it: bring it back
        $canceled = $this->bring($this->phone, $this->assigned(null, $this->cash()), 'accepted');
        $at = now();
        $this->travel(60)->seconds();
        $this->setStatus($canceled->order, $this->manager, 'canceled')->assertOk();
        $this->told($book);
        $this->act($this->phone, 'picked_up', $canceled, [], $at->copy()->addSeconds(30), true);
        $this->assertSame(["beforePickup:{$id}:filled:held=-", "moved:-:{$id}"], $this->told($book));
    }

    public function test_food_that_changes_hands_on_the_way_moves_between_two_accounts(): void
    {
        [$first, $second] = [$this->courier->id, $this->second->id];
        $delivery = $this->bring($this->phone, $this->assigned(null, $this->cash()), 'picked_up');
        $book = $this->book();
        $this->dispatch($this->manager, 'POST', "deliveries/{$delivery->uuid}/reassign", ['courier_id' => $second])->assertOk();
        $this->assertSame([], $this->told($book), 'the first courier still has it');

        $book->refuse = CourierCashBook::CASH_LIMIT;
        $refused = $this->act($this->theirs, 'picked_up', $delivery);
        $this->assertSame(['rejected', 'cash_limit', ['due' => '50000.00']], [$refused['status'], $refused['reason'], $refused['data']]);
        $this->assertSame($first, $delivery->refresh()->cash_held_by);
        $this->assertSame(["beforePickup:{$second}:online:held={$first}"], $this->told($book));

        $book->refuse = null;
        $this->assertSame('applied', $this->act($this->theirs, 'picked_up', $delivery)['status']);
        $this->assertSame(["beforePickup:{$second}:online:held={$first}", "moved:{$first}:{$second}"], $this->told($book));
    }

    public function test_food_that_came_back_and_food_that_was_lost(): void
    {
        $id = $this->courier->id;
        $back = $this->bring($this->phone, $this->assigned(null, $this->cash()), 'failed');
        $gone = $this->bring($this->phone, $this->assigned(null, $this->cash()), 'failed');
        $book = $this->book();
        $this->dispatch($this->manager, 'POST', "deliveries/{$back->uuid}/returned", ['result' => 'received'])->assertOk();
        $this->assertSame(["moved:{$id}:-"], $this->told($book));

        // Booked for whoever holds it, before the row lets go
        $lost = ['result' => 'lost', 'note' => 'Tushirib yubordi'];
        $answer = $this->dispatch($this->manager, 'POST', "deliveries/{$gone->uuid}/returned", $lost)->assertOk();
        CourierContract::assertMatches('dispatch.returned.lost', $answer->json());
        $this->assertSame(["lost:{$id}:50000.00:Tushirib yubordi", "moved:{$id}:-"], $this->told($book));

        // Its own permission, once the cash is kept
        $third = $this->bring($this->phone, $this->assigned(null, $this->cash()), 'failed');
        $this->told($book);
        $this->without(Permission::COURIER_CASH_MANAGE, UserRole::MANAGER);
        $this->dispatch($this->manager, 'POST', "deliveries/{$third->uuid}/returned", $lost)->assertStatus(403);
        $this->dispatch($this->manager, 'POST', "deliveries/{$third->uuid}/returned", ['result' => 'received'])->assertOk();
        $this->assertSame(["moved:{$id}:-"], $this->told($book));
    }

    public function test_what_ended_while_the_app_was_off_is_nobodys_booking(): void
    {
        $id = $this->courier->id;
        $delivery = $this->bring($this->phone, $this->assigned(null, $this->cash()), 'picked_up');
        $book = $this->book();
        $this->courierApp(false);
        $this->setStatus($delivery->order, $this->courier, 'delivered')->assertOk();
        $this->assertSame([], $this->told($book), 'a store without the flag asks nothing');
        $this->courierApp(true);
        $this->api($this->phone, 'POST', 'shift/end')->assertOk();
        $this->assertSame(["moved:{$id}:-", "closedUnseen:{$id}:50000.00"], $this->told($book));
    }

    /** The app off, the food out, and the order no longer theirs: the goods leave the account with a word, whatever comes next. */
    public function test_food_let_go_of_while_the_app_was_off_is_told_about(): void
    {
        [$first, $second] = [$this->courier->id, $this->second->id];
        $moves = [
            // Nobody's again: the row is released
            'released' => [['status' => 'ready', 'courier_id' => null], ["moved:{$first}:-", "closedUnseen:{$first}:50000.00"], DeliveryState::RELEASED],
            // Another courier's, who has yet to leave with it
            'taken' => [['status' => 'courier_assigned', 'courier_id' => $second], ["moved:{$first}:-", "closedUnseen:{$first}:50000.00"], DeliveryState::ACCEPTED],
            // Another courier's, on the way: the goods go over to them
            'away' => [['status' => 'on_the_way', 'courier_id' => $second], ["moved:{$first}:{$second}"], DeliveryState::PICKED_UP],
        ];
        foreach ($moves as $name => [$order, $calls, $state]) {
            $delivery = $this->bring($this->phone, $this->assigned(null, $this->cash()), 'picked_up');
            $book = $this->book();
            // As the general routes of a store without the app leave it: the order moved, its delivery did not
            Order::query()->whereKey($delivery->order_id)->update($order);
            app(OrderStatusService::class)->locked($delivery->order->refresh(), fn (Order $locked) => app(DeliveryAdoption::class)->adopt($locked));
            $this->assertSame($calls, $this->told($book), $name);
            $this->assertSame([$state, null], [$delivery->refresh()->state, $delivery->cash_booking], $name);
            $this->assertSame($name === 'away' ? $second : null, $delivery->cash_held_by, $name);
            // Said once: in line with its order there is nothing more to tell
            app(OrderStatusService::class)->locked($delivery->order->refresh(), fn (Order $locked) => app(DeliveryAdoption::class)->adopt($locked));
            $this->assertSame([], $this->told($book), $name);
        }

        // An order let go of before the pickup held nothing
        $waiting = $this->bring($this->phone, $this->assigned(null, $this->cash()), 'accepted');
        $book = $this->book();
        Order::query()->whereKey($waiting->order_id)->update(['status' => 'ready', 'courier_id' => null]);
        app(OrderStatusService::class)->locked($waiting->order->refresh(), fn (Order $locked) => app(DeliveryAdoption::class)->adopt($locked));
        $this->assertSame([], $this->told($book));
    }

    /** Food nobody holds on paper cannot be lost by anybody: the book is not asked for a holder it has not got. */
    public function test_lost_needs_somebody_who_holds_the_food(): void
    {
        $delivery = $this->bring($this->phone, $this->assigned(null, $this->cash()), 'failed');
        Delivery::whereKey($delivery->id)->update(['cash_held_by' => null, 'cash_held_amount' => null]);
        $book = $this->book();
        $path = "deliveries/{$delivery->uuid}/returned";
        $refusal = $this->dispatch($this->manager, 'POST', $path, ['result' => 'lost', 'note' => 'Tushirib yubordi'])->assertStatus(409);
        $this->assertSame(['reason' => 'invalid_state'], $refusal->json('data'));
        $this->assertSame([[], DeliveryState::FAILED, null], [$this->told($book), $delivery->refresh()->state, $delivery->returned_at]);
        // Brought back it may still be
        $this->dispatch($this->manager, 'POST', $path, ['result' => 'received'])->assertOk();
    }

    public function test_a_decision_about_cash_is_booked_by_whoever_answers_for_it(): void
    {
        $issue = function (): CourierSyncIssue {
            $delivery = $this->assigned(null, $this->cash());
            $delivery->update(['cash_booking' => CashBooking::REVIEW]);

            return CourierSyncIssue::create([
                'store_id' => $this->store->id, 'branch_id' => $this->branch->id, 'courier_id' => $this->courier->id, 'delivery_id' => $delivery->id,
                'type' => CourierOpType::DELIVERED, 'reason' => CourierIssueReason::CASH_UNSETTLED, 'payload' => [],
            ])->refresh();
        };
        [$one, $two, $three] = [$issue(), $issue(), $issue()];
        $book = $this->book();
        $this->dispatch($this->manager, 'POST', "issues/{$one->uuid}/resolve", ['decision' => 'cash_settled'])->assertOk();
        $this->assertSame(['settledIssue:cash_settled:open'], $this->told($book));

        $this->without(Permission::COURIER_CASH_MANAGE, UserRole::MANAGER);
        $this->dispatch($this->manager, 'POST', "issues/{$two->uuid}/resolve", ['decision' => 'cash_kept'])->assertStatus(403);
        $this->assertNull($two->refresh()->resolved_at);
        $this->assertSame([], $this->told($book));

        // The order went on without them: whoever delivers it has its cash, and the issue is only settled
        $two->delivery->update(['cash_booking' => null]);
        $refused = $this->dispatch($this->owner, 'POST', "issues/{$two->uuid}/resolve", ['decision' => 'cash_kept'])->assertStatus(422);
        $this->assertSame(['reason' => 'decision_not_allowed', 'decisions' => ['cash_settled']], $refused->json('data'));
        $this->assertSame([], $this->told($book));
        $this->dispatch($this->owner, 'POST', "issues/{$two->uuid}/resolve", ['decision' => 'cash_settled'])->assertOk();
        $this->assertSame(['settledIssue:cash_settled:open'], $this->told($book));

        // Nothing is kept (wave K1): a word in the journal, as before
        $this->app->bind(CourierCashBook::class, NullCashBook::class);
        $this->dispatch($this->manager, 'POST', "issues/{$three->uuid}/resolve", ['decision' => 'cash_kept'])->assertOk();
    }

    // --- the refusals

    public function test_a_pickup_above_the_limit_is_refused_whole_and_passed_by_whoever_may(): void
    {
        $id = $this->courier->id;
        $delivery = $this->bring($this->phone, $this->assigned(null, $this->cash()), 'accepted');
        $version = $delivery->version;
        $book = $this->book();
        $book->refuse = CourierCashBook::CASH_LIMIT;

        $path = "deliveries/{$delivery->uuid}/pickup";
        $refusal = $this->dispatch($this->manager, 'POST', $path)->assertStatus(409);
        CourierContract::assertMatches('dispatch.pickup.409.cash_limit', $refusal->json());
        $this->assertSame(['reason' => 'cash_limit', 'due' => '50000.00', 'assign_first' => false, 'delivery_uuid' => $delivery->uuid, 'courier_id' => $id], $refusal->json('data'));
        $rejected = $this->act($this->phone, 'picked_up', $delivery);
        $this->assertSame(['rejected', 'cash_limit', ['due' => '50000.00']], [$rejected['status'], $rejected['reason'], $rejected['data']]);
        $this->assertSame([DeliveryState::ACCEPTED, $version, null], [$delivery->refresh()->state, $delivery->version, $delivery->cash_held_by]);
        $this->assertSame('courier_assigned', $delivery->order->refresh()->status->value);
        $this->told($book);

        $this->without(Permission::COURIER_CASH_MANAGE, UserRole::MANAGER);
        $this->dispatch($this->manager, 'POST', $path, ['override_limit' => true])->assertStatus(403);
        $this->assertSame([], $this->told($book));
        $this->dispatch($this->owner, 'POST', $path, ['override_limit' => true])->assertOk();
        $this->assertSame(["beforePickup:{$id}:staff:override:held=-", "moved:-:{$id}"], $this->told($book));
    }

    public function test_an_order_route_that_chose_the_courier_itself_undoes_the_choice(): void
    {
        $order = $this->deliveryOrder(OrderStatus::READY, $this->cash());
        $book = $this->book();
        $book->refuse = CourierCashBook::CASH_LIMIT;

        $fixture = CourierContract::fixture('order.status.409.cash_limit');
        $answer = $this->actingAs($this->manager, 'sanctum')->postJson("/api/v1/orders/{$order->uuid}/status", $fixture['request']['body'])->assertStatus(409);
        $this->assertSame(array_keys($fixture['response']['data']), array_keys($answer->json('data')));
        CourierContract::assertMatches('order.status.409.cash_limit', $answer->json());
        $this->assertTrue($answer->json('data.assign_first'));
        $this->assertNull($answer->json('data.delivery_uuid'), 'made in this move, and gone with it');
        $this->assertContains($answer->json('data.courier_id'), [$this->courier->id, $this->second->id]);
        // Nothing is left of it: the order is ready and nobody's
        $this->assertSame(['ready', null], [$order->refresh()->status->value, $order->courier_id]);
        $this->assertNull($this->deliveryOf($order));
    }

    public function test_the_refusal_names_only_a_delivery_that_is_still_there(): void
    {
        $book = $this->book();
        $book->refuse = CourierCashBook::CASH_LIMIT;
        $out = fn (Order $order) => $this->actingAs($this->manager, 'sanctum')->postJson("/api/v1/orders/{$order->uuid}/status", ['status' => 'on_the_way'])->assertStatus(409)->json('data');

        // Let go of before: the row waits for its next courier, who is chosen here
        $released = $this->assigned(null, $this->cash());
        $this->dispatch($this->manager, 'POST', "deliveries/{$released->uuid}/release")->assertOk();
        $data = $out($released->order);
        $this->assertSame([true, $released->uuid], [$data['assign_first'], $data['delivery_uuid']]);
        $this->assertSame(DeliveryState::RELEASED, $released->refresh()->state);

        // Assigned before the store had the app: its delivery is made on the way to the refusal
        $order = $this->deliveryOrder(OrderStatus::COURIER_ASSIGNED, $this->cash() + ['courier_id' => $this->courier->id]);
        $data = $out($order);
        $this->assertSame([false, null, $this->courier->id], [$data['assign_first'], $data['delivery_uuid'], $data['courier_id']]);
        $this->assertNull($this->deliveryOf($order));
    }

    public function test_an_account_in_use_is_tried_again(): void
    {
        $delivery = $this->bring($this->phone, $this->assigned(null, $this->cash()), 'accepted');
        $book = $this->book();
        $book->refuse = CourierCashBook::BUSY;
        $op = $this->op('picked_up', $delivery);
        $ops = CourierOp::query()->count();
        $result = $this->sync($this->phone, [$op])->assertOk()->json('data.results.0');
        $this->assertSame(['retry', null], [$result['status'], $result['reason']]);
        $this->assertSame($ops, CourierOp::query()->count(), 'nothing is decided about the op');
        $this->assertSame(['reason' => 'busy'], $this->dispatch($this->manager, 'POST', "deliveries/{$delivery->uuid}/pickup")->assertStatus(409)->json('data'));

        $book->refuse = null;
        $this->assertSame('applied', $this->sync($this->phone, [$op])->assertOk()->json('data.results.0.status'), 'the same op, sent again');
    }

    // --- what is read

    public function test_what_the_screens_read_comes_from_the_book(): void
    {
        $delivery = $this->bring($this->phone, $this->assigned(null, $this->cash()), 'accepted');
        $live = fn (User $staff) => $this->dispatch($staff, 'GET', 'couriers/live')->assertOk();
        // Nothing is kept (wave K1)
        $this->app->bind(CourierCashBook::class, NullCashBook::class);
        $this->assertNull($this->api($this->phone, 'GET', 'me')->assertOk()->json('data.cash'));
        $this->assertSame('0.00', $this->api($this->phone, 'GET', "deliveries/{$delivery->uuid}")->json('data.payment.due_at_pickup'));
        CourierContract::assertMatches('dispatch.couriers_live', $live($this->owner)->json());

        $book = $this->book();
        $this->travel(5)->seconds();
        $this->assertSame(['balance' => '-15000.00', 'held' => '0.00', 'limit' => '200000.00'], $this->api($this->phone, 'GET', 'me')->assertOk()->json('data.cash'));
        $shown = $this->api($this->phone, 'GET', "deliveries/{$delivery->uuid}")->assertOk();
        CourierContract::assertMatches('courier.delivery.cash_due', $shown->json());
        $this->assertSame('50000.00', $shown->json('data.payment.due_at_pickup'));
        CourierContract::assertMatches('dispatch.couriers_live.cash', $live($this->manager)->json());
        $this->assertSame('70000.00', $live($this->manager)->json('data.0.cash_balance'));
        $this->without(Permission::COURIER_CASH_MANAGE, UserRole::MANAGER);
        CourierContract::assertMatches('dispatch.couriers_live', $live($this->manager)->json());

        // In their hands nothing is due any more
        $this->bring($this->phone, $this->assigned(null, $this->cash()), 'accepted');
        $this->act($this->phone, 'picked_up', $delivery);
        $this->assertSame('0.00', $this->api($this->phone, 'GET', "deliveries/{$delivery->uuid}")->json('data.payment.due_at_pickup'));
        $this->told($book);
    }

    public function test_a_shift_with_the_stores_money_ends_when_the_store_lets_it(): void
    {
        $book = $this->book();
        $book->open = ['balance' => '85000.00', 'held' => '0.00'];
        $this->settings(['end_shift_with_cash' => 'block']);
        $refusal = $this->api($this->phone, 'POST', 'shift/end')->assertStatus(409);
        $this->assertSame(CourierContract::response('courier.shift_end.409.cash_in_hand'), $refusal->json());
        // The store owes the courier: no reason to keep them
        $book->open = ['balance' => '-15000.00', 'held' => '0.00'];
        $this->api($this->phone, 'POST', 'shift/end')->assertOk();
        // The staff end anybody's shift, and a store that only warns lets the courier go
        $book->open = ['balance' => '85000.00', 'held' => '0.00'];
        $this->dispatch($this->manager, 'POST', "couriers/{$this->second->id}/shift/end")->assertOk();
        $this->settings(['end_shift_with_cash' => 'warn']);
        $this->startShift($this->phone)->assertOk();
        $this->api($this->phone, 'POST', 'shift/end')->assertOk();
    }

    public function test_an_earning_is_on_the_delivery_and_on_the_shift(): void
    {
        $this->app->bind(CourierEarningsBook::class, fn () => new class implements CourierEarningsBook
        {
            public function delivered(Order $order, Delivery $delivery): ?string { return '7000.50'; }
        });
        foreach ([1 => ['7000.50', '50000.00'], 2 => ['14001.00', '100000.00']] as $count => [$sum, $cash]) {
            $delivery = $this->bring($this->phone, $this->assigned(null, $this->cash()), 'picked_up');
            $this->act($this->phone, 'delivered', $delivery);
            $this->assertSame('7000.50', $delivery->refresh()->earning_amount);
            $shift = $this->shiftOf($this->courier);
            $this->assertSame([$count, $sum, $cash], [$shift->deliveries_count, $shift->earnings, $shift->cash_collected]);
        }
    }

    // --- nobody writes past the book

    /**
     * `cash_held_by` and `cash_held_amount` are written through DeliveryWriter::save() only (which tells moved()): by these
     * files, each of which hands its attributes to the writer, and never by a query.
     */
    public function test_only_the_writers_side_touches_who_holds_the_goods(): void
    {
        $writers = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(app_path(), \FilesystemIterator::SKIP_DOTS)) as $file) {
            $source = (string) file_get_contents($file->getPathname());
            if (preg_match('/[\'"](deliveries\.)?cash_held_(by|amount)[\'"]\s*=>|->cash_held_(by|amount)\s*=[^=]|goodsWith\(/', $source) !== 1) {
                continue;
            }
            $name = basename($file->getPathname());
            $writers[] = $name;
            // DeliveryFoods says what the row should read; whoever asked it saves that
            if (!in_array($name, ['Delivery.php', 'DeliveryWriter.php', 'DeliveryFoods.php'], true)) {
                $this->assertDoesNotMatchRegularExpression('/->(update|forceFill|fill)\(\[[^;]*cash_held_/s', $source, $name);
                $this->assertStringContainsString('writer->save(', $source, $name);
            }
        }
        sort($writers);
        $this->assertSame(['CourierDeliveryTracker.php', 'Delivery.php', 'DeliveryAdoption.php', 'DeliveryFoods.php', 'DeliveryMoves.php', 'DeliveryWriter.php'], $writers);
    }

    /** Every place that asks a book is named in its doc comment, and nobody else asks. */
    public function test_the_contracts_name_every_caller(): void
    {
        foreach ([CourierCashBook::class => 'Contracts/CourierCashBook.php', CourierEarningsBook::class => 'Contracts/CourierEarningsBook.php'] as $contract => $path) {
            $doc = (string) file_get_contents(app_path("Domain/Courier/{$path}"));
            $short = class_basename($contract);
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(app_path(), \FilesystemIterator::SKIP_DOTS)) as $file) {
                $name = basename($file->getPathname(), '.php');
                if ($name === $short || $name === 'CourierServiceProvider' || str_contains($file->getPathname(), 'Domain/Courier/Cash/Null') || str_contains($file->getPathname(), 'Domain/Courier/Earnings/Null')) {
                    continue;
                }
                if (preg_match("/app\\({$short}::class\\)|private readonly {$short} /", (string) file_get_contents($file->getPathname())) === 1) {
                    $this->assertStringContainsString($name, $doc, "{$name} asks {$short}: name it there");
                }
            }
        }
    }

    // --- the Null books

    public function test_the_null_books_read_nothing_and_refuse_nothing(): void
    {
        // K2-S3 bound the real one: Cash/ tests it
        $this->assertInstanceOf(CourierCash::class, $this->app->make(CourierCashBook::class));
        $this->app->bind(CourierCashBook::class, NullCashBook::class);
        $this->assertInstanceOf(EarningsBook::class, $this->app->make(CourierEarningsBook::class));
        $delivery = $this->bring($this->phone, $this->assigned(null, $this->cash()), 'accepted');
        $order = $delivery->order;
        $issue = new CourierSyncIssue();
        [$book, $id] = [new NullCashBook(), $this->courier->id];

        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->assertFalse($book->active());
        $book->beforePickup($order, $delivery, $id, null, false);
        $book->moved($delivery, null, $id);
        $book->delivered($order, $delivery, null);
        $book->closedUnseen($delivery, $id, '50000.00');
        $book->lost($delivery, $this->manager, null);
        $book->settledIssue($issue, CourierIssueDecision::CASH_KEPT, $this->manager);
        $this->assertNull($book->summary($this->store->id, $id));
        $this->assertSame('0.00', $book->dueAtPickup($order, $delivery, $id));
        $this->assertNull($book->outstanding($id));
        $this->assertSame([$id => '0.00'], $book->balances($this->store->id, [$id]));
        $this->assertNull((new NullEarningsBook())->delivered($order, $delivery));
        $this->assertSame(0, app(RetryCourierCashBookings::class)->run());
        $this->assertSame([], DB::getQueryLog());
        DB::disableQueryLog();
        $this->assertFalse($delivery->isDirty());

        // And nothing of K2 is written on the way of an order
        $this->act($this->phone, 'picked_up', $delivery);
        $this->act($this->phone, 'delivered', $delivery);
        $delivery->refresh();
        $this->assertSame([DeliveryState::DELIVERED, null, null, null], [$delivery->state, $delivery->cash_booking, $delivery->cash_booked_at, $delivery->earning_amount]);
        foreach (['courier_cash_accounts', 'courier_cash_entries', 'courier_cash_handovers', 'courier_earnings'] as $table) {
            $this->assertSame(0, DB::table($table)->count(), $table);
        }
        $this->artisan('courier:cash-retry')->assertSuccessful();
        // An override and a limit nobody keeps: ignored, as in wave K1, whoever asks
        $next = $this->bring($this->phone, $this->assigned(null, $this->cash()), 'accepted');
        $this->without(Permission::COURIER_CASH_MANAGE, UserRole::MANAGER);
        $this->dispatch($this->manager, 'POST', "deliveries/{$next->uuid}/pickup", ['override_limit' => true])->assertOk();
    }

    public function test_the_event_goes_to_the_store_and_to_every_till_of_it(): void
    {
        Branch::create(['store_id' => $this->makeStore('Boshqa')->id, 'name' => 'Begona', 'address' => 'Yunusobod', 'latitude' => 41.3, 'longitude' => 69.2]);
        $branches = Branch::query()->where('store_id', $this->store->id)->orderBy('id')->pluck('id')->all();
        $this->assertGreaterThan(1, count($branches));
        $event = CourierCashChanged::of($this->store->id, $this->courier->id);
        $this->assertSame($branches, $event->branchIds);
        $this->assertSame(["private-courier.{$this->courier->id}", "private-store.{$this->store->id}", ...array_map(fn (int $id) => "private-pos-branch.{$id}", $branches)], array_map(fn ($channel) => $channel->name, $event->broadcastOn()));
    }
}
