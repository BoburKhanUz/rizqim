<?php

namespace Tests\Feature\Agents;

use App\Domain\Agents\Enums\AgentContractKind;
use App\Domain\Agents\Enums\AgentEntryKind;
use App\Domain\Agents\Enums\AgentPayKey;
use App\Domain\Agents\Pay\AgentContracts;
use App\Domain\Agents\Pay\AgentPayoutSums;
use App\Domain\Agents\Pay\AgentPayPeriod;
use App\Domain\Agents\Pay\Models\AgentEntry;
use App\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/** What both halves of the agents' pay stand on: whose day it is, which days a list is for, and the sums of a payout. */
class AgentPayRulesTest extends TestCase
{
    use AgentFixtures;
    use AgentPayFixtures;
    use RefreshDatabase;

    private function typed(array $values): void
    {
        foreach ($values as $key => $value) {
            Setting::query()->updateOrCreate(['key' => $key], ['value' => $value, 'group' => 'agents']);
        }
        Cache::flush();
    }

    /** @return list<string>|null */
    private function period(?AgentPayPeriod $period): ?array
    {
        return $period !== null ? [$period->from, $period->to, $period->paysOn] : null;
    }

    public function test_the_pay_days_decide_the_period(): void
    {
        $this->assertNull(AgentPayPeriod::of('2027-01-11'));
        $this->typed(['agents_payday_mid' => '27']);
        $this->assertNull(AgentPayPeriod::of('2027-01-11'), 'the end of a month would never be paid');

        $this->typed(['agents_payday_end' => '26']);
        foreach ([
            '2027-01-01' => ['2027-01-01', '2027-01-15', '2027-01-27'], '2027-01-15' => ['2027-01-01', '2027-01-15', '2027-01-27'],
            '2027-01-16' => ['2027-01-16', '2027-01-31', '2027-02-26'], '2027-02-28' => ['2027-02-16', '2027-02-28', '2027-03-26'], '2026-12-31' => ['2026-12-16', '2026-12-31', '2027-01-26'],
        ] as $day => $expected) {
            $this->assertSame($expected, $this->period(AgentPayPeriod::of($day)), $day);
        }
        $this->assertSame(['2026-12-16', '2026-12-31', '2027-01-26'], $this->period(AgentPayPeriod::of('2027-01-11')?->previous()));
        $this->assertSame(['2027-01-01', '2027-01-15', '2027-01-27'], $this->period(AgentPayPeriod::of('2027-01-31')?->previous()));

        $this->typed(['agents_payday_mid' => '']);
        $this->assertSame(['2027-01-01', '2027-01-31', '2027-02-26'], $this->period(AgentPayPeriod::of('2027-01-11')));
        $this->assertSame(['2026-12-01', '2026-12-31', '2027-01-26'], $this->period(AgentPayPeriod::of('2027-01-11')?->previous()));
    }

    /** The day turns in Tashkent, five hours before UTC. */
    public function test_a_period_is_over_when_its_last_day_is(): void
    {
        $this->typed(['agents_payday_mid' => '27', 'agents_payday_end' => '26']);
        $this->travelTo('2027-01-15T18:59:59Z');
        $this->assertSame(['2027-01-15', false], [AgentPayPeriod::today(), AgentPayPeriod::of('2027-01-11')?->isOver()]);
        $this->travelTo('2027-01-15T19:00:00Z');
        $this->assertSame(['2027-01-16', true], [AgentPayPeriod::today(), AgentPayPeriod::of('2027-01-11')?->isOver()]);
    }

