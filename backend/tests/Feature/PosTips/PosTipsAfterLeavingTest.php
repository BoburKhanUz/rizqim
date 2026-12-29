<?php

namespace Tests\Feature\PosTips;

use App\Domain\Pos\Tips\TipMode;
use App\Models\StaffDeparture;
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
        $this->tipSettings(TipMode::POOL, \App\Domain\Pos\Tips\TipPoolRule::SALES);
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
}
