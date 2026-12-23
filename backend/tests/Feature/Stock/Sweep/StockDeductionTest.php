<?php

namespace Tests\Feature\Stock\Sweep;

use App\Domain\Pos\Costing\IngredientPrices;
use App\Domain\Pos\Costing\Reports\ProfitBasis;
use App\Domain\Pos\Costing\Reports\ProfitGroupBy;
use App\Domain\Pos\Costing\Reports\ProfitReport;
use App\Enums\PaymentStatus;
use App\Enums\RecipeTarget;
use App\Enums\StockMovementKind;
use App\Models\Order;
use App\Models\OrderBill;
use App\Models\OrderItem;
use App\Models\OrderItemCost;
use App\Models\Payment;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * A2 (F2, design D2, D6, 2): the cost sweeper deducts stock in the pass that writes a sold line's cost row — one
 * transaction, one anchor. Each kind of line takes what its recipe says at the sale instant; the cost is the branch's
 * moving average where there is one; a rerun, a late run and a repair never count anything twice.
 */
class StockDeductionTest extends TestCase
{
    use RefreshDatabase;
    use StockSweepFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCostedMenu();
    }

    public function test_a_paid_line_is_deducted_with_its_cost_row_and_a_rerun_writes_nothing(): void
    {
        $shift = $this->shiftOn('2026-12-14');
        [, [$burger, $tea]] = $this->sold($shift, [['Cheeseburger', '2', '100000', $this->variant->id], ['Choy', '3', '15000']], '2026-12-14 08:00:00');

        $this->assertSame(['movements' => 2, 'batch_postings' => 0, 'returns' => 0], $this->sweepStock());

        // 2 x (150 g of meat + 1 bun), at the price the cost row used
        $this->assertSame([$this->meat->id => ['-0.300000', '100000.0000'], $this->bun->id => ['-2.000000', '2000.0000']], $this->moves($burger));
        // A line without a recipe has a cost row and moves nothing
        $this->assertSame(['no_recipe', null, '0.00', null], $this->costOf($tea));
        $this->assertSame([], $this->moves($tea));

        $row = DB::table('stock_movements')->where('source_id', $burger->id)->where('ingredient_id', $this->meat->id)->first();
        // It left when it was sold and was posted when the sweeper came; nothing was in stock: the balance is negative
        $this->assertSame([$this->store->id, $shift->branch_id, 'sale', 'order_item', '2026-12-14 08:00:00', '2026-12-14 12:00:00', '-0.300000', null, null], [
            (int) $row->store_id, (int) $row->branch_id, $row->kind, $row->source_type, (string) $row->occurred_at, (string) $row->posted_at, (string) $row->quantity_after, $row->amount, $row->avg_cost_after,
        ]);
        $this->assertSame(['-0.300000', '-2.000000'], [$this->onHand($this->meat), $this->onHand($this->bun)]);
        // No stock-in anywhere: the A1 figures and the A1 source
        $this->assertSame(['costed', '17000.0000', '0.00', '34000.00'], $this->costOf($burger));
        $this->assertSame('recipe_price', OrderItemCost::findOrFail($burger->id)->cost_source);

        // Idempotent: a second run finds nothing and writes nothing
        $this->at('2026-12-14 13:00:00');
        $this->assertSame(['movements' => 0, 'batch_postings' => 0, 'returns' => 0], $this->sweepStock());
        $this->assertSame([2, 2], [$this->ledgerRows(), OrderItemCost::count()]);
        $this->assertSame('-0.300000', $this->onHand($this->meat));
    }

    public function test_the_console_run_prints_what_it_wrote_to_the_ledger(): void
    {
        $this->sold($this->shiftOn('2026-12-14'), [['Cheeseburger', '2', '100000', $this->variant->id]], '2026-12-14 08:00:00');

        $this->artisan('costing:sweep', ['--store' => $this->store->id, '--sync' => true])
            ->expectsOutputToContain('1 line(s): 1 costed, 0 partial, 0 without a recipe; stock ledger: 2 sale row(s), 0 batch row(s), 0 return row(s)')
            ->assertSuccessful();
        $this->assertSame(2, $this->ledgerRows());
    }

    public function test_an_offline_line_is_posted_now_at_the_instant_the_till_sold_it(): void
    {
        // The recipe grows at 12:00; the till sold the burger offline at 11:30 and synced at 12:40
        $this->recipe(RecipeTarget::VARIANT, $this->variant->id, [[$this->meat, 200, 'g'], [$this->bun, 1, 'piece']]);
        [, [$offline]] = $this->sold($this->shiftOn('2026-12-14'), [['Cheeseburger', '1', '50000', $this->variant->id]], '2026-12-14 12:40:00', ['offline_created_at' => '2026-12-14 11:30:00']);
        $this->at('2026-12-14 13:00:00');
        $this->sweepStock();

        // The recipe in force at 11:30 (150 g), not the one of the sync
        $this->assertSame([$this->meat->id => ['-0.150000', '100000.0000'], $this->bun->id => ['-1.000000', '2000.0000']], $this->moves($offline));
        $row = DB::table('stock_movements')->where('source_id', $offline->id)->first();
        $this->assertSame(['2026-12-14 11:30:00', '2026-12-14 13:00:00'], [(string) $row->occurred_at, (string) $row->posted_at]);
        $this->assertSame('2026-12-14 11:30:00', OrderItemCost::findOrFail($offline->id)->sold_at->toDateTimeString());
    }

    public function test_weighed_lines_variants_modifiers_loss_and_prepared_ingredients(): void
    {
        $shashlik = $this->makeVariant($this->makeProduct('Shashlik'), '180000', ['unit' => 'kg']);
        $osh = $this->makeProduct('Osh');
        $full = $this->makeVariant($osh, '40000');
        $small = $this->makeVariant($osh, '30000', ['batch_consumption' => '0.7']);
        $lagmon = $this->makeVariant($this->makeProduct("Lag'mon"), '35000');
        $group = $this->makeGroup("Qo'shimcha", ["Qo'shimcha go'sht" => '10000', 'Bulochkasiz' => '0', 'Sous' => '2000']);
        $extra = $this->modifier($group, "Qo'shimcha go'sht");
        $noBun = $this->modifier($group, 'Bulochkasiz');
        $sauceModifier = $this->modifier($group, 'Sous');

        $this->at('2026-12-10 07:00:00');
        $tomato = $this->ingredient('Pomidor', 'kg', '12000');
        $onion = $this->ingredient('Piyoz', 'kg', '4000');
        // A prepared ingredient: 2 kg of tomato give 4 l of sauce; it is never kept in stock itself
        $sauce = $this->ingredient('Tomat sousi', 'l', null, 'prepared');
        $this->recipe(RecipeTarget::INGREDIENT, $sauce->id, [[$tomato, 2, 'kg']], 4);
        // Weighed: the recipe is for 1 kg sold
        $this->recipe(RecipeTarget::VARIANT, $shashlik->id, [[$this->meat, '1.4', 'kg']]);
        // A qozon recipe on the dish: 10 kg of meat give 50 portions; the 0.7 portion has no recipe of its own
        $this->recipe(RecipeTarget::PRODUCT, $osh->id, [[$this->meat, 10, 'kg']], 50);
        // 100 ml of the sauce, and 60 g of onion of which a quarter is peel (80 g leave the store room)
        $this->recipe(RecipeTarget::VARIANT, $lagmon->id, [[$sauce, 100, 'ml'], [$onion, 60, 'g', 25]]);
        $this->recipe(RecipeTarget::MODIFIER, $extra->id, [[$this->meat, 50, 'g']]);
        $this->recipe(RecipeTarget::MODIFIER, $noBun->id, [[$this->bun, -1, 'piece']]);
        $this->at('2026-12-14 12:00:00');

        [, [$weighed, $portion, $smallPortion, $withModifiers, $weighedWithModifier, $withPrepared]] = $this->sold($this->shiftOn('2026-12-14'), [
            ['Shashlik', '0.350', '63000', $shashlik->id, ['unit' => 'kg']],
            ['Osh', '3', '120000', $full->id],
            ['Osh', '2', '60000', $small->id],
            ['Cheeseburger', '2', '120000', $this->variant->id, ['modifiers' => [['id' => $extra->id, 'quantity' => 1], ['id' => $noBun->id, 'quantity' => 1], ['id' => $sauceModifier->id, 'quantity' => 1]]]],
            ['Shashlik', '0.500', '100000', $shashlik->id, ['unit' => 'kg', 'modifiers' => [['id' => $extra->id, 'quantity' => 2]]]],
            ["Lag'mon", '2', '70000', $lagmon->id],
        ], '2026-12-14 08:00:00');
        $this->sweepStock();

        $meat = fn (string $quantity) => [$this->meat->id => [$quantity, '100000.0000']];
        // 0.350 kg x 1.4
        $this->assertSame($meat('-0.490000'), $this->moves($weighed));
        // 3 x 10 kg / 50; the small portion: 2 x 0.7 of that
        $this->assertSame($meat('-0.600000'), $this->moves($portion));
        $this->assertSame($meat('-0.280000'), $this->moves($smallPortion));
        // A piece line takes its modifiers per piece: 2 x (150 g + 50 g); the bun is taken away again: no bun row
        $this->assertSame($meat('-0.400000'), $this->moves($withModifiers));
        // A weighed line takes them once: 0.5 x 1.4 kg + 2 x 50 g
        $this->assertSame($meat('-0.800000'), $this->moves($weighedWithModifier));
        // The sauce is followed one level: 2 x 0.1 l x (2 kg / 4 l) of tomato; the onion gross: 2 x 60 g / 0.75
        $this->assertSame([$tomato->id => ['-0.100000', '12000.0000'], $onion->id => ['-0.160000', '4000.0000']], $this->moves($withPrepared));
        $this->assertSame(0, DB::table('stock_movements')->where('ingredient_id', $sauce->id)->count());

        // What left the store room, at the price the row used, is what the line cost
        foreach ([$weighed, $portion, $smallPortion, $withModifiers, $weighedWithModifier, $withPrepared] as $line) {
            $worth = BigDecimal::zero();
            foreach ($this->moves($line) as [$quantity, $unitCost]) {
                $worth = $worth->plus(BigDecimal::of($quantity)->abs()->multipliedBy((string) $unitCost));
            }
            $this->assertSame($this->costOf($line)[3], $worth->toScale(2, RoundingMode::HalfUp)->__toString(), $line->product_name);
        }
    }

    public function test_a_combo_takes_what_its_parts_take_and_a_set_its_parts_as_sold(): void
    {
        $cola = $this->makeVariant($this->makeProduct('Kola'), '8000');
        $fries = $this->makeVariant($this->makeProduct('Fri'), '12000');
        $this->at('2026-12-10 07:00:00');
        $potato = $this->ingredient('Kartoshka', 'kg', '5000');
        $this->recipe(RecipeTarget::VARIANT, $fries->id, [[$potato, 200, 'g']]);
        $this->at('2026-12-14 12:00:00');
        $combo = $this->makeVariant($this->makeProduct('Kombo'), '60000');
        $set = $this->makeVariant($this->makeProduct('Kompleks'), '45000');

        [$bill, [$comboLine, $setLine]] = $this->sold($this->shiftOn('2026-12-14'), [
            ['Kombo', '2', '120000', $combo->id],
            ['Kompleks', '3', '135000', $set->id, ['set_parts' => [
                ['variant_id' => $this->variant->id, 'quantity' => '1'],
                ['variant_id' => $fries->id, 'quantity' => '2'],
            ]]],
        ], '2026-12-14 08:00:00');
        $parts = [];
        foreach ([[$this->variant->id, 'Cheeseburger', 2], [$fries->id, 'Fri', 2], [$cola->id, 'Kola', 2]] as [$variantId, $name, $quantity]) {
            $parts[] = OrderItem::create(['order_id' => $bill->order_id, 'combo_parent_id' => $comboLine->id, 'product_variant_id' => $variantId, 'product_name' => $name, 'quantity' => $quantity, 'unit' => 'piece', 'unit_price' => '0', 'total_price' => '0']);
        }
        OrderItem::withComboParts()->whereIn('id', array_map(fn (OrderItem $part) => $part->id, $parts))->update(['created_at' => '2026-12-14 08:00:00']);

        $this->assertSame(6, $this->sweepStock()['movements']);

        // The combo line carries its parts' ingredients (2 burgers, 2 fries; the cola has no recipe): one row each
        $this->assertSame([
            $this->meat->id => ['-0.300000', '100000.0000'], $this->bun->id => ['-2.000000', '2000.0000'], $potato->id => ['-0.400000', '5000.0000'],
        ], $this->moves($comboLine));
        // The parts' kitchen lines have no row of their own: nothing leaves twice
        foreach ($parts as $part) {
            $this->assertSame([], $this->moves($part));
        }
        // The set: 3 x (1 burger + 2 fries)
        $this->assertSame([
            $this->meat->id => ['-0.450000', '100000.0000'], $this->bun->id => ['-3.000000', '2000.0000'], $potato->id => ['-1.200000', '5000.0000'],
        ], $this->moves($setLine));
        $this->assertSame(['-0.750000', '-1.600000'], [$this->onHand($this->meat), $this->onHand($potato)]);
    }

    public function test_a_missing_price_never_stops_a_deduction(): void
    {
        $cheese = $this->ingredient('Pishloq', 'kg');
        $this->recipe(RecipeTarget::VARIANT, $this->variant->id, [[$this->meat, 150, 'g'], [$cheese, 20, 'g']]);
        [, [$line]] = $this->sold($this->shiftOn('2026-12-14'), [['Cheeseburger', '2', '100000', $this->variant->id]], '2026-12-14 12:10:00');
        $this->at('2026-12-14 12:30:00');
        $this->sweepStock();

        $this->assertSame('partial', $this->costOf($line)[0]);
        // The cheese leaves the store room all the same, without a unit cost
        $this->assertSame([$this->meat->id => ['-0.300000', '100000.0000'], $cheese->id => ['-0.040000', null]], $this->moves($line));
    }

    public function test_the_cost_is_the_branch_average_where_there_is_one_else_the_journal_price(): void
    {
        $other = $this->makeBranch($this->store, 'Ikkinchi filial');
        $first = $this->shiftOn('2026-12-12');
        $second = $this->shiftOn('2026-12-13');
        $burger = ['Cheeseburger', '1', '50000', $this->variant->id];

        // 12th 06:00: 10 kg of meat bought for 900 000 (90 000 a kg; the journal says 100 000 since the 10th)
        $this->at('2026-12-12 06:00:00');
        $this->stockIn($this->meat, '10', '900000');
        [, [$mixed]] = $this->sold($first, [$burger], '2026-12-12 08:00:00');
        // 10:00: 100 buns for 150 000 (1 500 each; the journal says 2 000)
        $this->at('2026-12-12 10:00:00');
        $this->stockIn($this->bun, '100', '150000');
        [, [$average]] = $this->sold($first, [$burger], '2026-12-12 11:00:00');
        // 13th 06:00: the owner types a new meat price: the later of the two rows wins
        $this->at('2026-12-13 06:00:00');
        app(IngredientPrices::class)->set($this->meat, '120000');
        [, [$journalAgain]] = $this->sold($second, [$burger], '2026-12-13 08:00:00');
        // 09:00:00: a price typed and a stock-in posted in the very same second: the tie goes to the average
        $this->at('2026-12-13 09:00:00');
        app(IngredientPrices::class)->set($this->meat, '130000');
        $this->stockIn($this->meat, '5', '300000');
        [, [$tie]] = $this->sold($second, [$burger], '2026-12-13 10:00:00');
        // The other branch never received anything: the journal price, as in A1
        [, [$elsewhere]] = $this->sold($this->shiftOn('2026-12-13', $other->id), [$burger], '2026-12-13 10:00:00');

        // One late sweep: every line at the prices of its own instant and branch
        $this->at('2026-12-14 12:00:00');
        $this->sweepStock();

        $figures = fn (OrderItem $line) => [$this->costOf($line)[0], $this->costOf($line)[3], OrderItemCost::findOrFail($line->id)->cost_source, $this->moves($line)[$this->meat->id][1], $this->moves($line)[$this->bun->id][1]];
        // 0.150 x 90 000 + 2 000 (the bun still at the journal price)
        $this->assertSame(['costed', '15500.00', 'mixed', '90000.0000', '2000.0000'], $figures($mixed));
        // 0.150 x 90 000 + 1 500
        $this->assertSame(['costed', '15000.00', 'ledger_average', '90000.0000', '1500.0000'], $figures($average));
        // 0.150 x 120 000 (journal, typed after the receipt) + 1 500
        $this->assertSame(['costed', '19500.00', 'mixed', '120000.0000', '1500.0000'], $figures($journalAgain));
        // (10 x 90 000 + 300 000) / 15 = 80 000: 0.150 x 80 000 + 1 500
        $this->assertSame(['costed', '13500.00', 'ledger_average', '80000.0000', '1500.0000'], $figures($tie));
        // 0.150 x 130 000 + 2 000
        $this->assertSame(['costed', '21500.00', 'recipe_price', '130000.0000', '2000.0000'], $figures($elsewhere));
        // Stock is per branch: 15 kg in, four burgers out here; one burger out of nothing there
        $this->assertSame(['14.400000', '-0.150000'], [$this->onHand($this->meat), $this->onHand($this->meat, $other->id)]);

        // The profit report says how much of the cost is at real purchase prices
        $report = app(ProfitReport::class)->build($this->store, null, '2026-12-12', '2026-12-13', ProfitGroupBy::DISH, ProfitBasis::RECORDED);
        $this->assertSame('85000.00', $report['totals']['cost']);
        $this->assertSame([
            'ledger_average' => ['cost' => '28500.00', 'share' => '33.5'],
            'mixed' => ['cost' => '35000.00', 'share' => '41.2'],
            'recipe_price' => ['cost' => '21500.00', 'share' => '25.3'],
        ], $report['totals']['cost_sources']);
        // One branch alone
        $elsewhereOnly = app(ProfitReport::class)->build($this->store, $other, '2026-12-12', '2026-12-13')['totals']['cost_sources'];
        $this->assertSame([['cost' => '0.00', 'share' => '0.0'], ['cost' => '21500.00', 'share' => '100.0']], [$elsewhereOnly['ledger_average'], $elsewhereOnly['recipe_price']]);
        // The estimate at today's prices is the journal's, whole
        $estimate = app(ProfitReport::class)->build($this->store, null, '2026-12-12', '2026-12-13', ProfitGroupBy::DISH, ProfitBasis::CURRENT)['totals'];
        $this->assertSame([['cost' => '0.00', 'share' => '0.0'], ['cost' => '0.00', 'share' => '0.0'], ['cost' => $estimate['cost'], 'share' => '100.0']], array_values($estimate['cost_sources']));
    }

    public function test_a_store_without_stock_in_keeps_its_a1_figures_and_a_report_without_cost_has_no_share(): void
    {
        $this->sold($this->shiftOn('2026-12-14'), [['Cheeseburger', '2', '100000', $this->variant->id]], '2026-12-14 08:00:00');
        $empty = app(ProfitReport::class)->build($this->store, null, '2026-12-14', '2026-12-14')['totals']['cost_sources'];
        $this->assertSame(['cost' => '0.00', 'share' => null], $empty['ledger_average']);

        $this->sweepStock();
        $totals = app(ProfitReport::class)->build($this->store, null, '2026-12-14', '2026-12-14')['totals'];
        $this->assertSame('34000.00', $totals['cost']);
        $this->assertSame([
            'ledger_average' => ['cost' => '0.00', 'share' => '0.0'], 'mixed' => ['cost' => '0.00', 'share' => '0.0'], 'recipe_price' => ['cost' => '34000.00', 'share' => '100.0'],
        ], $totals['cost_sources']);
    }

    public function test_a_late_sweep_writes_what_an_on_time_sweep_wrote(): void
    {
        $shift = $this->shiftOn('2026-12-12');
        $this->at('2026-12-12 06:00:00');
        $this->stockIn($this->meat, '10', '900000');
        // Two burgers sold in the same second; one bill is paid at once, the other a day later
        [, [$onTime]] = $this->sold($shift, [['Cheeseburger', '1', '50000', $this->variant->id]], '2026-12-12 08:00:00');
        [$open, [$late]] = $this->sold($shift, [['Cheeseburger', '1', '50000', $this->variant->id]], '2026-12-12 08:00:00');
        OrderBill::whereKey($open->id)->update(['status' => 'printed', 'paid_at' => null]);
        $this->at('2026-12-12 08:05:00');
        $this->assertSame(2, $this->sweepStock()['movements']);

        // Since then: more meat at another price, a new journal price, a new recipe
        $this->at('2026-12-12 10:00:00');
        $this->stockIn($this->meat, '10', '1100000');
        $this->at('2026-12-13 06:00:00');
        app(IngredientPrices::class)->set($this->meat, '150000');
        app(IngredientPrices::class)->set($this->bun, '3000');
        $this->recipe(RecipeTarget::VARIANT, $this->variant->id, [[$this->meat, 250, 'g'], [$this->bun, 2, 'piece']]);
        OrderBill::whereKey($open->id)->update(['status' => 'paid', 'paid_at' => '2026-12-13 07:00:00']);
        $this->at('2026-12-14 12:00:00');
        $this->assertSame(2, $this->sweepStock()['movements']);

        $cost = fn (OrderItem $line) => OrderItemCost::findOrFail($line->id)->only(['sold_at', 'quantity', 'unit_cost', 'modifiers_cost', 'cost_total', 'recipe_id', 'status', 'cost_source']);
        $this->assertEquals($cost($onTime), $cost($late));
        $this->assertSame(['costed', '15500.0000', 'mixed'], [$cost($late)['status'], $cost($late)['unit_cost'], $cost($late)['cost_source']]);
        $this->assertSame($this->moves($onTime), $this->moves($late));
        $this->assertSame([$this->meat->id => ['-0.150000', '90000.0000'], $this->bun->id => ['-1.000000', '2000.0000']], $this->moves($late));
        $occurred = fn (OrderItem $line) => DB::table('stock_movements')->where('source_id', $line->id)->pluck('occurred_at')->unique()->values()->all();
        $this->assertSame($occurred($onTime), $occurred($late));
    }

    public function test_a_repair_costs_again_and_never_deducts_twice(): void
    {
        [, [$line]] = $this->sold($this->shiftOn('2026-12-14'), [['Cheeseburger', '2', '100000', $this->variant->id]], '2026-12-14 08:00:00');
        $this->sweepStock();
        $before = [$this->moves($line), $this->onHand($this->meat), $this->ledgerRows()];

        // The cost rows are removed for a repair: the ledger keeps what it has
        OrderItemCost::query()->delete();
        $this->at('2026-12-15 09:00:00');
        $this->assertSame(['movements' => 0, 'batch_postings' => 0, 'returns' => 0], $this->sweepStock());
        $this->assertSame(['costed', '17000.0000', '0.00', '34000.00'], $this->costOf($line));
        $this->assertSame($before, [$this->moves($line), $this->onHand($this->meat), $this->ledgerRows()]);
    }

    public function test_a_voided_unsent_line_gets_its_ingredients_back_once_and_a_sent_one_stays_deducted(): void
    {
        $shift = $this->shiftOn('2026-12-14');
        // Till lines: they carry a fire_mode (a line without one is an online order's, in the kitchen from the start)
        $burger = ['Cheeseburger', '1', '50000', $this->variant->id, ['fire_mode' => 'now']];
        [$bill, [$unsent, $sent, $kept]] = $this->sold($shift, [$burger, array_replace($burger, [4 => ['fire_mode' => 'now', 'sent_at' => '2026-12-14 08:01:00']]), $burger], '2026-12-14 08:00:00');
        // Voided before the sweeper ever came: never final, never deducted, nothing to give back
        [, [$never]] = $this->sold($shift, [$burger], '2026-12-14 08:00:00');
        $never->forceFill(['voided_at' => '2026-12-14 08:02:00', 'void_reason' => 'xato'])->saveQuietly();
        $this->assertSame(['movements' => 6, 'batch_postings' => 0, 'returns' => 0], $this->sweepStock());
        $this->assertSame('-0.450000', $this->onHand($this->meat));

        // The paid order is refunded and cancelled while cooking: both lines are voided, one had reached the kitchen
        foreach ([$unsent, $sent] as $line) {
            $line->forceFill(['voided_at' => '2026-12-14 12:20:00', 'void_reason' => 'mijoz ketdi'])->saveQuietly();
        }
        $this->at('2026-12-14 12:30:00');
        $this->assertSame(['movements' => 0, 'batch_postings' => 0, 'returns' => 2], $this->sweepStock());

        // The exact negation of the line's sale rows, at their unit cost
        $this->assertSame([$this->meat->id => ['0.150000', '100000.0000'], $this->bun->id => ['1.000000', '2000.0000']], $this->moves($unsent, StockMovementKind::RETURN));
        $this->assertSame([], $this->moves($sent, StockMovementKind::RETURN));
        $this->assertSame([], $this->moves($kept, StockMovementKind::RETURN));
        $this->assertSame([[], []], [$this->moves($never), $this->moves($never, StockMovementKind::RETURN)]);
        $row = DB::table('stock_movements')->where('source_id', $unsent->id)->where('kind', 'return')->where('ingredient_id', $this->meat->id)->first();
        $this->assertSame(['2026-12-14 12:20:00', '2026-12-14 12:30:00', '-0.300000'], [(string) $row->occurred_at, (string) $row->posted_at, (string) $row->quantity_after]);
        $this->assertSame(['-0.300000', '-2.000000'], [$this->onHand($this->meat), $this->onHand($this->bun)]);
        // The cost row is written once and stays (the profit report leaves a voided line out by itself)
        $this->assertNotNull($this->costOf($unsent));

        // Once: the next runs give nothing back again
        $this->at('2026-12-14 12:40:00');
        $this->assertSame(['movements' => 0, 'batch_postings' => 0, 'returns' => 0], $this->sweepStock());
        $this->assertSame(8, $this->ledgerRows());

        // A refund moves nothing: the food was served
        Payment::where('bill_id', $bill->id)->update(['status' => PaymentStatus::REFUNDED->value]);
        Order::whereKey($bill->order_id)->update(['payment_status' => PaymentStatus::REFUNDED->value]);
        $this->at('2026-12-14 12:50:00');
        $this->assertSame(['movements' => 0, 'batch_postings' => 0, 'returns' => 0], $this->sweepStock());
        $this->assertSame([8, '-0.300000'], [$this->ledgerRows(), $this->onHand($this->meat)]);
    }

    public function test_an_online_order_is_deducted_when_delivered_and_never_when_cancelled(): void
    {
        $line = fn (Order $order) => tap(OrderItem::create(['order_id' => $order->id, 'product_variant_id' => $this->variant->id, 'product_name' => 'Cheeseburger', 'quantity' => 2, 'unit' => 'piece', 'unit_price' => '50000', 'total_price' => '100000']),
            fn (OrderItem $item) => OrderItem::whereKey($item->id)->update(['created_at' => '2026-12-14 15:00:00']));
        $delivered = $this->makeOrder(\App\Enums\OrderStatus::DELIVERED, ['channel' => 'telegram', 'total_price' => '100000']);
        $cancelled = $this->makeOrder(\App\Enums\OrderStatus::CANCELED, ['channel' => 'telegram']);
        foreach ([$delivered, $cancelled] as $order) {
            Order::whereKey($order->id)->update(['created_at' => '2026-12-14 15:00:00']);
        }
        $first = $line($delivered);
        $second = $line($cancelled);
        $this->at('2026-12-14 16:00:00');

        $this->assertSame(2, $this->sweepStock()['movements']);
        $this->assertSame([$this->meat->id => ['-0.300000', '100000.0000'], $this->bun->id => ['-2.000000', '2000.0000']], $this->moves($first));
        $this->assertSame((int) $delivered->branch_id, (int) DB::table('stock_movements')->where('source_id', $first->id)->value('branch_id'));
        // Cancelled before delivery: never deducted
        $this->assertSame([], $this->moves($second));
    }
}
