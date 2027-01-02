<?php

namespace Tests\Feature\Agents;

use App\Domain\Agents\Enums\AgentEntryKind;
use App\Domain\Agents\Models\Agent;
use App\Domain\Agents\Models\AgentPlace;
use App\Domain\Agents\Pay\AgentPayRun;
use App\Domain\Agents\Pay\Models\AgentContract;
use App\Domain\Agents\Pay\Models\AgentEntry;
use App\Models\Order;
use App\Models\User;
use App\Services\Finance\LedgerService;
use App\Support\Money;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Whatever happens in whatever order, with a run at any moment of it: in the end an agent has of each order its per cent of what the
 * ledger says RIZQIM kept, rounded once, and no line of a list has changed. What is right is worked out here a second time, plainly, from
 * what the test itself did.
 */
class AgentPayPropertyTest extends TestCase
{
    use AgentFixtures;
    use AgentPayFixtures;
    use AgentPayOrders;
    use RefreshDatabase;

    private const STEPS = 70;

    /** @var array<string, Agent> */
    private array $agents = [];

    /** @var list<AgentPlace> */
    private array $places = [];

    /** @var array<int, array{order: Order, place: int, at: string, holder: string, commission: string, back: int, booked: bool, customer: int}> by the order's id */
    private array $orders = [];

    /** @var array<int, array{string, string}> line => its agent's id and sum when a list took it */
    private array $listed = [];

    /** @return array<string, array{int}> */
    public static function seeds(): array
    {
        return array_combine(array_map(fn (int $seed) => "seed {$seed}", range(1, 8)), array_map(fn (int $seed) => [$seed], range(1, 8)));
    }

    #[DataProvider('seeds')]
    public function test_the_lines_are_what_the_ledger_kept(int $seed): void
    {
        mt_srand($seed);
        $this->setUpAgents();
        $this->typeTerms(['opening_orders' => '4', 'floor_sum' => null]);
        foreach (['A', 'B', 'C'] as $name) {
            $this->agents[$name] = $this->makeAgent(name: $name);
        }
        $this->makeContract($this->agents['A']);
        // Nobody pays B for the second half of January; C has a contract of another kind after the first
        $this->makeContract($this->agents['B'], ['ends_on' => '2027-01-15']);
        $this->makeContract($this->agents['B'], ['starts_on' => '2027-02-01']);
        $this->makeContract($this->agents['C'], ['ends_on' => '2027-02-10']);
        $this->makeContract($this->agents['C'], ['starts_on' => '2027-02-11', 'kind' => 'gpx']);
        $this->places = [$this->openedPlace($this->agents['A'], '2027-01-02 10:00'), $this->openedPlace($this->agents['A'], '2027-01-05 10:00'), $this->openedPlace($this->agents['C'], '2027-01-05 10:00')];
        $holders = ['A', 'A', 'C'];
        $customers = array_map(fn () => $this->customer(), range(1, 6));

        $clock = $this->at('2027-01-06 08:00');
        for ($step = 0; $step < self::STEPS; $step++) {
            $clock = $clock->addSeconds(mt_rand(1, 3 * 86400));
            $this->travelTo($clock);
            $roll = mt_rand(1, 100);
            if ($roll <= 42) {
                $this->sell(mt_rand(0, 2), $holders, $customers[mt_rand(0, 5)]);
            } elseif ($roll <= 62) {
                $this->giveBack();
            } elseif ($roll <= 70) {
                $place = mt_rand(0, 2);
                $holders[$place] = ['A', 'B', 'C'][mt_rand(0, 2)];
                if ($this->places[$place]->refresh()->agent_id !== $this->agents[$holders[$place]]->id) {
                    $this->move($this->places[$place], $this->agents[$holders[$place]], $clock->setTimezone('Asia/Tashkent')->format('Y-m-d H:i:s'));
                }
            } elseif ($roll <= 75) {
                $this->bookLate();
            } elseif ($roll <= 80) {
                $this->listEverything($step);
            } elseif ($roll <= 92) {
                app(AgentPayRun::class)->recent();
            } else {
                $this->runAll();
            }
        }
        $this->runAll();
        $this->assertSame([0, 0], [$this->runAll(), app(AgentPayRun::class)->recent()], 'a second run has nothing to add');

        $this->assertShares();
        $this->assertOpenings();
        $now = AgentEntry::query()->whereNotNull('payout_id')->get()->mapWithKeys(fn (AgentEntry $entry) => [$entry->id => ["{$entry->agent_id}", $entry->amount]])->all();
        $this->assertEquals($this->listed, $now, 'what a list took is as it was');
        $this->assertSame(0, DB::table('agent_entries')->where('amount', 0)->count());
    }

    /** @param  list<string>  $holders */
    private function sell(int $place, array $holders, User $customer): void
    {
        $at = now()->setTimezone('Asia/Tashkent')->format('Y-m-d H:i:s');
        $commission = ['0', '0.01', '1.67', '999.99', '1235.50', (string) mt_rand(1, 30000), mt_rand(1, 30000) . '.' . mt_rand(10, 99)][mt_rand(0, 6)];
        $order = $this->placed($this->places[$place], $at, $commission, by: $customer);
        $booked = mt_rand(1, 8) > 1;
        $this->deliver($order, $booked);
        $this->orders[$order->id] = ['order' => $order->refresh(), 'place' => $place, 'at' => $at, 'holder' => $holders[$place], 'commission' => $commission, 'back' => 0, 'booked' => $booked, 'customer' => $customer->id];
    }

