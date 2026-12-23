<?php

namespace Tests\Feature\Stock\Sweep;

use App\Domain\Pos\Costing\Sweep\CostSweeper;
use App\Enums\OrderStatus;
use App\Enums\RecipeTarget;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderItemCost;
use App\Models\Product;
use App\Models\Store;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\AsSchemaOwner;
use Tests\TestCase;

/**
 * A2 (F2, design risk 5): a line's cost row and its stock movements are written together or not at all, also when the
 * database refuses a batch and the sweeper falls back to one line at a time; one line never stops the store; and a
 * sweep of one store never moves another store's stock.
 */
class StockSweepSafetyTest extends TestCase
{
    use RefreshDatabase;
    use StockSweepFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCostedMenu();
    }

    /** A trigger of this test alone: the ledger refuses every row of one ingredient (rolled back with the test). */
    private function refuseLedgerRowsOf(int $ingredientId, string $sqlState = '23514'): void
    {
        DB::unprepared("CREATE FUNCTION a2_test_refuse_move() RETURNS trigger LANGUAGE plpgsql AS \$\$ BEGIN IF NEW.ingredient_id = {$ingredientId} THEN RAISE EXCEPTION 'refused by the test' USING ERRCODE = '{$sqlState}'; END IF; RETURN NEW; END \$\$;"
            . ' CREATE TRIGGER a2_test_refuse_move BEFORE INSERT ON stock_movements FOR EACH ROW EXECUTE FUNCTION a2_test_refuse_move()');
    }

    /**
     * Three lines in one bill; the middle one takes an ingredient whose ledger rows the database refuses.
     *
     * @return array{0: \App\Models\OrderItem, 1: \App\Models\OrderItem, 2: \App\Models\OrderItem, 3: \App\Models\Ingredient}
     */
    private function threeLinesOneRefused(string $sqlState): array
    {
        $this->at('2026-12-10 07:00:00');
        $poison = $this->ingredient('Ziravor', 'kg', '50000');
        $spicy = $this->makeVariant($this->makeProduct('Achchiq kabob'), '60000');
        $this->recipe(RecipeTarget::VARIANT, $spicy->id, [[$this->meat, 100, 'g'], [$poison, 10, 'g']]);
        $this->at('2026-12-14 12:00:00');
        [, [$first, $refused, $last]] = $this->sold($this->shiftOn('2026-12-14'), [
            ['Cheeseburger', '1', '50000', $this->variant->id],
            ['Achchiq kabob', '1', '60000', $spicy->id],
            ['Cheeseburger', '1', '50000', $this->variant->id],
        ], '2026-12-14 08:00:00');
        $this->refuseLedgerRowsOf($poison->id, $sqlState);

        return [$first, $refused, $last, $poison];
    }

    /** A passing failure (a deadlock, a timeout): the line gets NEITHER, and the next run writes both. */
    #[AsSchemaOwner]
    #[DataProvider('passingFailures')]
    public function test_the_row_by_row_fallback_writes_a_lines_cost_row_and_movements_together_or_not_at_all(string $sqlState): void
    {
        [$first, $refused, $last, $poison] = $this->threeLinesOneRefused($sqlState);
        Log::spy();

        // The batch is refused as a whole, then written line by line: the two burgers go through
        $sweeper = app(CostSweeper::class);
        $done = DB::transaction(fn () => $sweeper->sweep($this->store->id));
        $this->assertSame([2, 2], [$done['lines'], $done['costed']]);
        $this->assertSame(4, $sweeper->stock()['movements']);
        foreach ([$first, $last] as $line) {
            $this->assertSame(['costed', '17000.0000', '0.00', '17000.00'], $this->costOf($line));
            $this->assertSame([$this->meat->id => ['-0.150000', '100000.0000'], $this->bun->id => ['-1.000000', '2000.0000']], $this->moves($line));
        }
        // The refused line has NEITHER: no cost row, and not even the meat row the ledger would have taken
        $this->assertNull($this->costOf($refused));
        $this->assertSame([], $this->moves($refused));
        $this->assertSame([4, '-0.300000', null], [$this->ledgerRows(), $this->onHand($this->meat), $this->onHand($poison)]);
        Log::shouldNotHaveReceived('error');

        // The next run tries it again, writes nothing and ends
        $this->assertSame(0, $this->sweep()['lines']);
        $this->assertSame([4, 2], [$this->ledgerRows(), OrderItemCost::count()]);

        // Once the ledger takes the row, the line gets both
        DB::unprepared('DROP TRIGGER a2_test_refuse_move ON stock_movements');
        $this->assertSame(1, $this->sweep()['costed']);
        $this->assertSame(['costed', '10500.0000', '0.00', '10500.00'], $this->costOf($refused));
        $this->assertSame([$this->meat->id => ['-0.100000', '100000.0000'], $poison->id => ['-0.010000', '50000.0000']], $this->moves($refused));
        $this->assertSame([6, '-0.400000'], [$this->ledgerRows(), $this->onHand($this->meat)]);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function passingFailures(): array
    {
        // 40001 (serialization failure) is not here: inside the test's outer transaction Laravel rethrows it as a
        // DeadlockException that ends the whole run (nothing is written, the job runs again), which is stricter still
        return ['deadlock' => ['40P01'], 'lock timeout' => ['55P03'], 'statement timeout' => ['57014'], 'connection' => ['08006']];
    }

    /**
     * Money review S3: movements the database refuses for an integrity reason would be refused for ever, and the
     * line would stay uncosted for ever: after the two whole attempts its cost row is written alone, with an error
     * for a person. The ledger holds nothing of the line, and never will.
     */
    #[AsSchemaOwner]
    #[DataProvider('integrityRefusals')]
    public function test_a_line_whose_movements_are_refused_for_good_is_costed_alone_and_logged_as_an_error(string $sqlState): void
    {
        [$first, $refused, $last, $poison] = $this->threeLinesOneRefused($sqlState);
        Log::spy();

        $sweeper = app(CostSweeper::class);
        $done = DB::transaction(fn () => $sweeper->sweep($this->store->id));
        $this->assertSame([3, 3], [$done['lines'], $done['costed']]);
        $this->assertSame(4, $sweeper->stock()['movements']);
        $this->assertSame(['costed', '10500.0000', '0.00', '10500.00'], $this->costOf($refused));
        // Not a row of it in the ledger: not even the meat the ledger would have taken
        $this->assertSame([], $this->moves($refused));
        $this->assertSame([4, '-0.300000', null], [$this->ledgerRows(), $this->onHand($this->meat), $this->onHand($poison)]);
        foreach ([$first, $last] as $line) {
            $this->assertSame([$this->meat->id => ['-0.150000', '100000.0000'], $this->bun->id => ['-1.000000', '2000.0000']], $this->moves($line));
        }
        Log::shouldHaveReceived('error')->once()->withArgs(fn (string $message, array $context) => str_contains($message, 'WITHOUT its stock movements')
            && $context['store_id'] === $this->store->id && $context['order_item_id'] === $refused->id);

        // The line is final: later runs neither cost nor deduct it, whatever the ledger would take by then
        DB::unprepared('DROP TRIGGER a2_test_refuse_move ON stock_movements');
        $this->assertSame(0, $this->sweep()['lines']);
        $this->assertSame([4, 3], [$this->ledgerRows(), OrderItemCost::count()]);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function integrityRefusals(): array
    {
        return ['check' => ['23514'], 'numeric overflow' => ['22003']];
    }

    #[AsSchemaOwner]
    public function test_a_cost_row_written_without_figures_still_carries_its_movements_once(): void
    {
        // The cost table refuses this one figure; the same row without figures is accepted
        DB::unprepared("CREATE FUNCTION a2_test_refuse_cost() RETURNS trigger LANGUAGE plpgsql AS \$\$ BEGIN IF NEW.cost_total = 34000 THEN RAISE EXCEPTION 'refused by the test' USING ERRCODE = '23514'; END IF; RETURN NEW; END \$\$;"
            . ' CREATE TRIGGER a2_test_refuse_cost BEFORE INSERT ON order_item_costs FOR EACH ROW EXECUTE FUNCTION a2_test_refuse_cost()');
        [, [$one, $two]] = $this->sold($this->shiftOn('2026-12-14'), [['Cheeseburger', '1', '50000', $this->variant->id], ['Cheeseburger', '2', '100000', $this->variant->id]], '2026-12-14 08:00:00');

        $sweeper = app(CostSweeper::class);
        $done = DB::transaction(fn () => $sweeper->sweep($this->store->id));
        $this->assertSame([2, 1, 1], [$done['lines'], $done['costed'], $done['partial']]);
        $this->assertSame(['partial', null, '0.00', null], $this->costOf($two));
        // The refused attempt left nothing behind: the line's movements are there exactly once
        $this->assertSame([$this->meat->id => ['-0.300000', '100000.0000'], $this->bun->id => ['-2.000000', '2000.0000']], $this->moves($two));
        $this->assertSame([4, 4, '-0.450000'], [$sweeper->stock()['movements'], $this->ledgerRows(), $this->onHand($this->meat)]);
        $this->assertSame(0, $this->sweep()['lines']);
        $this->assertSame(4, $this->ledgerRows());
        $this->assertNotNull($this->costOf($one));
    }

    #[AsSchemaOwner]
    public function test_a_failing_stock_pass_never_stops_the_costing(): void
    {
        // A qozon whose ledger rows are refused: the batch pass fails, the lines are costed and deducted all the same
        $osh = $this->makeProduct('Osh', ['batch_tracked' => true]);
        $this->at('2026-12-10 07:00:00');
        $rice = $this->ingredient('Guruch', 'kg', '20000');
        $this->recipe(RecipeTarget::PRODUCT, $osh->id, [[$rice, 5, 'kg']], 50);
        $this->at('2026-12-14 12:00:00');
        $refused = $this->qozon($osh, null, '50', '2026-12-14 07:00:00');
        $soup = $this->makeProduct('Mastava', ['batch_tracked' => true]);
        $this->at('2026-12-10 07:00:00');
        $this->recipe(RecipeTarget::PRODUCT, $soup->id, [[$this->meat, 4, 'kg']], 20);
        $this->at('2026-12-14 12:00:00');
        $fine = $this->qozon($soup, null, '20', '2026-12-14 07:00:00');
        [, [$line]] = $this->sold($this->shiftOn('2026-12-14'), [['Cheeseburger', '1', '50000', $this->variant->id]], '2026-12-14 08:00:00');
        $this->refuseLedgerRowsOf($rice->id);

        $sweeper = app(CostSweeper::class);
        $done = DB::transaction(fn () => $sweeper->sweep($this->store->id));
        $this->assertSame(1, $done['costed']);
        // Batch by batch: the other qozon was posted
        $this->assertSame(['movements' => 2, 'batch_postings' => 1, 'returns' => 0], $sweeper->stock());
        $this->assertSame([], $this->qozonMoves($refused));
        $this->assertSame([[0, $this->meat->id, '-4.000000', '20.000']], $this->qozonMoves($fine));
        $this->assertSame([$this->meat->id => ['-0.150000', '100000.0000'], $this->bun->id => ['-1.000000', '2000.0000']], $this->moves($line));
    }

    public function test_a_sweep_moves_only_its_own_stores_stock(): void
    {
        $other = $this->makeStore('Other Store');
        $branch = $this->makeBranch($other, 'Their Branch');
        $this->at('2026-12-10 07:00:00');
        $variant = $this->makeVariant(Product::create(['store_id' => $other->id, 'category_id' => $this->product->category_id, 'name' => 'Begona taom', 'slug' => 'begona-' . Str::random(5), 'status' => 'active', 'batch_tracked' => false]), '77000');
        $flour = $this->ingredient('Un', 'kg', '8000', 'raw', $other);
        $this->recipe(RecipeTarget::VARIANT, $variant->id, [[$flour, 500, 'g']], 1, $other);
        $this->at('2026-12-14 12:00:00');
        $order = Order::create(['store_id' => $other->id, 'branch_id' => $branch->id, 'user_id' => $this->customer->id, 'status' => OrderStatus::DELIVERED, 'order_type' => 'delivery', 'payment_method' => 'cash', 'total_price' => 77000, 'commission_amount' => 0, 'channel' => 'telegram']);
        $theirs = OrderItem::create(['order_id' => $order->id, 'product_variant_id' => $variant->id, 'product_name' => 'Begona taom', 'quantity' => 1, 'unit' => 'piece', 'unit_price' => '77000', 'total_price' => '77000']);
        [, [$mine]] = $this->sold($this->shiftOn('2026-12-14'), [['Cheeseburger', '2', '100000', $this->variant->id]], '2026-12-14 08:00:00');

        // No tenant is bound (a queue worker): each sweep names its store and posts into its rows only
        $this->assertNull(app(TenantContext::class)->storeId());
        $this->sweep();
        $this->assertSame([], $this->moves($theirs));
        $this->assertSame([$this->store->id], DB::table('stock_movements')->distinct()->pluck('store_id')->map(fn ($id) => (int) $id)->all());
        $this->sweep($other);
        $this->assertSame([$flour->id => ['-0.500000', '8000.0000']], $this->moves($theirs));
        $this->assertSame([$other->id, $branch->id], array_map('intval', array_values((array) DB::table('stock_movements')->where('source_id', $theirs->id)->first(['store_id', 'branch_id']))));
        $this->assertSame(2, count($this->moves($mine)));
        $this->assertSame([2, 1], [DB::table('ingredient_stocks')->where('store_id', $this->store->id)->count(), DB::table('ingredient_stocks')->where('store_id', $other->id)->count()]);
    }
}