    public function test_the_sums_of_a_payout_are_those_of_its_entries_with_the_taxes_of_the_contract(): void
    {
        $this->setUpAgents();
        $contract = $this->makeContract($agent = $this->makeAgent());
        $place = $this->makePlace($agent);
        foreach ([[AgentEntryKind::OPENING, '3333'], [AgentEntryKind::OPENING, '3333'], [AgentEntryKind::OPENING, '-3333'], [AgentEntryKind::SHARE, '2005'], [AgentEntryKind::SHARE, '-4'], [AgentEntryKind::FLOOR, '700'], [AgentEntryKind::CORRECTION, '-34']] as [$kind, $amount]) {
            $this->makeEntry($contract, $kind, $amount, '2027-01-11', $place);
        }
        $sums = AgentEntry::query()->toBase()->selectRaw(AgentPayoutSums::SELECT)->first();
        $parts = ['openings' => 1, 'opening_sum' => '3333.00', 'share_sum' => '2001.00', 'floor_sum' => '700.00', 'correction_sum' => '-34.00', 'gross' => '6000.00'];
        $untaxed = ['tax_percent' => null, 'tax' => '0.00', 'net' => '6000.00', 'social_percent' => null, 'social' => '0.00'];
        $this->assertSame($parts + $untaxed, AgentPayoutSums::of(AgentContractKind::YATT, $sums));

        $unknown = ['tax_percent' => null, 'tax' => null, 'net' => null, 'social_percent' => null, 'social' => null];
        $this->assertSame($parts + $unknown, AgentPayoutSums::of(AgentContractKind::GPX, $sums));
        $this->typed(['agents_tax_percent' => '33.33']);
        $this->assertSame($parts + $unknown, AgentPayoutSums::of(AgentContractKind::GPX, $sums), 'one of the two');
        $this->typed(['agents_social_percent' => '0']);
        $taxed = ['tax_percent' => '33.33', 'tax' => '2000.00', 'net' => '4000.00', 'social_percent' => '0.00', 'social' => '0.00'];
        $this->assertSame($parts + $taxed, AgentPayoutSums::of(AgentContractKind::GPX, $sums), '1999.80, half up');
        $this->assertSame($parts + $untaxed, AgentPayoutSums::of(AgentContractKind::YATT, $sums));
        // Nothing is withheld from what is not there
        $sums->share_sum = '-9999';
        $this->assertSame(['-6000.00', '0.00', '-6000.00'], array_values(array_intersect_key(AgentPayoutSums::of(AgentContractKind::GPX, $sums), ['gross' => 1, 'tax' => 1, 'net' => 1])));
    }

    public function test_a_day_is_paid_under_the_contract_that_covers_it(): void
    {
        $this->setUpAgents();
        $agent = $this->makeAgent();
        $this->assertSame([null, null], [AgentContracts::at($agent->id, '2027-01-11'), AgentContracts::atOrLast($agent->id, '2027-01-11')]);
        $first = $this->makeContract($agent, ['starts_on' => '2026-11-01', 'ends_on' => '2026-11-30']);
        $last = $this->makeContract($agent, ['starts_on' => '2026-12-11', 'ends_on' => '2026-12-31']);
        $this->makeContract($agent, ['starts_on' => '2027-03-01', 'ends_on' => '2027-02-28']);
        $this->makeContract($this->makeAgent());
        $this->assertSame([$first->id, null, $last->id, null], array_map(fn (string $day) => AgentContracts::at($agent->id, $day)?->id, ['2026-11-30', '2026-12-01', '2026-12-31', '2027-03-01']));
        $this->assertSame([$first->id, $last->id], [AgentContracts::atOrLast($agent->id, '2026-11-02')?->id, AgentContracts::atOrLast($agent->id, '2027-03-01')?->id], 'a cancelled one is none');
    }

    public function test_a_kind_is_known_by_its_three_keys(): void
    {
        foreach ([AgentEntryKind::OPENING, AgentEntryKind::SHARE, AgentEntryKind::FLOOR] as $kind) {
            $this->assertCount(3, AgentPayKey::of($kind));
        }
        $this->assertSame([AgentPayKey::SHARE_LATER, null, null], array_map(AgentPayKey::ofSetting(...), ['agents_share_later', 'agents_tax_percent', 'share_later']));
    }
}
