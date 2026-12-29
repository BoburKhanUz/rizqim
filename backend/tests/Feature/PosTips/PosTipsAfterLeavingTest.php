<?php

namespace Tests\Feature\PosTips;

use App\Domain\Pos\Tips\TipMode;
use App\Domain\Pos\Tips\TipPoolRule;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\StaffDeparture;
use App\Models\StaffWorkSession;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** Somebody who worked in the period and has left since has their share of the tip pool, and their tips from the till. */
class PosTipsAfterLeavingTest extends TestCase
{
    use PosTipsFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-11-17 12:00', 'Asia/Tashkent')->utc());
        $this->setUpTips();
    }

    private function leaves(User $staff): void
    {
        $this->owner('DELETE', "/owner/employees/{$staff->id}")->assertOk();
        $this->assertNull($staff->fresh()?->store_id);
        $this->assertSame(1, StaffDeparture::where('user_id', $staff->id)->count());
    }

    private function tip(User $waiter, string $amount): void
    {
        [, $bill] = $this->billed([['Osh', '1', '100000']], $waiter);
        $this->pay($bill, [['tender' => 'cash', 'amount' => '100000', 'tendered_amount' => (string) (100000 + (int) $amount), 'tip_amount' => $amount]])->assertOk();
    }

    /** @return array<int, string> */
    private function shares(array $data): array
    {
        return array_column($data['lines'], 'amount', 'staff_id');
    }

    public function test_the_pool_counts_a_waiter_who_left_before_it_was_split(): void
    {
        $this->tipSettings(TipMode::POOL, TipPoolRule::SALES);
        $this->openShift();
        $this->tip($this->waiter, '10000');
        $this->tip($this->waiter2, '10000');
        $this->leaves($this->waiter);

        $pool = $this->owner('POST', '/owner/pos/tips/distributions', ['branch_id' => $this->branch->id, 'business_date' => '2026-11-17'])->assertSuccessful()->json('data');
        $this->assertSame([$this->waiter->id => '10000.00', $this->waiter2->id => '10000.00'], $this->shares($pool), json_encode($pool));

        // ... and by the manager's own list too, but nobody who was never here
        $list = fn (int $id) => $this->owner('POST', '/owner/pos/tips/distributions', ['branch_id' => $this->branch->id, 'business_date' => '2026-11-17',
            'participants' => [['staff_id' => $id], ['staff_id' => $this->waiter2->id]]]);
        $this->assertCount(2, $list($this->waiter->id)->assertSuccessful()->json('data.lines'));
        $list(User::factory()->create()->id)->assertStatus(422)->assertJsonPath('data.reason', 'staff_not_found');
    }

    public function test_the_personal_tips_of_one_who_left_are_paid_from_the_till_and_no_more_than_those(): void
    {
        $this->tipSettings(TipMode::PERSONAL);
        $shift = $this->openShift('100000');
        $this->tip($this->waiter, '10000');
        $this->leaves($this->waiter);

        $pay = fn (int $to, string $amount) => $this->pos('POST', "/shifts/{$shift->uuid}/cash-movements", ['type' => 'wage', 'category' => 'tips', 'amount' => $amount, 'employee_id' => $to,
            'approval_token' => $this->approval('tips.manage')]);
        $pay($this->waiter->id, '10001')->assertStatus(409);
        $pay($this->waiter->id, '10000')->assertCreated()->assertJsonPath('data.movement.employee_id', $this->waiter->id);
        $pay($this->waiter->id, '1')->assertStatus(409);
        $pay(User::factory()->create()->id, '1')->assertStatus(422);
    }

    private function clockedIn(User $staff, string $in, ?string $out = null): StaffWorkSession
    {
        return StaffWorkSession::create(['store_id' => $this->store->id, 'branch_id' => $this->branch->id, 'user_id' => $staff->id, 'business_date' => substr($in, 0, 10),
            'clock_in_at' => Carbon::parse($in, 'Asia/Tashkent')->utc(), 'clock_out_at' => $out !== null ? Carbon::parse($out, 'Asia/Tashkent')->utc() : null, 'source' => 'pin']);
    }

    /** @return array<int, string> */
    private function sharesOfTheDay(): array
    {
        return $this->shares($this->owner('POST', '/owner/pos/tips/distributions', ['branch_id' => $this->branch->id, 'business_date' => '2026-11-17'])->assertSuccessful()->json('data'));
    }

    public function test_the_work_session_of_one_who_is_removed_ends_at_that_moment(): void
    {
        $this->tipSettings(TipMode::POOL, TipPoolRule::HOURS);
        $session = $this->clockedIn($this->waiter, '2026-11-17 09:00');
        $this->clockedIn($this->waiter2, '2026-11-17 09:00', '2026-11-17 11:59');
        $this->openShift();
        $this->tip($this->waiter2, '100000');
        $this->travelTo(Carbon::parse('2026-11-17 13:00', 'Asia/Tashkent')->utc());
        $this->leaves($this->waiter);

        $this->assertSame(['2026-11-17 08:00:00', null], [$session->refresh()->clock_out_at?->toDateTimeString(), $session->abandoned_at]);
        $entry = AuditLog::where('action', 'staff_pay.clock_out')->sole();
        $this->assertSame([$this->owner->id, $session->id, 'left_store', 240], [$entry->user_id, $entry->model_id, $entry->payload_json['reason'] ?? null, $entry->payload_json['minutes'] ?? null]);

        StaffWorkSession::where('user_id', $this->waiter2->id)->update(['clock_out_at' => Carbon::parse('2026-11-17 21:00', 'Asia/Tashkent')->utc()]);
        $this->travelTo(Carbon::parse('2026-11-18 11:00', 'Asia/Tashkent')->utc());
        // 4 hours and 12 hours
        $this->assertSame([$this->waiter->id => '25000.00', $this->waiter2->id => '75000.00'], $this->sharesOfTheDay());
    }

    public function test_a_session_left_open_by_one_removed_before_counts_until_they_left(): void
    {
        $this->tipSettings(TipMode::POOL, TipPoolRule::HOURS);
        $session = $this->clockedIn($this->waiter, '2026-11-17 09:00');
        $this->clockedIn($this->waiter2, '2026-11-17 09:00', '2026-11-17 11:59');
        $this->openShift();
        $this->tip($this->waiter2, '100000');
        $this->travelTo(Carbon::parse('2026-11-17 13:00', 'Asia/Tashkent')->utc());
        $this->leaves($this->waiter);
        // As the rows from before are
        StaffWorkSession::whereKey($session->id)->update(['clock_out_at' => null]);
        StaffWorkSession::where('user_id', $this->waiter2->id)->update(['clock_out_at' => Carbon::parse('2026-11-17 21:00', 'Asia/Tashkent')->utc()]);
        $this->travelTo(Carbon::parse('2026-11-18 11:00', 'Asia/Tashkent')->utc());
        $this->assertSame([$this->waiter->id => '25000.00', $this->waiter2->id => '75000.00'], $this->sharesOfTheDay());
    }

    /** The drawer of a cashier who left is counted by somebody else, hours later */
    public function test_the_till_shift_of_a_cashier_who_left_is_their_work_until_they_left(): void
    {
        $this->tipSettings(TipMode::POOL, TipPoolRule::HOURS, ['waiter', 'cashier']);
        $this->clockedIn($this->waiter2, '2026-11-17 09:00', '2026-11-17 11:59');
        $this->travelTo(Carbon::parse('2026-11-17 09:00', 'Asia/Tashkent')->utc());
        $shift = $this->openShift('100000');
        $this->tip($this->waiter2, '100000');
        $this->travelTo(Carbon::parse('2026-11-17 13:00', 'Asia/Tashkent')->utc());
        $this->leaves($this->cashier);
        StaffWorkSession::where('user_id', $this->waiter2->id)->update(['clock_out_at' => Carbon::parse('2026-11-17 21:00', 'Asia/Tashkent')->utc()]);

        $this->travelTo(Carbon::parse('2026-11-17 21:00', 'Asia/Tashkent')->utc());
        $this->assertSame([$this->cashier->id => '25000.00', $this->waiter2->id => '75000.00'], $this->sharesOfTheDay());
        app(\App\Domain\Pos\Shifts\ShiftService::class)->close($this->owner, $shift->refresh(), ['100000' => 3], true, 'Kassir ketgan', null, null);
        $this->assertSame([$this->cashier->id => '25000.00', $this->waiter2->id => '75000.00'], $this->sharesOfTheDay());
        $this->assertSame(240, app(\App\Domain\Pos\StaffPay\WorkTime::class)->byDay($this->branch, '2026-11-17', '2026-11-17')['minutes'][$this->cashier->id]['2026-11-17']);
    }

    /** Forgotten since an earlier day: nobody knows when that one ended, a manager says it */
    public function test_a_session_of_an_earlier_day_is_set_aside_for_a_manager(): void
    {
        $session = $this->clockedIn($this->waiter, '2026-11-16 18:00');
        $this->leaves($this->waiter);
        $this->assertSame([null, true], [$session->refresh()->clock_out_at, $session->abandoned_at !== null]);

        $this->owner('PUT', "/owner/staff-pay/work-sessions/{$session->uuid}", ['clock_in_at' => '2026-11-16T18:00:00+05:00', 'clock_out_at' => '2026-11-16T23:00:00+05:00', 'reason' => 'Soat 23 da ketgan'])->assertOk();
        $this->assertSame(300, $session->refresh()->minutes());
    }

    /** Taken off by mistake and invited again the same day: the account is new, the person is the same */
    private function leavesAndIsBack(User $staff): User
    {
        $staff->forceFill(['telegram_id' => '777001'])->save();
        $this->leaves($staff);

        return tap($this->makeStaff(UserRole::WAITER, $this->branch), fn (User $back) => $back->forceFill(['telegram_id' => '777001', 'created_at' => now()])->save());
    }

    public function test_one_removed_by_mistake_and_back_the_same_day_has_one_share(): void
    {
        $this->tipSettings(TipMode::POOL);
        $this->openShift();
        $this->tip($this->waiter, '50000');
        $this->tip($this->waiter2, '50000');
        $back = $this->leavesAndIsBack($this->waiter);
        $this->billed([['Choy', '1', '5000']], $back);

        $this->assertSame([$this->waiter2->id => '50000.00', $back->id => '50000.00'], $this->sharesOfTheDay());

        // By the manager's own list too, whichever of the two accounts it names, or both
        $list = fn (int ...$ids) => $this->shares($this->owner('POST', '/owner/pos/tips/distributions', ['branch_id' => $this->branch->id, 'business_date' => '2026-11-17',
            'participants' => array_map(fn (int $id) => ['staff_id' => $id], $ids)])->assertSuccessful()->json('data'));
        foreach ([[$this->waiter->id], [$back->id], [$this->waiter->id, $back->id]] as $named) {
            $this->assertSame([$this->waiter2->id => '50000.00', $back->id => '50000.00'], $list($this->waiter2->id, ...$named));
        }
    }

    public function test_the_hours_and_the_sales_of_both_accounts_are_one_persons(): void
    {
        $this->tipSettings(TipMode::POOL, TipPoolRule::HOURS);
        $this->clockedIn($this->waiter, '2026-11-17 08:00');
        $this->clockedIn($this->waiter2, '2026-11-17 06:00', '2026-11-17 11:59');
        $this->openShift();
        $this->tip($this->waiter, '100000');
        $back = $this->leavesAndIsBack($this->waiter);
        $this->travel(6)->hours();
        $this->tip($back, '20000');
        $this->clockedIn($back, '2026-11-17 13:00', '2026-11-17 17:59');
        StaffWorkSession::where('user_id', $this->waiter2->id)->update(['clock_out_at' => Carbon::parse('2026-11-17 14:59', 'Asia/Tashkent')->utc()]);
        // 08:00-12:00 and 13:00-17:59, as long as the other's 06:00-14:59
        $this->assertSame([$this->waiter2->id => '60000.00', $back->id => '60000.00'], $this->sharesOfTheDay());

        $this->tipSettings(TipMode::POOL, TipPoolRule::SALES);
        $this->tip($this->waiter2, '10000');
        // Two bills of 100 000 to one
        $this->assertSame([$this->waiter2->id => '43333.00', $back->id => '86667.00'], $this->sharesOfTheDay());
    }

    /** A manager who was a waiter in the morning does not put themselves in the pool by the account of before */
    public function test_a_manager_is_not_put_in_the_pool_by_the_account_they_had_before(): void
    {
        $this->tipSettings(TipMode::POOL);
        $this->openShift();
        $this->tip($this->waiter, '10000');
        $this->manager->forceFill(['telegram_id' => '777001'])->save();
        $this->waiter->forceFill(['telegram_id' => null])->save();
        $this->leaves($this->waiter);
        $this->waiter->fresh()->forceFill(['telegram_id' => '777001'])->save();

        $this->owner('POST', '/owner/pos/tips/distributions', ['branch_id' => $this->branch->id, 'business_date' => '2026-11-17', 'participants' => [['staff_id' => $this->waiter->id]]], $this->manager)
            ->assertForbidden()->assertJsonPath('data.reason', 'tips_pool_self');
    }

    public function test_a_role_changed_in_the_middle_of_the_day_shares_for_the_hours_in_the_pools_role(): void
    {
        $this->tipSettings(TipMode::POOL, TipPoolRule::HOURS);
        $this->clockedIn($this->waiter, '2026-11-17 06:00', '2026-11-17 11:59');
        $this->clockedIn($this->waiter2, '2026-11-17 06:00', '2026-11-17 08:59');
        $this->openShift();
        $this->tip($this->waiter2, '40000');
        $id = $this->waiter->id;
        $change = fn (string $role, string $at) => [$this->travelTo(Carbon::parse($at, 'Asia/Tashkent')->utc()), User::findOrFail($id)->update(['role' => $role])];
        $change('cashier', '2026-11-17 12:00');
        StaffDeparture::query()->update(['left_at' => Carbon::parse('2026-11-17 07:00', 'Asia/Tashkent')->utc()]);
        // One hour a waiter, then at the till: 60 minutes against 179, and the session was not closed by the change
        $this->assertSame([$id => '10042.00', $this->waiter2->id => '29958.00'], $this->sharesOfTheDay());

        // The other way round, a cashier who became a waiter that day is in the pool, with one share
        StaffDeparture::query()->delete();
        $change('waiter', '2026-11-17 12:30');
        StaffDeparture::query()->update(['left_at' => Carbon::parse('2026-11-17 09:00', 'Asia/Tashkent')->utc()]);
        $this->assertSame([$id => '20000.00', $this->waiter2->id => '20000.00'], $this->sharesOfTheDay());

        // The next day the old role is nobody's
        StaffDeparture::query()->delete();
        $change('cashier', '2026-11-17 12:40');
        $this->travelTo(Carbon::parse('2026-11-18 12:00', 'Asia/Tashkent')->utc());
        $this->assertSame(['waiter', 'cashier'], array_map(fn (string $date) => \App\Domain\Staff\FormerStaff::workers($this->store->id, [$id], $this->branch)[$id]->roleOn($date)->value, ['2026-11-17', '2026-11-18']));
    }
}
