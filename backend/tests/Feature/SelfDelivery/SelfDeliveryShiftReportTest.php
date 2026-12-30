<?php

namespace Tests\Feature\SelfDelivery;

use App\Domain\Pos\Shifts\ShiftOwnerSummary;
use App\Models\Order;
use App\Models\PosShift;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Courier\Till\TillFixtures;
use Tests\TestCase;

/** Delivery stage 1 (4.2, "Naqd"): the cash staff bring from the orders they carried is told in the shift's report and is in no sum of it. */
class SelfDeliveryShiftReportTest extends TestCase
{
    use RefreshDatabase;
    use SelfDeliveryFixtures;
    use TillFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->freezeSecond();
        $this->setUpTill();
        $till = $this->cashier;
        $this->hands();
        $this->cashier = $till; // the till's own
        $this->waiter->update(['name' => 'Dilshod']);
        $this->selfDelivery();
    }

    private function carry(User $person, array $attributes = []): Order
    {
        $order = $this->ready($attributes);
        $token = $this->cashierToken;
        $this->flushHeaders();
        $this->press($order, $person)->assertOk();
        $this->press($order, $person, 'delivered')->assertOk();
        $this->app['auth']->forgetGuards();
        $this->withBearer($token);

        return $order;
    }

    /** @return array<string, mixed> */
    private function report(): array
    {
        return $this->pos('GET', "/shifts/{$this->shift->uuid}/x-report")->assertOk()->json('data.report');
    }

    public function test_the_line_is_told_and_no_sum_of_the_till_moves(): void
    {
        foreach ([true, false] as $app) {
            $this->courierApp($app);
            $before = $this->report();
            $this->carry($this->waiter, ['total_price' => 62000]);
            $this->carry($this->waiter);
            $after = $this->report();
            $people = array_column($after['self_delivery_cash'], null, 'user_id');
            $told = $app ? [2, '112000.00'] : [4, '224000.00'];
            $this->assertSame(['user_id' => $this->waiter->id, 'name' => 'Dilshod', 'count' => $told[0], 'amount' => $told[1]], $people[$this->waiter->id]);
            unset($before['self_delivery_cash'], $after['self_delivery_cash']);
            $this->assertSame($before, $after);
        }
        $this->assertSame(0, $this->movements());
    }

    public function test_only_what_was_given_in_cash_to_those_who_carry_and_is_not_given_back(): void
    {
        $this->assertSame([], $this->report()['self_delivery_cash']);
        // Paid online; with keshbek; another branch's; a courier's own; refunded since
        $this->carry($this->waiter, ['payment_method' => 'click', 'payment_status' => 'paid']);
        $this->carry($this->waiter, ['payment_method' => 'keshbek', 'payment_status' => 'paid']);
        $this->carry($this->owner, ['branch_id' => $this->otherBranch->id]);
        $this->flushHeaders();
        $this->delivered();
        $refunded = $this->carry($this->waiter);
        $refunded->refresh()->forceFill(['status' => 'refunded'])->save();
        $this->assertSame([], $this->report()['self_delivery_cash']);

        // Before the shift
        $this->travel(-2)->hours();
        $this->carry($this->waiter);
        $this->travelBack();
        $this->assertSame([], $this->report()['self_delivery_cash']);
    }

    public function test_it_is_kept_in_the_z_and_in_the_owners_message(): void
    {
        $this->carry($this->waiter, ['total_price' => 112000]);
        $this->travel(1)->minutes();
        $closed = $this->pos('POST', "/shifts/{$this->shift->uuid}/close", ['counted_cash' => '100000', 'counted_breakdown' => ['100000' => 1]])->assertOk();
        $this->assertSame('0.00', (string) $this->shift->refresh()->difference, json_encode($closed->json('data')));
        $kept = PosShift::query()->whereKey($this->shift->id)->sole()->summary;
        $this->assertSame('112000.00', $kept['self_delivery_cash'][0]['amount']);
        $this->assertStringContainsString("Yetkazishdan naqd: Dilshod, 112 000 so'm (1 ta; kassa hisobida emas)", app(ShiftOwnerSummary::class)->text($this->shift, $kept));
    }

    public function test_without_the_flag_there_is_no_such_line(): void
    {
        $this->selfDelivery(false);
        $this->assertArrayNotHasKey('self_delivery_cash', $this->report());
    }
}
