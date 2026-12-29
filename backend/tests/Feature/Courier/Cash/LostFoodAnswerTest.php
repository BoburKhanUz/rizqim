<?php

namespace Tests\Feature\Courier\Cash;

use App\Domain\Courier\Cash\CashAccounts;
use App\Domain\Courier\Cash\CashLines;
use App\Domain\Courier\Cash\CashOfDelivery;
use App\Domain\Courier\Models\Delivery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Support\CourierContract;
use Tests\TestCase;

/**
 * What the courier reads of food that was written off as lost: `food_lost_at` (a loss and a return both write `times.returned_at`), and
 * `food_lost_charged`, its sum where it is on their own account (`goods_lost`).
 */
class LostFoodAnswerTest extends TestCase
{
    use FoodFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->freezeSecond();
        $this->setUpCash('1000000');
    }

    /** @return array{0: bool, 1: string|null, 2: bool} lost, the sum on their account, `returned_at` is there */
    private function read(array $phone, Delivery $delivery, string $list = 'deliveries'): array
    {
        $rows = $this->api($phone, 'GET', $list)->assertOk()->json('data.deliveries');
        $row = collect($rows)->firstWhere('uuid', $delivery->uuid);
        $this->assertNotNull($row, "not in {$list}");

        return [$row['food_lost_at'] !== null, $row['food_lost_charged'], $row['times']['returned_at'] !== null];
    }

    private function settle(Delivery $delivery, string $result): TestResponse
    {
        return $this->dispatch($this->manager, 'POST', "deliveries/{$delivery->uuid}/returned", ['result' => $result, 'note' => 'Tushib qolgan']);
    }

    public function test_a_lost_food_of_a_cash_order_is_read_with_the_sum_on_the_account(): void
    {
        $delivery = $this->away();
        $this->assertSame([false, null, false], $this->read($this->phone, $delivery));
        $this->lose($this->phone, $delivery);

        $this->assertSame([true, '50000.00', true], $this->read($this->phone, $delivery));
        $this->assertSame(['goods_lost:50000.00'], $this->lines());
        $one = $this->api($this->phone, 'GET', "deliveries/{$delivery->uuid}")->assertOk();
        CourierContract::assertMatches('courier.delivery.failed', $one->json());
        $this->assertSame($delivery->refresh()->food_gone_at->toJSON(), $one->json('data.food_lost_at'));

        // The staff's answer says that it was lost, not on whose account it is
        $staff = $this->dispatch($this->manager, 'GET', "deliveries?order_uuid={$delivery->order->uuid}")->assertOk()->json('data.deliveries.0');
        $this->assertSame([$one->json('data.food_lost_at'), null], [$staff['food_lost_at'], $staff['food_lost_charged']]);

        // Sent out again: the next food is not lost
        $this->giveTo($this->courier, $delivery);
        $this->assertSame([false, null, false], $this->read($this->phone, $delivery));
    }

    public function test_food_that_came_back_is_not_lost(): void
    {
        $delivery = $this->away();
        $this->lose($this->phone, $delivery, 'received');

        $this->assertSame([false, null, true], $this->read($this->phone, $delivery));
    }

    public function test_a_lost_food_paid_online_is_on_nobodys_account(): void
    {
        $delivery = $this->away(null, ['payment_method' => 'paylov', 'payment_status' => 'paid']);
        $this->lose($this->phone, $delivery);

        $this->assertSame([], $this->lines());
        $this->assertSame([true, null, true], $this->read($this->phone, $delivery));
    }

    /** Cancelled on the way, the courier said it is back, and it is not there: the history says so, with the sum. */
    public function test_the_history_says_it_too(): void
    {
        $delivery = $this->away();
        $this->travel(2)->seconds();
        $this->setStatus($delivery->order, $this->owner, 'canceled')->assertOk();
        $this->applied($this->phone, 'returned', $delivery);
        $this->travel(2)->seconds();
        $this->settle($delivery, 'lost')->assertOk();

        $this->assertSame([true, '50000.00', true], $this->read($this->phone, $delivery, 'deliveries?scope=history'));
    }

    /** The account no longer has it: the charge was taken back. */
    public function test_a_charge_that_was_taken_back_is_not_said(): void
    {
        $delivery = $this->away();
        $this->lose($this->phone, $delivery);
        DB::transaction(function () use ($delivery) {
            $lines = CashLines::of($delivery);
            $account = app(CashAccounts::class)->lock((int) $delivery->store_id, [$this->courier->id])[$this->courier->id];
            app(CashOfDelivery::class)->takeBack($account, $lines, $lines->loss(1), (int) $this->manager->id);
        });

        $this->assertSame('0.00', $this->balance());
        $this->assertSame([true, null, true], $this->read($this->phone, $delivery));
    }

    /** Given to somebody else on the way and cancelled: the food was the first courier's, and so is the debt. */
    public function test_the_sum_is_said_to_nobody_but_whose_account_it_is_on(): void
    {
        $delivery = $this->away();
        $this->giveTo($this->second, $delivery);
        $this->travel(2)->seconds();
        $this->setStatus($delivery->order, $this->owner, 'canceled')->assertOk();
        $this->settle($delivery, 'lost')->assertOk();

        $this->assertSame([['goods_lost:50000.00'], []], [$this->lines(), $this->lines($this->second)]);
        $this->assertSame([true, null, true], $this->read($this->theirs, $delivery, 'deliveries?scope=history'));
    }
}
