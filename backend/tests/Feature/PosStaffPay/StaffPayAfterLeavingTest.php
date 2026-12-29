<?php

namespace Tests\Feature\PosStaffPay;

use App\Enums\UserRole;
use App\Models\CashMovement;
use App\Models\PosShift;
use App\Models\StaffDeparture;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Whoever worked in a period is on its pay statement with the role they had and is paid from the till, also after they
 * left the store, went to work in another one or came back; and the owner is told of it before a removal.
 */
class StaffPayAfterLeavingTest extends TestCase
{
    use RefreshDatabase;
    use StaffPayFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-02 10:00:00', 'UTC'));
        $this->setUpStaffPay();
        $this->waiter->forceFill(['name' => 'Aziz Karimov'])->save();
        $this->rule('waiter', '5');
        $this->paidBill($this->waiter, $this->closedShift('2026-11-10', $this->cashier, '2026-11-10 04:00', '2026-11-10 16:00'), '1000000');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function rule(string $role, string $percent): void
    {
        $this->as($this->owner, 'POST', '/owner/staff-pay/rules', ['role' => $role, 'branch_id' => $this->branch->id, 'effective_from' => '2026-11-01',
            'components' => [['type' => 'sales_percent', 'percent' => $percent]]])->assertCreated();
    }

    private function remove(): void
    {
        $this->as($this->owner, 'DELETE', "/owner/employees/{$this->waiter->id}")->assertOk();
    }

    /** @return array<string, mixed> */
    private function statement(string $date = '2026-11-14'): array
    {
        return $this->as($this->owner, 'POST', '/owner/staff-pay/statements', ['branch_id' => $this->branch->id, 'date' => $date])->assertCreated()->json('data');
    }

    /** @return array<string, mixed> */
    private function closed(string $date = '2026-11-14'): array
    {
        return $this->as($this->owner, 'POST', "/owner/staff-pay/statements/{$this->statement($date)['uuid']}/close")->assertOk()->json('data');
    }

    private function openTill(): PosShift
    {
        return PosShift::create(['store_id' => $this->store->id, 'branch_id' => $this->branch->id, 'device_id' => $this->till['device']->id, 'business_date' => '2026-12-02',
            'status' => 'open', 'opened_by' => $this->cashier->id, 'opened_at' => now()->subHour(), 'opening_cash' => '500000']);
    }

    /** @param  array<string, mixed>  $statement */
    private function pay(array $statement, PosShift $shift, string $key): \Illuminate\Testing\TestResponse
    {
        return $this->as($this->owner, 'POST', "/owner/staff-pay/statements/{$statement['uuid']}/lines/{$statement['lines'][0]['uuid']}/pay", ['method' => 'cash_drawer', 'shift_uuid' => $shift->uuid], $key);
    }

    private function unpaid(): array
    {
        return $this->as($this->owner, 'GET', "/owner/employees/{$this->waiter->id}/unpaid")->assertOk()->json('data');
    }

    public function test_a_waiter_removed_before_the_statement_is_on_it_with_their_name_and_role(): void
    {
        $this->remove();
        $this->assertNull($this->waiter->fresh()->store_id);

        $lines = $this->statement()['lines'];
        $this->assertSame([[$this->waiter->id, 'Aziz Karimov', 'waiter', '50000.00']], array_map(fn (array $line) => [$line['user_id'], $line['user_name'], $line['role'], $line['payable']], $lines));
    }

    public function test_a_draft_keeps_the_waiter_removed_before_it_is_closed(): void
    {
        $draft = $this->statement();
        $this->remove();

        $closed = $this->as($this->owner, 'POST', "/owner/staff-pay/statements/{$draft['uuid']}/close")->assertOk()->json('data');
        $this->assertSame(['50000.00'], array_column($closed['lines'], 'payable'));
    }

    public function test_a_waiter_who_left_is_paid_from_the_till_once(): void
    {
        $closed = $this->closed();
        $this->remove();
        $shift = $this->openTill();

        $this->pay($closed, $shift, 'pay-key-0000001')->assertOk();
        $this->pay($closed, $shift, 'pay-key-0000001')->assertOk();
        $this->pay($closed, $shift, 'pay-key-0000002')->assertStatus(409);

        $movements = CashMovement::where('shift_id', $shift->id)->get();
        $this->assertSame([['50000.00', $this->waiter->id]], $movements->map(fn (CashMovement $one) => [$one->amount, $one->employee_id])->all());
    }

    public function test_one_who_works_at_another_store_now_is_paid_by_this_one_and_neither_store_sees_the_other(): void
    {
        $this->remove();
        $other = $this->makeStore('Boshqa');
        $theirBranch = $this->makeBranch($other, 'B');
        $theirOwner = User::factory()->create(['store_id' => $other->id, 'role' => UserRole::OWNER]);
        $this->waiter->fresh()->forceFill(['store_id' => $other->id, 'branch_id' => $theirBranch->id, 'role' => UserRole::COOK, 'name' => 'Oshpaz A.'])->save();

        $closed = $this->closed();
        $this->assertSame([['Aziz Karimov', 'waiter', '50000.00']], array_map(fn (array $line) => [$line['user_name'], $line['role'], $line['payable']], $closed['lines']));
        $paid = $this->pay($closed, $this->openTill(), 'pay-key-0000001')->assertOk();
        $this->assertStringNotContainsString('Oshpaz A.', $paid->getContent());

        // The other store: nothing is owed by it, and this one's record is not there to be asked for
        $this->as($theirOwner, 'GET', "/owner/employees/{$this->waiter->id}/unpaid")->assertOk()->assertJsonPath('data', ['statements' => '0.00', 'not_counted_from' => null, 'courier_earnings' => '0.00']);
        $this->as($this->owner, 'GET', "/owner/employees/{$this->waiter->id}/unpaid")->assertNotFound();
    }

