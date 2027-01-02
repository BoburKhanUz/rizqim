<?php

namespace Tests\Feature\Agents;

use App\Domain\Agents\AgentRefusal;
use App\Domain\Agents\Agents;
use App\Domain\Agents\Enums\AgentEntryKind;
use App\Domain\Agents\Models\Agent;
use App\Domain\Agents\Models\AgentPlace;
use App\Domain\Agents\Pay\AgentContracts;
use App\Domain\Agents\Pay\AgentPayouts;
use App\Domain\Agents\Pay\AgentPayRun;
use App\Domain\Agents\Pay\Models\AgentContract;
use App\Domain\Agents\Pay\Models\AgentEntry;
use App\Domain\Agents\Pay\Models\AgentPayout;
use App\Domain\Agents\Pay\Models\AgentPayoutList;
use App\Domain\Agents\People\AgentOffice;
use App\Models\Order;
use App\Models\StoreApplication;
use App\Models\User;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Fleet\FleetRaces;
use Tests\TestCase;

/** A run and whoever works at the same moment, each on a connection of its own: nothing is paid twice, and nothing is lost. */
class AgentPayRaceTest extends TestCase
{
    use AgentFixtures;
    use AgentPayFixtures;
    use AgentPayOffice;
    use AgentPayOrders;
    use FleetRaces;

    private const TABLES = ['agent_entries', 'agent_payouts', 'agent_payout_lists', 'agent_pay_terms', 'agent_contracts', 'agent_place_events'];

    private Agent $a;

    private Agent $b;

    private AgentContract $contract;

    private AgentPlace $place;

