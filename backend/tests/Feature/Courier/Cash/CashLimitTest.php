<?php

namespace Tests\Feature\Courier\Cash;

use App\Domain\Courier\Cash\CashGlance;
use App\Domain\Courier\Cash\CashOfDelivery;
use App\Domain\Courier\Cash\CashOffice;
use App\Domain\Courier\Cash\CourierCash;
use App\Domain\Courier\Contracts\CourierCashBook;
use App\Domain\Courier\Deliveries\DeliveryOp;
use App\Domain\Courier\Deliveries\DeliveryWriter;
use App\Domain\Courier\Enums\CashBooking;
use App\Domain\Courier\Enums\CashEntryType;
use App\Domain\Courier\Enums\CourierPayMode;
use App\Domain\Courier\Models\CourierCashAccount;
use App\Domain\Courier\Models\CourierCashEntry;
use App\Domain\Courier\Models\CourierSettings;
use App\Domain\Courier\Models\CourierSyncIssue;
use App\Domain\Courier\Models\Delivery;
use App\Enums\OrderStatus;
use App\Models\AuditLog;
use App\Services\Order\OrderTransitionException;
use App\Support\Money;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\CourierContract;
use Tests\TestCase;

/**
 * Phase 7, K2-S3 (docs/PHASE7_PLAN.md 5.3, 5.4; docs/PHASE7_K2_PLAN.md 3: I-3, I-7, I-8, I-10, I-11, I-12, I-14): a courier's money as
 * the moves of a delivery write it.
 */
