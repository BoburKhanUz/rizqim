<?php

namespace Tests\Feature\PosStaffPay;

use App\Domain\Pos\Setup\FormatProfile;
use App\Domain\Pos\Setup\PosSettings;
use App\Models\Payment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\Feature\PosBilling\PosBillingFixtures;
use Tests\TestCase;

/**
 * L review F3: a bill given back on the waiter's day off comes off "guarantee + percent" per shift as it does off a plain
 * percent, once, and never below the guarantee of the shifts worked.
 */
class StaffPayLateRefundTest extends TestCase
{
    use PosBillingFixtures;
    use RefreshDatabase;

    private function owner(string $uri, array $data): TestResponse
    {
        $this->app['auth']->forgetGuards();
        $this->flushHeaders();

        return $this->actingAs($this->owner, 'sanctum')->postJson('/api/v1/owner/staff-pay' . $uri, $data)->assertSuccessful();
    }

    public function test_a_late_refund_on_the_day_off_comes_off_the_percent_and_not_the_guarantee(): void
    {
        $this->travelTo('2026-12-14 08:00:00');
        $this->setUpPosBilling();
        $this->branch->forceFill(['pos_settings' => PosSettings::withFormat($this->branch->fresh()->pos_settings, FormatProfile::RESTORAN, [])])->save();
        $yesterday = $this->openShift('100000');
        $order = $this->posOrder([['Osh', '1.5', '120000'], ['Choy', '2', '10000']], ['business_date' => '2026-12-14', 'waiter_id' => $this->waiter->id]);
        $this->pay((string) $this->bill($order)->json('data.bills.0.uuid'), [['tender' => 'cash', 'amount' => '130000']])->assertOk();
        $this->posAs($this->manager, 'POST', "/shifts/{$yesterday->uuid}/close", ['counted_breakdown' => [], 'force' => true, 'reason' => 'Kun tugadi'])->assertOk();

        $this->travelTo('2026-12-15 08:00:00');
        $this->cashierToken = $this->pinSession($this->till, $this->cashier);
        $today = $this->openShift('500000');
        $refund = fn (string $amount) => $this->posAs($this->manager, 'POST', '/refunds', ['payment_uuid' => Payment::firstOrFail()->uuid, 'amount' => $amount, 'reason' => 'Taom sifatsiz', 'shift_uuid' => $today->uuid])->assertCreated();
        $this->owner('/rules', ['user_id' => $this->waiter->id, 'branch_id' => $this->branch->id, 'effective_from' => '2026-12-01', 'components' => [
            ['type' => 'guarantee', 'amount' => '100000', 'per' => 'shift', 'mode' => 'plus', 'percent' => '10', 'base' => 'sales'],
        ]]);

        $refund('30000');
        $statement = $this->owner('/statements', ['branch_id' => $this->branch->id, 'date' => '2026-12-14'])->json('data');
        $line = collect($statement['lines'])->firstWhere('user_id', $this->waiter->id);
        $this->assertSame(['100000.00', '110000.00'], [$line['metrics']['sales'], $line['gross']]);

        $refund('100000');
        $line = collect($this->owner("/statements/{$statement['uuid']}/recompute", [])->json('data.lines'))->firstWhere('user_id', $this->waiter->id);
        $this->assertSame(['0.00', '100000.00'], [$line['metrics']['sales'], $line['gross']]);
    }
}
