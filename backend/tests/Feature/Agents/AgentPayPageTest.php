<?php

namespace Tests\Feature\Agents;

use App\Domain\Agents\Enums\AgentEntryKind;
use App\Domain\Agents\Models\Agent;
use App\Domain\Agents\Models\AgentPlace;
use App\Domain\Agents\Pay\Models\AgentContract as Contract;
use App\Domain\Agents\Pay\Models\AgentDispute;
use App\Domain\Agents\Pay\Models\AgentPayTerm;
use App\Enums\PlatformRole;
use App\Models\Order;
use App\Models\User;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\Feature\AdminFixtures;
use Tests\Support\AgentContract;
use Tests\TestCase;

/** "Haqim": what an agent is told of their pay, and the same for the office; with the real run, from orders to a payment. */
class AgentPayPageTest extends TestCase
{
    use AdminFixtures;
    use AgentFixtures;
    use AgentPayFixtures;
    use AgentPayOffice;
    use AgentPayOrders;
    use RefreshDatabase;

    private Agent $agent;

    private Contract $contract;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpAgents();
        config(['services.agent_telegram.bot_token' => 'agentlar-boti']);
        Http::fake(['*' => Http::response(['ok' => true, 'result' => true])]);
        $this->agent = $this->makeAgent(name: 'A');
        $this->contract = $this->makeContract($this->agent, ['kind' => 'gpx']);
        $this->typeTerms();
        $this->typed(['agents_payday_mid' => '27', 'agents_payday_end' => '26', 'agents_tax_percent' => '7.77', 'agents_social_percent' => '8.88']);
    }

    private function page(string $fixture = 'agents.pay', string $query = '', ?Agent $agent = null): TestResponse
    {
        $answer = $this->agentJson($agent ?? $this->agent, 'GET', "pay{$query}");
        AgentContract::assertAnswers($fixture, $answer);
        $pay = $answer->json('data');
        $sums = [$pay['opening']['sum'], $pay['share']['sum'], $pay['floor']['filled'] ?? '0', ...array_column($pay['corrections'], 'amount')];
        $this->assertSame($pay['total'], \App\Support\Money::sum(...$sums)->toString(), 'the total is its parts');
        $this->assertSame($pay['share']['sum'], \App\Support\Money::sum('0', ...array_column($pay['places'], 'sum'))->toString());

        return $answer;
    }

    /** @return array<string, mixed> of the place by itself, the same as in the month's list */
    private function opening(AgentPlace $place, string $fixture): array
    {
        $answer = $this->agentJson($this->agent, 'GET', "places/{$place->uuid}");
        AgentContract::assertAnswers("agents.place.open.{$fixture}", $answer);
        $pay = $answer->json('data.pay');
        $this->assertSame($pay, collect($this->page()->json('data.places'))->firstWhere('uuid', $place->uuid));

        return $pay['opening'];
    }

    private function untyped(): void
    {
        foreach (AgentPayTerm::query()->get() as $term) {
            AgentPayTerm::query()->create(['key' => $term->key, 'value' => null, 'from_month' => '2027-01-01']);
        }
    }

    public function test_a_month_and_its_places(): void
    {
        $missed = $this->openedPlace($this->agent, '2027-01-02 10:00');
        $earned = $this->openedPlace($this->agent, '2027-01-11 10:00');
        $office = $this->openedPlace($this->agent, '2027-01-11 10:00', ['consent_at' => null], byHand: true);
        $b = $this->makeAgent(name: 'B');
        $this->makeContract($b);
        $others = $this->openedPlace($b, '2027-01-12 10:00');
        $this->move($others, $this->agent, '2027-01-13 10:00');
        $this->delivered($earned, '2027-01-12 12:00');
        $this->delivered($earned, '2027-01-13 12:00');
        $this->delivered($earned, '2027-02-03 12:00');
        $counting = $this->openedPlace($this->agent, '2027-02-05 10:00');
        $gone = $this->delivered($counting, '2027-02-06 12:00');
        $this->delivered($counting, '2027-02-07 12:00', '2000');
        $this->runAll();
        $this->travelTo($this->at('2027-02-14 12:00'));
        $this->refundWhole($gone);
        $this->makeEntry($this->contract, AgentEntryKind::CORRECTION, '-50', '2027-02-10', $earned);
        AgentDispute::query()->create(['uuid' => $this->disputeUuid(), 'agent_id' => $this->agent->id, 'place_id' => $earned->id, 'month' => '2027-02-01', 'kind' => 'orders']);
        $this->runAll();

        $pay = $this->page()->json('data');
        $this->assertSame(['2027-02', ['2027-02', '2027-01'], '2027-02-14', '8627.00'], [$pay['month'], $pay['months'], $pay['today'], $pay['total']]);
        $this->assertSame(['kind' => 'gpx', 'state' => 'running', 'starts_on' => '2027-01-01', 'ends_on' => null], $pay['contract']);
        $this->assertSame(['set' => true, 'sum_each' => '7777.00', 'orders' => 3, 'days' => 40, 'count' => 1, 'sum' => '7777.00'], $pay['opening']);
        $this->assertSame(['set' => true, 'percent' => '30.00', 'first_months' => 2, 'later_percent' => '20.00', 'sum' => '900.00', 'places' => 2], $pay['share']);
        $this->assertSame([90000, null, 1, 2, 2, 3], [(int) $pay['floor']['sum'], $pay['floor']['filled'], $pay['floor']['needs'][0]['have'], $pay['floor']['needs'][0]['need'], $pay['floor']['month_no'], $pay['floor']['months']]);
        $this->assertSame([['on' => '2027-02-10', 'amount' => '-50.00', 'reason' => 'Sinov tuzatishi', 'place' => ['uuid' => $earned->uuid, 'name' => $earned->name]]], $pay['corrections']);
        $this->assertSame([$earned->uuid], array_column(array_column($pay['disputes'], 'place'), 'uuid'));
        // January has no list: 600 + 89400
        $this->assertSame(['pays_on' => '2027-02-26', 'late' => false, 'from' => '2027-01-16', 'to' => '2027-01-31', 'gross' => '90000.00', 'tax' => '6993.00', 'net' => '83007.00'], $pay['next']);
        $this->assertSame([[$counting->uuid, 1, '600.00'], [$earned->uuid, 1, '300.00']], array_map(fn (array $place) => [$place['uuid'], $place['orders'], $place['sum']], array_slice($pay['places'], 0, 2)));
        $this->assertCount(5, $pay['places']);

        $this->assertSame(['state' => 'earned', 'counted' => 3, 'need' => 3, 'left_days' => null, 'sum' => '7777.00'], $this->opening($earned, 'earned'));
        $this->assertSame(['state' => 'counting', 'counted' => 1, 'need' => 3, 'left_days' => 31, 'sum' => null], $this->opening($counting, 'counting'));
        $this->assertSame(['state' => 'missed', 'counted' => 0, 'need' => 3, 'left_days' => null, 'sum' => null], $this->opening($missed, 'missed'));
        $this->assertSame('office', $this->opening($office, 'office')['state']);
        $this->assertSame('other_agent', $this->opening($others, 'other_agent')['state']);

        $past = $this->page('agents.pay.past', '?month=2027-01')->json('data');
        $this->assertSame(['90000.00', '89400.00', 2], [$past['total'], $past['floor']['filled'], $past['floor']['needs'][0]['have']]);

        // Nothing of an order, a customer or a restaurant's commission
        $said = (string) json_encode([$pay, $past]);
        foreach (['commission', 'kept', 'phone', 'customer', 'order_id', '"id"', 'Mijoz', '998'] as $never) {
            $this->assertStringNotContainsString($never, $said);
        }

        // The place moved on: what it brought is theirs, and it is B's now
        $this->move($counting, $b, '2027-02-15 10:00');
        $this->assertSame('counting', collect($this->page()->json('data.places'))->firstWhere('uuid', $counting->uuid)['opening']['state'], 'still counted for who opened it');
        $this->assertSame('other_agent', collect($this->page(agent: $b)->json('data.places'))->firstWhere('uuid', $counting->uuid)['opening']['state']);
    }

    public function test_what_is_not_typed_or_not_covered_is_said_without_numbers(): void
    {
        $new = $this->makeAgent(name: 'C');
        $this->travelTo($this->at('2027-02-14 12:00'));
        $none = $this->page('agents.pay.no_contract', agent: $new)->json('data');
        $this->assertSame([null, ['2027-02'], '0.00', null, []], [$none['contract'], $none['months'], $none['total'], $none['next'], $none['places']]);

        $place = $this->openedPlace($this->agent, '2027-02-05 10:00');
        $this->contract->update(['ends_on' => '2027-02-04']);
        $this->assertSame('no_contract', $this->opening($place, 'no_contract')['state']);
        $this->assertSame('ended', $this->page('agents.pay.ended')->json('data.contract.state'));

        $this->untyped();
        $unset = $this->page('agents.pay.unset')->json('data');
        $this->assertSame([false, null, false, null, null], [$unset['opening']['set'], $unset['opening']['sum_each'], $unset['share']['set'], $unset['share']['percent'], $unset['floor']]);
        $this->assertSame('unset', $this->opening($place, 'unset')['state']);
    }

    public function test_what_is_late_what_was_paid_and_what_is_carried_over(): void
    {
        // November was typed late: one list has the money of two months
        $this->contract->update(['starts_on' => '2026-11-01']);
        $this->travelTo($this->at('2027-01-02 12:00'));
        $entries = [$this->makeEntry($this->contract, AgentEntryKind::FLOOR, '1000', '2026-11-30'), $this->makeEntry($this->contract, AgentEntryKind::FLOOR, '2000', '2026-12-31')];
        $list = $this->makeList($this->office, '2026-12-16', '2026-12-31');
        $payout = $this->makePayout($list, $this->contract, '3000.00', ...$entries);
        $list->update(['state' => 'approved', 'decided_by' => $this->agent->user_id, 'decided_at' => now()]);
        $this->travelTo($this->at('2027-01-26 23:00'));
        $this->assertSame(['2027-01-26', false], [($next = $this->page()->json('data.next'))['pays_on'], $next['late']]);
        $this->travelTo($this->at('2027-01-27 00:10'));
        $this->assertTrue($this->page('agents.pay.late')->json('data.next.late'));

        $payout->update(['paid_at' => now(), 'paid_by' => $this->office->id, 'way' => 'bank', 'ref' => 'N-1']);
        $paid = ['from' => '2026-12-16', 'to' => '2026-12-31', 'net' => '3000.00', 'tax' => '0.00', 'paid_on' => '2027-01-27'];
        $this->makeEntry($this->contract, AgentEntryKind::CORRECTION, '-500', '2027-01-27');
        foreach (['2026-11', '2026-12', '2027-01'] as $month) {
            $this->assertSame([[$paid], null], [($pay = $this->page(query: "?month={$month}")->json('data'))['paid'], $pay['debt']], $month);
        }
        $this->makeEntry($this->contract, AgentEntryKind::CORRECTION, '100', '2027-01-28');
        $this->travelTo($this->at('2027-02-01 00:10'));
        $february = $this->page('agents.pay.debt')->json('data');
        $this->assertSame([[$paid], '400.00', '0.00', null], [$february['paid'], $february['debt'], $february['total'], $february['next']]);
        $this->assertSame([], $this->page(query: '?month=2026-10')->json('data.paid'));
        $this->contract->update(['ends_on' => '2027-01-31']);
        $this->assertNull($this->page()->json('data.debt'), 'nothing to take it from');
    }

    /** What was paid of a month is in its sum, though its terms or the contract were changed since. */
    public function test_a_floor_that_was_paid_stays_in_the_sum(): void
    {
        $this->travelTo($this->at('2027-02-14 12:00'));
        $this->makePayout($this->makeList($this->office, '2027-01-16', '2027-01-31'), $this->contract, '5000.00', $this->makeEntry($this->contract, AgentEntryKind::FLOOR, '5000', '2027-01-31'));
        $this->untyped();
        $pay = $this->page('agents.pay.past', '?month=2027-01')->json('data');
        $this->assertSame(['5000.00', ['sum' => '5000.00', 'filled' => '5000.00', 'needs' => [], 'month_no' => 1, 'months' => 1]], [$pay['total'], $pay['floor']]);
    }

    public function test_the_coming_payment(): void
    {
        $this->travelTo($this->at('2027-02-14 12:00'));
        $this->assertNull($this->page()->json('data.next'));
        $this->makeEntry($this->contract, AgentEntryKind::FLOOR, '1000', '2027-02-03');
        $this->assertSame(['2027-02-27', '1000.00', '78.00', '922.00'], array_values(array_intersect_key($this->page()->json('data.next'), array_flip(['pays_on', 'gross', 'tax', 'net']))));
        $this->typed(['agents_tax_percent' => null]);
        $this->assertSame(['1000.00', null, null], array_values(array_intersect_key($this->page('agents.pay.tax_unset')->json('data.next'), array_flip(['gross', 'tax', 'net']))));
        $this->makeEntry($this->contract, AgentEntryKind::CORRECTION, '-3000', '2027-02-04');
        $negative = $this->page('agents.pay.negative')->json('data');
        $this->assertSame(['-2000.00', null], [$negative['total'], $negative['next']]);
        $this->typed(['agents_payday_end' => null]);
        $this->assertNull($this->page()->json('data.next'));

        $this->agentJson($this->agent, 'GET', 'pay?month=2027-13')->assertStatus(422);
        config(['agents.enabled' => false]);
        $this->agentJson($this->agent, 'GET', 'pay')->assertNotFound();
    }

    /** From the orders, through a run, a list, its approval and the payment, all over the API. */
    public function test_from_an_order_to_the_money(): void
    {
        $place = $this->openedPlace($this->agent, '2027-01-11 10:00');
        $orders = array_map(fn (string $day): Order => $this->delivered($place, "2027-01-{$day} 12:00", '1235.50'), ['12', '13', '14', '20']);
        $this->artisan('agents:pay')->expectsOutput('written: 2')->assertSuccessful();
        $this->delivered($place, '2027-01-31 23:59');

        $maker = $this->makeMember(PlatformRole::FINANCE);
        $boss = $this->makeMember();
        $sign = fn (User $member): string => $this->confirmedSession($member);
        $this->travelTo($this->at('2027-02-01 09:00'));
        $made = $this->payJson('/agent-pay/lists', $sign($maker));
        AgentContract::assertAnswers('admin.agent_pay_list_created', $made);
        // 4 × 370.65, half up each, and 300; the short run found only the last of them, the list's own the rest; one place opened is too few for the floor
        $this->assertSame(['2027-01-16', '2027-01-31', 1, '7777.00', '1784.00', '0.00', '9561.00', '743.00', '8818.00'], [$made->json('data.period_from'), $made->json('data.period_to'),
            ...array_map(fn (string $of) => $made->json("data.totals.{$of}"), ['openings', 'opening_sum', 'share_sum', 'floor_sum', 'gross', 'tax', 'net'])]);
        $this->assertSame([5, 3], [$made->json('data.payouts.0.shares.0.orders'), $made->json('data.payouts.0.entries.0.marks.counted')]);
        $this->assertSame([5, '5942.00', false], [$made->json('data.payouts.0.shares.0.customers'), $made->json('data.payouts.0.shares.0.debt'), $made->json('data.payouts.0.shares.0.debt_over_limit')]);
        $list = $made->json('data.id');
        $this->assertSame(['pays_on' => '2027-02-26', 'gross' => '9561.00'], array_intersect_key($this->page()->json('data.next'), ['pays_on' => 1, 'gross' => 1]), 'it waits');
        $this->payJson("/agent-pay/lists/{$list}/approve", $sign($boss))->assertOk();

        // Given back while the money is on its way: the next list takes it, this one stays
        $this->refundWhole($orders[3]);
        $this->refundWhole($orders[0]);
        $this->assertSame(2, $this->runAll(), 'the shares alone: an opening in a list is settled');
        $paid = $this->payJson("/agent-pay/lists/{$list}/paid", $sign($maker), ['payout_id' => $made->json('data.payouts.0.id'), 'way' => 'card', 'ref' => 'N-700']);
        $this->assertSame(['payouts' => 1, 'of' => 1, 'net' => '8818.00'], $paid->assertOk()->json('data.paid'));
        $pay = $this->page()->json('data');
        $this->assertSame([[['from' => '2027-01-16', 'to' => '2027-01-31', 'net' => '8818.00', 'tax' => '743.00', 'paid_on' => '2027-02-01']], '-742.00', null], [$pay['paid'], $pay['total'], $pay['next']]);

        // One of the two was an order the opening was paid for: the list stays, and says it
        $this->assertSame([3, 2], [$paid->json('data.payouts.0.entries.0.marks.counted'), $paid->json('data.payouts.0.entries.0.counted_now')]);
        $tab = fn (): array => $this->adminJson('GET', '/agent-pay', $sign($boss))->assertOk()->json('data.openings_given_back');
        $this->assertEquals([['agent' => ['id' => $this->agent->id, 'name' => 'A'], 'place' => ['uuid' => $place->uuid, 'name' => $place->name], 'list_id' => $list, 'counted' => 3, 'counted_now' => 2]], $tab());
        $this->makeEntry($this->contract, AgentEntryKind::CORRECTION, '-7777', '2027-02-01', $place, ['created_at' => now()]);
        $this->assertSame([], $tab(), 'the office has decided');

        $month = $this->adminJson('GET', "/agents/{$this->agent->id}/pay?month=2027-01", $sign($maker));
        AgentContract::assertAnswers('admin.agent_month.past', $month);
        $this->assertEquals($this->page('agents.pay.past', '?month=2027-01')->json('data'), $month->json('data.pay'), 'the office reads what the agent reads');
        $this->assertSame([['opening'], 'S-1'], [array_column($month->json('data.entries'), 'kind'), $month->json('data.contracts.0.number')]);
        AgentContract::assertAnswers('admin.agent_month', $this->adminJson('GET', "/agents/{$this->agent->id}/pay", $sign($maker)));
        $this->adminJson('GET', '/agents/999999/pay', $sign($maker))->assertNotFound();
    }

    /** The commission a share is a part of may never be paid, and one person may have ordered it all: whoever approves sees both. */
    public function test_a_share_says_what_the_restaurant_owes_and_how_many_ordered(): void
    {
        $place = $this->openedPlace($this->agent, '2027-01-11 10:00');
        [$one, $other] = [$this->customer(), $this->customer()];
        foreach (['12', '13', '14'] as $day) {
            $this->delivered($place, "2027-01-{$day} 12:00", '1000', by: $one);
        }
        $back = $this->delivered($place, '2027-01-14 13:00', '1000', by: $other);
        $this->refundWhole($back);
        $this->storeOf($place)->forceFill(['credit_limit' => '-2999'])->save();
        $this->travelTo($this->at('2027-02-01 09:00'));
        $token = $this->confirmedSession($this->makeMember(PlatformRole::FINANCE));
        $made = $this->payJson('/agent-pay/lists', $token)->assertCreated();
        $share = fn (array $list): array => array_diff_key($list['payouts'][0]['shares'][0], ['place' => 0, 'amount' => 0]);
        $this->assertSame(['orders' => 3, 'customers' => 1, 'debt' => '3000.00', 'debt_over_limit' => true], $share($made->json('data')));
        // As it is now, not as it was: it is paid
        $this->storeOf($place)->forceFill(['debt_balance' => '-5'])->save();
        $this->assertSame(['orders' => 3, 'customers' => 1, 'debt' => '0.00', 'debt_over_limit' => false], $share($this->adminJson('GET', '/agent-pay/lists/' . $made->json('data.id'), $token)->json('data')));
    }

    /** What an agent writes to the office is read by whoever works with agents. */
    public function test_finance_sees_that_there_is_a_dispute_and_not_its_words(): void
    {
        AgentDispute::query()->create(['uuid' => $this->disputeUuid(), 'agent_id' => $this->agent->id, 'month' => '2027-01-01', 'kind' => 'other', 'text' => 'Sinov matni', 'answer' => 'Sinov javobi', 'answered_by' => $this->office->id, 'answered_at' => now()]);
        $read = fn (PlatformRole $role): array => $this->adminJson('GET', "/agents/{$this->agent->id}/pay", $this->signIn($this->makeMember($role)))->assertOk()->json('data.pay.disputes.0');
        $sales = $read(PlatformRole::SALES);
        $this->assertSame(['Sinov matni', 'Sinov javobi', 'answered'], [$sales['text'], $sales['answer'], $sales['state']]);
        $this->assertSame(['text' => null, 'answer' => null] + $sales, array_replace(['text' => null, 'answer' => null], $read(PlatformRole::FINANCE)));
    }

    public function test_the_runs_are_on_the_schedule_and_do_nothing_switched_off(): void
    {
        $events = collect(app(Schedule::class)->events())->filter(fn ($event) => str_contains((string) $event->command, 'agents:pay'));
        $this->assertSame(['*/10 * * * *', '41 2 * * *'], $events->map(fn ($event) => $event->expression)->values()->all());
        $this->assertSame('Asia/Tashkent', $events->last()->timezone);
        $this->delivered($this->openedPlace($this->agent, '2027-01-11 10:00'), '2027-01-12 12:00');
        config(['agents.enabled' => false]);
        $this->artisan('agents:pay')->assertSuccessful();
        $this->artisan('agents:pay --all')->assertSuccessful();
        $this->assertSame(0, DB::table('agent_entries')->count());
        config(['agents.enabled' => true]);
        $this->travelTo($this->at('2027-03-20 12:00'));
        $this->artisan('agents:pay')->assertSuccessful();
        $this->assertSame([], $this->lines(), 'not of the last days');
        $this->artisan('agents:pay --all')->expectsOutput('written: 1')->assertSuccessful();
    }
}
