<?php

namespace Tests\Feature\Agents;

use App\Domain\Agents\AgentRefusal;
use App\Domain\Agents\Enums\AgentEntryKind;
use App\Domain\Agents\Models\Agent;
use App\Domain\Agents\Models\AgentPlace;
use App\Domain\Agents\Pay\AgentContracts;
use App\Domain\Agents\Pay\AgentPayRun;
use App\Domain\Agents\Pay\Models\AgentContract;
use App\Domain\Agents\Pay\Models\AgentEntry;
use App\Domain\Agents\Pay\Models\AgentPayTerm;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The least a month brings: 90000 for two places opened, in the first three months (AgentPayOrders::typeTerms). */
class FloorTest extends TestCase
{
    use AgentFixtures;
    use AgentPayFixtures;
    use AgentPayOrders;
    use RefreshDatabase;

    private Agent $agent;

    private AgentContract $contract;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpAgents();
        $this->agent = $this->makeAgent(name: 'A');
        $this->contract = $this->makeContract($this->agent);
        $this->typeTerms();
    }

    /** @return list<string> the floors after a run at this moment */
    private function floors(string $at): array
    {
        $this->travelTo($this->at($at));
        $this->runAll();

        return $this->lines(AgentEntryKind::FLOOR);
    }

    /** @return list<AgentPlace> */
    private function open(string ...$at): array
    {
        return array_map(fn (string $moment) => $this->openedPlace($this->agent, $moment), $at);
    }

    public function test_the_month_is_filled_up_once_it_is_over(): void
    {
        [$first] = $this->open('2027-01-05 10:00', '2027-01-31 23:59:59');
        $this->delivered($first, '2027-01-20 12:00', '1000');
        $this->assertSame([], $this->floors('2027-01-31 23:59:59'));
        $this->assertSame(0, app(AgentPayRun::class)->recent(), 'the long run only');
        $this->assertSame(['A 89700 2027-01-31 2027-01'], $this->floors('2027-02-01 00:00:00'));
        $this->assertSame(['A 89700 2027-01-31 2027-01'], $this->floors('2027-02-02 12:00'));
        $entry = AgentEntry::query()->where('kind', 'floor')->sole();
        $this->assertSame(["floor:{$this->agent->id}:2027-01:1", $this->contract->id, null, ['opened' => 2, 'without_orders' => 1]], [$entry->op_id, $entry->contract_id, $entry->place_id, $entry->facts]);

        // Something more of that month is found: it is worked out anew
        $late = $this->placed($first, '2027-01-25 12:00', '2000');
        $this->deliver($late, booked: false);
        $this->travelTo($this->at('2027-02-03 12:00'));
        app(\App\Services\Finance\LedgerService::class)->processOrderDelivered($late->refresh());
        $this->assertSame(['A 89700 2027-01-31 2027-01', 'A -600 2027-01-31 2027-01'], $this->floors('2027-02-03 12:00'));

        // In a list it is settled
        $this->makePayout($this->makeList($this->office, '2027-01-16', '2027-01-31'), $this->contract, '89100.00', ...AgentEntry::query()->where('kind', 'floor')->get());
        $this->makeEntry($this->contract, AgentEntryKind::CORRECTION, '5000', '2027-02-04', with: ['counts_to' => '2027-01-01']);
        $this->assertCount(2, $this->floors('2027-02-05 12:00'));
    }

    /** The corrections of a month are one sum: what was added and taken back again is nothing, and more taken than added is not filled up. */
    public function test_openings_count_and_of_the_corrections_what_is_left_of_them(): void
    {
        $places = $this->open('2027-01-05 10:00', '2027-01-06 10:00');
        foreach (['12', '13', '14'] as $day) {
            $this->delivered($places[0], "2027-01-{$day} 12:00", '0');
        }
        $correct = fn (string $amount, string $on = '2027-01-20') => $this->makeEntry($this->contract, AgentEntryKind::CORRECTION, $amount, $on, with: ['counts_to' => '2027-01-01']);
        $correct('-5000');
        $correct('1000');
        $this->assertSame(['A 82223 2027-01-31 2027-01'], $this->floors('2027-02-01 12:00'), '90000 - 7777');
        $correct('6000', '2027-02-01');
        $this->assertSame('A -2000 2027-01-31 2027-01', $this->floors('2027-02-01 12:10')[1] ?? null);
        $correct('-6000', '2027-02-01');
        $this->assertSame('A 2000 2027-01-31 2027-01', $this->floors('2027-02-01 12:20')[2] ?? null, 'taken back');
    }

    /** What comes back within the month lowers it and is filled up; after the month it is the agent's loss. */
    public function test_a_late_refund_is_not_filled_up(): void
    {
        [$place] = $this->open('2027-01-05 10:00', '2027-01-06 10:00');
        $early = $this->delivered($place, '2027-01-12 12:00', '10000');
        $late = $this->delivered($place, '2027-01-13 12:00', '20000');
        $this->runAll();
        $this->refundWhole($early);
        $this->assertSame(['A 84000 2027-01-31 2027-01'], $this->floors('2027-02-01 00:10'), 'found a moment after the month');
        $this->travelTo($this->at('2027-02-03 12:00'));
        $this->refundWhole($late);
        $this->assertSame(['A 84000 2027-01-31 2027-01'], $this->floors('2027-02-03 12:00'));
    }

    public function test_only_who_opened_enough_in_the_first_months(): void
    {
        $this->open('2027-01-05 10:00');
        $this->open('2027-02-05 10:00', '2027-02-06 10:00');
        $this->openedPlace($this->agent, '2027-01-06 10:00', ['consent_at' => null], byHand: true);
        // Another's, held since
        $b = $this->makeAgent(name: 'B');
        $this->move($this->openedPlace($b, '2027-01-07 10:00'), $this->agent, '2027-01-08 10:00');
        $this->open('2027-03-01 00:00', '2027-03-02 10:00', '2027-04-01 00:00', '2027-04-02 10:00');
        $this->assertSame(['A 90000 2027-02-28 2027-02', 'A 90000 2027-03-31 2027-03'], $this->floors('2027-05-03 12:00'), 'January lacks a place, April is the fourth month');
    }

    public function test_a_part_of_a_month_has_a_part_of_it(): void
    {
        // 21 of 31 days: 60967.74, and 1.35 places is two
        $this->contract->update(['starts_on' => '2027-01-11']);
        $this->open('2027-01-10 23:59:59', '2027-01-11 00:00');
        $this->assertSame([], $this->floors('2027-02-01 12:00'), 'one of them before the contract');
        $this->open('2027-01-12 10:00');
        $this->assertSame(['A 60968 2027-01-31 2027-01'], $this->floors('2027-02-01 12:00'));

        // 14 of 28 days: one place is enough; paid under the contract that covered them, though another came since
        $b = $this->makeAgent(name: 'B');
        $half = $this->makeContract($b, ['starts_on' => '2027-02-01', 'ends_on' => '2027-02-14']);
        $this->makeContract($b, ['starts_on' => '2027-03-01']);
        $this->openedPlace($b, '2027-02-14 10:00');
        $this->assertSame('B 45000 2027-02-28 2027-02', $this->floors('2027-03-01 12:00')[1] ?? null);
        $this->assertSame($half->id, AgentEntry::query()->latest('id')->value('contract_id'));
    }

    private function change(string $from, ?string $to, bool $cancel = false, ?AgentContract $contract = null): void
    {
        $contract ??= $this->contract;
        AgentContracts::change($contract->agent_id, $contract->id, ['kind' => $contract->kind->value, 'number' => $contract->number, 'starts_on' => $from, 'ends_on' => $to, 'cancel' => $cancel], $this->office);
    }

    /** The days were typed wrong: what was written for a month the contract has left is undone with the change, under the same contract. */
    public function test_a_contract_moved_out_of_the_month_takes_its_floor_with_it(): void
    {
        $this->contract->update(['starts_on' => '2027-01-05', 'ends_on' => '2027-01-20']);
        $this->open('2027-01-06 10:00', '2027-01-07 10:00');
        $this->assertSame(['A 46452 2027-01-31 2027-01'], $this->floors('2027-02-01 12:00'));
        $this->change('2027-02-05', '2027-02-20');
        $this->assertSame(['A 46452 2027-01-31 2027-01', 'A -46452 2027-01-31 2027-01'], $this->lines(AgentEntryKind::FLOOR));
        $this->assertSame([$this->contract->id], AgentEntry::query()->distinct()->pluck('contract_id')->all());
        $this->assertSame(0, $this->runAll());
    }

    /** Another of theirs is before it: the month was still looked at, and had no contract to be written under. */
    public function test_a_cancelled_contract_takes_its_floor_with_it_and_stops_nobody(): void
    {
        $this->makeContract($this->agent, ['starts_on' => '2026-12-01', 'ends_on' => '2026-12-31']);
        $this->open('2027-01-05 10:00', '2027-01-06 10:00');
        $b = $this->makeAgent(name: 'B');
        $this->makeContract($b);
        $this->openedPlace($b, '2027-01-05 10:00');
        $this->openedPlace($b, '2027-01-06 10:00');
        $this->assertSame(['A 90000 2027-01-31 2027-01', 'B 90000 2027-01-31 2027-01'], $this->floors('2027-02-01 12:00'));
        $this->change('2027-01-01', null, cancel: true);
        $this->assertSame(0, $this->runAll());
        $this->assertSame('A -90000 2027-01-31 2027-01', $this->lines(AgentEntryKind::FLOOR)[2] ?? null);
        // Under another contract of the same days it is written anew
        $other = $this->makeContract($this->agent, ['number' => 'S-2']);
        $this->assertSame('A 90000 2027-01-31 2027-01', $this->floors('2027-02-01 13:00')[3] ?? null);
        $this->assertSame($other->id, AgentEntry::query()->latest('id')->value('contract_id'));
    }

    /** Blocked or not. */
    public function test_a_shorter_contract_makes_a_free_floor_smaller_at_once(): void
    {
        $this->open('2027-01-05 10:00', '2027-01-06 10:00');
        $this->assertCount(1, $this->floors('2027-02-01 12:00'));
        $this->agent->update(['blocked_at' => now(), 'blocked_by' => $this->office->id, 'block_reason' => 'Sinov']);
        $this->change('2027-01-01', '2027-01-20');
        // 20 of 31 days: 58064.52
        $this->assertSame(['A 90000 2027-01-31 2027-01', 'A -31935 2027-01-31 2027-01'], $this->lines(AgentEntryKind::FLOOR));
    }

    public function test_a_contract_keeps_the_days_a_listed_floor_was_given_for(): void
    {
        $this->contract->update(['starts_on' => '2027-01-05', 'ends_on' => '2027-01-20']);
        $this->open('2027-01-06 10:00', '2027-01-07 10:00');
        $this->floors('2027-02-01 12:00');
        $list = $this->makeList($this->office, '2027-01-16', '2027-01-31');
        $this->makePayout($list, $this->contract, '46452.00', AgentEntry::query()->sole());
        foreach ([['2027-02-05', '2027-02-20'], ['2027-01-05', '2027-01-20', true], ['2027-01-06', '2027-01-20'], ['2027-01-05', '2027-01-19']] as $days) {
            try {
                $this->change(...$days);
                $this->fail(implode(' ', $days));
            } catch (AgentRefusal $refusal) {
                $this->assertSame('contract_earned', $refusal->reason->value);
            }
        }
        $this->change('2027-01-04', '2027-02-28');
        $this->assertCount(1, $this->lines(AgentEntryKind::FLOOR), 'settled');
    }

    /** The month was theirs to the end, whether the night run came before the block or after it. */
    public function test_blocked_after_the_month_they_get_its_floor_and_blocked_within_it_none(): void
    {
        $this->open('2027-01-05 10:00', '2027-01-06 10:00');
        $b = $this->makeAgent(name: 'B');
        $this->makeContract($b);
        $this->openedPlace($b, '2027-01-05 10:00');
        $this->openedPlace($b, '2027-01-06 10:00');
        $this->open('2027-02-01 00:01', '2027-02-01 00:02');
        foreach ([[$b, '2027-01-31 23:59'], [$this->agent, '2027-02-01 00:30']] as [$agent, $at]) {
            $this->travelTo($this->at($at));
            $agent->update(['blocked_at' => now(), 'blocked_by' => $this->office->id, 'block_reason' => 'Sinov']);
            AgentContracts::close($agent);
        }
        $this->assertSame(['A 90000 2027-01-31 2027-01'], $this->floors('2027-02-01 02:41'));
        $this->assertSame(['A 90000 2027-01-31 2027-01'], $this->floors('2027-03-01 12:00'));
    }

    /** Each month by its own terms; a run that was away for months makes each of them. */
    public function test_every_month_that_is_over_is_made_by_its_own_terms(): void
    {
        $this->open('2027-01-05 10:00', '2027-01-06 10:00', '2027-02-05 10:00', '2027-02-06 10:00', '2027-03-05 10:00', '2027-03-06 10:00');
        AgentPayTerm::query()->create(['key' => 'floor_sum', 'value' => '55555', 'from_month' => '2027-02-01']);
        AgentPayTerm::query()->create(['key' => 'floor_places', 'value' => null, 'from_month' => '2027-03-01']);
        $this->assertSame(['A 90000 2027-01-31 2027-01', 'A 55555 2027-02-28 2027-02'], $this->floors('2027-06-01 12:00'));
    }
}
