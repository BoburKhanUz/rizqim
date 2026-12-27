<?php

namespace Tests\Feature\Courier;

use App\Domain\Courier\Enums\CourierShiftEndReason;
use App\Domain\Courier\Models\CourierShift;
use App\Domain\Courier\Shifts\CourierShifts;
use App\Domain\Courier\Shifts\ShiftKey;
use App\Services\Admin\Customers\UserBlocking;
use Illuminate\Database\Events\TransactionCommitted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/**
 * Phase 7, K1-S1 review (docs/PHASE7_PLAN.md 5.1 "Ruxsat kaliti"): the permission key is there while the shift is open on
 * the phone, and only then, whatever runs at the same moment.
 */
class CourierShiftKeyTest extends TestCase
{
    use RefreshDatabase;
    use CourierAppFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCourierApp();
    }

    private function key(CourierShift $shift): ?array
    {
        return app(ShiftKey::class)->get((int) $shift->id);
    }

    /** Runs $work once, right after the first query of the test's request that $matches. */
    private function rightAfter(\Closure $matches, \Closure $work): void
    {
        $done = false;
        DB::listen(function ($query) use (&$done, $matches, $work) {
            if (!$done && $matches($query->sql)) {
                $done = true;
                $work();
            }
        });
    }

    public function test_me_that_read_the_shift_before_its_end_does_not_give_the_key_back(): void
    {
        $phone = $this->phone($this->courier);
        $this->startShift($phone)->assertOk();
        $shift = $this->shiftOf($this->courier);
        $this->rightAfter(fn (string $sql) => str_starts_with($sql, 'select * from "courier_shifts"') && !str_contains($sql, 'for update'),
            fn () => app(CourierShifts::class)->end($shift, CourierShiftEndReason::FORCED));

        $this->api($phone, 'GET', 'me')->assertOk();
        $this->assertFalse($shift->refresh()->isOpen());
        $this->assertNull($this->key($shift));
    }

    public function test_a_start_that_an_end_overtakes_does_not_give_the_key_back(): void
    {
        $phone = $this->phone($this->courier);
        $level = DB::transactionLevel();
        [$ended, $looking] = [false, false];
        Event::listen(TransactionCommitted::class, function () use (&$ended, &$looking, $level) {
            // (With TENANT_RLS_READS every read is a transaction: the listener's own too)
            if ($ended || $looking || DB::transactionLevel() !== $level) {
                return;
            }
            $looking = true;
            if (($shift = $this->shiftOf($this->courier)) !== null) {
                $ended = true;
                app(CourierShifts::class)->end($shift, CourierShiftEndReason::FORCED);
            }
            $looking = false;
        });

        $this->startShift($phone)->assertOk();
        $this->assertTrue($ended);
        $this->assertNull($this->key($this->shiftOf($this->courier)));
    }

    /** The key is dropped at the start of a sign-out; a request of the phone in flight may write it once more. */
    public function test_a_shift_that_waits_for_a_reassignment_has_no_key(): void
    {
        $phone = $this->phone($this->courier);
        $this->startShift($phone)->assertOk();
        $this->bring($phone, $this->assigned(), 'picked_up');
        $shift = $this->shiftOf($this->courier);
        $this->rightAfter(fn (string $sql) => str_contains($sql, 'from "courier_shifts"') && str_ends_with($sql, 'for update'), fn () => app(ShiftKey::class)->put($shift));

        app(UserBlocking::class)->block($this->courier->refresh(), $this->owner, 'Sinov');
        $this->assertTrue($shift->refresh()->needs_reassign);
        $this->assertNull($this->key($shift));
        app(CourierShifts::class)->keepKey($shift, $phone['device']->id);
        $this->assertNull($this->key($shift));
    }

    public function test_a_lost_key_comes_back_also_when_nothing_changed(): void
    {
        $phone = $this->phone($this->courier);
        $spare = $this->phone($this->courier);
        $this->startShift($phone)->assertOk();
        $shift = $this->shiftOf($this->courier);
        $tags = array_map(fn (array $each) => (string) $this->api($each, 'GET', 'me')->assertOk()->headers->get('ETag'), [$phone, $spare]);
        app(ShiftKey::class)->forget((int) $shift->id);

        // Not by a phone the shift is not open on
        $this->api($spare, 'GET', 'me', [], ['If-None-Match' => $tags[1]])->assertStatus(304);
        $this->assertNull($this->key($shift));
        $this->api($phone, 'GET', 'me', [], ['If-None-Match' => $tags[0]])->assertStatus(304);
        $this->assertSame($phone['device']->id, $this->key($shift)['device_id'] ?? null);

        // A whole answer does it too
        app(ShiftKey::class)->forget((int) $shift->id);
        $this->api($phone, 'GET', 'me')->assertOk();
        $this->assertSame($phone['device']->id, $this->key($shift)['device_id'] ?? null);
    }

    /** The store's switch goes off between the route's check and the shift: signOutStore() has not seen the shift. */
    public function test_a_start_that_the_switch_overtakes_opens_nothing(): void
    {
        $phone = $this->phone($this->courier);
        CourierShift::created(fn () => $this->courierApp(false));
        try {
            $refused = $this->startShift($phone)->assertStatus(403);
        } finally {
            CourierShift::flushEventListeners();
        }
        $this->assertSame(\Tests\Support\CourierContract::response('error.403.courier_app_off'), $refused->json());
        $shift = $this->shiftOf($this->courier);
        $this->assertFalse($shift->isOpen());
        $this->assertNull($this->key($shift));
    }

    /**
     * A courier blocked with a queue in the phone: refused while blocked, and, let in again, the queue is theirs: on the
     * same phone or on another one, with what is still theirs applied and the rest told to the staff.
     */
    public function test_the_queue_of_a_blocked_courier_after_signing_in_again(): void
    {
        $phone = $this->phone($this->courier);
        $this->startShift($phone)->assertOk();
        $kept = $this->bring($phone, $this->assigned(), 'picked_up');
        $moved = $this->bring($phone, $this->assigned(), 'picked_up');
        $waiting = $this->bring($phone, $this->assigned(), 'accepted');
        $queue = [
            $this->op('delivered', $kept, [], null, true),
            $this->op('delivered', $moved, [], null, true),
            $this->op('picked_up', $waiting, [], null, true),
        ];

        app(UserBlocking::class)->block($this->courier->refresh(), $this->owner, 'Sinov');
        $this->sync($phone, $queue)->assertStatus(401);
        $colleague = $this->makeStaff(\App\Enums\UserRole::COURIER, $this->branch);
        $this->statuses()->transition($moved->order->refresh(), \App\Enums\OrderStatus::ON_THE_WAY, $this->manager, ['courier_id' => $colleague->id, 'reassign_on_the_way' => true]);
        app(UserBlocking::class)->unblock($this->courier->refresh());

        // The shift still waits on the phone that was signed out
        $again = $this->phone($this->courier->refresh());
        $refused = $this->sync($again, $queue)->assertStatus(403);
        $this->assertSame(['device_mismatch', true], [$refused->json('data.reason'), $refused->json('data.takeover')]);
        $this->startShift($again, ['takeover' => true])->assertOk();
        $this->assertFalse($this->shiftOf($this->courier)->needs_reassign);

        $results = $this->sync($again, $queue)->assertOk()->json('data.results');
        $this->assertSame([['applied', null], ['rejected', 'not_assigned'], ['rejected', 'not_assigned']], array_map(fn (array $result) => [$result['status'], $result['reason']], $results));
        $this->assertSame(['delivered', 'picked_up', 'released'], [$kept->refresh()->state->value, $moved->refresh()->state->value, $waiting->refresh()->state->value]);
        $this->assertSame([[], ['not_assigned:delivered'], ['not_assigned:picked_up']], [$this->issues($kept), $this->issues($moved), $this->issues($waiting)]);
        $this->assertSame('ended', $this->api($again, 'POST', 'shift/end')->assertOk()->json('data.shift.state'));
    }
}
