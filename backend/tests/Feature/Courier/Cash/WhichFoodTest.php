<?php

namespace Tests\Feature\Courier\Cash;

use App\Domain\Courier\Models\CourierCashEntry;
use App\Domain\Courier\Models\CourierSyncIssue;
use App\Domain\Courier\Models\Delivery;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\User;
use App\Support\Money;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Phase 7, K2-FM2: which food a word, a line or a decision is about (App\Domain\Courier\Deliveries\DeliveryFoods), in the sequences of the
 * second review. A, B and C are the couriers; a food is worth 50 000. What a courier really has at the end is written beside each.
 */
class WhichFoodTest extends TestCase
{
    use FoodFixtures;
    use RefreshDatabase;

    private const FOOD = '50000.00';

    private User $third;

    /** @var array{device: \App\Models\Device, token: string, user: User} */
    private array $hers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->freezeSecond();
        $this->setUpCash('1000000');
        $this->third = $this->makeStaff(UserRole::COURIER, $this->branch);
        $this->hers = $this->phone($this->third);
        $this->startShift($this->hers)->assertOk();
    }

    // --- 1: "delivered" said by a courier who has the order no more

    /** A found the food and has the customer's cash; B is on the way with the one cooked after it. */
    public function test_the_finder_has_the_cash_and_the_other_courier_their_food(): void
    {
        $delivery = $this->away();
        $this->lose($this->phone, $delivery);
        $this->giveTo($this->second, $delivery);
        $this->take($this->theirs, $delivery);
        $this->late($this->phone, 'delivered', $delivery);
        $this->decide($delivery, 'mark_delivered', $this->courier)->assertOk();

        $this->assertSame(['delivered', $this->courier->id], [$delivery->refresh()->state->value, $delivery->courier_id]);
        $this->books([self::FOOD, '0.00'], ['0.00', self::FOOD]);
        // The food was lost before A said so: whether it is that one is asked, and nothing waits for the answer
        $this->assertSame(['lost_then_delivered:delivered'], $this->issues($delivery));
        $this->decide($delivery, 'dismiss')->assertOk();
        $this->books([self::FOOD, '0.00'], ['0.00', self::FOOD]);
        $this->assertSame([], $this->issues($delivery));

        // B brings theirs back: their app reads the order as a cancelled one, and the staff take the food in
        $row = $this->api($this->theirs, 'GET', "deliveries/{$delivery->uuid}")->assertOk()->json('data');
        $this->assertSame(['canceled', true], [$row['state'], $row['flags']['return_pending']]);
        $this->assertContains($delivery->uuid, array_column($this->api($this->theirs, 'GET', 'deliveries')->assertOk()->json('data.deliveries'), 'uuid'));
        $this->assertNotContains($delivery->uuid, array_column($this->api($this->phone, 'GET', 'deliveries')->assertOk()->json('data.deliveries'), 'uuid'));
        $this->applied($this->theirs, 'returned', $delivery);
        $this->books([self::FOOD, '0.00'], ['0.00', self::FOOD]);
        $this->dispatch($this->manager, 'POST', "deliveries/{$delivery->uuid}/returned", ['result' => 'received'])->assertOk();
        $this->books([self::FOOD, '0.00'], ['0.00', '0.00']);
        $this->assertSame('delivered', $delivery->refresh()->state->value);
        $this->assertNotContains($delivery->uuid, array_column($this->api($this->theirs, 'GET', 'deliveries')->assertOk()->json('data.deliveries'), 'uuid'));
    }

    /** The same, and B lost theirs too: a debt of B's, beside the cash of A's. */
    public function test_the_other_courier_may_lose_theirs_too(): void
    {
        $delivery = $this->away();
        $this->lose($this->phone, $delivery);
        $this->giveTo($this->second, $delivery);
        $this->take($this->theirs, $delivery);
        $this->late($this->phone, 'delivered', $delivery);
        $this->decide($delivery, 'mark_delivered', $this->courier)->assertOk();
        $this->dispatch($this->manager, 'POST', "deliveries/{$delivery->uuid}/returned", ['result' => 'lost', 'note' => 'Yiqilib tushgan'])->assertOk();
        $this->books([self::FOOD, '0.00'], [self::FOOD, '0.00']);
        $this->assertSame([['goods_lost:50000.00', 'adjustment:-50000.00', 'collected:50000.00'], ['goods_lost:50000.00']], [$this->lines(), $this->lines($this->second)]);
        $this->dispatch($this->manager, 'POST', "deliveries/{$delivery->uuid}/returned", ['result' => 'received'])->assertStatus(409);
    }

    /** The staff wrote that A's food came back; it had been handed over. */
    public function test_food_the_staff_took_for_returned_was_delivered(): void
    {
        $delivery = $this->away();
        $this->lose($this->phone, $delivery, 'received');
        $this->giveTo($this->second, $delivery);
        $this->take($this->theirs, $delivery);
        $this->late($this->phone, 'delivered', $delivery);
        $this->decide($delivery, 'mark_delivered', $this->courier)->assertOk();
        $this->books([self::FOOD, '0.00'], ['0.00', self::FOOD]);
        $this->dispatch($this->manager, 'POST', "deliveries/{$delivery->uuid}/returned", ['result' => 'received'])->assertOk();
        $this->books([self::FOOD, '0.00'], ['0.00', '0.00']);
    }

    /** Two foods are lost, a third courier has not come for the next one yet, and A had found theirs. */
    public function test_a_courier_who_took_nothing_is_never_charged(): void
    {
        $delivery = $this->away();
        $this->lose($this->phone, $delivery);
        $this->giveTo($this->second, $delivery);
        $this->take($this->theirs, $delivery);
        $this->lose($this->theirs, $delivery);
        $this->giveTo($this->third, $delivery);
        $this->late($this->phone, 'delivered', $delivery);
        $this->decide($delivery, 'mark_delivered', $this->courier)->assertOk();
        $this->assertSame($this->courier->id, $delivery->refresh()->courier_id);
        $this->books([self::FOOD, '0.00'], [self::FOOD, '0.00'], ['0.00', '0.00']);
    }

    /** B took the food from A and delivered it while their app was off; by then the order was C's. */
    public function test_food_taken_on_the_way_and_told_late(): void
    {
        $delivery = $this->away();
        $this->giveTo($this->second, $delivery);
        $this->travel(5)->seconds();
        $took = now();
        $this->travel(5)->seconds();
        $this->giveTo($this->third, $delivery);
        $this->late($this->theirs, 'picked_up', $delivery, $took);
        $this->late($this->theirs, 'delivered', $delivery, $took->copy()->addSecond());
        $this->decide($delivery, 'mark_delivered', $this->second)->assertOk();
        $this->books(['0.00', '0.00'], [self::FOOD, '0.00'], ['0.00', '0.00']);
    }

    // --- 2, 3: lost, and the same courier again

    /** The most ordinary case there is: a store with one courier. They are sent for the next food as anybody would be. */
    public function test_the_only_courier_of_a_store_takes_the_food_cooked_again(): void
    {
        $this->settings(['cash_limit' => '60000']);
        $delivery = $this->away();
        $this->lose($this->phone, $delivery);
        $this->giveTo($this->courier, $delivery);

        $this->assertSame('40000.00', $this->due($this->phone, $delivery));
        $this->assertSame(['rejected', 'cash_limit', ['due' => '40000.00']], array_values(array_intersect_key($this->act($this->phone, 'picked_up', $delivery), array_flip(['status', 'reason', 'data']))));
        $this->receive($this->courier, '40000')->assertOk();
        $this->applied($this->phone, 'picked_up', $delivery);
        $this->books(['10000.00', self::FOOD]);
        $this->applied($this->phone, 'delivered', $delivery);
        $this->assertSame([['goods_lost:50000.00', 'handover:-40000.00', 'collected:50000.00'], []], [$this->lines(), $this->issues($delivery)]);
        $this->books(['60000.00', '0.00']);
    }

    /** With limit 0 and everything paid in first they end at nothing owed, and nothing to get back. */
    public function test_who_pays_first_pays_for_both_foods(): void
    {
        $this->settings(['cash_limit' => '0']);
        $delivery = $this->away();
        $this->lose($this->phone, $delivery);
        $this->giveTo($this->courier, $delivery);
        $this->assertSame(self::FOOD, $this->due($this->phone, $delivery));
        $this->take($this->phone, $delivery);
        $this->applied($this->phone, 'delivered', $delivery);
        $this->books(['0.00', '0.00']);
        $this->payout($this->courier, '50000')->assertStatus(422)->assertJsonPath('data.reason', 'exceeds_credit');
    }

    /** Given to B, who took nothing, and back to A, who had found it: one food, one debt; a person may say that it was another one. */
    public function test_found_food_is_charged_once_whoever_the_order_went_to_meanwhile(): void
    {
        foreach (['dismiss' => '50000.00', 'cash_kept' => '100000.00'] as $decision => $owed) {
            $before = $this->balance();
            $delivery = $this->away();
            $this->lose($this->phone, $delivery);
            $this->giveTo($this->second, $delivery);
            $this->giveTo($this->courier, $delivery);
            $this->applied($this->phone, 'delivered', $delivery);
            $this->assertSame(['lost_then_delivered:delivered'], $this->issues($delivery));
            $this->owes($before, '50000.00');
            $this->assertSame(['dismiss', 'cash_kept'], $this->offered($delivery));
            $this->decide($delivery, $decision)->assertOk();
            $this->owes($before, $owed);
            $this->assertSame('0.00', $this->balance($this->second));
        }
        $this->books(['150000.00', '0.00']);
    }

    /** Pressed before the order went to B, and told after it came back: it cannot be the next food. */
    public function test_a_delivery_pressed_before_the_order_was_given_on(): void
    {
        $delivery = $this->away();
        $this->lose($this->phone, $delivery);
        $this->travel(5)->seconds();
        $pressed = now();
        $this->giveTo($this->second, $delivery);
        $this->giveTo($this->courier, $delivery);
        $this->late($this->phone, 'delivered', $delivery, $pressed);
        $this->assertSame('delivered', $delivery->refresh()->state->value);
        $this->books([self::FOOD, '0.00'], ['0.00', '0.00']);
    }

    /** Their word came days late, and they took the order's food again before anybody decided: the word is about the one before. */
    public function test_a_word_too_old_is_not_about_the_food_taken_since(): void
    {
        foreach (['mark_delivered', 'cash_kept'] as $decision) {
            $before = $this->balance();
            $delivery = $this->accepted();
            $took = now();
            $this->travel(3)->days();
            $this->late($this->phone, 'picked_up', $delivery, $took);
            $this->late($this->phone, 'delivered', $delivery, $took->copy()->addSecond());
            $this->travel(5)->seconds();
            $this->take($this->phone, $delivery);
            $paid = $this->balance();
            if ($decision === 'cash_kept') {
                $this->setStatus($delivery->order, $this->owner, 'canceled')->assertOk();
            }
            $this->assertContains($decision, $this->offered($delivery, $this->courier));
            $this->decide($delivery, $decision, $this->courier)->assertOk();
            // The cash of the first food is with them, and so is the second one until the staff have it
            $this->books([bcadd($paid, self::FOOD, 2), self::FOOD]);
            $this->dispatch($this->manager, 'POST', "deliveries/{$delivery->uuid}/returned", ['result' => 'received'])->assertOk();
            $this->books([bcadd($paid, self::FOOD, 2), '0.00']);
            $this->receive($this->courier, bcsub(bcadd($paid, self::FOOD, 2), $before, 2));
        }
    }

    /** Taken before the order was given on, and told after it came back to them: not the food that the other one took and returned. */
    public function test_a_pickup_from_before_the_other_couriers_food_is_a_food_of_its_own(): void
    {
        $delivery = $this->accepted();
        $took = now();
        $this->travel(5)->seconds();
        $this->giveTo($this->second, $delivery);
        $this->take($this->theirs, $delivery);
        $this->lose($this->theirs, $delivery, 'received');
        $this->giveTo($this->courier, $delivery);
        $this->late($this->phone, 'picked_up', $delivery, $took);
        $this->assertSame(2, $delivery->refresh()->food_no);
        $this->late($this->phone, 'delivered', $delivery, $took->copy()->addSecond());
        $this->assertSame(['delivered', 2], [$delivery->refresh()->state->value, $delivery->food_no]);
        $this->books([self::FOOD, '0.00'], ['0.00', '0.00']);
    }

    /** The same, and it was cancelled before their phone was heard: the cash is with them, and no food. */
    public function test_a_pickup_told_after_the_cancellation_is_of_when_it_was_said(): void
    {
        $delivery = $this->accepted();
        $took = now();
        $this->travel(5)->seconds();
        $this->giveTo($this->second, $delivery);
        $this->giveTo($this->courier, $delivery);
        $this->setStatus($delivery->order, $this->owner, 'canceled')->assertOk();
        $this->late($this->phone, 'picked_up', $delivery, $took);
        $this->late($this->phone, 'delivered', $delivery, $took->copy()->addSecond());
        $this->decide($delivery, 'cash_kept', $this->courier)->assertOk();
        $this->assertFalse($delivery->refresh()->return_pending);
        $this->books([self::FOOD, '0.00'], ['0.00', '0.00']);
    }

    /** Two late words of one courier, about two foods. The cash is of the one they delivered, whichever word is decided about, and the other stays lost. */
    public function test_two_late_words_about_two_foods_are_one_cash(): void
    {
        foreach (['too_old', 'order_canceled'] as $first) {
            $before = $this->balance();
            $delivery = $this->accepted();
            $took = now();
            $this->travel(3)->days();
            $this->late($this->phone, 'delivered', $delivery, $took);
            $this->travel(5)->seconds();
            $this->take($this->phone, $delivery);
            $paid = $this->balance();
            $this->applied($this->phone, 'arrived', $delivery);
            $this->travel(601)->seconds();
            $failed = now();
            $this->travel(5)->seconds();
            $this->setStatus($delivery->order, $this->owner, 'canceled')->assertOk();
            $this->dispatch($this->manager, 'POST', "deliveries/{$delivery->uuid}/returned", ['result' => 'lost', 'note' => 'Yiqilib tushgan'])->assertOk();
            $this->act($this->phone, 'failed', $delivery, ['reason' => 'absent'], $failed, true);
            foreach ([$first, $first === 'too_old' ? 'order_canceled' : 'too_old'] as $reason) {
                $issue = CourierSyncIssue::query()->where('delivery_id', $delivery->id)->where('reason', $reason)->open()->sole();
                $this->dispatch($this->manager, 'POST', "issues/{$issue->uuid}/resolve", ['decision' => 'cash_kept'])->assertOk();
                $this->books([bcadd($paid, '100000.00', 2), '0.00']);
            }
            $this->receive($this->courier, bcsub($this->balance(), $before, 2))->assertOk();
        }
    }

    // --- 4, 5, 7, 12: cancelled

    /** The order was given on, A's late word came, and then it was cancelled: A has the cash. */
    public function test_cash_of_an_order_cancelled_after_the_late_word(): void
    {
        foreach (['cash_kept' => '50000.00', 'cash_returned' => '0.00'] as $decision => $owed) {
            $before = $this->balance();
            $delivery = $this->accepted();
            $this->travel(5)->seconds();
            $took = now();
            $this->travel(5)->seconds();
            $this->giveTo($this->second, $delivery);
            $this->late($this->phone, 'picked_up', $delivery, $took);
            $this->late($this->phone, 'delivered', $delivery, $took->copy()->addSecond());
            $this->setStatus($delivery->order, $this->owner, 'canceled')->assertOk();
            $this->assertSame(['cash_kept', 'cash_returned', 'dismiss'], $this->offered($delivery, $this->courier));
            $this->decide($delivery, $decision, $this->courier)->assertOk();
            $this->owes($before, $owed);
        }
        // And by hand, where the staff only settled the issue
        $delivery = $this->accepted();
        $took = now();
        $this->travel(5)->seconds();
        $this->giveTo($this->second, $delivery);
        $this->late($this->phone, 'delivered', $delivery, $took);
        $this->setStatus($delivery->order, $this->owner, 'canceled')->assertOk();
        $this->decide($delivery, 'dismiss', $this->courier)->assertOk();
        $this->cash("{$this->courier->id}/charge", ['amount' => '50000', 'reason' => 'Pul unda', 'order_uuid' => $delivery->order->uuid])->assertOk();
        $this->books(['100000.00', '0.00'], ['0.00', '0.00']);
    }

    /** B has had it from A since before the cancellation, and says so after the staff have written it off, or taken it in. */
    public function test_food_the_staff_have_dealt_with_is_not_in_a_hand_again(): void
    {
        foreach (['lost' => '50000.00', 'received' => '0.00'] as $result => $owed) {
            $before = $this->balance();
            $delivery = $this->away();
            $this->giveTo($this->second, $delivery);
            $this->travel(5)->seconds();
            $took = now();
            $this->travel(5)->seconds();
            $this->setStatus($delivery->order, $this->owner, 'canceled')->assertOk();
            $this->dispatch($this->manager, 'POST', "deliveries/{$delivery->uuid}/returned", ['result' => $result, 'note' => 'Yiqilib tushgan'])->assertOk();
            $this->travel(5)->seconds();
            $this->late($this->theirs, 'picked_up', $delivery, $took);
            $this->owes($before, $owed);
            $this->assertSame(['0.00', '0.00', '0.00', false], [$this->held(), $this->balance($this->second), $this->held($this->second), $delivery->refresh()->return_pending]);
        }
    }

    /** Told before the staff dealt with it: the food is B's to bring back, not A's. */
    public function test_food_of_a_cancelled_order_is_with_whoever_took_it_last(): void
    {
        $delivery = $this->away();
        $this->giveTo($this->second, $delivery);
        $this->travel(5)->seconds();
        $took = now();
        $this->setStatus($delivery->order, $this->owner, 'canceled')->assertOk();
        $this->late($this->theirs, 'picked_up', $delivery, $took);
        $this->books(['0.00', '0.00'], ['0.00', self::FOOD]);
    }

    /** Nothing is cooked for a cancelled order: what A picked up after the loss is the lost food. */
    public function test_a_pickup_after_the_loss_of_a_cancelled_order_is_the_lost_food(): void
    {
        $delivery = $this->away();
        $this->setStatus($delivery->order, $this->owner, 'canceled')->assertOk();
        $this->dispatch($this->manager, 'POST', "deliveries/{$delivery->uuid}/returned", ['result' => 'lost', 'note' => 'Yiqilib tushgan'])->assertOk();
        $this->books([self::FOOD, '0.00']);
        $this->travel(5)->seconds();
        $this->late($this->phone, 'picked_up', $delivery);
        $this->late($this->phone, 'delivered', $delivery);
        $this->books([self::FOOD, '0.00']);
        $this->decide($delivery, 'cash_kept')->assertOk();
        $this->assertSame(['goods_lost:50000.00', 'adjustment:-50000.00', 'collected:50000.00'], $this->lines());
        $this->books([self::FOOD, '0.00']);
    }

    /** Whoever never had the food is not asked to bring it back. */
    public function test_a_courier_without_food_has_nothing_to_bring_back(): void
    {
        $delivery = $this->away();
        $this->lose($this->phone, $delivery);
        $this->giveTo($this->second, $delivery);
        $this->setStatus($delivery->order, $this->owner, 'canceled')->assertOk();
        $this->assertFalse($delivery->refresh()->return_pending);
        $this->books([self::FOOD, '0.00'], ['0.00', '0.00']);
    }

    // --- What the oracle found (CashOracleTest)

    /** One food lost, the next one back at the store, then "delivered": the first was found, unless the staff were wrong about the second. */
    public function test_a_delivery_after_the_second_food_came_back_is_about_the_first(): void
    {
        foreach (['dismiss' => self::FOOD, 'cash_kept' => '100000.00'] as $answer => $owes) {
            $before = $this->balance();
            $delivery = $this->away();
            $this->lose($this->phone, $delivery);
            $this->giveTo($this->courier, $delivery);
            $this->applied($this->phone, 'picked_up', $delivery);
            $this->setStatus($delivery->order, $this->owner, 'canceled')->assertOk();
            $this->dispatch($this->manager, 'POST', "deliveries/{$delivery->uuid}/returned", ['result' => 'received'])->assertOk();
            $this->owes($before, self::FOOD);
            $this->travel(5)->seconds();
            $this->late($this->phone, 'delivered', $delivery);
            $this->decide($delivery, 'cash_kept')->assertOk();
            $this->owes($before, self::FOOD);

            // Whether it was the lost one is asked
            $this->assertSame(['dismiss', 'cash_kept'], $this->offered($delivery));
            $this->decide($delivery, $answer)->assertOk();
            $this->owes($before, $owes);
            $this->assertSame([], $this->issues($delivery));
            $this->assertSame(2, $delivery->refresh()->food_no, 'two were cooked, and no third');
            $this->proven();
        }
    }

    /** The same question where the customer has their money back: the answer "another food" must not put the cash on anybody. */
    public function test_a_found_food_that_was_paid_back_is_asked_about_too(): void
    {
        $delivery = $this->away();
        $this->lose($this->phone, $delivery);
        $this->setStatus($delivery->order, $this->owner, 'canceled')->assertOk();
        $this->travel(5)->seconds();
        $this->late($this->phone, 'delivered', $delivery);
        $this->decide($delivery, 'cash_returned')->assertOk();
        $this->books(['0.00', '0.00']);
        $this->assertSame(['dismiss', 'cash_returned'], $this->offered($delivery));
        $this->decide($delivery, 'cash_returned')->assertOk();
        $this->books([self::FOOD, '0.00']);
    }

    /** What the list offers is what the decision takes, for an order that somebody else delivered. */
    public function test_every_decision_offered_is_taken(): void
    {
        foreach (['cash_settled', 'cash_kept', 'dismiss'] as $decision) {
            $delivery = $this->away();
            $this->lose($this->phone, $delivery);
            $this->giveTo($this->second, $delivery);
            $this->take($this->theirs, $delivery);
            $this->applied($this->theirs, 'delivered', $delivery);
            $this->travel(5)->seconds();
            $this->late($this->phone, 'delivered', $delivery);
            $offered = $this->offered($delivery, $this->courier);
            $this->decide($delivery, $decision, $this->courier)->assertStatus(in_array($decision, $offered, true) ? 200 : 422);
        }
    }

    // --- 8, 9, 10, 11, 13: the office

    /** An old price: the sum that is due is taken to the tiyin, and no other. */
    public function test_tiyin_that_are_due_can_be_paid_in(): void
    {
        $this->settings(['cash_limit' => '0']);
        $delivery = $this->accepted(null, ['total_price' => '50000.50']);
        $this->assertSame('50000.50', $this->due($this->phone, $delivery));
        $this->receive($this->courier, '50000.25')->assertStatus(422);
        $first = $this->receive($this->courier, '50000.50', 'tiyin-1')->assertOk()->assertJsonPath('data.balance', '-50000.50');
        // The answer that got lost is given again, though nothing is due any more
        $this->assertSame($first->json('data'), $this->receive($this->courier, '50000.50', 'tiyin-1')->assertOk()->json('data'));
        $this->receive($this->courier, '50000.50')->assertStatus(422);
        $this->applied($this->phone, 'picked_up', $delivery);
        $this->applied($this->phone, 'delivered', $delivery);
        $this->books(['0.00', '0.00']);
    }

    public function test_found_food_may_be_paid_by_transfer(): void
    {
        $delivery = $this->away();
        $this->lose($this->phone, $delivery);
        $this->applied($this->phone, 'delivered', $delivery);
        $this->cash("{$this->courier->id}/non-cash", ['order_uuid' => $delivery->order->uuid, 'note' => "Kartaga o'tkazgan"])->assertOk()->assertJsonPath('data.balance', '0.00');
        $this->books(['0.00', '0.00']);
    }

    /** A dish that was not brought back is one thing, the customer's cash another. */
    public function test_a_charge_by_hand_does_not_stand_in_the_way_of_the_cash(): void
    {
        $delivery = $this->away();
        $this->setStatus($delivery->order, $this->owner, 'canceled')->assertOk();
        $this->cash("{$this->courier->id}/charge", ['amount' => '10000', 'reason' => 'Idish', 'order_uuid' => $delivery->order->uuid])->assertOk();
        $this->late($this->phone, 'delivered', $delivery);
        $this->decide($delivery, 'cash_kept')->assertOk();
        $this->assertSame(['adjustment:10000.00', 'collected:50000.00'], $this->lines());
        $this->books(['60000.00', '0.00']);
    }

    /** Two couriers say they had the cash of one order: the last decision is what holds, either way. */
    public function test_the_last_decision_about_the_cash_holds(): void
    {
        foreach (['cash_returned' => ['0.00', '0.00'], 'cash_kept' => ['0.00', self::FOOD]] as $decision => [$first, $second]) {
            $before = [$this->balance(), $this->balance($this->second)];
            $delivery = $this->away();
            $this->giveTo($this->second, $delivery);
            $this->travel(5)->seconds();
            $this->setStatus($delivery->order, $this->owner, 'canceled')->assertOk();
            $this->late($this->phone, 'delivered', $delivery);
            $this->late($this->theirs, 'delivered', $delivery);
            $this->decide($delivery, 'cash_kept', $this->courier)->assertOk();
            $this->owes($before[0], self::FOOD);
            $this->decide($delivery, $decision, $this->second)->assertOk();
            $this->owes($before[0], $first);
            $this->owes($before[1], $second, $this->second);
        }
    }

    /** What a manager delivers is in the drawer at once; the food they had lost and found is too. */
    public function test_a_manager_who_found_the_food_owes_nothing(): void
    {
        $phone = $this->phone($this->manager);
        $this->startShift($phone)->assertOk();
        $delivery = $this->away($phone);
        $this->lose($phone, $delivery);
        $this->assertSame(self::FOOD, $this->balance($this->manager));
        $this->applied($phone, 'delivered', $delivery);
        $this->assertSame(['0.00', '0.00'], [$this->balance($this->manager), $this->held($this->manager)]);
        $this->proven();
    }

    // --- a line that was taken back is put back, never written a second time (the last review)

    /** Lost, handed over after all (a decision), on the paper again, and lost: the debt A had is theirs again, beside the customer's cash. */
    public function test_food_that_was_found_is_lost_again(): void
    {
        $delivery = $this->away();
        $this->setStatus($delivery->order, $this->manager, 'canceled');
        $this->travel(2)->seconds();
        $this->becomes('lost', $delivery);
        $this->late($this->phone, 'delivered', $delivery);
        $this->decide($delivery, 'cash_kept', $this->courier)->assertOk();
        $this->late($this->phone, 'picked_up', $delivery);
        $this->books([self::FOOD, self::FOOD]);

        $this->becomes('lost', $delivery);
        $this->books(['100000.00', '0.00']);
        $this->assertSame(['goods_lost:50000.00', 'adjustment:-50000.00', 'collected:50000.00', 'adjustment:50000.00'], $this->lines());
        $this->assertSame('yoq', CourierCashEntry::query()->where('courier_id', $this->courier->id)->orderByDesc('id')->value('note'));
        $this->proven();
    }

    /** The same, and the staff have it back instead. */
    public function test_food_that_was_found_and_taken_again_comes_back(): void
    {
        $delivery = $this->away();
        $this->setStatus($delivery->order, $this->manager, 'canceled');
        $this->travel(2)->seconds();
        $this->becomes('lost', $delivery);
        $this->late($this->phone, 'delivered', $delivery);
        $this->decide($delivery, 'cash_kept', $this->courier)->assertOk();
        $this->late($this->phone, 'picked_up', $delivery);
        $this->becomes('received', $delivery);
        $this->books([self::FOOD, '0.00']);
        $this->proven();
    }

    /** A's food was lost, and is with the customer after all; B, sent for another one, had taken it before the cancellation, and lost it. Theirs is B's debt, not A's. */
    public function test_another_couriers_food_is_not_the_one_that_was_found(): void
    {
        $delivery = $this->away();
        $this->lose($this->phone, $delivery);
        $this->giveTo($this->second, $delivery);
        $this->travel(5)->seconds();
        $at = now()->copy();
        $this->travel(5)->seconds();
        $this->setStatus($delivery->order, $this->manager, 'canceled');
        $this->late($this->phone, 'delivered', $delivery);
        $this->decide($delivery, 'cash_kept', $this->courier)->assertOk();
        $this->books([self::FOOD, '0.00'], ['0.00', '0.00']);
        $this->late($this->theirs, 'picked_up', $delivery, $at);
        $this->books([self::FOOD, '0.00'], ['0.00', self::FOOD]);

        $this->becomes('lost', $delivery);
        $this->books([self::FOOD, '0.00'], [self::FOOD, '0.00']);
        $this->assertSame(2, $delivery->refresh()->food_no);
        // B had not lost it, but delivered it: their own loss is taken back, and the cash is theirs
        $this->late($this->theirs, 'delivered', $delivery);
        $this->decide($delivery, 'cash_kept', $this->second)->assertOk();
        $this->books(['0.00', '0.00'], [self::FOOD, '0.00']);
        $this->proven();
    }

    /** A phone whose clock is behind says that it took the third food long ago: it is not the one that was written off already. */
    public function test_a_food_that_was_written_off_does_not_leave_again(): void
    {
        $delivery = $this->away();
        $at = now()->copy();
        $this->lose($this->phone, $delivery, 'received');
        $this->giveTo($this->courier, $delivery);
        $this->applied($this->phone, 'picked_up', $delivery);
        $this->lose($this->phone, $delivery);
        $this->books([self::FOOD, '0.00']);
        $this->giveTo($this->courier, $delivery);
        $this->late($this->phone, 'picked_up', $delivery, $at);
        $this->books([self::FOOD, self::FOOD]);
        $this->lose($this->phone, $delivery);
        $this->books(['100000.00', '0.00']);
        $this->assertSame(2, $delivery->refresh()->food_no);
    }

    /** B's customer paid by transfer; the cash was put on A by mistake, and on B again: it is a transfer still, once. */
    public function test_a_transfer_may_be_said_again_after_the_cash_came_back(): void
    {
        $delivery = $this->deliveredAfterALoss();
        $this->nonCash($delivery)->assertOk();
        $this->nonCash($delivery)->assertStatus(409)->assertJsonPath('data.reason', 'already_reversed');
        $this->cashIsPutOnTheFirstAndBack($delivery);
        $owed = $this->balance($this->second);

        $this->nonCash($delivery)->assertOk()->assertJsonPath('data.balance', Money::of($owed)->minus(self::FOOD)->toString());
        $this->assertSame(Money::of($owed)->minus(self::FOOD)->toString(), $this->balance($this->second));
        $this->nonCash($delivery)->assertStatus(409)->assertJsonPath('data.reason', 'already_reversed');
        $this->assertSame(2, AuditLog::query()->where('action', 'courier_cash.non_cash')->count());
        $this->proven();
    }

    /** The same, never said before: what the staff's history offers (nonCashEntries in packages/ts/staff) the server takes. */
    public function test_cash_that_was_put_back_may_be_a_transfer(): void
    {
        $delivery = $this->deliveredAfterALoss();
        $this->cashIsPutOnTheFirstAndBack($delivery);
        $this->nonCash($delivery)->assertOk();
        $this->proven();
    }

    /** The earnings page says who took the customer's cash as the accounts do, whoever the delivery is of. */
    public function test_the_cash_on_the_earnings_page_is_that_of_the_accounts(): void
    {
        $took = fn (array $phone) => (string) $this->api($phone, 'GET', 'earnings')->assertOk()->json('data.cash_collected');
        $delivery = $this->deliveredAfterALoss();
        $this->assertSame(['0.00', self::FOOD], [$took($this->phone), $took($this->theirs)]);
        $this->late($this->phone, 'delivered', $delivery);
        $this->decide($delivery, 'cash_kept', $this->courier)->assertOk();
        $this->assertSame([self::FOOD, '0.00'], [$took($this->phone), $took($this->theirs)]);
        // And back again
        $this->decide($delivery, 'cash_kept', $this->second)->assertOk();
        $this->assertSame(['0.00', self::FOOD], [$took($this->phone), $took($this->theirs)]);

        // Of an order that was cancelled too, until the customer has it back; and what is not booked yet
        $other = $this->away();
        $this->setStatus($other->order, $this->manager, 'canceled');
        $this->late($this->phone, 'delivered', $other);
        $this->decide($other, 'cash_kept', $this->courier)->assertOk();
        $this->assertSame(self::FOOD, $took($this->phone));
        $this->late($this->phone, 'delivered', $other);
        $this->decide($other, 'cash_returned', $this->courier)->assertOk();
        $this->assertSame('0.00', $took($this->phone));
        $due = $this->away();
        CourierCashEntry::creating(fn () => throw new \RuntimeException('no line now'));
        $this->applied($this->phone, 'delivered', $due);
        CourierCashEntry::flushEventListeners();
        CourierCashEntry::clearBootedModels();
        $this->assertSame(['due', self::FOOD], [$due->refresh()->cash_booking?->value, $took($this->phone)]);

        // As many questions to the database for ten orders as for one
        $count = function () use ($took): int {
            DB::enableQueryLog();
            DB::flushQueryLog();
            $took($this->theirs);

            return count(DB::getQueryLog());
        };
        $few = $count();
        foreach (range(1, 3) as $ignored) {
            $this->applied($this->theirs, 'delivered', $this->away($this->theirs));
        }
        $this->assertSame($few, $count());
    }

    /** B lost a food of the order, was sent again, and delivered without a pickup: which food it was is still asked. The cash is B's. */
    private function deliveredAfterALoss(): Delivery
    {
        $delivery = $this->away();
        $this->giveTo($this->second, $delivery);
        $this->applied($this->theirs, 'picked_up', $delivery);
        $this->lose($this->theirs, $delivery);
        $this->giveTo($this->second, $delivery);
        $this->applied($this->theirs, 'delivered', $delivery);

        return $delivery;
    }

    /** A says that they delivered it, and is believed; then B is (the question that was open). */
    private function cashIsPutOnTheFirstAndBack(Delivery $delivery): void
    {
        $this->late($this->phone, 'delivered', $delivery);
        $this->decide($delivery, 'cash_kept', $this->courier)->assertOk();
        $this->decide($delivery, 'cash_kept', $this->second)->assertOk();
    }

    private function nonCash(Delivery $delivery): TestResponse
    {
        return $this->cash("{$this->second->id}/non-cash", ['order_uuid' => $delivery->order->uuid, 'note' => 'karta']);
    }

    private function becomes(string $result, Delivery $delivery): void
    {
        $this->dispatch($this->manager, 'POST', "deliveries/{$delivery->uuid}/returned", ['result' => $result, 'note' => 'yoq'])->assertOk();
    }

    // --- helpers

    /** An op of the time the phone had no signal, pressed at $at. */
    private function late(array $phone, string $type, Delivery $delivery, mixed $at = null): array
    {
        $this->travel(2)->seconds();

        return $this->act($phone, $type, $delivery, [], $at ?? now(), true);
    }

    /** @param  array{0: string, 1: string}  ...$couriers  what each owes and holds: A, B, C */
    private function books(array ...$couriers): void
    {
        $people = [$this->courier, $this->second, $this->third];
        $this->assertSame($couriers, array_map(fn (int $i) => [$this->balance($people[$i]), $this->held($people[$i])], array_keys($couriers)));
        $this->proven();
    }

    private function owes(string $before, string $more, ?User $courier = null): void
    {
        $this->assertSame(bcadd($before, $more, 2), $this->balance($courier));
        $this->proven();
    }
}
