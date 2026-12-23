<?php

namespace Tests\Feature\Stock\Sweep;

use App\Domain\Pos\Costing\Reports\ProfitGroupBy;
use App\Domain\Pos\Costing\Reports\ProfitReport;
use App\Domain\Pos\Costing\Sweep\CostSweeper;
use App\Domain\Pos\Stock\Sweep\CookedVoids;
use App\Domain\Pos\Stock\Sweep\StockSweep;
use App\Enums\RecipeTarget;
use App\Enums\StockMovementKind;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderItemCost;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Tests\Concerns\AsSchemaOwner;
use Tests\TestCase;

/**
 * A3 (F2, design D6 and 3.4): a line that reached the kitchen and was voided before it was paid is cooked food
 * nobody paid for. The fourth pass of the sweep posts its ingredients as `waste` rows (source order_item, seq 0) at
 * the moment of the void, by the recipes in force when the line was SENT. It walks forward from a durable cursor
 * (stock_sweep_cursors), the nightly run repairs what the cursor missed, and it writes no cost row: the profit
 * report never hears of it.
 */
class CookedVoidSweepTest extends TestCase
{
    use RefreshDatabase;
    use StockSweepFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        // Go'sht 100 000 so'm/kg, bulochka 2 000 so'm/dona; a Cheeseburger takes 150 g + 1 bun. Clock: the 14th, 12:00
        $this->setUpCostedMenu();
        // A3 went live for the store on the 14th at 07:30: the first walk made its cursor row (CookedVoidGoLiveTest)
        $this->at('2026-12-14 07:30:00');
        app(StockSweep::class)->cookedVoids((int) $this->store->id);
        $this->at('2026-12-14 12:00:00');
    }

    /**
     * A till line of an open (unpaid) order: created and sent at the given UTC moments, voided at $voidedAt.
     *
     * @param  array<string, mixed>  $extra  order_items columns
     */
    private function voided(?string $sentAt, ?string $voidedAt, array $extra = [], ?Order $order = null, string $quantity = '2'): OrderItem
    {
        $order ??= $this->posOrder([]);
        $line = OrderItem::create(['order_id' => $order->id, 'product_variant_id' => $this->variant->id, 'product_name' => 'Cheeseburger', 'quantity' => $quantity, 'unit' => 'piece', 'unit_price' => '50000', 'total_price' => '100000']);
        $line->forceFill($extra + [
            'fire_mode' => 'now',
            'created_at' => Carbon::parse($sentAt ?? $voidedAt ?? '2026-12-14 08:00:00', 'UTC'),
            'sent_at' => $sentAt === null ? null : Carbon::parse($sentAt, 'UTC'),
            'voided_at' => $voidedAt === null ? null : Carbon::parse($voidedAt, 'UTC'),
            'kitchen_status' => $voidedAt === null ? 'sent' : 'void',
            'void_reason' => $voidedAt === null ? null : 'mijoz ketdi',
        ])->saveQuietly();

        return $line->refresh();
    }

    /** @return array<int, array{0: string, 1: string|null}> */
    private function waste(OrderItem $line): array
    {
        return $this->moves($line, StockMovementKind::WASTE);
    }

    /** @return array{0: string|null, 1: int|null}|null */
    private function cursor(): ?array
    {
        $row = DB::table('stock_sweep_cursors')->where('store_id', $this->store->id)->first();

        return $row === null ? null : [$row->void_cursor_at === null ? null : (string) $row->void_cursor_at, $row->void_cursor_id === null ? null : (int) $row->void_cursor_id];
    }

    /** The opening balance of the meat, typed on the 14th at 07:00 (the store's ledger is live from then). */
    private function openingMeat(): void
    {
        $this->at('2026-12-14 07:00:00');
        $this->stockIn($this->meat, '10', '900000');
        $this->at('2026-12-14 12:00:00');
    }

    private function wasteRows(): int
    {
        return DB::table('stock_movements')->where('kind', StockMovementKind::WASTE->value)->count();
    }

    public function test_a_sent_line_voided_unpaid_is_posted_as_waste_at_the_void_by_the_recipe_of_the_send(): void
    {
        $this->openingMeat();
        // Sent at 08:10 with the 150 g recipe; the recipe grows at 08:30; the guest leaves at 09:00
        $line = $this->voided('2026-12-14 08:10:00', '2026-12-14 09:00:00');
        $this->at('2026-12-14 08:30:00');
        $this->recipe(RecipeTarget::VARIANT, $this->variant->id, [[$this->meat, 200, 'g'], [$this->bun, 1, 'piece']]);
        $this->at('2026-12-14 12:00:00');

        $this->sweep();

        // 2 x (150 g + 1 bun): the meat at the branch's average (90 000), the bun at its journal price
        $this->assertSame([$this->meat->id => ['-0.300000', '90000.0000'], $this->bun->id => ['-2.000000', '2000.0000']], $this->waste($line));
        $row = DB::table('stock_movements')->where('source_type', 'order_item')->where('source_id', $line->id)->where('ingredient_id', $this->meat->id)->first();
        $this->assertSame(['waste', 'order_item', 0, '2026-12-14 09:00:00', '2026-12-14 12:00:00', '9.700000', null, null], [
            $row->kind, $row->source_type, (int) $row->seq, (string) $row->occurred_at, (string) $row->posted_at, (string) $row->quantity_after, $row->amount, $row->avg_cost_after,
        ]);
        $this->assertSame(['9.700000', '-2.000000'], [$this->onHand($this->meat), $this->onHand($this->bun)]);
        // No sale row, no cost row: the line was never sold
        $this->assertSame([], $this->moves($line));
        $this->assertSame(0, OrderItemCost::count());

        // A rerun writes nothing
        $this->at('2026-12-14 12:05:00');
        $this->sweep();
        $this->assertSame(2, $this->wasteRows());
        $this->assertSame('9.700000', $this->onHand($this->meat));
        $this->artisan('stock:rebuild', ['--check' => true, '--store' => $this->store->id])->assertSuccessful();
    }

    public function test_a_line_that_never_reached_the_kitchen_an_online_line_and_a_live_line_post_nothing(): void
    {
        $this->openingMeat();
        $unsent = $this->voided(null, '2026-12-14 09:00:00');
        // An online order's line has no fire_mode: a cancelled online order is not known to be cooked
        $online = $this->voided('2026-12-14 08:10:00', '2026-12-14 09:00:00', ['fire_mode' => null]);
        $live = $this->voided('2026-12-14 08:10:00', null);
        // An order without a branch keeps no stock
        $branchless = $this->voided('2026-12-14 08:10:00', '2026-12-14 09:00:00', [], $this->posOrder([], ['branch_id' => null]));

        $this->sweep();

        foreach ([$unsent, $online, $live, $branchless] as $line) {
            $this->assertSame([], $this->waste($line));
        }
        $this->assertSame(0, $this->wasteRows());
        $this->assertSame('10.000000', $this->onHand($this->meat));
    }

    /**
     * Design 3.4, "restocked lines" (supervisor's decision): the void writes order_items.void_restock beside
     * voided_at. True — the manager voided the sent line with restock ("it was not cooked yet"): nothing was used, the
     * line gives nothing. False — it was cooked: waste. Null — a line voided before the column existed: waste, the
     * rule this pass had before. stock_taken says nothing either way (it is null for every variant that is not under
     * the variant stock counter).
     */
    public function test_a_sent_line_voided_with_restock_gives_nothing_and_one_without_the_mark_is_waste(): void
    {
        $this->openingMeat();
        $restocked = $this->voided('2026-12-14 08:10:00', '2026-12-14 09:00:00', ['void_restock' => true, 'stock_taken' => null]);
        $cooked = $this->voided('2026-12-14 08:10:00', '2026-12-14 09:01:00', ['void_restock' => false, 'stock_taken' => null]);
        $unmarked = $this->voided('2026-12-14 08:10:00', '2026-12-14 09:02:00', ['void_restock' => null, 'stock_taken' => '2.000']);

        $this->sweep();

        $this->assertSame([], $this->waste($restocked));
        $this->assertSame('-0.300000', $this->waste($cooked)[$this->meat->id][0]);
        $this->assertSame('-0.300000', $this->waste($unmarked)[$this->meat->id][0]);
        // Two lines of 300 g left the store room, the restocked one did not
        $this->assertSame('9.400000', $this->onHand($this->meat));

        // The nightly run does not take the restocked line either
        app(CostSweeper::class)->sweep((int) $this->store->id, CostSweeper::catchUpSince());
        $this->assertSame([], $this->waste($restocked));
        $this->assertSame(4, $this->wasteRows());
    }

    public function test_a_combo_voided_with_restock_gives_nothing_whatever_its_parts_say(): void
    {
        $order = $this->posOrder([]);
        $combo = $this->makeVariant($this->makeProduct('Kombo'), '60000');
        $comboLine = $this->voided('2026-12-14 08:20:00', '2026-12-14 09:05:00', ['product_variant_id' => $combo->id, 'void_restock' => true], $order);
        $this->voided('2026-12-14 08:20:00', '2026-12-14 09:05:00', ['combo_parent_id' => $comboLine->id, 'void_restock' => true], $order);

        $this->sweep();

        $this->assertSame(0, $this->wasteRows());
    }

    public function test_a_qozon_portion_gives_its_modifiers_only_and_a_combo_what_its_sent_parts_take(): void
    {
        $osh = $this->makeProduct('Osh', ['batch_tracked' => true]);
        $portion = $this->makeVariant($osh, '40000');
        $fries = $this->makeVariant($this->makeProduct('Fri'), '15000');
        $combo = $this->makeVariant($this->makeProduct('Kombo'), '60000');
        $group = $this->makeGroup("Qo'shimcha", ["Qo'shimcha go'sht" => '10000']);
        $extra = $this->modifier($group, "Qo'shimcha go'sht");
        $this->at('2026-12-10 07:00:00');
        $potato = $this->ingredient('Kartoshka', 'kg', '5000');
        $this->recipe(RecipeTarget::PRODUCT, $osh->id, [[$this->meat, 10, 'kg']], 50);
        $this->recipe(RecipeTarget::VARIANT, $fries->id, [[$potato, 200, 'g']]);
        $this->recipe(RecipeTarget::MODIFIER, $extra->id, [[$this->meat, 50, 'g']]);
        $this->at('2026-12-14 12:00:00');
        $batch = $this->qozon($osh, null, '50', '2026-12-14 06:00:00');

        // The portion came from the qozon (its ingredients left when it was filled): only the extra meat is waste
        $fromQozon = $this->voided('2026-12-14 08:10:00', '2026-12-14 09:00:00', [
            'product_variant_id' => $portion->id, 'batch_id' => $batch->id, 'batch_quantity' => '2', 'modifiers' => [['id' => $extra->id, 'quantity' => 1]],
        ]);
        // A combo: the parent carries the sum of its parts' kitchen lines; a part that was never sent was not cooked
        $order = $this->posOrder([]);
        $comboLine = $this->voided('2026-12-14 08:20:00', '2026-12-14 09:05:00', ['product_variant_id' => $combo->id], $order);
        $part = fn (int $variantId, string $name, ?string $sentAt) => $this->voided($sentAt, '2026-12-14 09:05:00', ['product_variant_id' => $variantId, 'product_name' => $name, 'combo_parent_id' => $comboLine->id], $order);
        $burgerPart = $part($this->variant->id, 'Cheeseburger', '2026-12-14 08:20:00');
        $friesPart = $part($fries->id, 'Fri', '2026-12-14 08:20:00');
        $unsentPart = $part($fries->id, 'Fri', null);

        $this->sweep();

        // 2 portions x 50 g of extra meat
        $this->assertSame([$this->meat->id => ['-0.100000', '100000.0000']], $this->waste($fromQozon));
        // 2 burgers (300 g + 2 buns) and 2 fries (400 g of potato); the unsent fries are not in it
        $this->assertSame([
            $this->meat->id => ['-0.300000', '100000.0000'], $this->bun->id => ['-2.000000', '2000.0000'], $potato->id => ['-0.400000', '5000.0000'],
        ], $this->waste($comboLine));
        // The parts themselves are never posted
        foreach ([$burgerPart, $friesPart, $unsentPart] as $child) {
            $this->assertSame([], $this->waste($child));
        }
    }

    public function test_a_line_without_a_recipe_writes_nothing_and_the_cursor_still_moves_past_it(): void
    {
        $tea = $this->makeVariant($this->makeProduct('Choy'), '5000');
        $noRecipe = $this->voided('2026-12-14 09:00:00', '2026-12-14 09:30:00', ['product_variant_id' => $tea->id, 'product_name' => 'Choy']);
        // The go-live walk made the row and has not looked at a line yet
        $this->assertSame([null, null], $this->cursor());

        $this->sweep();

        $this->assertSame(0, $this->ledgerRows());
        // Not a full batch: the cursor stands at the end of what was looked at (now - 2 minutes)
        $this->assertSame(['2026-12-14 11:58:00', PHP_INT_MAX], $this->cursor());

        // A later void is found from there, the earlier line is not read again
        $burger = $this->voided('2026-12-14 12:00:00', '2026-12-14 12:01:00');
        $read = [];
        $this->at('2026-12-14 12:10:00');
        DB::listen(function ($query) use (&$read) {
            if (str_contains($query->sql, '"order_items" as "oi"') && str_contains($query->sql, '"voided_at" >')) {
                $read[] = $query->bindings;
            }
        });
        $this->sweep();
        DB::getEventDispatcher()->forget(\Illuminate\Database\Events\QueryExecuted::class);
        $this->assertCount(1, $read);
        $this->assertContains('2026-12-14 11:58:00', $read[0]);
        $this->assertSame('-0.300000', $this->waste($burger)[$this->meat->id][0]);
        $this->assertSame([], $this->waste($noRecipe));
        $this->assertSame(['2026-12-14 12:08:00', PHP_INT_MAX], $this->cursor());
    }

    public function test_a_void_of_the_last_two_minutes_waits_for_the_next_run(): void
    {
        // A void commits within its request: the last two minutes are left to settle
        $fresh = $this->voided('2026-12-14 11:50:00', '2026-12-14 11:59:00');
        $this->sweep();
        $this->assertSame([], $this->waste($fresh));

        $this->at('2026-12-14 12:05:00');
        $this->sweep();
        $this->assertCount(2, $this->waste($fresh));
    }

    public function test_a_full_batch_leaves_the_cursor_on_its_last_line_and_the_next_run_goes_on(): void
    {
        $order = $this->posOrder([]);
        $lines = [];
        foreach (range(1, CookedVoids::BATCH + 3) as $n) {
            $lines[] = $this->voided('2026-12-14 08:00:00', '2026-12-14 09:00:00', [], $order, '1');
        }

        $this->sweep();
        $this->assertSame(CookedVoids::BATCH * 2, $this->wasteRows());
        $this->assertSame(['2026-12-14 09:00:00', (int) $lines[CookedVoids::BATCH - 1]->id], $this->cursor());

        $this->at('2026-12-14 12:05:00');
        $this->sweep();
        $this->assertSame((CookedVoids::BATCH + 3) * 2, $this->wasteRows());
        $this->assertSame(['2026-12-14 12:03:00', PHP_INT_MAX], $this->cursor());
        $this->artisan('stock:rebuild', ['--check' => true, '--store' => $this->store->id])->assertSuccessful();
    }

    public function test_the_nightly_run_repairs_a_line_the_cursor_walked_past(): void
    {
        $this->sweep();
        $this->assertSame(['2026-12-14 11:58:00', PHP_INT_MAX], $this->cursor());
        // Its transaction committed late: the row carries a voided_at the cursor is already past
        $late = $this->voided('2026-12-14 11:40:00', '2026-12-14 11:50:00');

        $this->at('2026-12-14 12:10:00');
        $this->sweep();
        $this->assertSame([], $this->waste($late), 'the five-minute run walks forward only');

        // The catch-up run (costing:sweep --catch-up) reads the window again
        app(CostSweeper::class)->sweep((int) $this->store->id, CostSweeper::catchUpSince());
        $this->assertSame([$this->meat->id => ['-0.300000', '100000.0000'], $this->bun->id => ['-2.000000', '2000.0000']], $this->waste($late));
        $cursor = $this->cursor();

        // Again: nothing more, and the repair never moves the cursor
        app(CostSweeper::class)->sweep((int) $this->store->id, CostSweeper::catchUpSince());
        $this->assertSame(2, $this->wasteRows());
        $this->assertSame($cursor, $this->cursor());
    }

    public function test_a_void_from_before_the_ledger_went_live_is_ignored(): void
    {
        $before = $this->voided('2026-12-13 08:00:00', '2026-12-13 09:00:00');
        // The store's first posting: the opening balance typed on the 14th at 10:00
        $this->at('2026-12-14 10:00:00');
        $this->stockIn($this->meat, '10', '900000');
        $after = $this->voided('2026-12-14 10:10:00', '2026-12-14 10:30:00');
        $this->at('2026-12-14 12:00:00');

        $this->sweep();
        app(CostSweeper::class)->sweep((int) $this->store->id, CostSweeper::catchUpSince());

        $this->assertSame([], $this->waste($before));
        $this->assertCount(2, $this->waste($after));
        $this->assertSame('9.700000', $this->onHand($this->meat));
    }

    public function test_a_line_that_was_sold_and_deducted_keeps_its_sale_row_and_is_not_waste(): void
    {
        $shift = $this->shiftOn('2026-12-14');
        [, [$sold]] = $this->sold($shift, [['Cheeseburger', '2', '100000', $this->variant->id, ['fire_mode' => 'now', 'sent_at' => '2026-12-14 08:01:00']]], '2026-12-14 08:00:00');
        $this->sweep();
        $this->assertCount(2, $this->moves($sold));

        // Voided after it was paid and deducted, although it was sent: it stays a sale (A2 rule)
        $sold->forceFill(['voided_at' => Carbon::parse('2026-12-14 12:01:00', 'UTC'), 'void_reason' => 'xato'])->saveQuietly();
        $this->at('2026-12-14 12:10:00');
        $this->sweep();
        app(CostSweeper::class)->sweep((int) $this->store->id, CostSweeper::catchUpSince());

        $this->assertSame([], $this->waste($sold));
        $this->assertCount(2, $this->moves($sold));
        $this->assertSame([], $this->moves($sold, StockMovementKind::RETURN));
    }

    public function test_a_failing_pass_is_logged_and_the_lines_are_still_costed(): void
    {
        [, [$burger]] = $this->sold($this->shiftOn('2026-12-14'), [['Cheeseburger', '2', '100000', $this->variant->id]], '2026-12-14 08:00:00');
        $this->voided('2026-12-14 08:10:00', '2026-12-14 09:00:00');
        $this->app->bind(CookedVoids::class, fn () => throw new \RuntimeException('the cooked voids are down'));
        Log::spy();

        $done = $this->sweep();

        $this->assertSame(1, $done['costed']);
        $this->assertSame(['costed', '17000.0000', '0.00', '34000.00'], $this->costOf($burger));
        $this->assertCount(2, $this->moves($burger));
        $this->assertSame(0, $this->wasteRows());
        Log::shouldHaveReceived('error')->withArgs(fn (string $message, array $context = []) => str_contains($message, 'cooked voids') && $context['store_id'] === $this->store->id)->once();
    }

    #[AsSchemaOwner]
    public function test_a_posting_the_database_refuses_is_left_and_the_other_lines_and_the_cursor_go_on(): void
    {
        $fries = $this->makeVariant($this->makeProduct('Fri'), '15000');
        $this->at('2026-12-10 07:00:00');
        $potato = $this->ingredient('Kartoshka', 'kg', '5000');
        $this->recipe(RecipeTarget::VARIANT, $fries->id, [[$potato, 200, 'g']]);
        $this->at('2026-12-14 12:00:00');
        $first = $this->voided('2026-12-14 08:10:00', '2026-12-14 09:00:00');
        $refused = $this->voided('2026-12-14 08:10:00', '2026-12-14 09:01:00', ['product_variant_id' => $fries->id, 'product_name' => 'Fri']);
        $last = $this->voided('2026-12-14 08:10:00', '2026-12-14 09:02:00');
        // A trigger of this test alone: the ledger refuses every row of the potato (rolled back with the test)
        DB::unprepared("CREATE FUNCTION a3_test_refuse_move() RETURNS trigger LANGUAGE plpgsql AS \$\$ BEGIN IF NEW.ingredient_id = {$potato->id} THEN RAISE EXCEPTION 'refused by the test' USING ERRCODE = '23514'; END IF; RETURN NEW; END \$\$;"
            . ' CREATE TRIGGER a3_test_refuse_move BEFORE INSERT ON stock_movements FOR EACH ROW EXECUTE FUNCTION a3_test_refuse_move()');

        // Refused together, then posted line by line: the two burgers go through, the cursor moves past all three
        $this->assertSame(4, app(StockSweep::class)->cookedVoids((int) $this->store->id));
        $this->assertCount(2, $this->waste($first));
        $this->assertCount(2, $this->waste($last));
        $this->assertSame([], $this->waste($refused));
        $this->assertSame(['2026-12-14 11:58:00', PHP_INT_MAX], $this->cursor());

        // The nightly run takes the line once the ledger takes its rows
        DB::unprepared('DROP TRIGGER a3_test_refuse_move ON stock_movements');
        app(CostSweeper::class)->sweep((int) $this->store->id, CostSweeper::catchUpSince());
        $this->assertSame([$potato->id => ['-0.400000', '5000.0000']], $this->waste($refused));
        $this->assertSame(5, $this->wasteRows());
    }

    public function test_a_line_another_worker_posted_meanwhile_is_not_posted_twice(): void
    {
        $line = $this->voided('2026-12-14 08:10:00', '2026-12-14 09:00:00');
        // The other worker commits while this one waits for the store's ledger lock
        $raced = false;
        DB::listen(function ($query) use (&$raced, $line) {
            if (!$raced && str_contains($query->sql, 'pg_advisory_xact_lock')) {
                $raced = true;
                DB::table('stock_movements')->insert([
                    'store_id' => $this->store->id, 'branch_id' => $this->branch->id, 'ingredient_id' => $this->meat->id, 'kind' => 'waste', 'quantity' => '-0.300000',
                    'quantity_after' => '-0.300000', 'source_type' => 'order_item', 'source_id' => $line->id, 'seq' => 0, 'occurred_at' => '2026-12-14 09:00:00', 'posted_at' => '2026-12-14 12:00:00',
                ]);
            }
        });

        $written = app(StockSweep::class)->cookedVoids((int) $this->store->id);
        DB::getEventDispatcher()->forget(\Illuminate\Database\Events\QueryExecuted::class);

        $this->assertTrue($raced);
        $this->assertSame(0, $written);
        $this->assertSame([$this->meat->id => ['-0.300000', null]], $this->waste($line));
    }

    public function test_it_writes_no_cost_row_and_the_profit_report_is_byte_equal_before_and_after(): void
    {
        $this->stockIn($this->meat, '10', '900000');
        $shift = $this->shiftOn('2026-12-14');
        $this->sold($shift, [['Cheeseburger', '2', '100000', $this->variant->id], ['Choy', '3', '15000']], '2026-12-14 08:00:00');
        $this->sweep();
        $this->at('2026-12-14 12:10:00');
        $report = fn () => json_encode(app(ProfitReport::class)->build($this->store, null, '2026-12-14', '2026-12-14', ProfitGroupBy::DAY));
        $before = [$report(), OrderItemCost::orderBy('order_item_id')->get()->toJson()];

        $this->voided('2026-12-14 11:50:00', '2026-12-14 12:01:00');
        $this->sweep();

        $this->assertSame(2, $this->wasteRows());
        // The report and the cost rows are what they were, byte for byte
        $this->assertSame($before, [$report(), OrderItemCost::orderBy('order_item_id')->get()->toJson()]);
    }

    public function test_a_store_without_recipes_is_not_swept_and_another_stores_lines_are_never_posted(): void
    {
        $other = $this->makeStore('Other Store');
        $otherBranch = $this->makeBranch($other, 'Their Branch');
        $otherOrder = Order::create([
            'store_id' => $other->id, 'branch_id' => $otherBranch->id, 'user_id' => $this->cashier->id, 'status' => 'accepted', 'order_type' => 'dine_in',
            'channel' => 'pos_hall', 'payment_method' => 'cash', 'payment_owner' => 'STORE', 'commission_amount' => 0, 'version' => 1,
        ]);
        // The other store's line names THIS store's variant: it must not be posted with this store's recipe
        $foreign = $this->voided('2026-12-14 08:10:00', '2026-12-14 09:00:00', [], $otherOrder);
        $mine = $this->voided('2026-12-14 08:10:00', '2026-12-14 09:00:00');

        $this->sweep();
        $this->sweep($other);

        $this->assertCount(2, $this->waste($mine));
        $this->assertSame([], $this->waste($foreign));
        $this->assertNull(DB::table('stock_sweep_cursors')->where('store_id', $other->id)->first(), 'a store without a recipe is not swept');
        $this->assertSame([(int) $this->store->id], DB::table('stock_movements')->distinct()->pluck('store_id')->map(fn ($id) => (int) $id)->all());
    }
}
