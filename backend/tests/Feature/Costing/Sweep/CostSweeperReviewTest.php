<?php

namespace Tests\Feature\Costing\Sweep;

use App\Domain\Pos\Costing\IngredientPrices;
use App\Domain\Pos\Costing\Sweep\CostSweeper;
use App\Enums\OrderStatus;
use App\Enums\RecipeTarget;
use App\Jobs\CostSoldLines;
use App\Models\Branch;
use App\Models\Order;
use App\Models\OrderBill;
use App\Models\OrderBillItem;
use App\Models\OrderItem;
use App\Models\OrderItemCost;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * A1 money review (S1, S2, S4, S8, N3, N6, N7): the sweeper is never stopped by one line, catches up after an outage,
 * costs a line added later at its own instant, and its repair run is not swallowed by the scheduled job.
 */
class CostSweeperReviewTest extends TestCase
{
    use RefreshDatabase;
    use SoldLineFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCostedMenu();
    }

    /** S1: a line whose cost does not fit the columns is written without figures; the store's other lines go on. */
    public function test_a_line_whose_cost_does_not_fit_never_stops_the_stores_sweep(): void
    {
        // The cook picked "kg" instead of "g": 150 kg of meat per burger = 15 000 000 so'm a portion
        $this->recipe(RecipeTarget::VARIANT, $this->variant->id, [[$this->meat, 150, 'kg']]);
        $this->at('2026-12-14 12:10:00');
        $shift = $this->shiftOn('2026-12-14');
        // A banquet line of 700 portions: 10.5 billion does not fit decimal(12,2)
        [, [$big]] = $this->sold($shift, [['Cheeseburger', '700', '35000000', $this->variant->id]], '2026-12-14 12:05:00');
        $this->recipe(RecipeTarget::VARIANT, $this->variant->id, [[$this->meat, 150, 'g']]);
        [, [$ok]] = $this->sold($shift, [['Cheeseburger', '1', '50000', $this->variant->id]], '2026-12-14 12:20:00');

        $this->at('2026-12-14 12:30:00');
        $done = DB::transaction(fn () => $this->sweep());

        $this->assertSame([2, 1, 1], [$done['lines'], $done['costed'], $done['partial']]);
        $this->assertSame(['costed', '15000.0000', '0.00', '15000.00'], $this->costOf($ok));
        // Never a figure that is not the line's cost: no cost at all, and the revenue is shown as not covered
        $this->assertSame(['partial', null, '0.00', null], $this->costOf($big));
        $this->assertSame(0, $this->sweep()['lines']);
    }

    /** S2: the worker was down longer than the lookback: the daily catch-up run costs what the five-minute runs passed. */
    public function test_the_daily_catch_up_costs_what_an_outage_left_behind(): void
    {
        [, [$old]] = $this->sold($this->shiftOn('2026-12-11', null, '2026-12-11 04:00:00', '2026-12-11 18:00:00'), [['Cheeseburger', '2', '100000', $this->variant->id]], '2026-12-11 08:00:00');
        // Sold before the recipe existed (2026-12-10 06:00)
        [, [$before]] = $this->sold($this->shiftOn('2026-12-09', null, '2026-12-09 04:00:00', '2026-12-09 18:00:00'), [['Cheeseburger', '1', '50000', $this->variant->id]], '2026-12-09 08:00:00');

        $this->at('2026-12-17 12:00:00');
        $this->assertSame(0, $this->sweep()['lines']);

        $this->artisan('costing:sweep', ['--catch-up' => true, '--sync' => true])->assertSuccessful();
        $this->assertSame(['costed', '17000.0000', '0.00', '34000.00'], $this->costOf($old));
        $this->assertSame(['no_recipe', null, '0.00', null], $this->costOf($before));

        // Queued once a day, with the window written out (so the job is not the five-minute one)
        Queue::fake();
        $this->artisan('costing:sweep', ['--catch-up' => true])->assertSuccessful();
        Queue::assertPushed(CostSoldLines::class, fn (CostSoldLines $job) => $job->from === '2026-11-12 00:00:00' && $job->uniqueId() !== (string) $this->store->id);
        $events = array_values(array_filter(app(Schedule::class)->events(), fn ($event) => str_contains((string) $event->command, 'costing:sweep --catch-up')));
        $this->assertCount(1, $events);
        $this->assertSame(CostSweeper::CATCH_UP_DAYS, 35);
    }

    /** S4: a line added later to an order that was opened offline is costed at its own instant. */
    public function test_a_line_added_later_to_an_offline_order_is_costed_at_its_own_instant(): void
    {
        $shift = $this->shiftOn('2026-12-14');
        // Taken offline at 07:00, synced 07:30. Meat gets dearer at 12:00; one more burger is added at 12:30
        [$bill, [$first]] = $this->sold($shift, [['Cheeseburger', '1', '50000', $this->variant->id]], '2026-12-14 07:30:00', ['offline_created_at' => '2026-12-14 07:00:00']);
        app(IngredientPrices::class)->set($this->meat, '120000');
        $late = OrderItem::create(['order_id' => $bill->order_id, 'product_variant_id' => $this->variant->id, 'product_name' => 'Cheeseburger', 'quantity' => 1, 'unit' => 'piece', 'unit_price' => '50000', 'total_price' => '50000']);
        OrderItem::whereKey($late->id)->update(['created_at' => '2026-12-14 12:30:00']);
        OrderBillItem::create(['bill_id' => $bill->id, 'order_item_id' => $late->id, 'quantity' => 1, 'amount' => '50000', 'discount_amount' => '0']);

        $this->at('2026-12-14 13:00:00');
        $this->sweep();

        $this->assertSame(['17000.00', '2026-12-14 07:00:00'], [$this->costOf($first)[3], OrderItemCost::findOrFail($first->id)->sold_at->toDateTimeString()]);
        $this->assertSame(['20000.00', '2026-12-14 12:30:00'], [$this->costOf($late)[3], OrderItemCost::findOrFail($late->id)->sold_at->toDateTimeString()]);

        // The line came with the sync (seconds after its order): the till's clock; later: its own
        $this->assertSame('2026-12-14 07:00:00', CostSweeper::instant('2026-12-14 07:30:04', '2026-12-14 07:00:00', '2026-12-14 07:30:00')->toDateTimeString());
        $this->assertSame('2026-12-14 07:45:00', CostSweeper::instant('2026-12-14 07:45:00', '2026-12-14 07:00:00', '2026-12-14 07:30:00')->toDateTimeString());
    }

    /** S8, N7: a repair by hand is queued although the scheduled job of the store waits in the queue. */
    public function test_a_repair_is_queued_beside_the_scheduled_job(): void
    {
        Queue::fake();
        $this->artisan('costing:sweep')->assertSuccessful();
        // (the scheduled job was never run here: it still holds the store's lock)
        $this->artisan('costing:sweep', ['--store' => $this->store->id, '--from' => '2026-12-01'])
            ->expectsOutputToContain('1 store(s) queued')->assertSuccessful();
        Queue::assertPushed(CostSoldLines::class, 2);
        Queue::assertPushed(CostSoldLines::class, fn (CostSoldLines $job) => $job->from === '2026-12-01 00:00:00');

        // The very same repair again is refused by its lock, and the command says so
        $this->artisan('costing:sweep', ['--store' => $this->store->id, '--from' => '2026-12-01'])
            ->expectsOutputToContain('0 store(s) queued, 1 already waiting')->assertSuccessful();
        Queue::assertPushed(CostSoldLines::class, 2);

        // A queue that is down for an hour holds one job per store, not one every ten minutes
        $this->assertSame(3600, (new CostSoldLines($this->store->id))->uniqueFor);
    }

    /** N3: the online lines the profit report counts are the ones the sweeper costs (DayReport::onlineScopes). */
    public function test_an_online_order_the_report_counts_is_costed_also_with_an_unpaid_bill(): void
    {
        $order = $this->makeOrder(OrderStatus::DELIVERED, ['channel' => 'telegram', 'total_price' => '50000']);
        Order::whereKey($order->id)->update(['created_at' => '2026-12-14 09:00:00']);
        $line = OrderItem::create(['order_id' => $order->id, 'product_variant_id' => $this->variant->id, 'product_name' => 'Cheeseburger', 'quantity' => 1, 'unit' => 'piece', 'unit_price' => '50000', 'total_price' => '50000']);
        OrderItem::whereKey($line->id)->update(['created_at' => '2026-12-14 09:00:00']);
        // A bill somebody printed at the till and never took money on: the order is still an online one for the reports
        $bill = OrderBill::create(['store_id' => $this->store->id, 'branch_id' => $this->branch->id, 'order_id' => $order->id, 'number' => 1, 'status' => 'printed', 'subtotal' => '50000', 'total' => '50000', 'basis' => 'x']);
        OrderBillItem::create(['bill_id' => $bill->id, 'order_item_id' => $line->id, 'quantity' => 1, 'amount' => '50000', 'discount_amount' => '0']);

        $this->sweep();
        $this->assertSame(['costed', '17000.0000', '0.00', '17000.00'], $this->costOf($line));
        $totals = $this->ask($this->owner, '/owner/reports/profit?from=2026-12-14&to=2026-12-14')->assertOk()->json('data.totals');
        $this->assertSame(['50000.00', '17000.00', '0.00'], [$totals['revenue'], $totals['cost'], $totals['uncosted']['pending']]);
    }

    /** N6: an online order has no business day: the cost row takes the branch's business day, not the calendar date. */
    public function test_an_online_line_takes_the_business_day_of_its_branch(): void
    {
        Branch::whereKey($this->branch->id)->update(['business_day_starts_at' => '06:00:00']);
        $order = $this->makeOrder(OrderStatus::DELIVERED, ['channel' => 'telegram', 'total_price' => '50000', 'branch_id' => $this->branch->id]);
        // 22:00 UTC is 03:00 in Tashkent on the 15th: before the day's start, still the 14th
        Order::whereKey($order->id)->update(['created_at' => '2026-12-14 22:00:00', 'business_date' => null]);
        $line = OrderItem::create(['order_id' => $order->id, 'product_variant_id' => $this->variant->id, 'product_name' => 'Cheeseburger', 'quantity' => 1, 'unit' => 'piece', 'unit_price' => '50000', 'total_price' => '50000']);
        OrderItem::whereKey($line->id)->update(['created_at' => '2026-12-14 22:00:00']);

        $this->at('2026-12-15 06:00:00');
        $this->sweep();
        $this->assertSame('2026-12-14', OrderItemCost::findOrFail($line->id)->business_date->toDateString());
    }
}
