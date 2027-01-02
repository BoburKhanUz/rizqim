<?php

namespace Tests\Feature\Agents;

use App\Domain\Agents\Enums\AgentEntryKind;
use App\Domain\Agents\Enums\AgentPayoutState;
use App\Support\Money;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\AdminFixtures;
use Tests\Support\AgentContract;
use Tests\TestCase;

/** The examples of the agents' pay are money too: what two screens are built against adds up, whoever edits a number of it. */
class AgentPayExamplesTest extends TestCase
{
    use AdminFixtures;
    use AgentFixtures;
    use AgentPayFixtures;
    use RefreshDatabase;

    private const PARTS = ['opening_sum', 'share_sum', 'floor_sum', 'correction_sum'];

    /** @return array<string, array<string, mixed>> what the examples of these names answer, refusals left out */
    private function examples(string ...$of): array
    {
        $found = [];
        foreach (AgentContract::names() as $name) {
            $fixture = AgentContract::fixture($name);
            if ($fixture['status'] < 400 && in_array(implode('.', array_slice(explode('.', $name), 0, 2)), $of, true)) {
                $found[$name] = $fixture['response']['data'];
            }
        }
        $this->assertNotSame([], $found);

        return $found;
    }

    /** @param iterable<string|null> $sums */
    private function sum(iterable $sums): string
    {
        return Money::sum(...array_map(fn (?string $sum) => Money::of($sum ?? '0'), [...$sums]))->toString();
    }

    private function less(string $from, string $what): string
    {
        return Money::of($from)->minus(Money::of($what))->toString();
    }

    public function test_a_month_is_the_sum_of_its_parts(): void
    {
        $months = $this->examples('agents.pay') + array_map(fn (array $data) => $data['pay'], $this->examples('admin.agent_month'));
        $this->assertGreaterThan(10, count($months));
        foreach ($months as $name => $pay) {
            $this->assertSame($pay['total'], $this->sum([$pay['opening']['sum'], $pay['share']['sum'], $pay['floor']['filled'] ?? null, ...array_column($pay['corrections'], 'amount')]), $name);
            $this->assertSame($pay['share']['sum'], $this->sum(array_column($pay['places'], 'sum')), $name);
            $this->assertContains($pay['month'], $pay['months'], $name);
            foreach (['opening' => 'sum_each', 'share' => 'percent'] as $kind => $term) {
                $this->assertSame($pay[$kind]['set'], $pay[$kind][$term] !== null, $name);
            }
            if (($pay['next']['tax'] ?? null) !== null) {
                $this->assertSame($pay['next']['net'], $this->less($pay['next']['gross'], $pay['next']['tax']), $name);
            }
        }
    }

    public function test_a_list_is_the_sum_of_its_payouts_and_a_payout_of_its_entries(): void
    {
        $lists = $this->examples('admin.agent_pay_list', 'admin.agent_pay_list_created', 'admin.agent_pay_list_approved', 'admin.agent_pay_list_rejected', 'admin.agent_pay_list_paid');
        $made = array_filter(array_map(fn (array $data) => $data['next'], $this->examples('admin.agent_pay')));
        foreach ($lists + $made as $name => $list) {
            foreach ($list['payouts'] as $payout) {
                $this->assertSame($payout['gross'], $this->sum(array_map(fn (string $part) => $payout[$part], self::PARTS)), $name);
                if ($payout['tax'] !== null) {
                    $this->assertSame($payout['net'], $this->less($payout['gross'], $payout['tax']), $name);
                    $this->assertSame($payout['contract']['kind'] === 'gpx', $payout['tax_percent'] !== null, $name);
                }
                // What a rejected one was made of is free again
                if (isset($payout['entries']) && $list['state'] !== AgentPayoutState::REJECTED->value) {
                    foreach ([AgentEntryKind::OPENING, AgentEntryKind::FLOOR, AgentEntryKind::CORRECTION] as $kind) {
                        $this->assertSame($payout["{$kind->value}_sum"], $this->sum(array_column(array_filter($payout['entries'], fn (array $entry) => $entry['kind'] === $kind->value), 'amount')), "{$name} {$kind->value}");
                    }
                    $this->assertSame($payout['share_sum'], $this->sum(array_column($payout['shares'], 'amount')), $name);
                }
            }
            $totals = $list['totals'];
            $this->assertSame([count(array_unique(array_map(fn (array $payout) => $payout['agent']['id'], $list['payouts']))), (int) array_sum(array_column($list['payouts'], 'openings'))], [$totals['agents'], $totals['openings']], $name);
            foreach ([...self::PARTS, 'gross', 'tax', 'net', 'social'] as $column) {
                $sums = array_column($list['payouts'], $column);
                $this->assertSame(in_array(null, $sums, true) ? null : $this->sum($sums), $totals[$column], "{$name} {$column}");
            }
            $this->assertSame($totals['social'] !== null ? $this->sum([$totals['gross'], $totals['social']]) : null, $totals['cost'], $name);
            if (isset($list['paid'])) {
                $paid = array_filter($list['payouts'], fn (array $payout) => $payout['paid'] !== null);
                $this->assertSame(['payouts' => count($paid), 'of' => count($list['payouts']), 'net' => $this->sum(array_column($paid, 'net'))], $list['paid'], $name);
            }
        }
    }

    /** "Haqi" in the office's list of agents: what is dated in this month of Tashkent, paid or not. */
    public function test_the_list_of_agents_says_what_each_earned_this_month(): void
    {
        $this->setUpAgents();
        $this->travelTo('2027-01-31T19:30:00Z');
        $agent = $this->makeAgent();
        $contract = $this->makeContract($agent);
        $place = $this->makePlace($agent);
        foreach ([['2027-01-31', '9999'], ['2027-02-01', '3333'], ['2027-02-28', '-1111'], ['2027-03-01', '7777']] as [$day, $amount]) {
            $this->makeEntry($contract, AgentEntryKind::SHARE, $amount, $day, $place);
        }
        $other = $this->makeAgent();
        $answer = $this->adminJson('GET', '/agents', $this->signIn($this->makeMember()));
        AgentContract::assertAnswers('admin.agents', $answer);
        $this->assertEquals([$agent->id => '2222.00', $other->id => '0.00'], array_column($answer->json('data.agents'), 'pay_this_month', 'id'));
    }
}
