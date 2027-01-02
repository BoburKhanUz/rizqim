<?php

namespace Tests\Feature\Agents;

use App\Domain\Agents\Enums\AgentEntryKind;
use App\Domain\Agents\Models\Agent;
use App\Domain\Agents\Pay\Models\AgentContract;
use App\Models\AuditLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\Feature\AdminFixtures;
use Tests\Support\AgentContract as Shapes;
use Tests\TestCase;

/** Boshqaruv markazi → Agentlar → an agent's contracts: the days they are paid for. */
class AgentContractsTest extends TestCase
{
    use AdminFixtures;
    use AgentFixtures;
    use AgentPayFixtures;
    use RefreshDatabase;

    private string $root;

    private Agent $agent;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-03-11T07:00:00Z');
        $this->setUpAgents();
        $this->root = $this->confirmedSession($this->makeMember());
        $this->agent = $this->makeAgent();
    }

    private function add(array $with = []): TestResponse
    {
        return $this->adminJson('POST', "/agents/{$this->agent->id}/contracts", $this->root, ['kind' => 'gpx', 'number' => ' S-7 ', 'starts_on' => '2027-01-11', 'ends_on' => '2027-02-22', ...$with]);
    }

    private function change(int $id, array $with = [], ?Agent $of = null): TestResponse
    {
        return $this->adminJson('PUT', '/agents/' . ($of ?? $this->agent)->id . "/contracts/{$id}", $this->root, ['kind' => 'gpx', 'number' => 'S-7', 'starts_on' => '2027-01-11', 'ends_on' => '2027-02-22', ...$with]);
    }

    /** @return list<string> */
    private function days(): array
    {
        return AgentContract::query()->orderBy('id')->get()->map(fn (AgentContract $one) => "{$one->starts_on}…{$one->ends_on}")->all();
    }

    public function test_contracts_follow_one_another_and_never_share_a_day(): void
    {
        $added = $this->add();
        Shapes::assertAnswers('admin.agent_contract_added', $added);
        $this->assertSame([['gpx', 'S-7', 'ended', false, null]], array_map(fn (array $one) => [$one['kind'], $one['number'], $one['state'], $one['locked'], $one['earned_from']], $added->json('data.contracts')));

        foreach ([['2027-02-22', null], ['2026-12-01', '2027-01-11'], ['2026-12-01', null], ['2027-01-12', '2027-01-13'], ['2027-01-11', '2027-02-22']] as [$from, $to]) {
            Shapes::assertAnswers('admin.agent_contract_added.409.contract_overlap', $this->add(['starts_on' => $from, 'ends_on' => $to]));
        }
        $second = $this->add(['kind' => 'yatt', 'starts_on' => '2027-02-23', 'ends_on' => null])->assertCreated();
        $this->assertSame(['running', 'ended'], array_column($second->json('data.contracts'), 'state'), 'the newest first');
        $this->add(['starts_on' => '2026-12-01', 'ends_on' => '2027-01-10'])->assertCreated();
        // An open one is overlapped by whatever comes later, and another agent's are their own
        $this->add(['starts_on' => '2029-01-01', 'ends_on' => '2029-01-02'])->assertStatus(409);
        $this->agent = $this->makeAgent();
        $this->add()->assertCreated();
        $this->assertSame(['admin.agents.contract_added'], AuditLog::query()->where('action', 'like', '%contract%')->distinct()->pluck('action')->all());
    }

    public function test_a_change_is_held_to_the_same_rules_and_a_cancelled_one_frees_its_days(): void
    {
        $this->add();
        $first = AgentContract::query()->sole();
        $changed = $this->change($first->id, ['number' => 'S-7/a', 'starts_on' => '2027-01-09', 'ends_on' => null]);
        Shapes::assertAnswers('admin.agent_contract_changed', $changed);
        $this->assertSame(['2027-01-09…'], $this->days());
        $this->change($first->id, ['ends_on' => '2027-01-31'])->assertOk();

        $this->add(['starts_on' => '2027-02-01', 'ends_on' => null])->assertCreated();
        $this->change($first->id, ['ends_on' => '2027-02-01'])->assertStatus(409)->assertJsonPath('data.reason', 'contract_overlap');

        $cancelled = $this->change($first->id, ['cancel' => true]);
        Shapes::assertAnswers('admin.agent_contract_changed.cancelled', $cancelled);
        $this->assertSame('cancelled', collect($cancelled->json('data.contracts'))->firstWhere('id', $first->id)['state']);
        $this->assertSame(['2027-01-11…2027-01-10', '2027-02-01…'], $this->days());
        $this->add(['starts_on' => '2027-01-05', 'ends_on' => '2027-01-31'])->assertCreated();
        // Put back: its days are somebody's now
        $this->change($first->id, ['ends_on' => '2027-01-31'])->assertStatus(409);
        // Cancelled before the day it begins on: no clash with those around it
        $this->change($first->id, ['starts_on' => '2027-02-11', 'cancel' => true])->assertOk();

        $this->change($first->id, [], $this->makeAgent())->assertNotFound();
        $this->change(999_999)->assertNotFound();
        $this->adminJson('POST', '/agents/999999/contracts', $this->root, ['kind' => 'gpx', 'number' => 'S', 'starts_on' => '2027-01-11'])->assertNotFound();
    }

    public function test_what_was_earned_stays_inside_the_days_and_what_was_paid_keeps_its_kind(): void
    {
        $this->add(['ends_on' => null]);
        $contract = AgentContract::query()->sole();
        $entry = $this->makeEntry($contract, AgentEntryKind::SHARE, '77', '2027-01-20', $this->makePlace($this->agent));
        $this->makeEntry($contract, AgentEntryKind::SHARE, '78', '2027-02-02', $entry->place);

        foreach ([['starts_on' => '2027-01-21'], ['ends_on' => '2027-02-01'], ['cancel' => true]] as $with) {
            $refused = $this->change($contract->id, ['ends_on' => null, ...$with]);
            Shapes::assertAnswers('admin.agent_contract_changed.409.contract_earned', $refused);
        }
        $this->assertSame(['2027-01-11…'], $this->days());
        $tight = $this->change($contract->id, ['kind' => 'yatt', 'number' => 'S-8', 'starts_on' => '2027-01-20', 'ends_on' => '2027-02-02'])->assertOk();
        $this->assertSame([false, '2027-01-20'], [$tight->json('data.contracts.0.locked'), $tight->json('data.contracts.0.earned_from')]);

        $list = $this->makeList($this->office, '2027-01-16', '2027-01-31');
        $this->makePayout($list, $contract->refresh(), '77.00', $entry);
        foreach ([['kind' => 'gpx', 'number' => 'S-8'], ['kind' => 'yatt', 'number' => 'S-9']] as $with) {
            $this->change($contract->id, ['starts_on' => '2027-01-20', ...$with])->assertStatus(409)->assertJsonPath('data.reason', 'contract_earned');
        }
        $later = $this->change($contract->id, ['kind' => 'yatt', 'number' => 'S-8', 'starts_on' => '2027-01-02', 'ends_on' => null])->assertOk();
        $this->assertTrue($later->json('data.contracts.0.locked'));
        // The list came to nothing: nothing was paid by it
        $entry->update(['payout_id' => null]);
        $list->update(['state' => 'rejected', 'decided_by' => $this->makeMember()->id, 'decided_at' => now(), 'reject_reason' => 'Sinov']);
        $this->change($contract->id, ['starts_on' => '2027-01-02', 'ends_on' => null])->assertOk();
    }

    /** What is taken back may be dated after the contract's end, when no other covers that day: it holds nothing. */
    public function test_an_opposite_line_after_the_end_does_not_hold_the_end(): void
    {
        $this->add();
        $contract = AgentContract::query()->sole();
        $this->makeEntry($contract, AgentEntryKind::SHARE, '77', '2027-02-02', $place = $this->makePlace($this->agent));
        $this->makeEntry($contract, AgentEntryKind::SHARE, '-77', '2027-03-11', $place);
        $this->change($contract->id, ['ends_on' => '2027-02-10'])->assertOk();
        $this->assertSame(['2027-01-11…2027-02-10'], $this->days());
    }

    public function test_blocking_closes_the_contract_on_that_day_and_unblocking_opens_nothing(): void
    {
        $this->add(['ends_on' => '2027-02-10']);
        $this->add(['starts_on' => '2027-03-01', 'ends_on' => '2027-04-30']);
        $this->add(['starts_on' => '2027-05-01', 'ends_on' => null]);
        $this->travelTo('2027-03-11T19:30:00Z');
        $this->root = $this->confirmedSession($this->makeMember());
        $this->adminJson('POST', "/agents/{$this->agent->id}/block", $this->root, ['reason' => 'Sinov uchun'])->assertOk();
        $closed = ['2027-01-11…2027-02-10', '2027-03-01…2027-03-12', '2027-05-01…2027-04-30'];
        $this->assertSame($closed, $this->days(), 'the day of Tashkent');

        // While they are blocked nobody types days after it
        foreach ([['2027-04-01', null], ['2027-03-13', '2027-03-14']] as [$from, $to]) {
            $this->add(['starts_on' => $from, 'ends_on' => $to])->assertStatus(409)->assertJsonPath('data.reason', 'blocked');
        }
        $this->add(['starts_on' => '2027-02-11', 'ends_on' => '2027-02-12'])->assertCreated();

        $this->adminJson('POST', "/agents/{$this->agent->id}/unblock", $this->root, ['reason' => 'Sinov uchun'])->assertOk();
        $this->assertSame($closed, array_slice($this->days(), 0, 3));
        $this->add(['starts_on' => '2027-03-13', 'ends_on' => null])->assertCreated();
    }
}
