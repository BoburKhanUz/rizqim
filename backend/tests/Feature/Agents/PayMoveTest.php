<?php

namespace Tests\Feature\Agents;

use App\Domain\Agents\Models\Agent;
use App\Domain\Agents\Models\AgentPlace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\AdminFixtures;
use Tests\TestCase;

/** An open place goes to another agent: from that second on its orders are theirs, and nothing of what was before. */
class PayMoveTest extends TestCase
{
    use AdminFixtures;
    use AgentFixtures;
    use AgentPayFixtures;
    use AgentPayOrders;
    use RefreshDatabase;

    private Agent $a;

    private Agent $b;

    private AgentPlace $place;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpAgents();
        [$this->a, $this->b] = [$this->makeAgent(name: 'A'), $this->makeAgent(name: 'B')];
        $this->makeContract($this->a);
        $this->makeContract($this->b);
        $this->place = $this->openedPlace($this->a, '2027-01-11 10:00');
        $this->typeTerms(['opening_sum' => null]);
    }

    /** The months of a new place go on, they do not begin again. */
    public function test_the_second_of_the_move_decides_and_the_age_of_the_place_stays(): void
    {
        $this->delivered($this->place, '2027-01-20 11:59:59');
        $this->move($this->place, $this->b, '2027-01-20 12:00');
        $this->delivered($this->place, '2027-01-20 12:00:00');
        $this->move($this->place, $this->a, '2027-02-20 12:00');
        $this->move($this->place, $this->b, '2027-02-20 12:00');
        $this->delivered($this->place, '2027-02-20 12:00:01');
        $this->delivered($this->place, '2027-03-12 12:00');
        $this->runAll();
        $this->assertSame(['A 300 2027-01-20 2027-01', 'B 300 2027-01-20 2027-01', 'B 300 2027-02-20 2027-02', 'B 200 2027-03-12 2027-03'], $this->lines());
    }

    public function test_the_office_moves_an_open_place_when_it_is_named_or_all_are(): void
    {
        $draft = $this->makePlace($this->a, ['name' => 'Yangi joy']);
        $gone = $this->makePlace($this->a, ['name' => 'Eski joy', 'released_at' => now(), 'release_reason' => 'given_up']);
        $this->travelTo($this->at('2027-01-20 12:00'));
        $member = $this->makeMember();
        $move = fn (Agent $from, Agent $to, array $what) => $this->adminJson('POST', "/agents/{$from->id}/move-places", $this->confirmedSession($member), ['to_agent_id' => $to->id, 'reason' => 'Sinov', ...$what]);

        $move($this->a, $this->b, ['place_uuids' => [$this->place->uuid]])->assertOk()->assertJsonPath('data.moved', 1);
        $this->assertSame([$this->b->id, $this->a->id], [$this->place->refresh()->agent_id, $draft->refresh()->agent_id]);
        $this->delivered($this->place, '2027-01-20 13:00');
        $this->assertSame(1, $this->runAll());
        $this->assertSame(['B 300 2027-01-20 2027-01'], $this->lines());

        $move($this->b, $this->a, ['all' => true])->assertOk()->assertJsonPath('data.moved', 1);
        $move($this->a, $this->b, ['all' => true])->assertOk()->assertJsonPath('data.moved', 2);
        $this->assertSame([$this->b->id, $this->b->id, $this->a->id], [$this->place->refresh()->agent_id, $draft->refresh()->agent_id, $gone->refresh()->agent_id]);
    }
}