    private function giveBack(): void
    {
        $open = array_keys(array_filter($this->orders, fn (array $order) => $order['booked'] && $order['back'] < 100000));
        if ($open === []) {
            return;
        }
        $id = $open[mt_rand(0, count($open) - 1)];
        $one = &$this->orders[$id];
        if (mt_rand(1, 3) === 1) {
            $one['back'] = 100000;
            $this->refundWhole($one['order']);

            return;
        }
        $part = min(100000 - $one['back'], mt_rand(1, 60000));
        $one['back'] += $part;
        $this->refundPart($one['order'], (string) $part, (string) $one['back']);
    }

    /** The ledger was not written at the delivery and is now. */
    private function bookLate(): void
    {
        foreach ($this->orders as &$one) {
            if (!$one['booked']) {
                $one['booked'] = true;
                app(LedgerService::class)->processOrderDelivered($one['order']);

                return;
            }
        }
    }

    private function listEverything(int $step): void
    {
        $day = now()->addYears(1)->addDays($step)->toDateString();
        $list = null;
        foreach (AgentEntry::query()->whereNull('payout_id')->get()->groupBy('contract_id') as $contract => $entries) {
            $sum = Money::sum(...$entries->pluck('amount'));
            if ($sum->isPositive()) {
                $list ??= $this->makeList($this->office, $day, $day);
                $this->makePayout($list, AgentContract::query()->findOrFail($contract), $sum->toString(), ...$entries);
                foreach ($entries as $entry) {
                    $this->listed[$entry->id] = ["{$entry->agent_id}", $entry->amount];
                }
            }
        }
    }

    private function covered(string $agent, string $day): bool
    {
        return $agent !== 'B' || $day <= '2027-01-15' || $day >= '2027-02-01';
    }

    private function assertShares(): void
    {
        $written = AgentEntry::query()->where('kind', AgentEntryKind::SHARE)->orderBy('id')->get()->groupBy('order_id');
        $paid = 0;
        foreach ($this->orders as $id => $one) {
            $day = substr($one['at'], 0, 10);
            // The ledger's own rows, and what they must be to a tiyin
            $kept = Money::of($one['booked'] ? $one['commission'] : '0');
            foreach (DB::table('order_ledger_reversals')->where('order_id', $id)->pluck('components') as $components) {
                $back = json_decode($components, true);
                $kept = $kept->minus(Money::of($back['commission_wallet'] ?? '0'))->minus(Money::of($back['commission_debt'] ?? '0'));
            }
            $plain = Money::of($one['booked'] ? $one['commission'] : '0')->percent(number_format((100000 - $one['back']) / 1000, 3, '.', ''));
            $this->assertLessThanOrEqual(0.02, abs((float) $kept->minus($plain)->toString()), "order {$id}: the ledger");

            $opened = $one['place'] === 0 ? '2027-03-02 10:00:00' : '2027-03-05 10:00:00';
            $percent = $one['at'] < $opened ? '30.00' : '20.00';
            $lines = $written->get($id) ?? collect();
            $sum = Money::sum('0', ...$lines->pluck('amount'));
            $expected = $this->covered($one['holder'], $day) ? $kept->percent($percent, 0) : Money::zero();
            $this->assertSame($expected->toString(), $sum->toString(), "order {$id} of {$one['at']}, {$one['commission']}, {$one['back']} given back");
            if ($lines->isNotEmpty()) {
                $paid++;
                $this->assertSame([[$this->agents[$one['holder']]->id, $percent]], $lines->map(fn (AgentEntry $line) => [$line->agent_id, $line->percent])->unique()->values()->all(), "order {$id}: one agent, one per cent");
                $this->assertSame(range(1, $lines->count()), $lines->map(fn (AgentEntry $line) => (int) substr((string) strrchr($line->op_id, ':'), 1))->all());
            }
        }
        $this->assertSame($paid, $written->count(), 'and no line of anything else');
        $this->assertGreaterThan(5, $paid, 'the seed does something');
    }

    private function assertOpenings(): void
    {
        foreach ($this->places as $i => $place) {
            $lines = AgentEntry::query()->where('kind', AgentEntryKind::OPENING)->where('place_id', $place->id)->get();
            $end = $i === 0 ? '2027-02-11 10:00:00' : '2027-02-14 10:00:00';
            $people = count(array_unique(array_column(array_filter($this->orders, fn (array $one) => $one['place'] === $i && $one['at'] < $end && $one['back'] < 100000 && !$this->allGivenBack($one)), 'customer')));
            $expected = $people >= 4 || $lines->whereNotNull('payout_id')->sum(fn (AgentEntry $line) => (float) $line->amount) > 0 ? 7777 : 0;
            $this->assertSame($expected, (int) $lines->sum(fn (AgentEntry $line) => (float) $line->amount), "place {$i}, {$people} people");
            $this->assertSame([], $lines->pluck('agent_id')->unique()->diff([$this->agents[$i === 2 ? 'C' : 'A']->id])->all(), 'to who opened it');
        }
    }

    /** A commission so small that a part of the food took all of it back. */
    private function allGivenBack(array $one): bool
    {
        return LedgerService::whereCommissionGivenBack(DB::table('orders')->where('orders.id', $one['order']->id))->exists();
    }
}