    /** @var list<Order> */
    private array $orders;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpRaces(function () {
            $this->setUpAgents();
            $this->typeTerms(['floor_sum' => null]);
            $this->typed(['agents_payday_mid' => '27', 'agents_payday_end' => '26']);
            [$this->a, $this->b] = [$this->makeAgent(name: 'A'), $this->makeAgent(name: 'B')];
            $this->contract = $this->makeContract($this->a);
            $this->makeContract($this->b);
            $this->place = $this->openedPlace($this->a, '2027-01-02 10:00');
            $this->orders = array_map(fn (int $day): Order => $this->delivered($this->place, sprintf('2027-01-%02d 12:00', $day)), range(3, 9));
            $this->travelTo($this->at('2027-01-17 12:00'));
        });
    }

    protected function tearDown(): void
    {
        if (isset($this->office)) {
            DB::purge();
            $stores = StoreApplication::query()->where('region_id', $this->region->id)->whereNotNull('store_id')->pluck('store_id')->all();
            foreach (self::TABLES as $table) {
                $this->purgeAsOwner("ALTER TABLE {$table} DISABLE TRIGGER USER");
                DB::table($table)->delete();
                $this->purgeAsOwner("ALTER TABLE {$table} ENABLE TRIGGER USER");
            }
            AgentPlace::query()->delete();
            StoreApplication::query()->where('region_id', $this->region->id)->forceDelete();
            DB::table('settings')->where('key', 'like', 'agents\_%')->delete();
            Agent::query()->delete();
            $customers = DB::table('orders')->whereIn('store_id', $stores)->pluck('user_id')->all();
            $this->purgeStores($stores, [...$customers, $this->office->id, ...User::query()->where('role', 'agent')->pluck('id')]);
            $this->district->delete();
            $this->region->delete();
        }
        $this->tearDownRaces();
        parent::tearDown();
    }

    /**
     * Each waits for the lock of the pay at the same moment.
     *
     * @return list<string> `ok`, or the reason of the refusal, or the error
     */
    private function both(\Closure $one, \Closure $two): array
    {
        return $this->race(2, function (int $i) use ($one, $two) {
            try {
                [$one, $two][$i]();

                return 'ok';
            } catch (AgentRefusal $refusal) {
                return $refusal->reason->value;
            }
        }, fn () => AgentPayRun::lock());
    }

    /** @return array<string, string> what each agent has of each kind */
    private function sums(): array
    {
        $sums = [];
        foreach (AgentEntry::query()->with('agent.user')->orderBy('agent_id')->orderBy('kind')->get()->groupBy(fn (AgentEntry $entry) => "{$entry->agent->user->name} {$entry->kind->value}") as $of => $entries) {
            $sums[$of] = Money::sum(...$entries->pluck('amount'))->toString();
        }

        return $sums;
    }

    public function test_two_runs(): void
    {
        $runs = [fn () => $this->runAll(), fn () => app(AgentPayRun::class)->recent()];
        $this->travelTo($this->at('2027-01-09 13:00'));
        $this->assertSame(['ok', 'ok'], $this->both(...$runs));
        $this->assertSame(['A opening' => '7777.00', 'A share' => '2100.00'], $this->sums());
        $this->assertSame(8, AgentEntry::query()->count());
        $this->refundWhole($this->orders[6]);
        $this->assertSame(['ok', 'ok'], $this->both($runs[0], $runs[0]));
        $this->assertSame([9, '1800.00'], [AgentEntry::query()->count(), $this->sums()['A share']]);
        $this->assertSame(0, $this->runAll());
    }

    /** A list is made while the run writes: what the run wrote is in it whole, for its maker runs again first. */
    public function test_a_run_and_a_list(): void
    {
        $this->assertSame(['ok', 'ok'], $this->both(fn () => $this->runAll(), fn () => app(AgentPayouts::class)->make($this->office)));
        $payout = AgentPayout::query()->sole();
        $this->assertSame(['9877.00', 0], [$payout->gross, AgentEntry::query()->whereNull('payout_id')->count()]);

        // Given back meanwhile: the line that takes it back is free, and the payout is still its lines
        $this->refundWhole($this->orders[0]);
        $this->assertSame(['ok', 'ok'], $this->both(fn () => $this->runAll(), fn () => app(AgentPayouts::class)->reject(AgentPayoutList::query()->sole()->id, $this->office, 'Xato')));
        $this->assertSame(['ok', 'ok'], $this->both(fn () => $this->runAll(), fn () => app(AgentPayouts::class)->make($this->office)));
        $payout = AgentPayout::query()->latest('id')->firstOrFail();
        $this->assertSame($payout->gross, Money::sum(...AgentEntry::query()->where('payout_id', $payout->id)->pluck('amount'))->toString());
        $this->assertSame('1800.00', $this->sums()['A share']);
    }

    /** Whoever is first, what was delivered before the move is the one's and what came after it the other's. */
    public function test_a_run_and_a_move(): void
    {
        $this->assertSame(['ok', 'ok'], $this->both(fn () => $this->runAll(), fn () => app(AgentOffice::class)->movePlaces($this->a->id, $this->b->id, null, $this->office)));
        $this->assertSame($this->b->id, $this->place->refresh()->agent_id);
        $this->delivered($this->place, '2027-01-17 12:00:01');
        $this->runAll();
        $this->assertSame(['A opening' => '7777.00', 'A share' => '2100.00', 'B share' => '300.00'], $this->sums());
    }

    /** Either the contract is shortened and nothing of the days it lost is paid, or it was earned under and stays. */
    public function test_a_run_and_a_contract(): void
    {
        $change = fn () => AgentContracts::change($this->a->id, $this->contract->id, ['kind' => 'yatt', 'number' => 'S-1', 'starts_on' => '2027-01-01', 'ends_on' => '2027-01-04'], $this->office);
        [$run, $changed] = $this->both(fn () => $this->runAll(), $change);
        $this->assertSame('ok', $run);
        $this->assertContains($changed, ['ok', 'contract_earned']);
        $this->runAll();
        $this->assertSame($changed === 'ok' ? '600.00' : '2100.00', $this->sums()['A share']);
        $this->assertSame(0, Agents::rows(fn () => AgentEntry::query()->where('kind', AgentEntryKind::SHARE)->get()->filter(fn (AgentEntry $entry) => !$entry->contract->covers($entry->earned_on))->count()));
    }

    /** The refund's own transaction does not wait for a run, nor a run for it: what one run misses the next one takes back. */
    public function test_a_run_and_a_refund(): void
    {
        $this->runAll();
        $this->assertSame(['ok', 'ok'], $this->both(fn () => $this->runAll(), fn () => $this->refundWhole($this->orders[3])));
        $this->runAll();
        $this->assertSame([0, '1800.00'], [$this->runAll(), $this->sums()['A share']]);
        $this->assertSame('0.00', Money::of((string) AgentEntry::query()->where('order_id', $this->orders[3]->id)->sum('amount'))->toString());
    }
}
