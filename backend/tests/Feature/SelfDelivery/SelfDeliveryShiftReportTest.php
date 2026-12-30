<?php

namespace Tests\Feature\SelfDelivery;

use App\Domain\Pos\Shifts\ShiftOwnerSummary;
use App\Domain\Pos\Shifts\ShiftReport;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PosShift;
use App\Models\User;
use App\Services\Payment\StoreOwnRefund;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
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

    public function test_only_what_was_given_in_cash_to_those_who_carry(): void
    {
        $this->assertSame([], $this->report()['self_delivery_cash']);
        // Paid online; with keshbek; another branch's; a courier's own
        $this->carry($this->waiter, ['payment_method' => 'click', 'payment_status' => 'paid']);
        $this->carry($this->waiter, ['payment_method' => 'keshbek', 'payment_status' => 'paid']);
        $this->carry($this->owner, ['branch_id' => $this->otherBranch->id]);
        $this->flushHeaders();
        $this->delivered();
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

    private function shiftOf(User $person, ?int $branchId = null): PosShift
    {
        return PosShift::create(['store_id' => $this->store->id, 'branch_id' => $branchId ?? $this->branch->id, 'business_date' => today(), 'status' => 'open',
            'opened_by' => $person->id, 'opened_at' => now(), 'opening_cash' => '0']);
    }

    /** @return array<int, string> user => amount */
    private function told(PosShift $shift): array
    {
        return array_column(app(ShiftReport::class)->build($shift->refresh())['self_delivery_cash'] ?? [], 'amount', 'user_id');
    }

    private function close(PosShift $shift): void
    {
        $this->pos('POST', "/shifts/{$shift->uuid}/close", ['counted_cash' => '100000', 'counted_breakdown' => ['100000' => 1]])->assertOk();
    }

    public function test_a_refund_later_takes_nothing_from_what_was_brought(): void
    {
        $order = $this->carry($this->waiter, ['total_price' => 112000]);
        Payment::create(['order_id' => $order->id, 'store_id' => $order->store_id, 'provider' => 'cash', 'amount' => '112000', 'status' => PaymentStatus::PENDING, 'currency' => 'UZS']);
        // RIZQIM approves a refund of 10 000
        DB::transaction(fn () => StoreOwnRefund::recordCash($order->refresh(), $order->payments()->get()));
        $this->assertSame(PaymentStatus::PAID, $order->refresh()->payment_status);
        $this->assertSame([$this->waiter->id => '112000.00'], $this->told($this->shift));
        $order->forceFill(['status' => 'refunded'])->save();
        $this->assertSame([$this->waiter->id => '112000.00'], $this->told($this->shift));
        $this->close($this->shift);
        $this->assertSame([$this->waiter->id => '112000.00'], $this->told($this->shift));
    }

    public function test_every_such_cash_stands_in_one_z(): void
    {
        $this->carry($this->waiter, ['total_price' => 10000]);
        $this->close($this->shift);
        // Ten minutes after the Z, and the next shift hours later
        $this->travel(10)->minutes();
        $this->carry($this->waiter, ['total_price' => 20000]);
        $this->travel(8)->hours();
        $next = $this->shiftOf($this->owner);
        $this->assertSame([$this->waiter->id => '20000.00'], $this->told($next));
        $this->assertSame([$this->waiter->id => '10000.00'], $this->told($this->shift));

        // Two open at once: the carrier's own, for the others the one opened first
        $this->travel(1)->minutes();
        $own = $this->shiftOf($this->manager);
        $this->carry($this->manager, ['total_price' => 30000]);
        $this->assertSame([[$this->waiter->id => '20000.00'], [$this->manager->id => '30000.00']], [$this->told($next), $this->told($own)]);
        // Whoever closes takes only their own; what comes after goes to the other
        $this->close($own);
        $this->carry($this->manager, ['total_price' => 40000]);
        $this->assertSame([[$this->waiter->id => '20000.00', $this->manager->id => '40000.00'], [$this->manager->id => '30000.00']],
            [array_replace([$this->waiter->id => null], $this->told($next)), $this->told($own)]);
        $this->close($next);
        $this->assertSame([], $this->told($this->shiftOf($this->owner)));
        $this->assertSame([$this->waiter->id => '20000.00', $this->manager->id => '40000.00'], array_replace([$this->waiter->id => null], $this->told($next)));
    }

    public function test_a_branch_that_never_opened_a_till_keeps_nothing_for_the_first_one(): void
    {
        $this->carry($this->owner, ['branch_id' => $this->otherBranch->id]);
        $first = $this->shiftOf($this->manager, (int) $this->otherBranch->id);
        $this->assertSame([], $this->told($first));
        $this->carry($this->owner, ['branch_id' => $this->otherBranch->id]);
        $this->assertSame([$this->owner->id => '50000.00'], $this->told($first));
        $this->assertSame([], $this->told($this->shift));
    }

    public function test_the_flag_off_on_the_way_or_after_does_not_lose_it(): void
    {
        $order = $this->ready();
        $token = $this->cashierToken;
        $this->flushHeaders();
        $this->press($order, $this->waiter)->assertOk();
        $this->selfDelivery(false);
        $this->press($order, $this->waiter, 'delivered')->assertOk();
        $this->app['auth']->forgetGuards();
        $this->withBearer($token);
        $this->assertSame([$this->waiter->id => '50000.00'], $this->told($this->shift));
    }
}
