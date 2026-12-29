<?php

namespace Tests\Feature\PosStaffPay;

use App\Enums\UserRole;
use App\Models\CashMovement;
use App\Models\OrderBill;
use App\Models\Payment;
use App\Models\PosRefund;
use App\Models\StaffDeparture;
use App\Models\StaffPayStatement;
use App\Models\StaffPayStatementLine;
use App\Models\StaffWorkSession;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Review LR (F6), the owner's decision of 29.12.2026: somebody whose role changes inside a pay period is paid each day by
 * the role they had that day. November 2026: thirty days; the branch's day starts at 05:00 in Tashkent (00:00 UTC).
 */
class StaffPayRoleChangeTest extends TestCase
{
    use RefreshDatabase;
    use StaffPayFixtures;

    private const PERCENT = [['type' => 'sales_percent', 'percent' => '5']];

    private const SHIFT = [['type' => 'shift_rate', 'amount' => '100000']];

    protected function setUp(): void
    {
        parent::setUp();
        $this->at('2026-11-01 05:00');
        $this->setUpStaffPay();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function at(string $moment): void
    {
        Carbon::setTestNow(Carbon::parse($moment, 'UTC'));
    }

    private function rule(string $role, array $components): void
    {
        $this->as($this->owner, 'POST', '/owner/staff-pay/rules', ['role' => $role, 'branch_id' => $this->branch->id, 'effective_from' => '2026-10-01', 'components' => $components])->assertCreated();
    }

    private static function guarantee(string $amount, string $per = 'period', string $percent = '1', string $mode = 'plus'): array
    {
        return [['type' => 'guarantee', 'amount' => $amount, 'per' => $per, 'percent' => $percent, 'mode' => $mode, 'base' => 'sales']];
    }

    /** The owner gives the waiter another role at this moment (UTC) */
    private function becomes(string $role, string $moment): void
    {
        $this->at($moment);
        $this->as($this->owner, 'PUT', "/owner/staff/{$this->waiter->id}/role", ['role' => $role, 'branch_id' => $this->branch->id])->assertOk();
    }

    private function sells(string $day, string $sales, string $paidAt = '10:00'): void
    {
        $this->paidBill($this->waiter, $this->closedShift($day, $this->manager, "{$day} 02:00", "{$day} 18:00"), $sales, paidAt: "{$day} {$paidAt}");
    }

    private function clocked(string $day, string $in = '04:00', string $out = '16:00'): void
    {
        StaffWorkSession::create(['store_id' => $this->store->id, 'branch_id' => $this->branch->id, 'user_id' => $this->waiter->id, 'business_date' => $day,
            'clock_in_at' => Carbon::parse("{$day} {$in}", 'UTC'), 'clock_out_at' => Carbon::parse("{$day} {$out}", 'UTC')]);
    }

    /** @return array<string, mixed>|null */
    private function payLine(): ?array
    {
        $this->at('2026-12-01 05:00');
        $statement = $this->as($this->owner, 'POST', '/owner/staff-pay/statements', ['branch_id' => $this->branch->id, 'date' => '2026-11-15']);
        if ($statement->status() === 409) {
            $statement = $this->as($this->owner, 'POST', "/owner/staff-pay/statements/{$statement->json('data.statement_uuid')}/recompute");
        }
        $lines = array_values(array_filter($statement->assertSuccessful()->json('data.lines'), fn (array $line) => $line['user_id'] === $this->waiter->id));
        $this->assertLessThanOrEqual(1, count($lines), 'one person, one line');

        return $lines[0] ?? null;
    }

    /** @return array<string, string> the component's type => its amount */
    private function amounts(): array
    {
        return array_column($this->payLine()['components'] ?? [], 'amount', 'type');
    }

    public function test_the_days_before_the_change_are_paid_by_the_old_role_and_the_rest_by_the_new_one(): void
    {
        $this->rule('waiter', self::PERCENT);
        $this->rule('cashier', self::SHIFT);
        $this->sells('2026-11-02', '4000000');
        $this->sells('2026-11-09', '6000000');
        $this->becomes('cashier', '2026-11-10 02:00');
        $this->clocked('2026-11-10');
        $this->clocked('2026-11-11');

        $line = $this->payLine();
        $this->assertSame(['700000.00', 'cashier', 4], [$line['gross'], $line['role'], $line['metrics']['shifts']]);
        // The parts say by which role and for which days, so that they can be checked by hand
        $this->assertSame([
            ['sales_percent', '500000.00', "Ofitsiant, 01.11–09.11: 5% × 10 000 000 so'm"],
            ['shift_rate', '200000.00', "Kassir, 10.11–30.11: 2 smena × 100 000 so'm"],
        ], array_map(fn (array $part) => [$part['type'], $part['amount'], $part['detail']], $line['components']));
    }

    public function test_a_guarantee_of_a_period_is_shared_by_the_days_of_each_role(): void
    {
        $this->rule('waiter', self::guarantee('3000000'));
        $this->rule('cashier', self::guarantee('6000000', percent: '0'));
        $this->sells('2026-11-02', '1000000');
        // At the end of the 10th, after the day's work: the day is the waiter's, and it is one day
        $this->clocked('2026-11-10', '04:00', '13:00');
        $this->becomes('cashier', '2026-11-10 14:00');
        $this->clocked('2026-11-12');

        // 3 000 000 × 10/30 + 1% of 1 000 000, and 6 000 000 × 20/30
        $this->assertSame(['5010000.00', ['1010000.00', '4000000.00'], ['10', '20']],
            [($line = $this->payLine())['gross'], array_column($line['components'], 'amount'), array_column($line['components'], 'quantity')]);
    }

    public function test_the_day_of_the_change_is_split_at_its_moment_and_its_shift_is_paid_once(): void
    {
        $this->rule('waiter', self::PERCENT);
        $this->rule('cashier', [...self::SHIFT, ['type' => 'hourly_rate', 'amount' => '10000']]);
        $this->clocked('2026-11-10', '04:00', '16:00');
        $this->sells('2026-11-10', '2000000', '08:00');
        $this->becomes('cashier', '2026-11-10 13:00');

        // The morning's sales by the waiter's percent, three hours and the one shift by the cashier's rule
        $this->assertSame(['sales_percent' => '100000.00', 'shift_rate' => '100000.00', 'hourly_rate' => '30000.00'], $this->amounts());
        $this->assertSame([1, 720], [($metrics = $this->payLine()['metrics'])['shifts'], $metrics['minutes']]);
    }

    public function test_when_both_roles_are_paid_by_the_shift_the_longer_part_of_the_day_takes_it(): void
    {
        $this->rule('waiter', self::guarantee('150000', 'shift', '5', 'max'));
        $this->rule('cashier', self::SHIFT);
        $this->clocked('2026-11-10', '04:00', '16:00');
        $this->sells('2026-11-10', '1000000', '05:00');
        $this->becomes('cashier', '2026-11-10 07:00');
        // Nine hours as a cashier: that is the shift. The percent of what the waiter had sold is not lost with it
        $this->assertSame(['guarantee' => '50000.00', 'shift_rate' => '100000.00'], $this->amounts());

        StaffDeparture::query()->update(['left_at' => Carbon::parse('2026-11-10 13:00', 'UTC')]);
        $this->assertSame(['guarantee' => '150000.00', 'shift_rate' => '0.00'], $this->amounts());
    }

    public function test_a_change_after_work_or_before_it_leaves_the_day_to_the_role_that_worked(): void
    {
        $this->rule('waiter', self::PERCENT);
        $this->rule('cashier', self::SHIFT);
        $this->clocked('2026-11-10', '04:00', '13:00');
        $this->sells('2026-11-10', '1000000', '08:00');
        $this->becomes('cashier', '2026-11-10 14:00');
        $this->becomes('waiter', '2026-11-12 02:00');
        $this->sells('2026-11-12', '1000000', '08:00');

        $this->assertSame(['sales_percent' => '100000.00', 'shift_rate' => '0.00'], $this->amounts());
    }

    public function test_there_and_back_is_two_parts_with_each_day_in_one_of_them(): void
    {
        $this->rule('waiter', self::guarantee('3000000', percent: '0'));
        $this->rule('cashier', self::SHIFT);
        $this->sells('2026-11-02', '1000000');
        $this->becomes('cashier', '2026-11-11 01:00');
        $this->clocked('2026-11-11');
        $this->clocked('2026-11-15');
        $this->becomes('waiter', '2026-11-21 01:00');
        $this->sells('2026-11-25', '1000000');

        // The cashier has no guarantee of a period: the days of the two changes are the waiter's in it (12 to 20 are not)
        $line = $this->payLine();
        $this->assertSame([['guarantee', '2100000.00', '21'], ['shift_rate', '200000.00', '2']],
            array_map(fn (array $part) => [$part['type'], $part['amount'], $part['quantity']], $line['components']));
        $this->assertStringStartsWith('Ofitsiant, 01.11–11.11, 21.11–30.11: ', $line['components'][0]['detail']);
        $this->assertSame('waiter', $line['role']);
    }

    public function test_two_changes_on_one_day_give_each_role_its_hours(): void
    {
        foreach (['waiter' => '10000', 'cashier' => '20000', 'cook' => '30000'] as $role => $rate) {
            $this->rule($role, [['type' => 'hourly_rate', 'amount' => $rate], ['type' => 'shift_rate', 'amount' => '1']]);
        }
        $this->clocked('2026-11-10', '04:00', '16:00');
        $this->becomes('cashier', '2026-11-10 06:00');
        $this->becomes('cook', '2026-11-10 11:00');

        $parts = $this->payLine()['components'];
        $this->assertSame(['20000.00', '100000.00', '150000.00'], array_column(array_filter($parts, fn (array $part) => $part['type'] === 'hourly_rate'), 'amount'));
        // One shift, whoever of the three it is
        $this->assertSame(1, array_sum(array_column(array_filter($parts, fn (array $part) => $part['type'] === 'shift_rate'), 'quantity')));
    }

    public function test_a_mistake_put_right_within_the_hour_is_as_if_it_had_not_been(): void
    {
        $this->rule('waiter', self::PERCENT);
        $this->rule('cook', self::SHIFT);
        $this->clocked('2026-11-10', '04:00', '16:00');
        $this->sells('2026-11-10', '1000000', '08:10');
        $this->becomes('cook', '2026-11-10 08:00');
        $this->becomes('waiter', '2026-11-10 08:20');

        $line = $this->payLine();
        $this->assertSame([['sales_percent', '50000.00', "5% × 1 000 000 so'm"]], array_map(fn (array $part) => [$part['type'], $part['amount'], $part['detail']], $line['components']));
    }

    public function test_a_change_before_this_release_has_no_history_and_the_period_is_the_present_roles(): void
    {
        $this->rule('waiter', self::PERCENT);
        $this->rule('cashier', self::SHIFT);
        $this->sells('2026-11-02', '1000000');
        User::whereKey($this->waiter->id)->update(['role' => UserRole::CASHIER->value]); // no event: no row, as then

        $this->assertSame(['shift_rate' => '100000.00'], $this->amounts());
    }

    public function test_one_removed_after_a_change_is_paid_for_both_jobs_until_they_left(): void
    {
        $this->rule('waiter', self::guarantee('3000000', percent: '0'));
        $this->rule('cashier', self::guarantee('6000000', percent: '0'));
        $this->sells('2026-11-02', '1000000');
        $this->becomes('cashier', '2026-11-11 01:00');
        $this->clocked('2026-11-12');
        $this->at('2026-11-20 14:00');
        $this->as($this->owner, 'DELETE', "/owner/employees/{$this->waiter->id}")->assertOk();
        $this->assertSame(['cashier', null], [StaffDeparture::whereNotNull('changed_to')->sole()->changed_to->value, StaffDeparture::whereNull('changed_to')->sole()->changed_to]);

        // Ten days a waiter, ten a cashier (the 11th is the cashier's: nothing was done on it before the change), ten gone
        $line = $this->payLine();
        $this->assertSame(['3000000.00', ['10', '10'], 'cashier'], [$line['gross'], array_column($line['components'], 'quantity'), $line['role']]);
    }

    public function test_a_refund_is_taken_off_by_the_role_the_sale_was_made_in(): void
    {
        $this->rule('waiter', self::PERCENT);
        $this->rule('cashier', self::SHIFT);
        $this->sells('2026-11-02', '2000000');
        $this->becomes('cashier', '2026-11-10 02:00');
        $this->clocked('2026-11-12');
        $bill = OrderBill::sole();
        $shift = $this->closedShift('2026-11-12', $this->manager, '2026-11-12 02:00', '2026-11-12 18:00');
        PosRefund::create(['store_id' => $this->store->id, 'branch_id' => $this->branch->id, 'order_id' => $bill->order_id, 'bill_id' => $bill->id, 'shift_id' => $shift->id, 'amount' => '1000000', 'method' => 'cash', 'reason' => 'Mijoz qaytardi',
            'payment_id' => Payment::create(['order_id' => $bill->order_id, 'provider' => 'cash', 'amount' => '2000000', 'status' => 'refunded', 'paid_at' => now()])->id]);

        $this->assertSame(['sales_percent' => '50000.00', 'shift_rate' => '100000.00'], $this->amounts());
    }

    public function test_tips_given_from_the_till_are_taken_off_only_as_far_as_the_wage_pays_them(): void
    {
        $this->rule('waiter', self::PERCENT);
        $this->rule('cashier', [['type' => 'tips']]);
        $this->sells('2026-11-02', '1000000');
        $this->tip('2026-11-02', '30000');
        $this->tipGiven('2026-11-02', '30000');
        $this->becomes('cashier', '2026-11-10 02:00');
        $this->tip('2026-11-12', '20000');

        // The waiter's tips were given by the till and are no part of the wage; the cashier's are, and nobody gave them yet
        $line = $this->payLine();
        $this->assertSame(['70000.00', '0.00', '70000.00'], [$line['gross'], $line['tips_paid'], $line['payable']]);
        $this->tipGiven('2026-11-13', '5000');
        $this->assertSame(['5000.00', '65000.00'], [($line = $this->payLine())['tips_paid'], $line['payable']]);
    }

    private function tip(string $day, string $amount): void
    {
        DB::table('pos_tips')->insert(['uuid' => (string) Str::uuid(), 'store_id' => $this->store->id, 'branch_id' => $this->branch->id, 'business_date' => $day, 'kind' => 'tip', 'method' => 'cash', 'mode' => 'personal',
            'amount' => $amount, 'staff_id' => $this->waiter->id, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function tipGiven(string $day, string $amount): void
    {
        $shift = $this->closedShift($day, $this->manager, "{$day} 02:00", "{$day} 18:00");
        CashMovement::create(['store_id' => $this->store->id, 'branch_id' => $this->branch->id, 'shift_id' => $shift->id, 'type' => 'wage', 'category' => 'tips', 'amount' => $amount, 'employee_id' => $this->waiter->id]);
    }

    public function test_a_closed_statement_stays_as_it_was(): void
    {
        $this->rule('waiter', self::PERCENT);
        $this->rule('cashier', self::SHIFT);
        $this->sells('2026-11-02', '1000000');
        $this->payLine();
        $uuid = StaffPayStatement::sole()->uuid;
        $this->as($this->owner, 'POST', "/owner/staff-pay/statements/{$uuid}/close")->assertOk();
        $before = StaffPayStatementLine::all()->toArray();
        $this->becomes('cashier', '2026-12-01 06:00');
        $this->as($this->owner, 'POST', "/owner/staff-pay/statements/{$uuid}/recompute")->assertStatus(409);
        $this->as($this->owner, 'GET', "/owner/employees/{$this->waiter->id}/unpaid")->assertOk()->assertJsonPath('data.statements', '50000.00');
        $this->assertSame($before, StaffPayStatementLine::all()->toArray());
    }

    public function test_work_in_a_role_without_a_rule_is_said(): void
    {
        $this->rule('waiter', self::PERCENT);
        $this->sells('2026-11-02', '1000000');
        $this->becomes('cashier', '2026-11-10 02:00');
        $this->clocked('2026-11-12');

        $this->at('2026-12-01 05:00');
        $statement = $this->as($this->owner, 'POST', '/owner/staff-pay/statements', ['branch_id' => $this->branch->id, 'date' => '2026-11-15'])->assertSuccessful();
        $this->assertContains(['no_rule', $this->waiter->id], array_map(fn (array $warning) => [$warning['type'], $warning['user_id']], $statement->json('data.warnings')));
        $this->assertSame(['50000.00'], array_column(array_filter($statement->json('data.lines'), fn (array $line) => $line['user_id'] === $this->waiter->id), 'gross'));
    }
}
