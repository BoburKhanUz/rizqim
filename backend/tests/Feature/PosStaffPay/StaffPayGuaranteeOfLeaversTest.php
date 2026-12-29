<?php

namespace Tests\Feature\PosStaffPay;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** Review LR (F2): the guarantee of a period is owed for the days somebody was on the staff, not for those after they left. */
class StaffPayGuaranteeOfLeaversTest extends TestCase
{
    use RefreshDatabase;
    use StaffPayFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->at('2026-11-01 05:00');
        $this->setUpStaffPay();
        $this->as($this->owner, 'POST', '/owner/staff-pay/rules', ['role' => 'waiter', 'branch_id' => $this->branch->id, 'effective_from' => '2026-10-01',
            'components' => [['type' => 'guarantee', 'amount' => '3000000', 'per' => 'period', 'percent' => '1', 'mode' => 'plus', 'base' => 'sales']]])->assertCreated();
        $this->works('2026-11-01', '100000');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** A moment of UTC (Tashkent is five hours ahead) */
    private function at(string $moment): void
    {
        Carbon::setTestNow(Carbon::parse($moment, 'UTC'));
    }

    private function works(string $day, string $sales, ?User $who = null): void
    {
        $this->paidBill($who ?? $this->waiter, $this->closedShift($day, $this->cashier, "{$day} 04:00", "{$day} 16:00"), $sales);
    }

    private function leavesAt(string $moment): void
    {
        $this->at($moment);
        $this->as($this->owner, 'DELETE', "/owner/employees/{$this->waiter->id}")->assertOk();
    }

    /** @return array<string, mixed> */
    private function statement(string $date = '2026-11-10'): array
    {
        $this->at('2026-12-02 10:00');

        return $this->as($this->owner, 'POST', '/owner/staff-pay/statements', ['branch_id' => $this->branch->id, 'date' => $date])->assertCreated()->json('data');
    }

    public function test_one_day_of_thirty_gives_a_thirtieth_of_the_guarantee(): void
    {
        $this->leavesAt('2026-11-01 17:00');
        $line = $this->statement()['lines'][0];
        // 3 000 000 / 30 and 1 % of 100 000
        $this->assertSame(['101000.00', "garant 100 000 so'm + 1% × 100 000 so'm (1/30 kun)"], [$line['payable'], $line['components'][0]['detail']]);
    }

    /** Taken off the staff at 01:30 after the evening: still the business day of the 1st */
    public function test_a_removal_after_midnight_adds_no_day(): void
    {
        $this->leavesAt('2026-11-01 20:30');
        $this->assertSame(['101000.00'], array_column($this->statement()['lines'], 'payable'));
    }

    /** A table they served is paid ten days after they left: the percent is theirs, the guarantee does not grow */
    public function test_what_comes_in_after_they_left_is_counted_without_a_guarantee(): void
    {
        $this->leavesAt('2026-11-01 17:00');
        $this->works('2026-11-11', '1000000');
        $this->assertSame(['111000.00'], array_column($this->statement()['lines'], 'payable'));

        // ... and in a period they were not here at all, nothing but the percent
        $this->works('2026-12-01', '1000000');
        $this->assertSame(['10000.00'], array_column($this->statement('2026-12-01')['lines'], 'payable'));
    }

    /** Away from the 3rd to the 10th, at work again on the 11th: 2 + 20 days of 30 */
    public function test_the_days_away_of_one_who_came_back_are_not_guaranteed(): void
    {
        $this->leavesAt('2026-11-02 10:00');
        $this->at('2026-11-11 04:00');
        $this->waiter->fresh()->forceFill(['store_id' => $this->store->id, 'branch_id' => $this->branch->id, 'role' => UserRole::WAITER])->save();
        $this->works('2026-11-11', '100000');
        $this->works('2026-11-20', '100000');
        $this->assertSame(['2203000.00'], array_column($this->statement()['lines'], 'payable'));
    }

    public function test_a_statement_closed_before_stays_as_it_was(): void
    {
        $statement = $this->statement();
        $closed = $this->as($this->owner, 'POST', "/owner/staff-pay/statements/{$statement['uuid']}/close")->assertOk()->json('data');
        $this->assertSame(['3001000.00'], array_column($closed['lines'], 'payable'));
        $this->leavesAt('2026-12-02 11:00');
        $this->as($this->owner, 'POST', "/owner/staff-pay/statements/{$statement['uuid']}/recompute")->assertStatus(409);
        $this->assertSame($closed['lines'], $this->as($this->owner, 'GET', "/owner/staff-pay/statements/{$statement['uuid']}")->assertOk()->json('data.lines'));
    }
}
