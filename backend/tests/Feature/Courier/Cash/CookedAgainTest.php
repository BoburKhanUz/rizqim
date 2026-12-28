<?php

namespace Tests\Feature\Courier\Cash;

use App\Domain\Courier\Cash\RetryCourierCashBookings;
use App\Domain\Courier\Contracts\CourierCashBook;
use App\Domain\Courier\Enums\CashBooking;
use App\Domain\Courier\Models\CourierSyncIssue;
use App\Domain\Courier\Models\Delivery;
use App\Models\User;
use App\Support\Money;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Phase 7, K2-FM: food that was written off as lost and cooked again. Every food that leaves is accounted for once: the lost one is
 * owed by whoever had it, and the customer's cash for the next one by whoever took it, the same courier or another.
 */
class CookedAgainTest extends TestCase
{
    use CashFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->freezeSecond();
        $this->setUpCash();
    }

    /** Limit 0: both paid in before their pickups, and both are even at the end. */
    public function test_the_cash_of_the_food_cooked_again_is_with_whoever_delivered_it(): void
    {
        $delivery = $this->away();
        $this->lose($this->phone, $delivery);
        $this->assertSame([['handover:-50000.00', 'goods_lost:50000.00'], '0.00'], [$this->lines(), $this->balance()]);

        $this->giveTo($this->second, $delivery);
        $this->assertSame('50000.00', $this->due($this->theirs, $delivery));
        $this->take($this->theirs, $delivery);
        $this->applied($this->theirs, 'delivered', $delivery);

        $this->assertSame([['handover:-50000.00', 'collected:50000.00'], '0.00', '0.00'], [$this->lines($this->second), $this->balance($this->second), $this->held($this->second)]);
        $this->assertSame([CashBooking::BOOKED, []], [$delivery->refresh()->cash_booking, $this->issues($delivery)]);
        $this->assertSame(['handover:-50000.00', 'goods_lost:50000.00'], $this->lines());
        $this->payout($this->second, '50000')->assertStatus(422)->assertJsonPath('data.reason', 'exceeds_credit');
        $this->proven();
    }

    /** Below the limit nobody pays first: the debt of the second courier is all that says where the cash is. */
    public function test_the_second_courier_owes_the_cash_they_took(): void
    {
        foreach (['none' => ['50000.00', ['collected:50000.00']], 'delivery_fee' => ['43000.00', ['collected:50000.00', 'fee_kept:-7000.00']]] as $mode => [$balance, $lines]) {
            $this->settings(['cash_limit' => '1000000', 'pay_mode' => $mode]);
            $before = [count($this->lines($this->second)), Money::of($this->balance($this->second))];
            $delivery = $this->away(null, ['delivery_price' => 7000]);
            $this->lose($this->phone, $delivery);
            $this->assertSame(Money::of($balance)->toString(), Money::of(last(explode(':', (string) last($this->lines()))))->toString(), 'the fee is not lost with the food');
            $this->giveTo($this->second, $delivery);
            $this->take($this->theirs, $delivery);
            $this->applied($this->theirs, 'delivered', $delivery);
            $this->assertSame([$lines, $before[1]->plus($balance)->toString()], [array_slice($this->lines($this->second), $before[0]), $this->balance($this->second)], $mode);
            $this->assertNotNull(app(CourierCashBook::class)->outstanding($this->second->id));
        }
        $this->proven();
    }

    /** Cancelled while the second food was out, and handed over all the same. */
    public function test_cash_kept_after_a_cancellation_is_written_to_the_courier_who_has_it(): void
    {
        $this->settings(['cash_limit' => '60000']);
        $delivery = $this->away();
        $this->lose($this->phone, $delivery);
        $this->giveTo($this->second, $delivery);
        $this->take($this->theirs, $delivery);
        $this->setStatus($delivery->order, $this->owner, 'canceled')->assertOk();
        $this->assertSame('order_canceled', $this->act($this->theirs, 'delivered', $delivery, [], null, true)['reason']);

        $this->decide($delivery, 'cash_kept')->assertOk();
        $this->assertSame([['collected:50000.00'], '50000.00', '0.00'], [$this->lines($this->second), $this->balance($this->second), $this->held($this->second)]);
        $this->assertSame(['goods_lost:50000.00'], $this->lines());
        $this->proven();
    }

    /** Back to the one who lost the first: another food, another 50 000 in their hands, and the limit asks for it. */
    public function test_the_same_courier_owes_for_both_foods(): void
    {
        $this->settings(['cash_limit' => '60000']);
        $delivery = $this->away();
        $this->lose($this->phone, $delivery);
        $this->giveTo($this->second, $delivery);
        $this->giveTo($this->courier, $delivery);

        // The refusal and the screen before it say the same
        $this->assertSame('40000.00', $this->due($this->phone, $delivery));
        $refused = $this->act($this->phone, 'picked_up', $delivery);
        $this->assertSame(['rejected', 'cash_limit', ['due' => '40000.00']], [$refused['status'], $refused['reason'], $refused['data'] ?? null]);
        $this->receive($this->courier, '40000')->assertOk();
        $this->assertSame('0.00', $this->due($this->phone, $delivery));
        $this->applied($this->phone, 'picked_up', $delivery);
        // Theirs to be charged with by hand too: this food is on no line yet
        $this->applied($this->phone, 'delivered', $delivery);
        $this->assertSame([['goods_lost:50000.00', 'handover:-40000.00', 'collected:50000.00'], '60000.00', []], [$this->lines(), $this->balance(), $this->issues($delivery)]);
        $this->assertSame([], $this->lines($this->second), 'never had it');
        $this->proven();
    }

    /** The pickup was skipped: the food of now is still not the food that was lost. */
    public function test_a_skipped_pickup_is_another_food_too(): void
    {
        $this->settings(['cash_limit' => '60000']);
        $delivery = $this->away();
        $this->lose($this->phone, $delivery);
        $this->giveTo($this->second, $delivery);
        $this->giveTo($this->courier, $delivery);
        $this->applied($this->phone, 'delivered', $delivery);
        $this->assertSame([['goods_lost:50000.00', 'collected:50000.00'], ['over_limit:picked_up']], [$this->lines(), $this->issues($delivery)]);
        $this->proven();
    }

    /** Lost by one, lost by the other, lost by the first again, and delivered at last. */
    public function test_every_loss_is_a_line_of_whoever_had_the_food(): void
    {
        $this->settings(['cash_limit' => '1000000']);
        $delivery = $this->away();
        $this->lose($this->phone, $delivery);
        foreach ([[$this->theirs, $this->second], [$this->phone, $this->courier]] as [$phone, $courier]) {
            $this->giveTo($courier, $delivery);
            $this->take($phone, $delivery);
            $this->lose($phone, $delivery);
        }
        $this->assertSame([['goods_lost:50000.00', 'goods_lost:50000.00'], ['goods_lost:50000.00']], [$this->lines(), $this->lines($this->second)]);
        $this->giveTo($this->second, $delivery);
        $this->take($this->theirs, $delivery);
        $this->applied($this->theirs, 'delivered', $delivery);
        $this->assertSame([['goods_lost:50000.00', 'collected:50000.00'], '100000.00', '100000.00'], [$this->lines($this->second), $this->balance($this->second), $this->balance()]);
        $this->proven();
    }

    /** Lost, then found and handed over by the same courier: one food, one debt, and nobody's limit is asked again. */
    public function test_the_same_food_is_asked_for_once(): void
    {
        $this->settings(['cash_limit' => '60000']);
        $delivery = $this->away();
        $this->lose($this->phone, $delivery);
        $this->applied($this->phone, 'delivered', $delivery);
        $this->assertSame([['goods_lost:50000.00'], ['lost_then_delivered:delivered'], null], [$this->lines(), $this->issues($delivery), $delivery->refresh()->cash_booking]);

        // Nothing to write, and it is said so: the issue is closed with the other word
        $this->decide($delivery, 'cash_kept')->assertStatus(409)->assertJsonPath('data.reason', 'already_charged');
        $this->cash("{$this->courier->id}/charge", ['amount' => '50000', 'reason' => 'Pul unda', 'order_uuid' => $delivery->order->uuid])->assertStatus(409)->assertJsonPath('data.reason', 'already_charged');
        $this->decide($delivery, 'dismiss')->assertOk();
        $this->assertSame(['goods_lost:50000.00'], $this->lines());
        $this->proven();
    }

    /** The booking failed at the door: the retry follows the same rule. */
    public function test_a_booking_made_later_knows_the_foods_apart(): void
    {
        $this->settings(['cash_limit' => '1000000']);
        $again = $this->away();
        $this->lose($this->phone, $again);
        $this->giveTo($this->second, $again);
        $this->take($this->theirs, $again);
        $found = $this->away();
        $this->lose($this->phone, $found);
        foreach ([[$again, $this->second], [$found, $this->courier]] as [$delivery, $courier]) {
            DB::table('deliveries')->where('id', $delivery->id)->update(['state' => 'delivered', 'ended_at' => now(), 'completed_at' => now(), 'returned_at' => null, 'cash_held_by' => null, 'cash_held_amount' => null, 'cash_booking' => 'due', 'courier_id' => $courier->id]);
        }
        app(RetryCourierCashBookings::class)->run();
        $this->assertSame([['collected:50000.00'], [], CashBooking::BOOKED], [$this->lines($this->second), $this->issues($again), $again->refresh()->cash_booking]);
        $this->assertSame([['goods_lost:50000.00', 'goods_lost:50000.00'], ['lost_then_delivered:delivered'], null], [$this->lines(), $this->issues($found), $found->refresh()->cash_booking]);
        $this->proven();
    }

    /** Paid by transfer: the cash comes off whoever collected it, whatever was written about the other courier's food. */
    public function test_a_transfer_comes_off_the_courier_who_collected(): void
    {
        $this->settings(['cash_limit' => '1000000']);
        $delivery = $this->away();
        $this->lose($this->phone, $delivery);
        $this->giveTo($this->second, $delivery);
        $this->take($this->theirs, $delivery);
        $this->applied($this->theirs, 'delivered', $delivery);
        $body = ['order_uuid' => $delivery->order->uuid, 'note' => "Kartaga o'tkazgan"];
        $this->cash("{$this->courier->id}/non-cash", $body)->assertStatus(422)->assertJsonPath('data.reason', 'not_collected');
        $this->cash("{$this->second->id}/non-cash", $body)->assertOk()->assertJsonPath('data.balance', '0.00');
        $this->cash("{$this->second->id}/non-cash", $body)->assertStatus(409)->assertJsonPath('data.reason', 'already_reversed');
        $this->assertSame('50000.00', $this->balance());

        // A charge by hand of the one who carried it first is theirs alone
        $other = $this->away();
        $this->dispatch($this->manager, 'POST', "deliveries/{$other->uuid}/reassign", ['courier_id' => $this->second->id])->assertOk();
        $this->take($this->theirs, $other);
        $this->applied($this->theirs, 'delivered', $other);
        $this->cash("{$this->courier->id}/charge", ['amount' => '10000', 'reason' => 'Idish', 'order_uuid' => $other->order->uuid])->assertOk();
        $this->cash("{$this->second->id}/non-cash", ['order_uuid' => $other->order->uuid] + $body)->assertOk()->assertJsonPath('data.balance', '0.00');
        // Once for an order, whoever it is of
        $this->cash("{$this->second->id}/charge", ['amount' => '10000', 'reason' => 'Idish', 'order_uuid' => $other->order->uuid])->assertStatus(409)->assertJsonPath('data.reason', 'already_charged');
        $this->proven();
    }

    /** Food of an order paid online: there is no cash that anybody could keep. */
    public function test_cash_kept_of_an_order_without_cash_is_refused(): void
    {
        $delivery = $this->away(null, ['payment_method' => 'paylov', 'payment_status' => 'paid']);
        $this->setStatus($delivery->order, $this->owner, 'canceled')->assertOk();
        $this->act($this->phone, 'delivered', $delivery, [], null, true);
        $this->assertSame(['cash_returned', 'dismiss'], $this->dispatch($this->manager, 'GET', 'issues')->assertOk()->json('data.issues.0.decisions'));
        $this->decide($delivery, 'cash_kept')->assertStatus(422)->assertJsonPath('data.reason', 'decision_not_allowed')->assertJsonPath('data.decisions', ['cash_returned', 'dismiss']);
        $this->assertSame([], $this->lines());
        $this->decide($delivery, 'cash_returned')->assertOk();
    }

    /** What is decided about the food one courier lost leaves the food that is with the other alone. */
    public function test_a_late_word_about_the_lost_food_does_not_touch_the_next_one(): void
    {
        $this->settings(['cash_limit' => '60000']);
        $delivery = $this->away();
        $this->lose($this->phone, $delivery);
        $this->giveTo($this->second, $delivery);
        $this->take($this->theirs, $delivery);
        $this->setStatus($delivery->order, $this->owner, 'canceled')->assertOk();
        $this->act($this->phone, 'delivered', $delivery, [], null, true);
        $this->decide($delivery, 'cash_kept')->assertStatus(409)->assertJsonPath('data.reason', 'already_charged');
        $this->decide($delivery, 'cash_returned')->assertOk();
        $this->assertSame(['50000.00', true, ['goods_lost:50000.00'], []], [$this->held($this->second), $delivery->refresh()->return_pending, $this->lines(), $this->lines($this->second)]);
        $this->proven();
    }

    /** The order went to another courier who has nothing in hand yet, and the first one says they found and delivered it. */
    public function test_lost_food_found_after_the_order_was_given_on_is_the_first_couriers(): void
    {
        $this->settings(['cash_limit' => '60000']);
        $delivery = $this->away();
        $this->lose($this->phone, $delivery);
        $this->giveTo($this->second, $delivery);
        $this->act($this->phone, 'delivered', $delivery, [], null, true);
        $this->assertSame(['not_assigned:delivered'], $this->issues($delivery));
        $this->decide($delivery, 'mark_delivered')->assertOk();
        $this->assertSame(['delivered', $this->courier->id, ['goods_lost:50000.00'], []], [$delivery->refresh()->state->value, $delivery->courier_id, $this->lines(), $this->lines($this->second)]);
        $this->assertContains('lost_then_delivered:delivered', $this->issues($delivery));
        $this->proven();
    }

    /** A `picked_up` that was queued before the food was written off: the same food is not in the hand again. */
    public function test_a_pickup_told_late_does_not_bring_lost_food_back(): void
    {
        $this->settings(['cash_limit' => '60000']);
        $delivery = $this->accepted();
        $at = now()->addSecond();
        $this->travel(5)->seconds();
        $this->dispatch($this->manager, 'POST', "deliveries/{$delivery->uuid}/pickup")->assertOk();
        $this->setStatus($delivery->order, $this->owner, 'canceled')->assertOk();
        $this->dispatch($this->manager, 'POST', "deliveries/{$delivery->uuid}/returned", ['result' => 'lost', 'note' => 'Yiqilib tushgan'])->assertOk();
        $this->travel(5)->seconds();
        $this->act($this->phone, 'picked_up', $delivery, [], $at, true);
        $this->act($this->phone, 'delivered', $delivery, [], $at->copy()->addSecond(), true);
        $this->assertSame(['0.00', ['goods_lost:50000.00'], false], [$this->held(), $this->lines(), $delivery->refresh()->return_pending]);
        $this->decide($delivery, 'cash_kept')->assertStatus(409);
        $this->assertSame('50000.00', $this->balance());
        $this->proven();
    }

    // --- helpers

    /** Could not be handed over, and never came back. */
    private function lose(array $phone, Delivery $delivery): void
    {
        $this->applied($phone, 'arrived', $delivery);
        $this->travel(601)->seconds();
        $this->applied($phone, 'failed', $delivery, ['reason' => 'absent']);
        $this->dispatch($this->manager, 'POST', "deliveries/{$delivery->uuid}/returned", ['result' => 'lost', 'note' => 'Yiqilib tushgan'])->assertOk();
    }

    private function giveTo(User $courier, Delivery $delivery): void
    {
        $this->travel(2)->seconds();
        $this->dispatch($this->manager, 'POST', "deliveries/{$delivery->uuid}/reassign", ['courier_id' => $courier->id])->assertOk();
    }

    private function due(array $phone, Delivery $delivery): string
    {
        return (string) $this->api($phone, 'GET', "deliveries/{$delivery->uuid}")->assertOk()->json('data.payment.due_at_pickup');
    }

    /** The pickup, paid for first where the limit asks for it. */
    private function take(array $phone, Delivery $delivery): void
    {
        if (($due = $this->due($phone, $delivery)) !== '0.00') {
            $this->receive($phone['user'], $due)->assertOk();
        }
        $this->applied($phone, 'picked_up', $delivery);
    }

    private function decide(Delivery $delivery, string $decision): TestResponse
    {
        $issue = CourierSyncIssue::query()->where('delivery_id', $delivery->id)->open()->where('type', 'delivered')->first()
            ?? CourierSyncIssue::query()->where('delivery_id', $delivery->id)->open()->firstOrFail();

        return $this->dispatch($this->manager, 'POST', "issues/{$issue->uuid}/resolve", ['decision' => $decision]);
    }
}