    public function test_one_who_came_back_as_somebody_else_is_paid_by_the_role_of_the_day(): void
    {
        $this->rule('cashier', '1');
        Carbon::setTestNow(Carbon::parse('2026-11-11 10:00:00', 'UTC'));
        $this->remove();
        Carbon::setTestNow(Carbon::parse('2026-11-13 04:00:00', 'UTC'));
        $this->waiter->fresh()->forceFill(['store_id' => $this->store->id, 'branch_id' => $this->branch->id, 'role' => UserRole::CASHIER])->save();
        $this->paidBill($this->waiter, $this->closedShift('2026-11-13', $this->cashier, '2026-11-13 04:00', '2026-11-13 16:00'), '1000000');
        Carbon::setTestNow(Carbon::parse('2026-12-02 10:00:00', 'UTC'));

        $lines = array_values(array_filter($this->statement()['lines'], fn (array $line) => $line['user_id'] === $this->waiter->id));
        // One line: 5 % of the waiter's day, 1 % of the cashier's
        $this->assertSame([['cashier', '60000.00']], array_map(fn (array $line) => [$line['role'], $line['payable']], $lines));
    }

    public function test_the_owner_is_told_what_is_owed_before_a_removal(): void
    {
        $this->assertSame(['statements' => '0.00', 'not_counted_from' => '2026-11-10', 'courier_earnings' => '0.00'], $this->unpaid());
        $closed = $this->closed();
        $this->assertSame(['statements' => '50000.00', 'not_counted_from' => null, 'courier_earnings' => '0.00'], $this->unpaid());
        $this->pay($closed, $this->openTill(), 'pay-key-0000001')->assertOk();
        $this->assertSame(['statements' => '0.00', 'not_counted_from' => null, 'courier_earnings' => '0.00'], $this->unpaid());
    }

    public function test_only_the_owner_asks_and_only_of_their_own_staff(): void
    {
        $this->as($this->manager, 'GET', "/owner/employees/{$this->waiter->id}/unpaid")->assertForbidden();
        $this->as($this->owner, 'GET', '/owner/employees/999999999/unpaid')->assertNotFound();
    }

    public function test_a_person_named_by_a_paid_line_alone_is_kept_and_not_deleted(): void
    {
        $closed = $this->closed();
        DB::table('order_bills')->where('store_id', $this->store->id)->delete();
        DB::table('orders')->where('waiter_id', $this->waiter->id)->update(['waiter_id' => null]);
        $this->remove();

        $this->assertNotNull(User::find($this->waiter->id));
        $this->assertSame($this->waiter->id, DB::table('staff_pay_statement_lines')->where('uuid', $closed['lines'][0]['uuid'])->value('user_id'));
    }

    #[\Tests\Concerns\AsSchemaOwner]
    public function test_those_who_left_before_the_table_was_there_are_read_from_the_journal(): void
    {
        $this->remove();
        StaffDeparture::query()->delete();
        // The migration's own step: an update that finds the table empty fills it, and a second run adds nothing
        $migration = require database_path('migrations/2027_01_15_171000_create_staff_departures_table.php');
        $migration->up();
        $migration->up();

        $this->assertSame([[$this->waiter->id, 'waiter', 'Aziz Karimov', '2026-12-02']],
            StaffDeparture::all()->map(fn (StaffDeparture $one) => [$one->user_id, $one->role->value, $one->name, $one->left_at->toDateString()])->all());
        $this->assertSame(['50000.00'], array_column($this->statement()['lines'], 'payable'));
    }

    /** A change within the store is written too since the owner's decision of 29.12.2026: each day is paid by its role */
    public function test_the_job_that_ends_is_written_down_once_and_a_change_within_the_store_with_the_role_it_led_to(): void
    {
        $this->waiter->update(['name' => 'Aziz K.']);
        $this->assertSame(0, StaffDeparture::count());
        $this->waiter->update(['role' => UserRole::CASHIER]);
        $this->waiter->update(['role' => UserRole::WAITER]);
        $this->remove();
        $this->assertSame([['waiter', 'Aziz K.', 'cashier'], ['cashier', 'Aziz K.', 'waiter'], ['waiter', 'Aziz K.', null]],
            StaffDeparture::orderBy('id')->get()->map(fn (StaffDeparture $one) => [$one->role->value, $one->name, $one->changed_to?->value])->all());
        $this->assertSame([[$this->store->id, $this->waiter->id]], StaffDeparture::all()->map(fn (StaffDeparture $one) => [$one->store_id, $one->user_id])->unique()->values()->all());
    }
}