class CashLimitTest extends TestCase
{
    use CashFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->freezeSecond();
        $this->setUpCash();
    }

    // --- the limit (I-7)

    /** Limit 0: the money comes first, whoever presses; after the hand-over the courier owes nothing. */
    public function test_without_a_limit_the_courier_pays_before_the_food_leaves(): void
    {
        $delivery = $this->accepted();
        $this->assertNull(CourierCashAccount::query()->first(), 'nobody has an account yet');
        $refused = $this->act($this->phone, 'picked_up', $delivery);
        $this->assertSame(['rejected', 'cash_limit', ['due' => '50000.00']], [$refused['status'], $refused['reason'], $refused['data']]);
        $answer = $this->dispatch($this->manager, 'POST', "deliveries/{$delivery->uuid}/pickup")->assertStatus(409);
        CourierContract::assertMatches('dispatch.pickup.409.cash_limit', $answer->json());
        $this->setStatus($delivery->order, $this->courier, 'on_the_way')->assertStatus(409)->assertJsonPath('data.reason', 'cash_limit')->assertJsonPath('data.due', '50000.00');
        $this->assertSame(['accepted', '0.00'], [$delivery->refresh()->state->value, $this->held()]);

        $this->receive($this->courier, '50000')->assertOk()->assertJsonPath('data.balance', '-50000.00');
        $this->applied($this->phone, 'picked_up', $delivery);
        $this->assertSame(['-50000.00', '50000.00'], [$this->balance(), $this->held()]);
        $this->payout($this->courier, '50000')->assertStatus(422)->assertJsonPath('data.reason', 'exceeds_credit')->assertJsonPath('data.max', '0.00');
        $this->applied($this->phone, 'delivered', $delivery);
        $this->assertSame(['0.00', '0.00', ['handover:-50000.00', 'collected:50000.00']], [$this->balance(), $this->held(), $this->lines()]);
        $this->assertSame([CashBooking::BOOKED, []], [$delivery->refresh()->cash_booking, $this->issues($delivery)]);
        $this->assertSame('50000.00', (string) $this->shiftOf($this->courier)->cash_collected);
        $this->proven();
    }

    public function test_the_limit_counts_the_balance_and_the_food_in_hand(): void
    {
        $this->settings(['cash_limit' => '110000']);
        $first = $this->away();
        $second = $this->away();
        $third = $this->accepted();
        $this->assertSame('40000.00', $this->act($this->phone, 'picked_up', $third)['data']['due']);
        $this->applied($this->phone, 'delivered', $first);
        // Collected cash weighs as much as the food did
        $this->assertSame('40000.00', $this->act($this->phone, 'picked_up', $third)['data']['due']);
        // Their own limit in place of the store's
        $this->dispatch($this->owner, 'PUT', "cash/{$this->courier->id}/limit", ['cash_limit' => '150000'])->assertOk()->assertJsonPath('data.limit', '150000.00');
        $this->applied($this->phone, 'picked_up', $third);
        $this->applied($this->phone, 'delivered', $second);
        $this->applied($this->phone, 'delivered', $third);
        $this->assertSame('150000.00', $this->balance());
        $this->proven();
    }

    public function test_an_order_paid_online_asks_for_no_limit(): void
    {
        $delivery = $this->accepted(null, ['payment_method' => 'paylov', 'payment_status' => 'paid']);
        $this->assertSame('0.00', $this->api($this->phone, 'GET', "deliveries/{$delivery->uuid}")->json('data.payment.due_at_pickup'));
        $this->applied($this->phone, 'picked_up', $delivery);
        $this->applied($this->phone, 'delivered', $delivery);
        $this->assertSame([[], null], [$this->lines(), $delivery->refresh()->cash_booking]);
    }

    public function test_a_manager_may_let_a_courier_go_above_it(): void
    {
        $delivery = $this->accepted();
        $this->dispatch($this->manager, 'POST', "deliveries/{$delivery->uuid}/pickup", ['override_limit' => true])->assertOk();
        $audit = AuditLog::query()->where('action', 'courier_cash.limit_overridden')->sole();
        $this->assertSame(['50000.00', '0.00', $this->courier->id], [$audit->payload_json['due'], $audit->payload_json['limit'], $audit->payload_json['courier_id']]);
        $this->assertSame([], $this->issues($delivery));
        $this->applied($this->phone, 'delivered', $delivery);
        $this->assertSame('50000.00', $this->balance());
    }

    /** I-8: what happened without a connection is never refused: one issue, the money when it is known. */
    public function test_an_offline_pickup_above_the_limit_is_an_issue(): void
    {
        $delivery = $this->accepted();
        $ops = [$this->op('picked_up', $delivery, [], null, true), $this->op('delivered', $delivery, [], null, true)];
        $this->assertSame(['applied', 'applied'], array_column($this->sync($this->phone, $ops)->assertOk()->json('data.results'), 'status'));
        $this->assertSame([['over_limit:picked_up'], ['collected:50000.00'], '50000.00'], [$this->issues($delivery), $this->lines(), $this->balance()]);
        $this->assertSame(['duplicate', 'duplicate'], array_column($this->sync($this->phone, $ops)->assertOk()->json('data.results'), 'status'));
        $this->assertSame(['collected:50000.00'], $this->lines());
        $this->assertSame(1, CourierSyncIssue::query()->count());
        $this->proven();
    }

    /** A pickup nobody pressed, filled in by the hand-over. */
    public function test_a_hand_over_that_fills_in_the_pickup_opens_one_issue(): void
    {
        $one = $this->accepted();
        $this->applied($this->phone, 'delivered', $one);
        $this->assertSame([['over_limit:picked_up'], ['collected:50000.00']], [$this->issues($one), $this->lines()]);
        $this->proven();
    }

    /** The owner, or a manager, who delivers: no limit, and the cash is with the store at once. */
    public function test_a_manager_who_delivers_owes_nothing(): void
    {
        $phone = $this->phone($this->owner);
        $this->startShift($phone)->assertOk();
        $delivery = $this->accepted($phone);
        $this->assertSame('0.00', $this->api($phone, 'GET', "deliveries/{$delivery->uuid}")->json('data.payment.due_at_pickup'));
        $this->applied($phone, 'picked_up', $delivery);
        $this->applied($phone, 'delivered', $delivery);
        $this->assertSame([['collected:50000.00', 'handover:-50000.00'], '0.00', []], [$this->lines($this->owner), $this->balance($this->owner), $this->issues($delivery)]);
        $handover = DB::table('courier_cash_handovers')->first();
        $this->assertSame(['self', $this->owner->id, $this->owner->id, "self:{$delivery->uuid}"], [$handover->source, $handover->courier_id, $handover->received_by, $handover->request_key]);
        // The hand-over of it is on the books: nothing left to take off
        $this->cash("{$this->owner->id}/non-cash", ['order_uuid' => $delivery->order->uuid, 'note' => "Kartaga o'tkazgan"])->assertStatus(422)->assertJsonPath('data.reason', 'not_collected');
        $this->proven();
    }

    // --- the fee (Q3)

    public function test_the_fee_of_the_courier_stays_with_them(): void
    {
        $this->settings(['pay_mode' => 'delivery_fee']);
        $delivery = $this->accepted(null, ['delivery_price' => 12000]);
        $this->assertSame('38000.00', $this->act($this->phone, 'picked_up', $delivery)['data']['due']);
        $this->receive($this->courier, '38000')->assertOk();
        $this->applied($this->phone, 'picked_up', $delivery);
        $this->applied($this->phone, 'delivered', $delivery);
        $this->assertSame([['handover:-38000.00', 'collected:50000.00', 'fee_kept:-12000.00'], '0.00'], [$this->lines(), $this->balance()]);

        // Paid online: the store owes the fee
        $online = $this->accepted(null, ['delivery_price' => 12000, 'payment_method' => 'paylov', 'payment_status' => 'paid']);
        $this->applied($this->phone, 'picked_up', $online);
        $this->applied($this->phone, 'delivered', $online);
        $this->assertSame(['-12000.00', CashBooking::BOOKED], [$this->balance(), $online->refresh()->cash_booking]);
        $this->payout($this->courier, '12000')->assertOk()->assertJsonPath('data.balance', '0.00');
        $this->proven();
    }

    /** The row says the food is worth less by a fee they do not keep: the whole cash is handed over all the same. */
    public function test_a_manager_who_delivers_keeps_no_fee(): void
    {
        $this->settings(['pay_mode' => 'delivery_fee']);
        $phone = $this->phone($this->owner);
        $this->startShift($phone)->assertOk();
        $delivery = $this->accepted($phone, ['delivery_price' => 12000]);
        $this->applied($phone, 'picked_up', $delivery);
        $this->assertSame('38000.00', $this->held($this->owner));
        $this->applied($phone, 'delivered', $delivery);
        $this->assertSame([['collected:50000.00', 'handover:-50000.00'], '0.00', '0.00'], [$this->lines($this->owner), $this->balance($this->owner), $this->held($this->owner)]);
        $this->assertNull(app(CourierCashBook::class)->outstanding($this->owner->id));
        // Paid online: nothing at all
        $online = $this->accepted($phone, ['delivery_price' => 12000, 'payment_method' => 'paylov', 'payment_status' => 'paid']);
        $this->applied($phone, 'picked_up', $online);
        $this->applied($phone, 'delivered', $online);
        $this->assertSame([2, null], [count($this->lines($this->owner)), $online->refresh()->cash_booking]);
        $this->proven();
    }

    /** The pickup nobody pressed: the rule of the pay is on the row all the same. */
    public function test_the_fee_of_a_filled_pickup_stays_with_the_courier(): void
    {
        $this->settings(['pay_mode' => 'delivery_fee', 'cash_limit' => '100000']);
        $delivery = $this->accepted(null, ['delivery_price' => 12000]);
        $this->applied($this->phone, 'delivered', $delivery);
        $this->assertSame([['collected:50000.00', 'fee_kept:-12000.00'], '38000.00'], [$this->lines(), $this->balance()]);
    }

    public function test_the_worth_of_the_food_is_what_the_writer_puts_on_the_row(): void
    {
        foreach ([CourierPayMode::DELIVERY_FEE, CourierPayMode::NONE] as $mode) {
            $this->settings(['pay_mode' => $mode->value]);
            foreach ([[50000, 12000, 'cash'], [9000, 12000, 'cash'], [50000, 0, 'cash'], [50000, 12000, 'paylov']] as [$total, $fee, $method]) {
                $order = $this->deliveryOrder(OrderStatus::READY, ['total_price' => $total, 'delivery_price' => $fee, 'payment_method' => $method]);
                $this->assertSame(app(DeliveryWriter::class)->goodsWith($order, new Delivery(), $this->courier->id)['cash_held_amount'], CashOfDelivery::goods($order, $mode)->toString(), "{$mode->value} {$total} {$fee} {$method}");
            }
        }
    }

    // --- food that changes hands (I-14)

    public function test_food_handed_over_on_the_way_is_the_new_couriers_once_they_say_so(): void
    {
        $delivery = $this->away();
        $this->assertSame('-50000.00', $this->balance());
        $this->dispatch($this->manager, 'POST', "deliveries/{$delivery->uuid}/reassign", ['courier_id' => $this->second->id])->assertOk();
        $this->payout($this->courier, '50000')->assertStatus(422)->assertJsonPath('data.reason', 'exceeds_credit');
        $this->assertSame('cash_limit', $this->act($this->theirs, 'picked_up', $delivery)['reason']);
        $this->receive($this->second, '50000')->assertOk();
        $this->applied($this->theirs, 'picked_up', $delivery);
        $this->assertSame(['0.00', '50000.00'], [$this->held(), $this->held($this->second)]);
        $this->payout($this->courier, '50000')->assertOk()->assertJsonPath('data.balance', '0.00');
        $this->applied($this->theirs, 'delivered', $delivery);
        $this->assertSame([['handover:-50000.00', 'payout:50000.00'], ['handover:-50000.00', 'collected:50000.00']], [$this->lines(), $this->lines($this->second)]);
        $this->proven();
    }

    public function test_a_hand_over_nobody_confirmed_is_collected_by_whoever_delivered(): void
    {
        $delivery = $this->away();
        $this->dispatch($this->manager, 'POST', "deliveries/{$delivery->uuid}/reassign", ['courier_id' => $this->second->id])->assertOk();
        $this->applied($this->theirs, 'delivered', $delivery);
        $this->assertSame([['over_limit:picked_up'], ['collected:50000.00'], '0.00'], [$this->issues($delivery), $this->lines($this->second), $this->held()]);
        $this->payout($this->courier, '50000')->assertOk();
        $this->proven();
    }

    // --- an order that is cancelled (I-11)

    public function test_a_courier_who_paid_in_gets_it_back_once_the_store_has_the_food(): void
    {
        // Before the pickup: at once
        $delivery = $this->accepted();
        $this->receive($this->courier, '50000')->assertOk();
        $this->setStatus($delivery->order, $this->owner, 'canceled')->assertOk();
        $this->payout($this->courier, '50000')->assertOk();

        // On the way: once the staff have it back, not on the courier's word
        $delivery = $this->away();
        $this->setStatus($delivery->order, $this->owner, 'canceled')->assertOk();
        $this->applied($this->phone, 'returned', $delivery);
        $this->payout($this->courier, '50000')->assertStatus(422)->assertJsonPath('data.max', '0.00');
        $this->dispatch($this->manager, 'POST', "deliveries/{$delivery->uuid}/returned", ['result' => 'received'])->assertOk();
        $this->payout($this->courier, '50000')->assertOk()->assertJsonPath('data.balance', '0.00');
        $this->payout($this->courier, '50000')->assertStatus(422)->assertJsonPath('data.reason', 'exceeds_credit');
        $this->proven();
    }

    public function test_a_cancelled_order_that_was_handed_over_is_decided_by_a_person(): void
    {
        foreach (['cash_kept' => ['0.00', 'collected:50000.00'], 'cash_returned' => ['-50000.00', null]] as $decision => [$balance, $line]) {
            $delivery = $this->away();
            $this->setStatus($delivery->order, $this->owner, 'canceled')->assertOk();
            $this->assertSame('order_canceled', $this->act($this->phone, 'delivered', $delivery, [], null, true)['reason']);
            $before = count($this->lines());
            $this->payout($this->courier, '50000')->assertStatus(422)->assertJsonPath('data.reason', 'exceeds_credit');
            $issue = CourierSyncIssue::query()->where('delivery_id', $delivery->id)->open()->sole();
            $this->dispatch($this->manager, 'POST', "issues/{$issue->uuid}/resolve", ['decision' => $decision])->assertOk();
            $this->assertSame([$balance, '0.00'], [$this->balance(), $this->held()], $decision);
            $this->assertSame($line === null ? [] : [$line], array_slice($this->lines(), $before));
            $this->assertFalse($delivery->refresh()->return_pending);
        }
        $this->payout($this->courier, '50000')->assertOk();
        $this->proven();
    }

    // --- food that was lost

    public function test_lost_food_is_the_couriers_debt_once(): void
    {
        $this->settings(['cash_limit' => '60000']);
        $delivery = $this->away();
        $this->applied($this->phone, 'arrived', $delivery);
        $this->travel(601)->seconds();
        $this->applied($this->phone, 'failed', $delivery, ['reason' => 'absent']);
        $this->dispatch($this->manager, 'POST', "deliveries/{$delivery->uuid}/returned", ['result' => 'lost', 'note' => 'Yiqilib tushgan'])->assertOk();
        $this->assertSame([['goods_lost:50000.00'], '0.00'], [$this->lines(), $this->held()]);
        $this->assertSame('Yiqilib tushgan', CourierCashEntry::query()->sole()->note);
        $this->assertStringNotContainsString('Yiqilib', (string) AuditLog::query()->where('action', 'courier_cash.goods_lost')->sole()->toJson());

        // It was handed over after all: asked for once, and no limit is broken by the same food
        $this->act($this->phone, 'delivered', $delivery, [], null, true);
        $this->assertSame([['goods_lost:50000.00', 'adjustment:-50000.00', 'collected:50000.00'], '50000.00'], [$this->lines(), $this->balance()]);
        $this->assertNotContains('over_limit:picked_up', $this->issues($delivery));
        $this->proven();
    }

    /** The pickup filled in for a courier whose food was written off: nobody took other food, and no limit is asked. At the counter it is. */
    public function test_food_on_the_balance_is_not_counted_in_the_hand_again(): void
    {
        $this->settings(['cash_limit' => '60000']);
        $delivery = $this->away();
        $this->applied($this->phone, 'arrived', $delivery);
        $this->travel(601)->seconds();
        $this->applied($this->phone, 'failed', $delivery, ['reason' => 'absent']);
        $this->dispatch($this->manager, 'POST', "deliveries/{$delivery->uuid}/returned", ['result' => 'lost', 'note' => 'Yiqilib tushgan'])->assertOk();
        $this->dispatch($this->manager, 'POST', "deliveries/{$delivery->uuid}/reassign", ['courier_id' => $this->courier->id])->assertOk();
        // What is picked up at the store is of food that nobody has lost yet, whatever is on the account: as due_at_pickup says
        $this->assertSame('40000.00', app(CourierCashBook::class)->dueAtPickup($delivery->order, $delivery->refresh(), $this->courier->id));
        $this->assertSame(['cash_limit', ['due' => '40000.00']], array_values(array_intersect_key($this->act($this->phone, 'picked_up', $delivery), array_flip(['reason', 'data']))));
        // At the door with no word of a pickup: no food is put into their hand
        $this->applied($this->phone, 'arrived', $delivery);
        $this->assertSame([[], '0.00', false], [$this->issues($delivery), $this->held(), $delivery->refresh()->handover_pending]);
        // And delivered: the cash in place of the loss, and a person says whether it was another food
        $this->applied($this->phone, 'delivered', $delivery);
        $this->assertSame([['goods_lost:50000.00', 'adjustment:-50000.00', 'collected:50000.00'], ['lost_then_delivered:delivered']], [$this->lines(), $this->issues($delivery)]);
        $issue = CourierSyncIssue::query()->sole();
        $this->dispatch($this->manager, 'POST', "issues/{$issue->uuid}/resolve", ['decision' => 'cash_kept'])->assertOk();
        $this->assertSame(['100000.00', 1], [$this->balance(), CourierSyncIssue::query()->whereNotNull('resolved_at')->count()]);
        $this->proven();
    }

    // --- the app was off (I-12)

    public function test_an_order_that_ended_while_the_app_was_off_is_not_booked_by_itself(): void
    {
        $delivery = $this->away();
        $lines = $this->lines();
        $this->courierApp(false);
        $this->setStatus($delivery->order, $this->courier, 'delivered')->assertOk();
        $elsewhere = $this->deliveryOrder(OrderStatus::READY);
        $this->assign($elsewhere, $this->second);
        $this->setStatus($elsewhere, $this->second, 'on_the_way')->assertOk();
        $this->setStatus($elsewhere, $this->second, 'delivered')->assertOk();
        $this->assertSame([$lines, []], [$this->lines(), $this->lines($this->second)]);

        $this->courierApp(true);
        $this->api($this->phone, 'GET', 'deliveries')->assertOk();
        $this->api($this->phone, 'POST', 'shift/end')->assertOk();
        $this->assertSame([CashBooking::REVIEW, ['cash_unsettled:delivered'], $lines], [$delivery->refresh()->cash_booking, $this->issues($delivery), $this->lines()]);
        $this->artisan('courier:cash-retry')->assertSuccessful();
        $this->assertSame($lines, $this->lines(), 'a person decides');

        $issue = CourierSyncIssue::query()->sole();
        $this->dispatch($this->manager, 'POST', "issues/{$issue->uuid}/resolve", ['decision' => 'cash_kept'])->assertOk();
        $this->assertSame([[...$lines, 'collected:50000.00'], CashBooking::BOOKED, '0.00'], [$this->lines(), $delivery->refresh()->cash_booking, $this->balance()]);
        $this->assertSame($issue->id, CourierCashEntry::query()->latest('id')->first()->issue_id);
        $this->proven();
    }

    /** Goods that vanished from a row that goes on: the issue, and nothing about a cash that may still come. */
    public function test_goods_that_vanish_from_a_row_that_goes_on(): void
    {
        $delivery = $this->accepted();
        app(CourierCashBook::class)->closedUnseen($delivery, $this->second->id, '50000.00');
        $this->assertSame([null, ['cash_unsettled:delivered']], [$delivery->refresh()->cash_booking, $this->issues($delivery)]);
        app(CourierCashBook::class)->closedUnseen($delivery, $this->second->id, '0.00');
        // Another holder is another question: the row forgets both, the issues neither
        app(CourierCashBook::class)->closedUnseen($delivery, $this->courier->id, '50000');
        $this->assertSame([[['amount' => '50000.00', 'courier_id' => $this->second->id]], [['amount' => '50000.00', 'courier_id' => $this->courier->id]]], $this->vanished());
        // What is decided about the one leaves the food of the other alone
        $this->receive($this->courier, '50000')->assertOk();
        $this->applied($this->phone, 'picked_up', $delivery);
        foreach (CourierSyncIssue::query()->get() as $issue) {
            $this->dispatch($this->manager, 'POST', "issues/{$issue->uuid}/resolve", ['decision' => 'cash_settled'])->assertOk();
        }
        $this->assertSame(['50000.00', [], 'picked_up'], [$this->held(), $this->lines($this->second), $delivery->refresh()->state->value]);
        $this->applied($this->phone, 'delivered', $delivery);
        $this->assertSame('0.00', $this->balance());
        $this->proven();
    }

    /** The row ended: the cash asked about is the last holder's, an issue of their own, whoever else has one. */
    public function test_the_issue_of_a_row_that_ended_is_the_last_holders(): void
    {
        $delivery = $this->away();
        $book = app(CourierCashBook::class);
        $book->closedUnseen($delivery, $this->second->id, '50000');
        $writer = ['state' => 'canceled', 'cash_held_by' => null, 'cash_held_amount' => null, 'ended_at' => now()];
        $delivery->forceFill($writer)->save();
        $book->closedUnseen($delivery, $this->courier->id, '50000');
        $issue = CourierSyncIssue::query()->where('courier_id', $this->courier->id)->sole();
        $this->assertSame([CashBooking::REVIEW, [$this->second->id, $this->courier->id]], [$delivery->refresh()->cash_booking, array_column(array_merge(...$this->vanished()), 'courier_id')]);

        // Charged by hand before anybody decided: that was the answer, and the sum is not asked for twice
        app(CashOffice::class)->charge($this->store->id, $this->courier->id, Money::of('50000'), 'Pul unda', $delivery->order->uuid, $this->manager);
        $lines = $this->lines();
        $this->dispatch($this->manager, 'POST', "issues/{$issue->uuid}/resolve", ['decision' => 'cash_kept'])->assertOk();
        $this->assertSame([[...$lines, 'adjustment:-50000.00', 'collected:50000.00'], CashBooking::BOOKED], [$this->lines(), $delivery->refresh()->cash_booking]);
        $this->proven();
    }

    /** Paid online: nothing is owed for it by itself, and who lost it is known. */
    public function test_lost_food_of_an_online_order_is_written_down_and_not_charged(): void
    {
        $delivery = $this->away(null, ['payment_method' => 'paylov', 'payment_status' => 'paid']);
        $lines = $this->lines();
        $this->applied($this->phone, 'arrived', $delivery);
        $this->travel(601)->seconds();
        $this->applied($this->phone, 'failed', $delivery, ['reason' => 'absent']);
        $this->dispatch($this->manager, 'POST', "deliveries/{$delivery->uuid}/returned", ['result' => 'lost', 'note' => 'Yiqilib tushgan'])->assertOk();
        $this->assertSame($lines, $this->lines());
        $this->assertSame($this->courier->id, AuditLog::query()->where('action', 'courier_cash.goods_lost')->sole()->payload_json['courier_id'] ?? null);
    }

    /**
     * What the open issues remember of the goods, each of its courier's.
     *
     * @return list<list<array<string, mixed>>>
     */
    private function vanished(): array
    {
        return CourierSyncIssue::query()->orderBy('id')->get()->map(fn (CourierSyncIssue $issue) => array_map(function (array $one) {
            ksort($one);

            return $one;
        }, $issue->payload['held']))->all();
    }

    // --- a refund (I-10)

    public function test_a_refund_changes_nothing_of_the_couriers(): void
    {
        $delivery = $this->away();
        $this->applied($this->phone, 'delivered', $delivery);
        $lines = $this->lines();
        $delivery->order->refresh()->forceFill(['status' => OrderStatus::REFUNDED])->save();
        $this->act($this->phone, 'delivered', $delivery, [], null, true);
        $this->artisan('courier:cash-retry')->assertSuccessful();
        $this->assertSame($lines, $this->lines());
        $this->proven();
    }

    // --- a booking that failed

    public function test_a_booking_that_fails_never_undoes_the_hand_over(): void
    {
        $this->settings(['cash_limit' => '100000']);
        $delivery = $this->away();
        // Whatever goes wrong inside: here the journal refuses the line
        $refuse = true;
        CourierCashEntry::creating(function () use (&$refuse) {
            if ($refuse) {
                throw new \RuntimeException('no line today');
            }
        });
        $this->applied($this->phone, 'delivered', $delivery);
        $delivery->refresh();
        $this->assertSame([OrderStatus::DELIVERED, CashBooking::DUE, null, []], [$delivery->order->refresh()->status, $delivery->cash_booking, $delivery->cash_booked_at, $this->lines()]);
        $this->assertSame('50000.00', (string) $this->shiftOf($this->courier)->cash_collected, 'collected, only not booked');
        // Not on the account yet, and owed all the same
        $this->assertSame(['balance' => '0.00', 'held' => '50000.00', 'limit' => '100000.00'], $this->api($this->phone, 'GET', 'me')->json('data.cash'));
        $this->assertSame(['balance' => '50000.00', 'held' => '0.00'], app(CourierCashBook::class)->outstanding($this->courier->id), 'theirs to pay in');

        // The app is off: no new line
        $refuse = false;
        $this->courierApp(false);
        $this->artisan('courier:cash-retry')->assertSuccessful();
        $this->assertSame([], $this->lines());
        $this->assertSame(['balance' => '50000.00', 'held' => '0.00'], app(CourierCashBook::class)->outstanding($this->courier->id), 'frozen, not forgotten');
        $this->courierApp(true);
        $this->artisan('courier:cash-retry')->assertSuccessful();
        $this->artisan('courier:cash-retry')->assertSuccessful();
        $this->assertSame([['collected:50000.00'], CashBooking::BOOKED], [$this->lines(), $delivery->refresh()->cash_booking]);
        $this->proven();
        CourierCashEntry::flushEventListeners();
    }

    /** A move that began with the app on ends as it began: the courier has the customer's money, and a debt nobody wrote down helps no one. */
    public function test_a_move_in_flight_is_booked_when_the_app_goes_off_under_it(): void
    {
        $this->settings(['cash_limit' => '100000']);
        $delivery = $this->away();
        DB::transaction(function () use ($delivery) {
            $this->courierApp(false);
            app(CourierCashBook::class)->delivered($delivery->order, $delivery, $this->courier);
        });
        $this->assertSame([['collected:50000.00'], CashBooking::BOOKED], [$this->lines(), $delivery->refresh()->cash_booking]);
    }

    /** The cash of a delivery that is due is booked before it is counted. */
    public function test_what_is_due_is_booked_when_the_courier_pays(): void
    {
        $this->settings(['cash_limit' => '100000']);
        $delivery = $this->away();
        $this->applied($this->phone, 'delivered', $delivery);
        DB::table('courier_cash_entries')->count();
        $other = $this->away();
        $refuse = true;
        CourierCashEntry::creating(fn () => $refuse ? throw new \RuntimeException('no line today') : null);
        $this->applied($this->phone, 'delivered', $other);
        CourierCashEntry::flushEventListeners();
        CourierCashEntry::clearBootedModels();
        $this->assertSame(CashBooking::DUE, $other->refresh()->cash_booking);
        $this->receive($this->courier, '100000')->assertOk()->assertJsonPath('data.balance', '0.00');
        $this->assertSame(['collected:50000.00', 'collected:50000.00', 'handover:-100000.00'], $this->lines());
        $this->proven();
    }

    // --- the end of a shift

    public function test_a_shift_ends_with_the_stores_money_or_not(): void
    {
        $this->settings(['cash_limit' => '100000', 'end_shift_with_cash' => 'block']);
        $delivery = $this->away();
        $this->applied($this->phone, 'delivered', $delivery);
        CourierContract::assertMatches('courier.shift_end.409.cash_in_hand', $this->api($this->phone, 'POST', 'shift/end')->assertStatus(409)->json());
        $this->receive($this->courier, '50000')->assertOk();
        $this->api($this->phone, 'POST', 'shift/end')->assertOk();
    }

    // --- whose delivery it is

    /** 7B: the row says `fleet`; such a courier has no account with the store. */
    public function test_a_courier_of_a_fleet_is_nobodys_here(): void
    {
        $delivery = $this->accepted();
        $delivery->setRawAttributes(['courier_kind' => 'fleet'] + $delivery->getAttributes(), true);
        $book = app(CourierCash::class);
        $book->beforePickup($delivery->order, $delivery, $this->courier->id, null, false);
        $book->moved($delivery, null, $this->courier->id);
        $book->delivered($delivery->order, $delivery, null);
        $book->closedUnseen($delivery, $this->courier->id, '50000');
        $this->assertSame('0.00', $book->dueAtPickup($delivery->order, $delivery, $this->courier->id));
        $this->assertSame([0, 0], [CourierCashAccount::query()->count(), CourierSyncIssue::query()->count()]);
    }

    /** A list of many: the figures are read once, whatever the number of rows. */
    public function test_the_due_of_a_list_is_not_asked_row_by_row(): void
    {
        $count = function (): int {
            app(CashGlance::class)->forget();
            DB::flushQueryLog();
            DB::enableQueryLog();
            $answer = $this->dispatch($this->owner, 'GET', 'deliveries')->assertOk();
            DB::disableQueryLog();
            foreach ($answer->json('data.deliveries') as $row) {
                $this->assertSame('50000.00', $row['payment']['due_at_pickup']);
            }

            return count(DB::getQueryLog());
        };
        $this->accepted();
        $this->accepted($this->theirs);
        $few = $count();
        foreach (range(1, 4) as $more) {
            $this->accepted($more % 2 === 0 ? $this->phone : $this->theirs);
        }
        $this->assertSame($few, $count());
    }

    /** The time a lock may take is the caller's again afterwards. */
    public function test_the_lock_timeout_of_the_caller_is_put_back(): void
    {
        DB::statement("SET LOCAL lock_timeout = '7s'");
        $delivery = $this->accepted();
        app(CourierCashBook::class)->moved($delivery, null, $this->courier->id);
        $this->assertSame('7s', DB::scalar("SELECT current_setting('lock_timeout')"));
        $this->assertSame('0.00', (string) CourierSettings::forStore($this->store->id)->cash_limit);
    }

    private function writeLine(CashEntryType $type, string $amount, ?int $deliveryId = null): void
    {
        $accounts = app(\App\Domain\Courier\Cash\CashAccounts::class);
        $accounts->quickly(fn () => $accounts->write($accounts->lock($this->store->id, [$this->courier->id])[$this->courier->id], $type, Money::of($amount), $this->owner->id, ['delivery_id' => $deliveryId]));
    }
}
