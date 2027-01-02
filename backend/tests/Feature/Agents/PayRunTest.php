<?php

namespace Tests\Feature\Agents;

use App\Domain\Agents\Models\Agent;
use App\Domain\Agents\Models\AgentPlace;
use App\Domain\Agents\Pay\AgentPayRun;
use App\Domain\Agents\Pay\KeptCommission;
use App\Domain\Agents\Pay\Models\AgentContract;
use App\Domain\Agents\Pay\Models\AgentEntry;
use App\Domain\Agents\Pay\Models\AgentPayTerm;
use App\Models\Order;
use App\Services\Finance\LedgerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** The share of what RIZQIM kept: written by a run from the ledgers, never from the path of an order. */
class PayRunTest extends TestCase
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
        // Without an opening: these are about the shares
        $this->typeTerms(['opening_sum' => null]);
    }

    public function test_a_share_of_the_commission_kept_is_written_once(): void
    {
        $order = $this->delivered($this->place, '2027-01-12 12:00', '1235.50');
        $this->assertSame([1, 0, 0], [$this->runAll(), $this->runAll(), app(AgentPayRun::class)->recent()]);

        $this->assertSame(['A 371 2027-01-12 2027-01'], $this->lines(), '370.65, half up');
        $entry = AgentEntry::query()->sole();
        $this->assertSame(["share:{$order->id}:1", $this->contract->id, $this->place->id, $order->id, '30.00', ['kept' => '1235.50'], null], [
            $entry->op_id, $entry->contract_id, $entry->place_id, $entry->order_id, $entry->percent, $entry->facts, $entry->payout_id,
        ]);
    }

    /** However many there are, a page of them is held at a time; together they are all of them, each once. */
    public function test_orders_are_read_page_by_page(): void
    {
        $orders = array_map(fn (int $day): int => $this->delivered($this->place, "2027-01-{$day} 12:00")->id, range(12, 18));
        $stores = [$this->place->id => $this->storeOf($this->place)->id];
        $pages = fn (int $size): array => array_map(fn (Collection $page) => $page->pluck('id')->all(), iterator_to_array(KeptCommission::unsettled($stores, null, $size), false));
        $this->assertSame([array_slice($orders, 0, 3), array_slice($orders, 3, 3), [$orders[6]]], $pages(3));
        $this->assertSame([$orders, []], $pages(7));
        $this->assertSame([$orders], $pages(8));
        $this->assertSame(7, $this->runAll());
        $this->assertSame([[], [], []], $pages(3));
        $this->refundWhole(Order::query()->findOrFail($orders[4]));
        $this->assertSame([[], [$orders[4]], []], $pages(3));
    }

    /** The restaurant was there before the agent's visit, or was tried out: what it sold until the opening is nobody's. */
    public function test_an_order_delivered_before_the_opening_brings_nothing(): void
    {
        $this->delivered($this->place, '2027-01-11 09:59:59');
        $this->delivered($this->place, '2027-01-11 10:00:00');
        $this->assertSame(1, $this->runAll());
    }

    /** Compiling such queries takes PostgreSQL longer than running them. */
    public function test_no_query_of_a_run_is_compiled(): void
    {
        $this->delivered($this->place, '2027-01-12 12:00');
        $jit = [];
        DB::listen(function ($query) use (&$jit) {
            if (str_contains($query->sql, 'pg_advisory_xact_lock') || str_contains($query->sql, 'SET LOCAL jit')) {
                $jit[] = $query->sql;
            }
        });
        $this->runAll();
        $off = 'SET LOCAL jit = off';
        $this->assertSame([2, 4], [count(array_keys($jit, $off, true)), count($jit)], 'the places, and the floors');
    }

    /** The day, its contract and its terms are Tashkent's; the months of a new place are counted from the moment it was opened. */
    public function test_the_second_of_the_delivery_decides(): void
    {
        $this->delivered($this->place, '2027-01-31 23:59:59');
        $this->delivered($this->place, '2027-02-01 00:00:00');
        $this->delivered($this->place, '2027-03-11 09:59:59');
        $this->delivered($this->place, '2027-03-11 10:00:00');
        $this->runAll();
        $this->assertSame(['A 300 2027-01-31 2027-01', 'A 300 2027-02-01 2027-02', 'A 300 2027-03-11 2027-03', 'A 200 2027-03-11 2027-03'], $this->lines());
    }

    public function test_nothing_without_a_contract_and_all_of_it_once_it_is_typed(): void
    {
        $this->contract->update(['ends_on' => '2027-01-20']);
        foreach (['2027-01-20 23:59:59', '2027-01-21 00:00:00', '2027-02-02 12:00'] as $at) {
            $this->delivered($this->place, $at);
        }
        $this->assertSame([1, 0], [$this->runAll(), $this->runAll()]);

        $this->travelTo($this->at('2027-04-01 12:00'));
        $late = $this->makeContract($this->agent, ['kind' => 'gpx', 'starts_on' => '2027-02-01']);
        $this->assertSame(1, $this->runAll());
        $this->assertSame(['A 300 2027-01-20 2027-01', 'A 300 2027-02-02 2027-02'], $this->lines(), 'dated by the delivery');
        $this->assertSame($late->id, AgentEntry::query()->latest('id')->value('contract_id'));
    }

    public function test_nothing_while_a_term_is_not_typed_or_the_agents_are_off(): void
    {
        $this->delivered($this->place, '2027-02-02 12:00');
        AgentPayTerm::query()->create(['key' => 'share_later', 'value' => null, 'from_month' => '2027-02-01']);
        $this->assertSame(0, $this->runAll());
        config(['agents.enabled' => false]);
        AgentPayTerm::query()->create(['key' => 'share_later', 'value' => '20', 'from_month' => '2027-02-01']);
        $this->assertSame([0, 0], [$this->runAll(), app(AgentPayRun::class)->recent()]);
        config(['agents.enabled' => true]);
        $this->assertSame(1, $this->runAll(), 'switching on fills the gap');
    }

    /** What the customer's order brought RIZQIM nothing of brings the agent nothing either. */
    public function test_an_order_without_commission_or_not_delivered_or_of_another_store_has_no_share(): void
    {
        $this->delivered($this->place, '2027-01-12 12:00', '0');
        $this->placed($this->place, '2027-01-12 12:00');
        $this->delivered($this->place, '2027-01-12 12:00', '1');
        $alone = $this->openedPlace($this->agent, '2027-01-11 10:00');
        $order = $this->delivered($alone, '2027-01-12 12:00');
        $alone->update(['released_at' => now(), 'release_reason' => 'given_up']);
        $this->assertSame(0, $this->runAll());
        $this->assertSame([], $this->lines());
        $alone->update(['released_at' => null, 'release_reason' => null]);
        $this->assertSame(1, $this->runAll());
        $this->assertSame($order->id, AgentEntry::query()->sole()->order_id);
    }

    /** A booking that failed at the delivery is made later (F4): the run finds it by its ledger row, and dates it by the delivery. */
    public function test_a_commission_booked_late_is_found_by_the_next_run(): void
    {
        $order = $this->placed($this->place, '2027-01-12 12:00');
        $this->deliver($order, booked: false);
        $this->assertSame(0, $this->runAll());
        $this->travelTo($this->at('2027-02-20 12:00'));
        app(LedgerService::class)->processOrderDelivered($order->refresh());
        $this->assertSame(1, app(AgentPayRun::class)->recent());
        $this->assertSame(['A 300 2027-01-12 2027-01'], $this->lines());
    }

    public function test_the_short_run_reads_the_last_days_only(): void
    {
        $this->delivered($this->place, '2027-01-12 12:00');
        $this->travelTo($this->at('2027-01-15 12:00:01'));
        $this->assertSame([0, 1], [app(AgentPayRun::class)->recent(), $this->runAll()]);
        $this->delivered($this->place, '2027-01-16 12:00');
        $this->travelTo($this->at('2027-01-19 11:59:59'));
        $this->assertSame(1, app(AgentPayRun::class)->recent());
    }

    public function test_the_lock_is_held_by_a_transaction(): void
    {
        $this->app['db']->rollBack();
        try {
            $this->expectException(\LogicException::class);
            AgentPayRun::lock();
        } finally {
            $this->app['db']->beginTransaction();
        }
    }
}
