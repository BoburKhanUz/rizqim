<?php

namespace Tests\Feature\Partner;

use App\Domain\Delivery\ZoneResolver;
use App\Domain\Partner\Enums\BranchPauseEndReason;
use App\Domain\Partner\Enums\BranchPauseReason;
use App\Domain\Partner\Models\BranchPause;
use App\Domain\Partner\Pause\BranchPauses;
use App\Domain\Partner\Pause\ClosingTime;
use App\Enums\BranchStatus;
use App\Enums\DeviceType;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\StopListEntry;
use App\Models\StoreAvailabilityEvent;
use App\Models\User;
use App\Services\Store\BranchService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Support\PartnerContract;
use Tests\TestCase;

/**
 * Phase 8, H2-S3 (docs/PHASE8_PLAN.md 6.8): a branch paused until a moment. Above all: it never stays closed after its
 * pause is over, whatever was missed meanwhile, and the end of a pause never opens a branch that a person closed.
 * Two at once: BranchPauseConcurrencyTest.
 */
class BranchPauseTest extends TestCase
{
    use PartnerFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // 13:00 in Tashkent
        $this->travelTo('2027-01-15T08:00:00Z');
        $this->setUpLifecycleStore();
        $this->partnerApp(true);
    }

    // --- Start, replace, end

    public function test_a_pause_closes_the_branch_until_a_moment_and_says_who_and_when(): void
    {
        $answer = $this->pause(['minutes' => 30])->assertOk()->json();
        $expected = PartnerContract::response('pause.start');
        $expected['data']['branch_id'] = $this->branch->id;
        $this->assertSame($expected, $answer);

        $pause = $this->openPause();
        $this->assertSame([$this->store->id, $this->owner->id, BranchPauseReason::MINUTES, BranchStatus::ACTIVE], [$pause->store_id, $pause->created_by, $pause->reason, $pause->previous_status]);
        $this->assertSame(['2027-01-15T08:00:00Z', '2027-01-15T08:30:00Z'], [$pause->started_at->toIso8601ZuluString(), $pause->until->toIso8601ZuluString()]);
        $this->assertSame(BranchStatus::TEMPORARILY_CLOSED, $this->branch->refresh()->status);
        $this->assertSame(BranchStatus::ACTIVE, $this->otherBranch->refresh()->status);

        $line = AuditLog::query()->where('action', 'branch.paused')->sole();
        $this->assertSame([$this->owner->id, $this->store->id, $this->branch->id], [$line->user_id, $line->store_id, $line->branch_id]);
        $this->assertSame(['status' => 'temporarily_closed', 'until' => '2027-01-15T08:30:00.000Z', 'reason' => 'minutes'], $line->after);
        $this->assertSame([['paused', 'owner', $this->owner->id]], $this->journal());
    }

    public function test_every_length_the_app_offers_counts_from_now(): void
    {
        foreach ([15, 30, 60, 120] as $minutes) {
            $this->pause(['minutes' => $minutes])->assertOk()->assertJsonPath('data.pause.until', now()->addMinutes($minutes)->format('Y-m-d\TH:i:s.v\Z'));
        }
    }

    public function test_a_second_pause_replaces_the_moment_of_the_first_longer_or_shorter(): void
    {
        $this->pause(['minutes' => 60])->assertOk();
        $first = $this->openPause();
        $this->travel(5)->minutes();
        $this->pause(['minutes' => 15], $this->manager)->assertOk()->assertJsonPath('data.pause.until', '2027-01-15T08:20:00.000Z')->assertJsonPath('data.status', 'temporarily_closed');
        $second = $this->openPause();
        $this->assertSame([$first->id, $this->owner->id, '2027-01-15T08:00:00Z'], [$second->id, $second->created_by, $second->started_at->toIso8601ZuluString()], 'one pause, whose beginning is the first one\'s');
        $this->pause(['minutes' => 120])->assertOk()->assertJsonPath('data.pause.until', '2027-01-15T10:05:00.000Z');

        $this->assertSame(1, BranchPause::query()->count());
        $this->assertCount(1, $this->journal(), 'the branch closed once');
        $changed = AuditLog::query()->where('action', 'branch.paused')->orderBy('id')->get()->map(fn (AuditLog $line) => [$line->before['until'] ?? null, $line->after['until']])->all();
        $this->assertSame([[null, '2027-01-15T09:00:00.000Z'], ['2027-01-15T09:00:00.000Z', '2027-01-15T08:20:00.000Z'], ['2027-01-15T08:20:00.000Z', '2027-01-15T10:05:00.000Z']], $changed);
    }

    public function test_the_pause_is_ended_by_hand(): void
    {
        $this->pause(['minutes' => 30])->assertOk();
        $this->travel(5)->minutes();
        $answer = $this->resume($this->manager)->assertOk()->json();
        PartnerContract::assertMatches('pause.end', $answer);
        $this->assertSame(['active', true, null], [$answer['data']['status'], $answer['data']['is_open_now'], $answer['data']['pause']]);

        $this->assertEnded(BranchPauseEndReason::RESUMED, $this->manager->id, BranchStatus::ACTIVE);
        $line = AuditLog::query()->where('action', 'branch.pause_ended')->sole();
        $this->assertSame([$this->manager->id, $this->branch->id, 'resumed', 'active'], [$line->user_id, $line->branch_id, $line->after['end_reason'], $line->after['status']]);
        $this->assertSame([['paused', 'owner', $this->owner->id], ['resumed', 'owner', $this->manager->id]], $this->journal());

        // Again: nothing changes, nothing is written
        $before = $this->branch->refresh()->getAttributes();
        $this->resume()->assertOk()->assertJsonPath('data.status', 'active')->assertJsonPath('data.pause', null);
        $this->assertSame($before, $this->branch->refresh()->getAttributes());
        $this->assertSame(1, AuditLog::query()->where('action', 'branch.pause_ended')->count());
    }

    public function test_ending_a_pause_never_opens_a_branch_closed_by_hand(): void
    {
        foreach ([BranchStatus::TEMPORARILY_CLOSED, BranchStatus::INACTIVE] as $status) {
            $this->branch->update(['status' => $status]);
            $answer = $this->resume()->assertOk()->json();
            PartnerContract::assertMatches('pause.end.not_paused', $answer);
            $this->assertSame([$status->value, false, null], [$answer['data']['status'], $answer['data']['is_open_now'], $answer['data']['pause']]);
            $this->assertSame($status, $this->branch->refresh()->status);
        }
        $this->assertSame(0, BranchPause::query()->count());
    }

    public function test_a_closed_branch_cannot_be_paused_and_nothing_is_written(): void
    {
        foreach ([['status' => BranchStatus::TEMPORARILY_CLOSED], ['status' => BranchStatus::INACTIVE], ['status' => BranchStatus::ACTIVE, 'is_active' => false]] as $closed) {
            $this->branch->update($closed);
            foreach ([['minutes' => 30], ['until_close' => true]] as $body) {
                $this->assertSame(PartnerContract::response('pause.start.409.branch_not_open'), $this->pause($body)->assertStatus(409)->json());
            }
            $this->assertSame($closed['status'], $this->branch->refresh()->status);
        }
        $this->assertSame([0, 0], [BranchPause::query()->count(), AuditLog::query()->where('action', 'like', 'branch.pause%')->count()]);
    }

    // --- Until the branch closes

    public function test_until_close_is_the_end_of_the_hours_the_branch_is_in(): void
    {
        $this->hours('09:00', '23:00');
        $this->pause(['until_close' => true])->assertOk()->assertJsonPath('data.pause.until', '2027-01-15T18:00:00.000Z');
        $this->assertSame(BranchPauseReason::UNTIL_CLOSE, $this->openPause()->reason);
        // And the length by minutes takes its place
        $this->pause(['minutes' => 15])->assertOk();
        $this->assertSame(BranchPauseReason::MINUTES, $this->openPause()->reason);
        $this->resume()->assertOk();

        // Over midnight: 18:00 to 03:00
        $this->hours('18:00', '03:00');
        foreach (['2027-01-15T15:00:00Z' => '2027-01-15T22:00:00.000Z', '2027-01-15T20:00:00Z' => '2027-01-15T22:00:00.000Z'] as $now => $until) {
            $this->travelTo($now);
            $this->pause(['until_close' => true])->assertOk()->assertJsonPath('data.pause.until', $until);
        }
        // To midnight exactly
        $this->hours('09:00', '00:00');
        $this->travelTo('2027-01-16T08:00:00Z');
        $this->pause(['until_close' => true])->assertOk()->assertJsonPath('data.pause.until', '2027-01-16T19:00:00.000Z');
    }

    public function test_until_close_needs_hours_and_to_be_in_them(): void
    {
        foreach ([[null, null], ['00:00', '00:00'], ['09:00', '09:00']] as [$open, $close]) {
            $this->hours($open, $close);
            $this->assertSame(PartnerContract::response('pause.start.422.no_closing_time'), $this->pause(['until_close' => true])->assertStatus(422)->json());
        }
        foreach ([['14:00', '23:00'], ['08:00', '13:00'], ['20:00', '03:00']] as [$open, $close]) {
            $this->hours($open, $close);
            $this->assertSame(PartnerContract::response('pause.start.422.outside_hours'), $this->pause(['until_close' => true])->assertStatus(422)->json());
        }
        $this->assertSame(0, BranchPause::query()->count());
        // By minutes at any time, past the closing too
        $this->pause(['minutes' => 120])->assertOk();
        // A pause that is on stays as it was when the new one is refused
        $this->pause(['until_close' => true])->assertStatus(422);
        $this->assertSame('2027-01-15T10:00:00Z', $this->openPause()->until->toIso8601ZuluString());
    }

    public function test_the_closing_time_agrees_with_what_checkout_calls_open_at_every_moment(): void
    {
        $zones = app(ZoneResolver::class);
        foreach (['Asia/Tashkent', 'Europe/Berlin'] as $timezone) {
            $this->store->timezone = $timezone;
            foreach ([['09:00', '23:00'], ['18:00', '03:00'], ['09:00', '00:00'], ['00:00', '12:30'], ['23:59', '00:01']] as [$open, $close]) {
                $branch = new Branch(['status' => BranchStatus::ACTIVE, 'open_time' => "{$open}:00", 'close_time' => "{$close}:00"]);
                // A night on which Berlin moves its clock is in there
                for ($at = CarbonImmutable::parse('2027-03-27T00:00:00Z'); $at < CarbonImmutable::parse('2027-03-29T00:00:00Z'); $at = $at->addMinutes(13)) {
                    $end = ClosingTime::of($branch, $this->store, $at);
                    $what = "{$timezone} {$open}-{$close} at {$at}";
                    $this->assertSame($zones->isBranchOpen($branch, $at, $this->store), $end instanceof CarbonImmutable, $what);
                    if ($end instanceof CarbonImmutable) {
                        $this->assertTrue($end > $at && $end <= $at->addHours(25), $what);
                        $this->assertTrue($zones->isBranchOpen($branch, $end->subSecond(), $this->store), "{$what}: open until {$end}");
                        $this->assertFalse($zones->isBranchOpen($branch, $end, $this->store), "{$what}: and not at {$end}");
                    }
                }
            }
        }
    }

    // --- The end by the clock

    public function test_the_branch_opens_by_itself_when_the_time_is_over_and_not_before(): void
    {
        $this->pause(['minutes' => 30])->assertOk();
        $this->travelTo('2027-01-15T08:29:59Z');
        $this->minute();
        $this->assertSame(BranchStatus::TEMPORARILY_CLOSED, $this->branch->refresh()->status);
        $this->travelTo('2027-01-15T08:30:00Z');
        $this->minute();
        $this->assertEnded(BranchPauseEndReason::EXPIRED, null, BranchStatus::ACTIVE);
        $this->assertSame(['resumed', 'system', null], last($this->journal()));
        $line = AuditLog::query()->where('action', 'branch.pause_ended')->sole();
        $this->assertSame([null, $this->store->id, $this->branch->id, 'expired'], [$line->user_id, $line->store_id, $line->branch_id, $line->after['end_reason']]);

        // Once: the next minutes find nothing
        $before = $this->branch->refresh()->getAttributes();
        $this->minute();
        $this->assertSame($before, $this->branch->refresh()->getAttributes());
    }

    public function test_a_command_missed_for_hours_and_a_flag_switched_off_leave_no_branch_closed(): void
    {
        $other = $this->makeStore('Other Burger');
        $theirs = $this->pauseOf($this->makeBranch($other, 'Other Branch'));
        $this->pause(['minutes' => 15])->assertOk();
        $this->partnerApp(false);
        $this->travel(26)->hours(); // past midnight and past a day
        $this->minute();
        $this->assertEnded(BranchPauseEndReason::EXPIRED, null, BranchStatus::ACTIVE);
        $this->assertSame(BranchStatus::ACTIVE, $theirs->branch->refresh()->status, 'every store\'s, whatever its flag');
        $this->assertSame(0, BranchPause::query()->open()->count());
    }

    public function test_one_branch_that_cannot_be_opened_keeps_no_other_closed(): void
    {
        $this->pauseOf($this->branch);
        $this->pauseOf($this->otherBranch);
        $broken = true;
        Branch::updating(function (Branch $branch) use (&$broken) {
            if ($broken && $branch->is($this->branch)) {
                throw new \RuntimeException('the process died here');
            }
        });
        $this->travel(31)->minutes();
        $this->artisan('branches:end-pauses')->assertFailed();
        $this->assertSame([BranchStatus::TEMPORARILY_CLOSED, BranchStatus::ACTIVE], [$this->branch->refresh()->status, $this->otherBranch->refresh()->status]);
        $this->assertSame(1, BranchPause::query()->open()->where('branch_id', $this->branch->id)->count(), 'the pause and the branch end together or not at all');

        $broken = false;
        $this->minute();
        $this->assertEnded(BranchPauseEndReason::EXPIRED, null, BranchStatus::ACTIVE);
    }

    public function test_the_clock_never_opens_a_branch_whose_status_a_person_changed(): void
    {
        // Behind Eloquent's back (a repair by SQL): nobody told the pause
        foreach (['inactive', 'active'] as $status) {
            $this->pause(['minutes' => 15])->assertOk();
            DB::table('branches')->where('id', $this->branch->id)->update(['status' => $status]);
            $this->travel(20)->minutes();
            $this->minute();
            $this->assertEnded(BranchPauseEndReason::STATUS_CHANGED, null, BranchStatus::from($status));
            BranchPause::query()->delete();
            $this->branch->refresh()->update(['status' => BranchStatus::ACTIVE]);
        }
    }

    public function test_a_pause_that_is_over_but_not_yet_closed_is_ended_or_replaced_by_hand(): void
    {
        $this->pause(['minutes' => 15])->assertOk();
        $this->travel(3)->hours();
        $this->resume()->assertOk()->assertJsonPath('data.status', 'active');
        $this->assertEnded(BranchPauseEndReason::RESUMED, $this->owner->id, BranchStatus::ACTIVE);

        $this->pause(['minutes' => 15])->assertOk();
        $this->travel(3)->hours();
        $this->pause(['minutes' => 30])->assertOk()->assertJsonPath('data.pause.until', now()->addMinutes(30)->format('Y-m-d\TH:i:s.v\Z'));
        $this->minute();
        $this->assertSame(BranchStatus::TEMPORARILY_CLOSED, $this->branch->refresh()->status);
    }

    public function test_a_clock_that_stepped_back_does_not_keep_the_branch_closed(): void
    {
        $this->pause(['minutes' => 15])->assertOk();
        $this->travelTo('2027-01-15T07:58:00Z');
        $this->resume()->assertOk()->assertJsonPath('data.status', 'active');
        $this->assertEnded(BranchPauseEndReason::RESUMED, $this->owner->id, BranchStatus::ACTIVE);
    }

    // --- A hand on the branch meanwhile

    public function test_a_status_set_by_hand_ends_the_pause_and_stands(): void
    {
        foreach (['inactive', 'active'] as $status) {
            $this->pause(['minutes' => 15])->assertOk();
            $this->change(['status' => $status], $this->manager)->assertOk()->assertJsonPath('data.status', $status)->assertJsonPath('data.pause', null);
            $this->assertEnded(BranchPauseEndReason::STATUS_CHANGED, $this->manager->id, BranchStatus::from($status));
            $this->travel(1)->hours();
            $this->minute();
            $this->resume()->assertOk();
            $this->assertSame($status, $this->branch->refresh()->status->value, 'neither the clock nor "open now" of a pause that is no more');
            BranchPause::query()->delete();
            $this->branch->update(['status' => BranchStatus::ACTIVE]);
        }
        $this->assertSame(2, AuditLog::query()->where('action', 'branch.pause_ended')->whereJsonContains('after->end_reason', 'status_changed')->count());
    }

    public function test_a_form_that_changes_other_fields_does_not_end_the_pause(): void
    {
        $this->pause(['minutes' => 30])->assertOk();
        $this->change(['name' => 'Chilonzor', 'is_active' => true])->assertOk()->assertJsonPath('data.pause.until', '2027-01-15T08:30:00.000Z');
        $this->change(['is_active' => false])->assertOk()->assertJsonPath('data.pause.until', '2027-01-15T08:30:00.000Z');
        $this->travel(31)->minutes();
        $this->minute();
        $this->assertEnded(BranchPauseEndReason::EXPIRED, null, BranchStatus::ACTIVE);
        $this->assertFalse((bool) $this->branch->is_active, 'switched off by hand: it stays off');
        $this->assertSame(['paused'], array_column($this->journal(), 0), 'and it has not resumed');
    }

    public function test_temporarily_closed_chosen_during_a_pause_ends_it_and_the_branch_stays_closed(): void
    {
        $this->pause(['minutes' => 30])->assertOk();
        // The word the branch already says: whoever sends it has chosen it
        $this->change(['status' => 'temporarily_closed'], $this->manager)->assertOk()->assertJsonPath('data.status', 'temporarily_closed')->assertJsonPath('data.pause', null);
        $this->assertEnded(BranchPauseEndReason::STATUS_CHANGED, $this->manager->id, BranchStatus::TEMPORARILY_CLOSED);
        $line = AuditLog::query()->where('action', 'branch.pause_ended')->sole();
        $this->assertSame(['temporarily_closed', 'status_changed'], [$line->after['status'], $line->after['end_reason']]);
        $this->travel(1)->hours();
        $this->minute();
        $this->resume()->assertOk()->assertJsonPath('data.status', 'temporarily_closed');
        $this->assertSame(BranchStatus::TEMPORARILY_CLOSED, $this->branch->refresh()->status);
        $this->assertSame(['paused'], array_column($this->journal(), 0), 'closed once, all the while');

        // Once more: there is nothing left to end
        $this->change(['status' => 'temporarily_closed'])->assertOk()->assertJsonPath('data.pause', null);
        $this->assertSame(1, AuditLog::query()->where('action', 'branch.pause_ended')->count());
    }

    public function test_a_status_is_compared_with_the_branch_as_it_is_and_not_as_it_was_read(): void
    {
        // Read while the pause ran; the pause ended before the change was written
        $this->pause(['minutes' => 30])->assertOk();
        $read = \App\Models\Branch::query()->findOrFail($this->branch->id);
        $this->resume()->assertOk();
        $this->assertSame(BranchStatus::TEMPORARILY_CLOSED, app(BranchService::class)->update($read, ['status' => 'temporarily_closed'])->status);
        $this->assertSame(BranchStatus::TEMPORARILY_CLOSED, $this->branch->refresh()->status, 'closed by a person: it stands');

        // Read while it was open; a pause began before the change was written
        $this->branch->update(['status' => BranchStatus::ACTIVE]);
        $read = \App\Models\Branch::query()->findOrFail($this->branch->id);
        $this->pause(['minutes' => 30])->assertOk();
        app(BranchService::class)->update($read, ['status' => 'active', 'name' => 'Chilonzor']);
        $this->assertEnded(BranchPauseEndReason::STATUS_CHANGED, $this->owner->id, BranchStatus::ACTIVE);
        $line = AuditLog::query()->where('action', 'branch.updated')->orderByDesc('id')->firstOrFail();
        $this->assertSame(['temporarily_closed', 'active'], [$line->before['status'], $line->after['status']], 'the journal tells what was changed');
        $this->assertSame('Chilonzor', $read->name, 'the branch handed in is the one that is answered');
    }

    public function test_a_branch_deleted_before_the_change_was_written_is_not_found(): void
    {
        $doomed = $this->makeBranch($this->store, 'Doomed');
        $read = \App\Models\Branch::query()->findOrFail($doomed->id);
        $doomed->delete();
        $this->expectException(\Illuminate\Database\Eloquent\ModelNotFoundException::class);
        app(BranchService::class)->update($read, ['name' => 'X']);
    }

    public function test_closed_by_hand_after_the_pause_it_stays_closed(): void
    {
        $this->pause(['minutes' => 15])->assertOk();
        $this->resume()->assertOk();
        $this->change(['status' => 'temporarily_closed'])->assertOk();
        $this->travel(1)->hours();
        $this->minute();
        $this->assertSame(BranchStatus::TEMPORARILY_CLOSED, $this->branch->refresh()->status);
    }

    public function test_the_status_and_the_end_of_the_pause_are_one_transaction(): void
    {
        $this->pause(['minutes' => 15])->assertOk();
        BranchPause::updating(fn () => throw new \RuntimeException('the process died here'));
        try {
            app(BranchService::class)->update($this->branch->refresh(), ['status' => 'inactive']);
            $this->fail('nothing was thrown');
        } catch (\RuntimeException $e) {
            $this->assertSame('the process died here', $e->getMessage());
        } finally {
            BranchPause::flushEventListeners();
        }
        $this->assertSame(BranchStatus::TEMPORARILY_CLOSED, $this->branch->refresh()->status);
        $this->assertNotNull($this->openPause());
    }

    public function test_a_branch_deleted_during_its_pause_takes_it_along(): void
    {
        $doomed = $this->makeBranch($this->store, 'Doomed');
        $this->pause(['minutes' => 15], null, $doomed->id)->assertOk();
        $this->app['auth']->forgetGuards();
        $this->actingAs($this->owner, 'sanctum')->deleteJson("/api/v1/owner/branches/{$doomed->id}")->assertOk();
        $this->travel(1)->hours();
        $this->minute();
        $this->assertSame(0, BranchPause::query()->count());
        $this->assertNull(app(BranchPauses::class)->resume((int) $this->store->id, (int) $doomed->id, $this->owner));
    }

    public function test_without_the_flag_a_status_by_hand_still_ends_a_pause_left_over(): void
    {
        $this->pause(['minutes' => 120])->assertOk();
        $this->partnerApp(false);
        $this->change(['status' => 'inactive'])->assertOk()->assertJsonMissingPath('data.pause');
        $this->assertEnded(BranchPauseEndReason::STATUS_CHANGED, $this->owner->id, BranchStatus::INACTIVE);
        $this->pause(['minutes' => 15])->assertForbidden();
        $this->resume()->assertForbidden();
    }

    // --- Whose branch

    public function test_a_branch_bound_manager_and_another_store_reach_only_their_own(): void
    {
        $other = $this->makeStore('Other Burger');
        $foreign = $this->makeBranch($other, 'Other Branch');
        $stranger = $this->makeStaff(UserRole::OWNER, null, $other);
        $this->partnerApp(true, $other);
        $this->pause(['minutes' => 30])->assertOk();
        $kept = $this->openPause()->getAttributes();

        $gone = PartnerContract::response('pause.start.404.not_found');
        foreach ([[$this->manager, $this->otherBranch->id], [$this->manager, $foreign->id], [$this->owner, $foreign->id], [$stranger, $this->branch->id], [$this->owner, 999999999]] as [$who, $id]) {
            foreach ([['minutes' => 30], ['until_close' => true]] as $body) {
                $this->assertSame($gone, $this->pause($body, $who, $id)->assertNotFound()->json());
            }
            $this->assertSame($gone, $this->resume($who, $id)->assertNotFound()->json());
        }
        $this->assertSame([[$kept], [BranchStatus::ACTIVE, BranchStatus::ACTIVE]], [
            BranchPause::query()->get()->map->getAttributes()->all(), [$this->otherBranch->refresh()->status, $foreign->refresh()->status],
        ]);
    }

    // --- What a pause does not touch

    public function test_the_tills_availability_is_the_same_during_a_pause(): void
    {
        $asked = fn (?Branch $branch) => $this->signedIn($this->owner)
            ->getJson("/api/v1/catalog/availability?store_id={$this->store->id}" . ($branch !== null ? "&branch_id={$branch->id}" : ''))->assertOk()->json('data.branches');
        [$mine, $all] = [$asked($this->branch), $asked(null)];
        $this->assertSame([[$this->branch->id], [$this->branch->id, $this->otherBranch->id]], [array_column($mine, 'branch_id'), array_column($all, 'branch_id')]);
        $this->pause(['minutes' => 30])->assertOk();
        $this->assertSame($mine, $asked($this->branch));
        // What stops during the pause reaches the till: its hall goes on selling
        StopListEntry::create(['store_id' => $this->store->id, 'branch_id' => $this->branch->id, 'subject_type' => 'variant', 'subject_id' => $this->variant->id]);
        $this->assertContains($this->variant->id, $asked($this->branch)[0]['stopped']['variants']);
        // Without a branch, the customer's: the closed one is not there, as ever
        $this->assertSame([$this->otherBranch->id], array_column($asked(null), 'branch_id'));
        $this->branch->refresh()->update(['status' => BranchStatus::INACTIVE]);
        $this->assertSame([], $asked($this->branch), 'a branch out of work has no till to ask');
    }

    public function test_the_last_listener_of_a_paused_branch_is_still_the_last(): void
    {
        $this->phone($this->owner, DeviceType::PARTNER_MOBILE);
        $away = fn () => $this->signedIn($this->owner)->putJson('/api/v1/me/order-alert-away', ['minutes' => 60]);
        $this->otherBranch->update(['status' => BranchStatus::INACTIVE]);
        $away()->assertStatus(409)->assertJsonPath('data.reason', 'last_listener');
        $this->pause(['minutes' => 15])->assertOk();
        $away()->assertStatus(409)->assertJsonPath('data.branches.0.id', $this->branch->id);
        // Closed by hand: nobody has to listen
        $this->change(['status' => 'inactive'])->assertOk();
        $away()->assertOk();
    }

    // ---

    private function signedIn(User $who): static
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs($who, 'sanctum');
    }

    private function pause(array $body, ?User $who = null, ?int $branchId = null): TestResponse
    {
        return $this->signedIn($who ?? $this->owner)->postJson('/api/v1/owner/branches/' . ($branchId ?? $this->branch->id) . '/pause', $body);
    }

    private function resume(?User $who = null, ?int $branchId = null): TestResponse
    {
        return $this->signedIn($who ?? $this->owner)->deleteJson('/api/v1/owner/branches/' . ($branchId ?? $this->branch->id) . '/pause');
    }

    private function change(array $body, ?User $who = null): TestResponse
    {
        return $this->signedIn($who ?? $this->owner)->patchJson("/api/v1/owner/branches/{$this->branch->id}", $body);
    }

    /** The scheduler's minute: nobody signed in. */
    private function minute(): void
    {
        $this->app['auth']->forgetGuards();
        $this->artisan('branches:end-pauses')->assertSuccessful();
    }

    private function hours(?string $open, ?string $close): void
    {
        $this->branch->refresh()->update(['open_time' => $open !== null ? "{$open}:00" : null, 'close_time' => $close !== null ? "{$close}:00" : null]);
    }

    private function openPause(): BranchPause
    {
        return BranchPause::query()->open()->where('branch_id', $this->branch->id)->sole();
    }

    private function assertEnded(BranchPauseEndReason $why, ?int $by, BranchStatus $status): void
    {
        $this->assertSame(0, BranchPause::query()->open()->where('branch_id', $this->branch->id)->count());
        $pause = BranchPause::query()->where('branch_id', $this->branch->id)->orderByDesc('id')->firstOrFail();
        $this->assertSame([$why, $by, $status], [$pause->end_reason, $pause->ended_by, $this->branch->refresh()->status]);
        $this->assertTrue($pause->ended_at >= $pause->started_at);
    }

    /**
     * @return list<array{string, string, int|null}> kind, source, actor
     */
    private function journal(): array
    {
        return StoreAvailabilityEvent::query()->where('branch_id', $this->branch->id)->orderBy('id')->get()
            ->map(fn (StoreAvailabilityEvent $event) => [
                $event->kind instanceof \BackedEnum ? $event->kind->value : $event->kind,
                $event->source instanceof \BackedEnum ? $event->source->value : $event->source,
                $event->actor_id !== null ? (int) $event->actor_id : null,
            ])->all();
    }
}
