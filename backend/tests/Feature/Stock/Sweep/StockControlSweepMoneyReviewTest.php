<?php

namespace Tests\Feature\Stock\Sweep;

use App\Domain\Pos\Costing\Sweep\CostSweeper;
use App\Domain\Pos\Stock\Control\StockCounts;
use App\Domain\Pos\Stock\Sweep\CookedVoids;
use App\Enums\StockMovementKind;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderItemCost;
use App\Models\ProductVariant;
use App\Models\StockCount;
use App\Models\StockMovement;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * A3 money review, the parts that need sold lines and the sweeper.
 *
 * S1: stock leaves the ledger up to five minutes after a payment. A count approved inside that gap would adjust for
 * a sale the ledger has not seen yet and the sweep would then deduct it a second time. So the review and the
 * approval sweep the store first.
 *
 * NIT5: the floor of the cooked-void pass is the moment of the store's first walk and never moves; lines without a
 * recipe never keep the nightly repair from the ones behind them.
 *
 * NIT6: a line paid, then voided before the sweep ever ran, is waste once and has no cost row.
 */
class StockControlSweepMoneyReviewTest extends TestCase
{
    use RefreshDatabase;
    use StockSweepFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        // Go'sht 100 000 so'm/kg; a Cheeseburger takes 150 g + 1 bun. The clock: the 14th, 12:00 UTC
        $this->setUpCostedMenu();
    }

    private function counts(): StockCounts
    {
        return app(StockCounts::class);
    }

    /** The owner counts the meat now and sends the count in. */
    private function counted(string $quantity): StockCount
    {
        $count = $this->counts()->open($this->branch, null, (string) Str::uuid(), $this->owner)['count'];
        $this->counts()->setLines($count, [['ingredient_id' => $this->meat->id, 'quantity' => $quantity, 'unit' => 'kg']], $this->owner);

        return $this->counts()->submit($count, $this->owner);
    }

    /** 10 kg of meat at 07:00, and 20 burgers (3 kg) paid at 11:58 that no sweep has seen. */
    private function soldJustBeforeTheCount(): OrderItem
    {
        $this->at('2026-12-14 07:00:00');
        $this->stockIn($this->meat, '10', '900000');
        [, [$line]] = $this->sold($this->shiftOn('2026-12-14'), [['Cheeseburger', '20', '1000000', $this->variant->id]], '2026-12-14 11:58:00');

        return $line;
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function voided(?string $sentAt, string $voidedAt, array $extra = [], ?Order $order = null): OrderItem
    {
        $order ??= $this->posOrder([]);
        $line = OrderItem::create(['order_id' => $order->id, 'product_variant_id' => $extra['product_variant_id'] ?? $this->variant->id, 'product_name' => 'Cheeseburger', 'quantity' => 2, 'unit' => 'piece', 'unit_price' => '50000', 'total_price' => '100000']);
        $line->forceFill($extra + [
            'fire_mode' => 'now', 'created_at' => Carbon::parse($sentAt ?? $voidedAt, 'UTC'), 'sent_at' => $sentAt === null ? null : Carbon::parse($sentAt, 'UTC'),
            'voided_at' => Carbon::parse($voidedAt, 'UTC'), 'kitchen_status' => 'void', 'void_reason' => 'mijoz ketdi', 'void_restock' => false,
        ])->saveQuietly();

        return $line->refresh();
    }

    private function nightly(): void
    {
        app(CostSweeper::class)->sweep((int) $this->store->id, CostSweeper::catchUpSince());
    }

    public function test_s1_approving_a_count_before_the_sweep_does_not_deduct_the_recent_sale_twice(): void
    {
        $line = $this->soldJustBeforeTheCount();
        // The shelf holds 7 kg at 12:00; the count is approved a minute later, before the five-minute sweep
        $this->at('2026-12-14 12:00:00');
        $count = $this->counted('7');
        $this->at('2026-12-14 12:01:00');
        $posted = $this->counts()->post($count, $this->owner);

        $this->assertFalse($posted['already']);
        // The approval swept first: the sale is in the ledger at its own time, and the count matches the books
        $this->assertSame([$this->meat->id => ['-3.000000', '90000.0000'], $this->bun->id => ['-20.000000', '2000.0000']], $this->moves($line));
        $this->assertSame(0, StockMovement::where('kind', StockMovementKind::ADJUST->value)->count());
        $this->assertSame('7.000000', $this->onHand($this->meat));
        $this->assertNotNull($this->costOf($line));

        // The five-minute run that follows has nothing left to take
        $this->at('2026-12-14 12:03:00');
        $this->sweep();
        $this->assertSame('7.000000', $this->onHand($this->meat));
        $this->assertCount(2, $this->moves($line));
        $this->artisan('stock:rebuild', ['--check' => true, '--store' => $this->store->id])->assertSuccessful();
    }

    public function test_s1_the_review_shows_what_the_approval_will_do_swept_first(): void
    {
        $this->soldJustBeforeTheCount();
        $this->at('2026-12-14 12:00:00');
        $count = $this->counted('6.5');
        $this->at('2026-12-14 12:01:00');

        $review = $this->counts()->review($count->fresh());
        // 10 - 3 sold = 7 expected, half a kilo short; not "3.5 kg short" against a ledger that lags
        $this->assertSame(['6.500000', '7.000000', '-0.500000'], [$review[0]['counted'], $review[0]['expected'], $review[0]['difference']]);
        $this->assertSame('7.000000', $this->onHand($this->meat));

        $this->counts()->post($count, $this->owner);
        $this->assertSame('6.500000', $this->onHand($this->meat));
        $this->assertSame(['-0.500000'], StockMovement::where('kind', StockMovementKind::ADJUST->value)->pluck('quantity')->map(fn ($q) => (string) $q)->all());
        // A posted count is read as frozen: no sweep, nothing moves
        $rows = StockMovement::count();
        $this->sold($this->shiftOn('2026-12-14'), [['Cheeseburger', '2', '100000', $this->variant->id]], '2026-12-14 12:00:30');
        $this->assertSame('-0.500000', $this->counts()->review($count->fresh())[0]['difference']);
        $this->assertTrue($this->counts()->post($count->fresh(), $this->owner)['already']);
        $this->assertSame($rows, StockMovement::count());
    }

    /** 10 kg of meat at 07:00, a sweep at 07:30 (the cooked-void pass is live), 2 burgers sent 11:50 and voided at $voidedAt. */
    private function voidedJustBeforeTheCount(string $voidedAt = '2026-12-14 11:59:00'): OrderItem
    {
        $this->at('2026-12-14 07:00:00');
        $this->stockIn($this->meat, '10', '900000');
        $this->at('2026-12-14 07:30:00');
        $this->sweep();

        return $this->voided('2026-12-14 11:50:00', $voidedAt);
    }

    public function test_r4_approving_a_count_inside_the_settle_window_does_not_deduct_a_cooked_void_twice(): void
    {
        // Cooked and voided at 11:59: 300 g of meat are gone. The shelf holds 9.7 kg when it is counted at 12:00
        $line = $this->voidedJustBeforeTheCount();
        $this->at('2026-12-14 12:00:00');
        $count = $this->counted('9.7');
        // Approved 90 s after the void: the five-minute walk would not look at it yet
        $this->at('2026-12-14 12:00:30');
        $posted = $this->counts()->post($count, $this->owner);

        $this->assertFalse($posted['already']);
        // The approval posted the void first, at its own time: the count matches the books, nothing is adjusted
        $this->assertSame([$this->meat->id => ['-0.300000', '90000.0000'], $this->bun->id => ['-2.000000', '2000.0000']], $this->moves($line, StockMovementKind::WASTE));
        $this->assertSame('2026-12-14 11:59:00', StockMovement::where('kind', StockMovementKind::WASTE->value)->where('ingredient_id', $this->meat->id)->firstOrFail()->occurred_at->format('Y-m-d H:i:s'));
        $this->assertSame(0, StockMovement::where('kind', StockMovementKind::ADJUST->value)->count());
        $this->assertSame('9.700000', $this->onHand($this->meat));

        // The settle window passes; the five-minute run and the nightly repair have nothing left to take
        $this->at('2026-12-14 12:05:00');
        $this->sweep();
        $this->nightly();
        $this->assertSame('9.700000', $this->onHand($this->meat));
        $this->assertCount(2, $this->moves($line, StockMovementKind::WASTE));
        $this->artisan('stock:rebuild', ['--check' => true, '--store' => $this->store->id])->assertSuccessful();
    }

    public function test_r4_the_review_inside_the_settle_window_shows_what_the_approval_will_do(): void
    {
        $this->voidedJustBeforeTheCount();
        $this->at('2026-12-14 12:00:00');
        $count = $this->counted('9.5');
        $this->at('2026-12-14 12:00:30');

        $review = $this->counts()->review($count->fresh());
        // 10 - 0.3 cooked and voided = 9.7 expected: 200 g short, not half a kilo
        $this->assertSame(['9.500000', '9.700000', '-0.200000'], [$review[0]['counted'], $review[0]['expected'], $review[0]['difference']]);

        $this->counts()->post($count, $this->owner);
        $this->assertSame(['-0.200000'], StockMovement::where('kind', StockMovementKind::ADJUST->value)->pluck('quantity')->map(fn ($q) => (string) $q)->all());
        $this->at('2026-12-14 12:05:00');
        $this->sweep();
        $this->assertSame('9.500000', $this->onHand($this->meat));
    }

    public function test_r4_a_void_after_the_count_and_one_voided_with_restock_stay_out_of_the_counted_figure(): void
    {
        $this->voidedJustBeforeTheCount();
        $this->at('2026-12-14 12:00:00');
        $count = $this->counted('9.7');
        // Not cooked (restock): nothing leaves. Cooked and voided 20 s after the count: it leaves on top of the count
        $restocked = $this->voided('2026-12-14 11:55:00', '2026-12-14 11:59:30', ['void_restock' => true]);
        $after = $this->voided('2026-12-14 11:55:00', '2026-12-14 12:00:20');
        $this->at('2026-12-14 12:00:40');

        $review = $this->counts()->review($count->fresh());
        $this->assertSame(['9.700000', '0.000000'], [$review[0]['expected'], $review[0]['difference']]);
        $this->counts()->post($count, $this->owner);

        $this->assertSame([], $this->moves($restocked, StockMovementKind::WASTE));
        $this->assertSame(0, StockMovement::where('kind', StockMovementKind::ADJUST->value)->count());
        foreach (['2026-12-14 12:05:00', '2026-12-14 12:10:00'] as $moment) {
            $this->at($moment);
            $this->sweep();
        }
        $this->assertCount(2, $this->moves($after, StockMovementKind::WASTE));
        // 9.7 counted, 0.3 thrown away after it
        $this->assertSame('9.400000', $this->onHand($this->meat));
        $this->artisan('stock:rebuild', ['--check' => true, '--store' => $this->store->id])->assertSuccessful();
    }

    public function test_r4_the_early_posting_leaves_the_walks_cursor_and_the_floor_alone(): void
    {
        $this->voidedJustBeforeTheCount();
        $cursor = fn () => (array) DB::table('stock_sweep_cursors')->where('store_id', $this->store->id)->first(['void_cursor_at', 'void_cursor_id', 'created_at']);
        // Voided before the pass went live for the store (07:30): never posted, by the count either
        $old = $this->voided('2026-12-14 07:10:00', '2026-12-14 07:20:00');
        $this->at('2026-12-14 12:00:00');
        $count = $this->counted('9.7');
        $this->at('2026-12-14 12:00:30');
        $this->counts()->post($count, $this->owner);

        $this->assertSame([], $this->moves($old, StockMovementKind::WASTE));
        // The walk of the approval's own sweep stopped two minutes back; the early posting did not move it further
        $this->assertSame(['void_cursor_at' => '2026-12-14 11:58:30', 'void_cursor_id' => PHP_INT_MAX, 'created_at' => '2026-12-14 07:30:00'], $cursor());
    }

    public function test_s1_a_sweep_that_fails_is_logged_and_the_approval_goes_on(): void
    {
        $this->soldJustBeforeTheCount();
        $this->at('2026-12-14 12:00:00');
        $count = $this->counted('7');
        $this->at('2026-12-14 12:01:00');

        $this->app->bind(CostSweeper::class, fn () => throw new \RuntimeException('the sweeper is down'));
        Log::spy();
        $this->assertSame('-3.000000', $this->counts()->review($count->fresh())[0]['difference']);
        $posted = $this->counts()->post($count, $this->owner);

        $this->assertFalse($posted['already']);
        $this->assertSame('7.000000', $this->onHand($this->meat));
        Log::shouldHaveReceived('warning')->withArgs(fn (string $message, array $context) => str_contains($message, 'before a stock count') && $context['store_id'] === (int) $this->store->id)->twice();
    }

    public function test_nit5_the_floor_of_a_cursor_row_without_its_creation_moment_does_not_move_with_the_walk(): void
    {
        $this->at('2026-12-11 06:00:00');
        $this->stockIn($this->meat, '10', '900000');
        // A row made before created_at existed, last written on the 14th at 10:00
        DB::table('stock_sweep_cursors')->insert(['store_id' => $this->store->id, 'void_cursor_at' => '2026-12-14 09:58:00', 'void_cursor_id' => PHP_INT_MAX, 'updated_at' => '2026-12-14 10:00:00']);
        // A void at 10:30 whose transaction committed late: the walks pass it
        $this->at('2026-12-14 12:00:00');
        $this->sweep();
        $missed = $this->voided('2026-12-14 09:30:00', '2026-12-14 10:30:00');
        $this->at('2026-12-14 12:05:00');
        $this->sweep();
        $this->assertSame([], $this->moves($missed, StockMovementKind::WASTE));

        // The row's last write is 12:05 now; the floor is still 10:00: the night repairs the line
        $row = DB::table('stock_sweep_cursors')->where('store_id', $this->store->id)->first();
        $this->assertSame(['2026-12-14 10:00:00', '2026-12-14 12:05:00'], [(string) $row->created_at, (string) $row->updated_at]);
        $this->at('2026-12-14 20:00:00');
        $this->nightly();
        $this->assertCount(2, $this->moves($missed, StockMovementKind::WASTE));
    }

    public function test_nit5_the_floor_of_a_store_without_a_ledger_row_does_not_follow_the_clock(): void
    {
        // No stock-in, no sale: the ledger is empty. The first walk: A3 goes live for the store at 12:00
        $this->sweep();
        $this->assertSame('2026-12-14 12:00:00', (string) DB::table('stock_sweep_cursors')->where('store_id', $this->store->id)->value('created_at'));
        // The store's only recipe is taken away for a while: the walks post nothing, the ledger stays empty
        $plain = ProductVariant::create(['product_id' => $this->product->id, 'name' => 'Katta', 'price' => 70000, 'stock' => 10, 'is_active' => true, 'uuid' => (string) Str::uuid()]);
        $this->voided('2026-12-14 12:30:00', '2026-12-14 13:00:00', ['product_variant_id' => $plain->id]);
        $this->at('2026-12-14 13:30:00');
        $this->sweep();
        // A void an hour after go-live whose transaction committed late: the walk has passed it
        $missed = $this->voided('2026-12-14 12:40:00', '2026-12-14 13:05:00');
        $this->assertSame(0, StockMovement::count());

        // Four nights later (more than the 72 hours a store without a ledger row is looked back): still repaired
        $this->at('2026-12-18 20:00:00');
        $this->nightly();
        $this->assertCount(2, $this->moves($missed, StockMovementKind::WASTE));
        // And never anything from before the first walk
        $before = $this->voided('2026-12-14 11:00:00', '2026-12-14 11:30:00');
        $this->at('2026-12-19 20:00:00');
        $this->nightly();
        $this->assertSame([], $this->moves($before, StockMovementKind::WASTE));
    }

    public function test_nit5_lines_without_a_recipe_do_not_starve_the_nightly_repair(): void
    {
        $this->at('2026-12-14 07:00:00');
        $this->stockIn($this->meat, '10', '900000');
        $this->at('2026-12-14 07:30:00');
        $this->sweep();

        // More voided lines of a dish without a recipe than a night's batches hold, all before the one that matters
        $plain = ProductVariant::create(['product_id' => $this->product->id, 'name' => 'Katta', 'price' => 70000, 'stock' => 10, 'is_active' => true, 'uuid' => (string) Str::uuid()]);
        $order = $this->posOrder([]);
        $template = collect($this->voided('2026-12-14 08:00:00', '2026-12-14 09:00:00', ['product_variant_id' => $plain->id], $order)->getAttributes())->except(['id'])->all();
        $many = CookedVoids::BATCH * CookedVoids::REPAIR_BATCHES + 10;
        foreach (array_chunk(array_fill(0, $many, $template), 1000) as $chunk) {
            DB::table('order_items')->insert($chunk);
        }
        $real = $this->voided('2026-12-14 08:00:00', '2026-12-14 09:30:00', [], $order);
        // The walk has passed them all (their transactions committed late)
        DB::table('stock_sweep_cursors')->where('store_id', $this->store->id)->update(['void_cursor_at' => '2026-12-14 11:58:00', 'void_cursor_id' => PHP_INT_MAX]);

        $this->at('2026-12-14 20:00:00');
        $this->nightly();

        $this->assertCount(2, $this->moves($real, StockMovementKind::WASTE));
        $this->assertSame(2, StockMovement::where('kind', StockMovementKind::WASTE->value)->count());
    }

    public function test_nit6_a_line_paid_and_voided_before_the_sweep_ever_ran_is_waste_once_and_has_no_cost_row(): void
    {
        $this->at('2026-12-14 07:00:00');
        $this->stockIn($this->meat, '10', '900000');
        $this->at('2026-12-14 07:30:00');
        $this->sweep();
        // Sent at 11:40, paid at 11:50, cancelled (the line still cooking) at 11:52; no sweep in between
        [, [$line]] = $this->sold($this->shiftOn('2026-12-14'), [['Cheeseburger', '2', '100000', $this->variant->id, [
            'fire_mode' => 'now', 'sent_at' => '2026-12-14 11:40:00', 'voided_at' => '2026-12-14 11:52:00', 'void_restock' => false, 'kitchen_status' => 'void',
        ]]], '2026-12-14 11:50:00');

        foreach (['2026-12-14 12:00:00', '2026-12-14 12:05:00'] as $moment) {
            $this->at($moment);
            $this->sweep();
        }
        $this->nightly();

        // A voided line is never costed, so it has no sale row; the cooked food left the store room as waste, once
        $this->assertSame([], $this->moves($line));
        $this->assertSame([$this->meat->id => ['-0.300000', '90000.0000'], $this->bun->id => ['-2.000000', '2000.0000']], $this->moves($line, StockMovementKind::WASTE));
        $this->assertSame(0, OrderItemCost::where('order_item_id', $line->id)->count());
        $this->assertSame('9.700000', $this->onHand($this->meat));
    }
}
