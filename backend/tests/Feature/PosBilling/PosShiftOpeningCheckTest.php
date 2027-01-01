<?php

namespace Tests\Feature\PosBilling;

use App\Domain\Pos\Reports\DayReport;
use App\Domain\Pos\Reports\DayReportText;
use App\Domain\Pos\Shifts\ShiftOwnerSummary;
use App\Domain\Pos\Shifts\ShiftReport;
use App\Models\AuditLog;
use App\Models\CashMovement;
use App\Models\PosShift;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Wave L (finding 9): the cash a shift opens with is compared with what was counted at the last close of the same
 * drawer. A difference never keeps a shift from opening: it is told with its reason, and a sum typed wrong is corrected
 * while the shift is open, with a manager's approval and a trace in the audit log.
 */
class PosShiftOpeningCheckTest extends TestCase
{
    use PosBillingFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPosBilling();
    }

    private function closeWith(int $hundreds, string $opening = '200000'): PosShift
    {
        $shift = $this->openShift($opening);
        $this->pos('POST', "/shifts/{$shift->uuid}/close", ['counted_breakdown' => ['100000' => $hundreds]])->assertOk();

        return $shift->refresh();
    }

    public function test_the_till_is_told_what_was_counted_at_the_last_close_of_its_drawer(): void
    {
        $this->pos('GET', '/shifts/current')->assertOk()->assertJsonPath('data.shift', null)->assertJsonPath('data.last_close', null);

        $closed = $this->closeWith(3);
        $this->pos('GET', '/shifts/current')->assertOk()
            ->assertJsonPath('data.last_close.shift_uuid', $closed->uuid)
            ->assertJsonPath('data.last_close.z_number', 1)
            ->assertJsonPath('data.last_close.counted_cash', '300000.00')
            ->assertJsonPath('data.last_close.closed_by.name', $this->cashier->name);

        // The same sum: nothing to explain
        $opened = $this->pos('POST', '/shifts', ['opening_cash' => '300000'])->assertCreated();
        $opened->assertJsonPath('data.opening_check', ['previous_close' => '300000.00', 'difference' => '0.00', 'reason' => null, 'note' => null]);
    }

    public function test_the_first_shift_of_a_drawer_has_nothing_to_compare_with(): void
    {
        $this->pos('POST', '/shifts', ['opening_cash' => '50000'])->assertCreated()->assertJsonPath('data.opening_check', null);
        $this->assertNull(app(ShiftReport::class)->build(PosShift::firstOrFail())['cash']['opening_check'] ?? null);
    }

    public function test_a_difference_is_told_with_its_reason_in_the_z_message_and_the_day_report(): void
    {
        $this->closeWith(2);
        $this->pos('POST', '/shifts', ['opening_cash' => '150000', 'opening_reason' => 'owner'])->assertCreated()
            ->assertJsonPath('data.opening_check', ['previous_close' => '200000.00', 'difference' => '-50000.00', 'reason' => 'owner', 'note' => null]);

        $shift = PosShift::latest('id')->firstOrFail();
        // The drawer holds what was counted in, not what is missing
        $report = app(ShiftReport::class)->build($shift);
        $this->assertSame('150000.00', $report['cash']['expected']);
        $this->assertSame('-50000.00', $report['cash']['opening_check']['difference'] ?? null);

        $this->pos('POST', "/shifts/{$shift->uuid}/close", ['counted_breakdown' => ['50000' => 3]])->assertOk()
            ->assertJsonPath('data.opening_check.reason', 'owner')
            ->assertJsonPath('data.summary.cash.opening_check.previous_close', '200000.00');
        $shift->refresh();

        $line = "Oldingi yopishda 200 000 so'm sanalgan edi, smena boshida farq -50 000 so'm: restoran egasiga berilgan";
        $this->assertStringContainsString($line, app(ShiftOwnerSummary::class)->text($shift, (array) $shift->summary));

        $day = app(DayReport::class)->build($this->store->refresh(), [$this->branch->refresh()], $shift->business_date->toDateString(), true);
        $this->assertSame(['previous_close' => '200000.00', 'difference' => '-50000.00', 'reason' => 'owner', 'note' => null], collect($day['shifts'])->firstWhere('uuid', $shift->uuid)['opening_check'] ?? null);
        $this->assertStringContainsString('Smena boshidagi farq (' . $this->till['device']->name . "): -50 000 so'm, restoran egasiga berilgan", app(DayReportText::class)->render($day));
    }

    public function test_an_older_till_opens_without_a_reason_and_an_unknown_one_is_no_reason_to_refuse(): void
    {
        $this->closeWith(2);
        $this->pos('POST', '/shifts', ['opening_cash' => '260000', 'note' => 'Maydalash puli keldi'])->assertCreated()
            ->assertJsonPath('data.opening_check', ['previous_close' => '200000.00', 'difference' => '60000.00', 'reason' => null, 'note' => 'Maydalash puli keldi']);
        $shift = PosShift::latest('id')->firstOrFail();
        $this->pos('POST', "/shifts/{$shift->uuid}/close", ['counted_breakdown' => ['20000' => 13]])->assertOk();
        $shift->refresh();
        $this->assertStringContainsString("smena boshida farq +60 000 so'm: sababi ko'rsatilmagan (Maydalash puli keldi)", app(ShiftOwnerSummary::class)->text($shift, (array) $shift->summary));

        $this->pos('POST', '/shifts', ['opening_cash' => '1000', 'opening_reason' => 'moved', 'note' => 'Boshqa kassaga'])->assertCreated()
            ->assertJsonPath('data.opening_check.reason', 'other')
            ->assertJsonPath('data.opening_check.note', 'Boshqa kassaga');
    }

    public function test_another_tills_close_is_another_drawer(): void
    {
        $this->closeWith(2);
        $other = $this->pairTerminal($this->owner, $this->branch)['device'];
        $shift = app(\App\Domain\Pos\Shifts\ShiftService::class)->open($this->cashier, $other, \App\Support\Money::of('70000'));
        $this->assertNull(app(ShiftReport::class)->build($shift)['cash']['opening_check'] ?? null);
    }

    public function test_a_mistyped_opening_sum_is_corrected_with_the_managers_approval(): void
    {
        $this->closeWith(2);
        $this->pos('POST', '/shifts', ['opening_cash' => '2000000', 'opening_reason' => 'change'])->assertCreated();
        $shift = PosShift::latest('id')->firstOrFail();

        // The cashier alone: a manager's PIN is asked for, nothing changes
        $this->pos('PUT', "/shifts/{$shift->uuid}/opening", ['opening_cash' => '200000'])->assertStatus(403)
            ->assertJsonPath('data.reason', 'approval_required')
            ->assertJsonPath('data.permission', 'orders.cancel');
        $this->assertSame('2000000.00', $shift->refresh()->opening_cash);

        // The till says what the manager is asked for; the permission stays orders.cancel
        $token = (string) $this->pos('POST', '/approvals', ['permission' => 'orders.cancel', 'action' => 'pos.shift_opening_corrected', 'user_id' => $this->manager->id, 'pin' => '5926'])->assertCreated()->json('data.token');
        $key = (string) Str::uuid();
        $body = ['opening_cash' => '200000', 'approval_token' => $token];
        $this->pos('PUT', "/shifts/{$shift->uuid}/opening", $body, key: $key)->assertOk()
            ->assertJsonPath('data.opening_cash', '200000.00')
            // What explained the mistyped sum explains nothing now
            ->assertJsonPath('data.opening_check', ['previous_close' => '200000.00', 'difference' => '0.00', 'reason' => null, 'note' => null]);
        // The same request again (the answer was lost): answered from the record
        $this->pos('PUT', "/shifts/{$shift->uuid}/opening", $body, key: $key)->assertOk()->assertJsonPath('data.opening_cash', '200000.00');

        $report = app(ShiftReport::class)->build($shift->refresh());
        $this->assertSame('200000.00', $report['cash']['opening']);
        $this->assertSame('200000.00', $report['cash']['expected']);
        $this->assertSame(['200000.00'], CashMovement::where('shift_id', $shift->id)->where('type', 'opening')->pluck('amount')->all());

        $audit = AuditLog::where('action', 'pos.shift_opening_corrected')->get();
        $this->assertCount(1, $audit);
        $this->assertSame(['from' => '2000000.00', 'to' => '200000.00', 'approved_by' => $this->manager->id], array_intersect_key((array) $audit[0]->payload_json, ['from' => 1, 'to' => 1, 'approved_by' => 1]));

        // Both lines of the approval name the correction, not only the permission
        foreach (['pos.approval_granted', 'pos.approval_used'] as $line) {
            $meta = (array) AuditLog::where('action', $line)->latest('id')->firstOrFail()->payload_json;
            $this->assertSame(['orders.cancel', 'pos.shift_opening_corrected'], [$meta['permission'], $meta['action'] ?? null], $line);
        }
    }

    public function test_an_older_till_or_an_unknown_action_is_approved_as_before(): void
    {
        $this->closeWith(2);
        $this->pos('POST', '/shifts', ['opening_cash' => '2000000'])->assertCreated();
        $shift = PosShift::latest('id')->firstOrFail();
        foreach ([[], ['action' => 'something.newer']] as $extra) {
            $token = (string) $this->pos('POST', '/approvals', ['permission' => 'orders.cancel', 'user_id' => $this->manager->id, 'pin' => '5926'] + $extra)->assertCreated()->json('data.token');
            $this->assertArrayNotHasKey('action', (array) AuditLog::where('action', 'pos.approval_granted')->latest('id')->firstOrFail()->payload_json);
            $this->pos('PUT', "/shifts/{$shift->uuid}/opening", ['opening_cash' => '200000', 'approval_token' => $token])->assertOk();
            // What it was used for is the server's own knowledge
            $this->assertSame('pos.shift_opening_corrected', ((array) AuditLog::where('action', 'pos.approval_used')->latest('id')->firstOrFail()->payload_json)['action'] ?? null);
        }
    }

    public function test_a_manager_corrects_it_themselves_and_a_closed_shift_stays_as_it_was(): void
    {
        $this->closeWith(2);
        $this->pos('POST', '/shifts', ['opening_cash' => '20000'])->assertCreated();
        $shift = PosShift::latest('id')->firstOrFail();
        $this->posAs($this->manager, 'PUT', "/shifts/{$shift->uuid}/opening", ['opening_cash' => '180000', 'opening_reason' => 'other', 'note' => 'Non olindi'])->assertOk()
            ->assertJsonPath('data.opening_check', ['previous_close' => '200000.00', 'difference' => '-20000.00', 'reason' => 'other', 'note' => 'Non olindi']);

        $this->posAs($this->manager, 'POST', "/shifts/{$shift->uuid}/close", ['counted_breakdown' => ['20000' => 9]])->assertOk();
        $this->posAs($this->manager, 'PUT', "/shifts/{$shift->uuid}/opening", ['opening_cash' => '1'])->assertStatus(409)->assertJsonPath('data.reason', 'shift_closed');
        $this->assertSame('180000.00', $shift->refresh()->opening_cash);
    }
}
