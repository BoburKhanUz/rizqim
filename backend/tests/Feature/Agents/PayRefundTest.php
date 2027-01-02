<?php

namespace Tests\Feature\Agents;

use App\Domain\Agents\Models\Agent;
use App\Domain\Agents\Models\AgentPlace;
use App\Domain\Agents\Pay\AgentPayRun;
use App\Domain\Agents\Pay\Models\AgentContract;
use App\Domain\Agents\Pay\Models\AgentEntry;
use App\Domain\Agents\Pay\Models\AgentPayTerm;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** What is given back to a customer is taken back from whoever earned it, by a new line: what was written stays. */
class PayRefundTest extends TestCase
{
    use AgentFixtures;
    use AgentPayFixtures;
    use AgentPayOrders;
    use RefreshDatabase;

    private Agent $agent;

    private AgentPlace $place;

    private AgentContract $contract;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpAgents();
        $this->agent = $this->makeAgent(name: 'A');
        $this->contract = $this->makeContract($this->agent);
        $this->place = $this->openedPlace($this->agent, '2027-01-11 10:00');
        $this->typeTerms(['opening_sum' => null]);
    }

    public function test_given_back_before_the_first_run_it_was_never_earned(): void
    {
        $order = $this->delivered($this->place, '2027-01-12 12:00', '1111');
        $this->refundPart($order, '40000', '40000');
        $whole = $this->delivered($this->place, '2027-01-12 13:00');
        $this->refundWhole($whole);
        $this->assertSame(1, $this->runAll());
        $this->assertSame(['A 200 2027-01-12 2027-01'], $this->lines(), '30 % of 666.60');
    }

    public function test_parts_and_then_the_rest_are_taken_back_one_by_one(): void
    {
        $order = $this->delivered($this->place, '2027-01-12 12:00', '1111');
        $this->runAll();
        $this->travelTo($this->at('2027-01-14 12:00'));
        $this->refundPart($order, '40000', '40000');
        $this->assertSame([1, 0], [app(AgentPayRun::class)->recent(), $this->runAll()]);
        $this->travelTo($this->at('2027-02-03 12:00'));
        $this->refundPart($order, '25000', '65000');
        $this->runAll();
        $this->travelTo($this->at('2027-05-05 12:00'));
        $this->refundWhole($order);
        $this->assertSame([1, 0], [$this->runAll(), $this->runAll()]);

        // Dated by the day of the refund, in the month of the order for the floor
        $this->assertSame(['A 333 2027-01-12 2027-01', 'A -133 2027-01-14 2027-01', 'A -83 2027-02-03 2027-01', 'A -117 2027-05-05 2027-01'], $this->lines());
        $this->assertSame(["share:{$order->id}:1", "share:{$order->id}:2", "share:{$order->id}:3", "share:{$order->id}:4"], AgentEntry::query()->orderBy('id')->pluck('op_id')->all());
        $this->assertSame(['30.00'], AgentEntry::query()->distinct()->pluck('percent')->all());
    }

    /** In a list or not, paid or not, in a contract or after it: it is taken back from who got it, by the per cent they got it with. */
    public function test_taken_back_after_the_list_after_the_move_and_after_the_contract(): void
    {
        $order = $this->delivered($this->place, '2027-01-12 12:00');
        $this->runAll();
        $entry = AgentEntry::query()->sole();
        $payout = $this->makePayout($this->makeList($this->office), $this->contract, '300.00', $entry);

        $other = $this->makeAgent(name: 'B');
        $this->makeContract($other);
        $this->move($this->place, $other, '2027-02-01 10:00');
        $this->contract->update(['ends_on' => '2027-02-05']);
        AgentPayTerm::query()->create(['key' => 'share_first', 'value' => '77', 'from_month' => '2000-01-01']);
        $this->travelTo($this->at('2027-03-07 12:00'));
        $this->refundPart($order, '40000', '40000');
        $this->runAll();

        $this->assertSame(['A 300 2027-01-12 2027-01', 'A -120 2027-03-07 2027-01'], $this->lines());
        $back = AgentEntry::query()->latest('id')->firstOrFail();
        $this->assertSame([$this->contract->id, null, $payout->id], [$back->contract_id, $back->payout_id, $entry->refresh()->payout_id], 'the last contract, free for the next list');

        // Another contract covers that day: its list takes it
        $next = $this->makeContract($this->agent, ['kind' => 'gpx', 'starts_on' => '2027-03-08']);
        $this->travelTo($this->at('2027-03-09 12:00'));
        $this->refundWhole($order);
        $this->runAll();
        $this->assertSame($next->id, AgentEntry::query()->latest('id')->value('contract_id'));
        $this->assertSame(0, (int) AgentEntry::query()->sum('amount'));
    }
}
