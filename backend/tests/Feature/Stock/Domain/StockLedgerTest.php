<?php

namespace Tests\Feature\Stock\Domain;

use App\Domain\Pos\Billing\PosActionException;
use App\Domain\Pos\Stock\StockBalances;
use App\Domain\Pos\Stock\StockLedger;
use App\Domain\Pos\Stock\StockPosting;
use App\Enums\StockMovementKind;
use App\Models\CashMovement;
use App\Models\Ingredient;
use App\Models\IngredientStock;
use App\Models\PosShift;
use App\Models\StockMovement;
use App\Models\StockReceipt;
use App\Models\Store;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantRls;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use LogicException;
use Tests\Feature\Costing\Domain\CostingFixtures;
use Tests\TestCase;

/**
 * A2: the stock ledger's one writer (StockLedger) against the database: what a posting writes, the balance and the
 * average beside it, idempotency, the append-only and store-match triggers, the rebuild from the ledger, and the
 * ledger inside a tenant request (as rizqim_tenant in the CI job tests-app-role).
 */
class StockLedgerTest extends TestCase
{
    use RefreshDatabase;
    use CostingFixtures;

    private Ingredient $meat;

    private Ingredient $rice;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpLifecycleStore();
        $this->meat = $this->ingredient("Go'sht", 'kg');
        $this->rice = $this->ingredient('Guruch', 'kg');
    }

    private function ledger(): StockLedger
    {
        return app(StockLedger::class);
    }

    private function receipt(?Store $store = null, array $more = []): StockReceipt
    {
        $store ??= $this->store;

        return StockReceipt::create($more + [
            'store_id' => $store->id, 'branch_id' => $this->branch->id, 'idempotency_key' => (string) Str::uuid(),
            'received_at' => now(), 'created_by' => $this->owner->id,
        ]);
    }

    /**
     * @param  list<StockPosting>  $postings
     * @return list<StockMovement>
     */
    private function posted(array $postings): array
    {
        return $this->ledger()->locked($this->store->id, fn () => $this->ledger()->post($this->store->id, $postings));
    }

    /**
     * @return array{0: string|null, 1: string|null}
     */
    private function held(Ingredient $ingredient, ?int $branchId = null): array
    {
        $row = DB::table('ingredient_stocks')->where('branch_id', $branchId ?? $this->branch->id)->where('ingredient_id', $ingredient->id)->first();

        return [$row?->quantity, $row?->avg_cost];
    }

    public function test_a_stock_in_a_sale_and_a_return_write_the_ledger_and_the_balance_beside_it(): void
    {
        $this->travelTo(Carbon::parse('2026-12-20 09:00:00'));
        $receipt = $this->receipt();
        $rows = $this->posted([
            StockPosting::in($this->branch->id, $this->meat->id, '10', '950000', $receipt->id, now(), 0, $this->owner->id, '  Chorsu  '),
            StockPosting::in($this->branch->id, $this->rice->id, '25.5', '459000.00', $receipt->id, now(), 1, $this->owner->id),
        ]);

        $this->assertCount(2, $rows);
        $this->assertSame([$rows[0]->id, $rows[1]->id], StockMovement::orderBy('id')->pluck('id')->all());
        $stored = StockMovement::findOrFail($rows[0]->id);
        $this->assertSame(
            [$this->store->id, $this->branch->id, $this->meat->id, StockMovementKind::IN, '10.000000', '95000.0000', '950000.00', '10.000000', '95000.0000', 'receipt', $receipt->id, 0, null, 'Chorsu', $this->owner->id],
            [$stored->store_id, $stored->branch_id, $stored->ingredient_id, $stored->kind, $stored->quantity, $stored->unit_cost, $stored->amount, $stored->quantity_after, $stored->avg_cost_after,
                $stored->source_type, $stored->source_id, $stored->seq, $stored->source_quantity, $stored->note, $stored->created_by],
        );
        $this->assertSame(['2026-12-20 09:00:00', '2026-12-20 09:00:00'], [$stored->occurred_at->toDateTimeString(), $stored->posted_at->toDateTimeString()]);
        // What post() returned is the row as stored
        $this->assertEquals($stored->getAttributes(), $rows[0]->getAttributes());
        $this->assertSame(['25.500000', '18000.0000'], $this->held($this->rice));

        // A sold line an hour later, posted by the sweeper five minutes after it: 150 g of meat, 0.5 g of rice
        $this->travelTo(Carbon::parse('2026-12-20 10:05:00'));
        $sold = Carbon::parse('2026-12-20 10:00:00');
        $sale = $this->posted([
            StockPosting::sale($this->branch->id, $this->meat->id, '0.15', 501, $sold, '95000.0000'),
            StockPosting::sale($this->branch->id, $this->rice->id, '0.0005', 501, $sold),
        ]);
        $this->assertSame(['-0.150000', '9.850000', null, '95000.0000'], [$sale[0]->quantity, $sale[0]->quantity_after, $sale[0]->avg_cost_after, $sale[0]->unit_cost]);
        $this->assertSame(['-0.000500', '25.499500', null, null], [$sale[1]->quantity, $sale[1]->quantity_after, $sale[1]->avg_cost_after, $sale[1]->unit_cost]);
        $this->assertSame(['2026-12-20 10:00:00', '2026-12-20 10:05:00'], [$sale[0]->occurred_at->toDateTimeString(), $sale[0]->posted_at->toDateTimeString()]);

        $stock = IngredientStock::where('branch_id', $this->branch->id)->where('ingredient_id', $this->meat->id)->firstOrFail();
        $this->assertSame(
            [$this->store->id, '9.850000', '95000.0000', '2026-12-20 09:00:00', $sale[0]->id, '2026-12-20 10:05:00'],
            [$stock->store_id, $stock->quantity, $stock->avg_cost, $stock->last_in_at->toDateTimeString(), $stock->last_movement_id, $stock->updated_at->toDateTimeString()],
        );

        // The line is voided before it reached the kitchen: the exact negation of its sale rows
        $returns = $this->posted($this->ledger()->saleRows($this->store->id, [501])->get(501)->map(fn (StockMovement $row) => StockPosting::returned($row))->all());
        $this->assertSame(
            [[StockMovementKind::RETURN, '0.150000', '10.000000', '95000.0000'], [StockMovementKind::RETURN, '0.000500', '25.500000', null]],
            array_map(fn (StockMovement $row) => [$row->kind, $row->quantity, $row->quantity_after, $row->unit_cost], $returns),
        );
        $this->assertSame(['10.000000', '95000.0000'], $this->held($this->meat));
        $this->assertSame([501], $this->ledger()->returnedIds($this->store->id, [501, 502]));
        $this->assertSame([], $this->ledger()->returnedIds($this->store->id, []));

        // The other branch holds nothing of it
        $this->assertSame([null, null], $this->held($this->meat, $this->otherBranch->id));
        $this->assertSame([], app(StockBalances::class)->of($this->store->id, $this->otherBranch->id));
        $this->assertSame(
            [$this->meat->id => ['quantity' => '10.000000', 'avg_cost' => '95000.0000', 'last_in_at' => '2026-12-20 09:00:00', 'last_movement_id' => $returns[0]->id]],
            app(StockBalances::class)->of($this->store->id, $this->branch->id, [$this->meat->id, 999999]),
        );
        $this->assertSame(2, app(StockBalances::class)->query($this->store->id, $this->branch->id)->count());
    }

    public function test_postings_of_one_call_follow_each_other_and_a_balance_may_go_below_zero(): void
    {
        $receipt = $this->receipt();
        $rows = $this->posted([
            // Sold before anything was received
            StockPosting::sale($this->branch->id, $this->meat->id, '2', 1, now()),
            // The receipt covers what was oversold: the 8 kg left are worth its price
            StockPosting::in($this->branch->id, $this->meat->id, '10', '1000000', $receipt->id, now()),
            StockPosting::in($this->branch->id, $this->meat->id, '8', '640000', $receipt->id, now(), 1),
            StockPosting::batchOpen($this->branch->id, $this->meat->id, '30', 7, now(), 0, '50.000'),
        ]);

        $this->assertSame(
            [['-2.000000', null], ['8.000000', '100000.0000'], ['16.000000', '90000.0000'], ['-14.000000', null]],
            array_map(fn (StockMovement $row) => [$row->quantity_after, $row->avg_cost_after], $rows),
        );
        $this->assertSame(['-14.000000', '90000.0000'], $this->held($this->meat));
        $this->assertSame([StockMovementKind::BATCH_OPEN, 'menu_batch', 7, '50.000'], [$rows[3]->kind, $rows[3]->source_type, $rows[3]->source_id, $rows[3]->source_quantity]);

        // The qozon is topped up to 60: the second posting of the same batch
        $this->assertSame([7 => ['quantity' => '50.000', 'postings' => 1]], $this->ledger()->batchPosted($this->store->id, [7, 8]));
        $this->posted([StockPosting::batchOpen($this->branch->id, $this->meat->id, '6', 7, now(), 1, '60')]);
        $this->assertSame([7 => ['quantity' => '60.000', 'postings' => 2]], $this->ledger()->batchPosted($this->store->id, [7]));
        $this->assertSame([], $this->ledger()->batchPosted($this->store->id, []));
    }

    public function test_a_stock_in_without_an_amount_and_the_void_of_a_receipt(): void
    {
        $this->prices()->set($this->rice, '18000');
        $opening = $this->receipt();
        $rows = $this->posted([
            // An opening balance: no amount. Meat has no price anywhere; rice starts at its journal price
            StockPosting::in($this->branch->id, $this->meat->id, '4', null, $opening->id, now()),
            StockPosting::in($this->branch->id, $this->rice->id, '20', null, $opening->id, now(), 0, null, null, '18000.0000'),
        ]);
        // The adopted journal price values the balance; no row says it set an average (money review S1)
        $this->assertSame([[null, null, null], ['18000.0000', null, null]], array_map(fn (StockMovement $row) => [$row->unit_cost, $row->amount, $row->avg_cost_after], $rows));
        $this->assertSame(['4.000000', null], $this->held($this->meat));
        $this->assertSame(['20.000000', '18000.0000'], $this->held($this->rice));

        // A second gift of rice: the average exists, the fallback is not used and not written
        $gift = $this->posted([StockPosting::in($this->branch->id, $this->rice->id, '5', null, $opening->id, now(), 1, null, null, '99999')]);
        $this->assertSame([null, null, '25.000000'], [$gift[0]->unit_cost, $gift[0]->avg_cost_after, $gift[0]->quantity_after]);

        // A bought receipt, then its void: -q, -a, the same unit cost, and the average is what it was
        $bought = $this->receipt();
        $this->posted([StockPosting::in($this->branch->id, $this->rice->id, '25', '500000', $bought->id, now())]);
        $this->assertSame(['50.000000', '19000.0000'], $this->held($this->rice));

        $lines = $this->ledger()->receiptRows($this->store->id, $bought->id);
        $void = $this->posted($lines->values()->map(fn (StockMovement $row, int $i) => StockPosting::voidIn($row, $lines->max('seq') + 1 + $i, $this->owner->id, 'xato kiritildi'))->all());
        $this->assertSame(
            [StockMovementKind::IN, '-25.000000', '-500000.00', '20000.0000', '25.000000', '18000.0000', 1, 'xato kiritildi'],
            [$void[0]->kind, $void[0]->quantity, $void[0]->amount, $void[0]->unit_cost, $void[0]->quantity_after, $void[0]->avg_cost_after, $void[0]->seq, $void[0]->note],
        );
        $this->assertSame(['25.000000', '18000.0000'], $this->held($this->rice));
        $this->assertCount(2, $bought->movements);
        // A void never moves "last stock-in"
        $this->assertSame($lines[0]->posted_at->toDateTimeString(), IngredientStock::where('ingredient_id', $this->rice->id)->firstOrFail()->last_in_at->toDateTimeString());

        // The void of the line without an amount: the quantity only
        $this->posted([StockPosting::voidIn($rows[0], 1)]);
        $this->assertSame(['0.000000', null], $this->held($this->meat));
    }

    public function test_the_same_event_cannot_be_posted_twice_and_the_whole_call_rolls_back(): void
    {
        $this->posted([StockPosting::sale($this->branch->id, $this->meat->id, '0.15', 501, now())]);

        try {
            $this->posted([
                StockPosting::sale($this->branch->id, $this->rice->id, '0.2', 502, now()),
                StockPosting::sale($this->branch->id, $this->meat->id, '0.15', 501, now()),
            ]);
            $this->fail('The duplicate was accepted.');
        } catch (QueryException $e) {
            $this->assertSame('23505', $e->getCode());
        }

        // Nothing of the second call is there: not the new line's row, not its balance
        $this->assertSame(1, StockMovement::count());
        $this->assertSame(['-0.150000', null], $this->held($this->meat));
        $this->assertSame([null, null], $this->held($this->rice));

        // A return and a second seq of the same line are other events
        $this->posted([StockPosting::returned(StockMovement::firstOrFail()), new StockPosting($this->branch->id, $this->meat->id, StockMovementKind::SALE, '-0.1', StockMovement::SOURCE_ORDER_ITEM, 501, now(), null, null, 1)]);
        $this->assertSame(['-0.100000', null], $this->held($this->meat));
    }

    public function test_posting_needs_the_stores_lock_and_a_real_quantity(): void
    {
        try {
            $this->ledger()->post($this->store->id, [StockPosting::sale($this->branch->id, $this->meat->id, '1', 1, now())]);
            $this->fail('Posted without the lock.');
        } catch (LogicException $e) {
            $this->assertStringContainsString('locked()', $e->getMessage());
        }
        // Another store's lock is not this store's
        $other = $this->makeStore('Other');
        try {
            $this->ledger()->locked($other->id, fn () => $this->ledger()->post($this->store->id, [StockPosting::sale($this->branch->id, $this->meat->id, '1', 1, now())]));
            $this->fail('Posted under another store\'s lock.');
        } catch (LogicException) {
            $this->addToAssertionCount(1);
        }
        $this->assertSame(0, StockMovement::count());
        $this->assertSame([], $this->posted([]));
        // The lock nests (a stock-in that also posts inside its own transaction)
        $this->ledger()->locked($this->store->id, fn () => $this->ledger()->locked($this->store->id, fn () => $this->ledger()->post($this->store->id, [StockPosting::sale($this->branch->id, $this->meat->id, '1', 1, now())])));
        $this->assertSame(1, StockMovement::count());

        foreach ([
            fn () => StockPosting::sale($this->branch->id, $this->meat->id, '0', 1, now()),
            fn () => StockPosting::sale($this->branch->id, $this->meat->id, '-1', 1, now()),
            fn () => StockPosting::sale($this->branch->id, $this->meat->id, '0.0000001', 1, now()),
            fn () => StockPosting::in($this->branch->id, $this->meat->id, '1', '-5', 1, now()),
            fn () => new StockPosting($this->branch->id, $this->meat->id, StockMovementKind::SALE, '-1', 'banquet', 1, now()),
            fn () => new StockPosting($this->branch->id, $this->meat->id, StockMovementKind::SALE, '-1', StockMovement::SOURCE_ORDER_ITEM, 1, now(), null, '100'),
            fn () => StockPosting::returned(new StockMovement(['kind' => 'in', 'quantity' => '1'])),
            fn () => StockPosting::voidIn(new StockMovement(['kind' => 'sale', 'quantity' => '-1']), 1),
        ] as $i => $bad) {
            try {
                $bad();
                $this->fail("Posting {$i} was accepted.");
            } catch (\InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_an_ingredient_that_moved_in_the_ledger_is_archived_not_deleted_and_keeps_its_unit(): void
    {
        // No price, no recipe: only the ledger names it (an opening balance)
        $this->posted([StockPosting::in($this->branch->id, $this->meat->id, '4', null, $this->receipt()->id, now())]);

        $this->assertTrue($this->meat->isReferenced());
        $this->assertFalse($this->rice->isReferenced());
        $listed = collect($this->costingIngredients()->list($this->store->id))->pluck('locked', 'id')->all();
        $this->assertSame([$this->meat->id => true, $this->rice->id => false], $listed);
        // Its quantities are in kg: the unit cannot become pieces
        $this->assertInvalid('base_unit', fn () => $this->costingIngredients()->update($this->meat, ['base_unit' => 'piece']));

        // "Delete" archives it (the ledger's key would refuse a delete); one that never moved is deleted
        $this->assertFalse($this->costingIngredients()->remove($this->meat, $this->owner));
        $this->assertTrue($this->meat->fresh()->isArchived());
        $this->assertTrue($this->costingIngredients()->remove($this->rice, $this->owner));
        $this->assertNull($this->rice->fresh());
        $this->assertSame(['4.000000', null], $this->held($this->meat));
    }

    public function test_the_ledger_is_append_only(): void
    {
        $row = $this->posted([StockPosting::sale($this->branch->id, $this->meat->id, '0.15', 501, now())])[0];

        foreach ([
            fn () => DB::table('stock_movements')->where('id', $row->id)->update(['quantity' => '-1']),
            fn () => DB::table('stock_movements')->where('id', $row->id)->update(['note' => 'x']),
            fn () => DB::table('stock_movements')->where('id', $row->id)->delete(),
        ] as $i => $change) {
            try {
                DB::transaction($change);
                $this->fail("Change {$i} was accepted.");
            } catch (QueryException $e) {
                $this->assertSame('23001', $e->getCode());
                $this->assertStringContainsString('append-only', $e->getMessage());
            }
        }
        $this->assertSame('-0.150000', StockMovement::findOrFail($row->id)->quantity);
    }

    public function test_a_row_naming_another_stores_branch_ingredient_or_cash_movement_is_refused(): void
    {
        $other = $this->makeStore('Other');
        $theirBranch = $this->makeBranch($other, 'Their branch');
        $theirMeat = $this->ingredient("Begona go'sht", 'kg', null, 'raw', $other);
        $shift = fn (int $storeId, int $branchId) => PosShift::create(['store_id' => $storeId, 'branch_id' => $branchId, 'business_date' => '2026-12-20', 'status' => 'open', 'opened_by' => $this->owner->id, 'opened_at' => now(), 'opening_cash' => '0']);
        $expense = fn (int $storeId, int $branchId) => CashMovement::create(['store_id' => $storeId, 'branch_id' => $branchId, 'shift_id' => $shift($storeId, $branchId)->id, 'type' => 'purchase', 'category' => 'meat', 'amount' => '850000', 'user_id' => $this->owner->id]);
        $mine = $expense($this->store->id, $this->branch->id);
        $theirs = $expense($other->id, $theirBranch->id);

        $movement = fn (array $over) => $over + [
            'store_id' => $this->store->id, 'branch_id' => $this->branch->id, 'ingredient_id' => $this->meat->id, 'kind' => 'in', 'quantity' => '1',
            'quantity_after' => '1', 'source_type' => 'receipt', 'source_id' => 1, 'occurred_at' => now(), 'posted_at' => now(),
        ];
        $stock = fn (array $over) => $over + ['store_id' => $this->store->id, 'branch_id' => $this->branch->id, 'ingredient_id' => $this->meat->id, 'quantity' => '1'];
        $header = fn (array $over) => $over + ['uuid' => (string) Str::uuid(), 'store_id' => $this->store->id, 'branch_id' => $this->branch->id, 'idempotency_key' => (string) Str::uuid(), 'received_at' => now()];

        $refused = [
            'movement: their ingredient' => fn () => DB::table('stock_movements')->insert($movement(['ingredient_id' => $theirMeat->id])),
            'movement: their branch' => fn () => DB::table('stock_movements')->insert($movement(['branch_id' => $theirBranch->id])),
            'movement: my rows under their store' => fn () => DB::table('stock_movements')->insert($movement(['store_id' => $other->id])),
            'balance: their ingredient' => fn () => DB::table('ingredient_stocks')->insert($stock(['ingredient_id' => $theirMeat->id])),
            'balance: their branch' => fn () => DB::table('ingredient_stocks')->insert($stock(['branch_id' => $theirBranch->id])),
            'receipt: their branch' => fn () => DB::table('stock_receipts')->insert($header(['branch_id' => $theirBranch->id])),
            'receipt: their cash movement' => fn () => DB::table('stock_receipts')->insert($header(['cash_movement_id' => $theirs->id])),
        ];
        foreach ($refused as $what => $insert) {
            try {
                DB::transaction($insert);
                $this->fail("Accepted: {$what}");
            } catch (QueryException $e) {
                $this->assertSame('23514', $e->getCode(), $what);
            }
        }

        // The ledger itself cannot be made to write them either
        try {
            $this->posted([StockPosting::sale($this->branch->id, $theirMeat->id, '1', 1, now())]);
            $this->fail('The ledger posted another store\'s ingredient.');
        } catch (QueryException $e) {
            $this->assertSame('23514', $e->getCode());
        }
        $this->assertSame(0, StockMovement::count());
        $this->assertSame(0, DB::table('ingredient_stocks')->count());

        // The store's own rows pass, a shared expense included
        DB::table('stock_receipts')->insert($header(['cash_movement_id' => $mine->id]));
        DB::table('stock_receipts')->insert($header(['cash_movement_id' => $mine->id]));
        DB::table('stock_movements')->insert($movement([]));
        DB::table('ingredient_stocks')->insert($stock([]));
        $this->assertSame(2, StockReceipt::where('cash_movement_id', $mine->id)->count());
    }

    public function test_the_table_refuses_what_is_not_a_ledger_row(): void
    {
        $movement = fn (array $over) => $over + [
            'store_id' => $this->store->id, 'branch_id' => $this->branch->id, 'ingredient_id' => $this->meat->id, 'kind' => 'in', 'quantity' => '1',
            'quantity_after' => '1', 'source_type' => 'receipt', 'source_id' => 1, 'occurred_at' => now(), 'posted_at' => now(),
        ];
        foreach ([['kind' => 'gift'], ['source_type' => 'banquet'], ['quantity' => '0'], ['unit_cost' => '-1'], ['avg_cost_after' => '-0.0001']] as $bad) {
            try {
                DB::transaction(fn () => DB::table('stock_movements')->insert($movement($bad)));
                $this->fail('Accepted: ' . json_encode($bad));
            } catch (QueryException $e) {
                $this->assertSame('23514', $e->getCode(), json_encode($bad));
            }
        }
        // The kinds of wave A3 are accepted by the table already; a balance may be negative
        DB::table('stock_movements')->insert($movement(['kind' => 'adjust', 'source_id' => 2, 'quantity' => '-3', 'quantity_after' => '-2']));
        DB::table('stock_movements')->insert($movement(['kind' => 'waste', 'source_id' => 3, 'quantity' => '-0.000001', 'quantity_after' => '-2.000001']));
        DB::table('ingredient_stocks')->insert(['store_id' => $this->store->id, 'branch_id' => $this->branch->id, 'ingredient_id' => $this->meat->id, 'quantity' => '-2.000001']);
        $this->assertSame('-2.000001', $this->held($this->meat)[0]);

        // One idempotency key, one receipt per store
        $key = (string) Str::uuid();
        $this->receipt(null, ['idempotency_key' => $key]);
        try {
            DB::transaction(fn () => $this->receipt(null, ['idempotency_key' => $key]));
            $this->fail('The same key made two receipts.');
        } catch (QueryException $e) {
            $this->assertSame('23505', $e->getCode());
        }
    }

    public function test_the_rebuild_reproduces_every_balance_from_the_ledger(): void
    {
        $this->travelTo(Carbon::parse('2026-12-20 09:00:00'));
        $this->prices()->set($this->rice, '18000');
        $oil = $this->ingredient("Yog'", 'l');
        $first = $this->receipt();
        $this->posted([
            StockPosting::in($this->branch->id, $this->meat->id, '10', '950000', $first->id, now()),
            StockPosting::in($this->branch->id, $this->rice->id, '20', null, $first->id, now(), 0, null, null, '18000.0000'),
            StockPosting::in($this->otherBranch->id, $this->meat->id, '3', '330000', $first->id, now(), 1),
            StockPosting::in($this->branch->id, $oil->id, '5', null, $first->id, now()),
        ]);
        for ($line = 1; $line <= 40; $line++) {
            $this->travelTo(Carbon::parse('2026-12-20 10:00:00')->addMinutes($line * 7));
            $this->posted([
                StockPosting::sale($this->branch->id, $this->meat->id, bcmul((string) $line, '0.0137', 6), $line, now(), '95000'),
                StockPosting::sale($this->branch->id, $this->rice->id, '0.333333', $line, now()),
                StockPosting::sale($this->otherBranch->id, $this->meat->id, '0.2', 1000 + $line, now()),
            ]);
            if ($line % 9 === 0) {
                $receipt = $this->receipt();
                $this->posted([
                    StockPosting::in($this->branch->id, $this->meat->id, '7', (string) (700000 + $line * 1111), $receipt->id, now()),
                    StockPosting::in($this->branch->id, $this->rice->id, '10', '190000', $receipt->id, now(), 1),
                ]);
            }
            if ($line === 20) {
                $this->posted([StockPosting::batchOpen($this->branch->id, $this->rice->id, '60', 9, now(), 0, '50'), StockPosting::batchOpen($this->branch->id, $oil->id, '7.5', 9, now(), 0, '50')]);
            }
            if ($line === 30) {
                // The second receipt is voided; line 12 is returned
                $rows = $this->ledger()->receiptRows($this->store->id, $first->id + 1);
                $this->posted($rows->values()->map(fn (StockMovement $row, int $i) => StockPosting::voidIn($row, 10 + $i))->all());
                $this->posted($this->ledger()->saleRows($this->store->id, [12])->get(12)->map(fn (StockMovement $row) => StockPosting::returned($row))->all());
            }
        }

        $snapshot = fn () => DB::table('ingredient_stocks')->where('store_id', $this->store->id)->orderBy('branch_id')->orderBy('ingredient_id')->get()->map(fn (object $row) => (array) $row)->all();
        $kept = $snapshot();
        $this->assertCount(4, $kept);
        $this->assertTrue(str_starts_with(collect($kept)->firstWhere('ingredient_id', $oil->id)['quantity'], '-'), 'the oil went below zero');

        // Nothing to do: the stored rows are what the replay says
        $this->assertSame(['rows' => 4, 'changed' => 0], app(StockBalances::class)->rebuild($this->store->id, false));
        $this->artisan('stock:rebuild', ['--store' => $this->store->id, '--check' => true])->assertExitCode(0);

        // The balances are spoiled by hand: a wrong quantity, a wrong average, a row gone, a row that has no ledger
        $pork = $this->ingredient('Begona', 'kg');
        DB::table('ingredient_stocks')->where('branch_id', $this->branch->id)->where('ingredient_id', $this->meat->id)->update(['quantity' => '999', 'last_movement_id' => 1]);
        DB::table('ingredient_stocks')->where('branch_id', $this->branch->id)->where('ingredient_id', $this->rice->id)->update(['avg_cost' => '1', 'last_in_at' => null]);
        DB::table('ingredient_stocks')->where('branch_id', $this->otherBranch->id)->delete();
        DB::table('ingredient_stocks')->insert(['store_id' => $this->store->id, 'branch_id' => $this->branch->id, 'ingredient_id' => $pork->id, 'quantity' => '5']);
        // Another store's balances are not this run's
        $other = $this->makeStore('Other');
        $theirBranch = $this->makeBranch($other, 'Their branch');
        $theirMeat = $this->ingredient("Begona go'sht", 'kg', null, 'raw', $other);
        DB::table('ingredient_stocks')->insert(['store_id' => $other->id, 'branch_id' => $theirBranch->id, 'ingredient_id' => $theirMeat->id, 'quantity' => '77']);

        $this->assertSame(['rows' => 4, 'changed' => 4], app(StockBalances::class)->rebuild($this->store->id, false));
        $this->artisan('stock:rebuild', ['--store' => $this->store->id, '--check' => true])->assertExitCode(1);
        $this->assertNotEquals($kept, $snapshot(), '--check wrote nothing');

        $this->artisan('stock:rebuild', ['--store' => $this->store->id])->expectsOutputToContain('4 balance row(s), 4 rewritten')->assertExitCode(0);
        $this->assertEquals($kept, $snapshot());
        $this->artisan('stock:rebuild', ['--store' => $this->store->id, '--check' => true])->assertExitCode(0);
        $this->assertSame('77.000000', DB::table('ingredient_stocks')->where('store_id', $other->id)->value('quantity'));

        // The last ledger row of each balance says the same as the balance
        foreach ($kept as $row) {
            $last = StockMovement::findOrFail($row['last_movement_id']);
            $this->assertSame([$row['branch_id'], $row['ingredient_id'], $row['quantity']], [$last->branch_id, $last->ingredient_id, $last->quantity_after]);
        }

        $this->artisan('stock:rebuild')->assertExitCode(2);
        $this->artisan('stock:rebuild', ['--store' => 'x'])->assertExitCode(2);
        $this->artisan('stock:rebuild', ['--store' => 987654321])->assertExitCode(2);
    }

    public function test_a_request_that_cannot_get_the_lock_is_told_to_try_again(): void
    {
        // Another session holds the store's ledger lock (a sweep in progress)
        config(['database.connections.stock_holder' => config('database.connections.' . DB::getDefaultConnection())]);
        $holder = DB::connection('stock_holder');
        $holder->select('SELECT pg_advisory_lock(hashtextextended(?, 0))', [StockLedger::lockKey($this->store->id)]);

        try {
            $started = microtime(true);
            try {
                $this->ledger()->locked($this->store->id, fn () => $this->fail('The work ran without the lock.'), 300);
                $this->fail('No refusal.');
            } catch (PosActionException $e) {
                $this->assertSame(['stock_busy', 409], [$e->reason, $e->status]);
            }
            $this->assertGreaterThan(0.25, microtime(true) - $started);
            $this->assertLessThan(3, microtime(true) - $started);

            // Another store is not held up, and the refusal left this connection usable
            $other = $this->makeStore('Other');
            $this->assertSame('ok', $this->ledger()->locked($other->id, fn () => 'ok', 300));
        } finally {
            $holder->select('SELECT pg_advisory_unlock(hashtextextended(?, 0))', [StockLedger::lockKey($this->store->id)]);
            DB::disconnect('stock_holder');
        }

        // Free again; the lock's own timeout does not stay on the work that follows
        $timeout = $this->ledger()->locked($this->store->id, fn () => DB::selectOne("SELECT current_setting('lock_timeout') AS v")->v, 300);
        $this->assertSame(DB::selectOne("SELECT current_setting('lock_timeout') AS v")->v, $timeout);
    }

    public function test_the_ledger_works_inside_a_tenant_request_and_only_for_its_store(): void
    {
        $other = $this->makeStore('Other');
        $theirBranch = $this->makeBranch($other, 'Their branch');
        $theirMeat = $this->ingredient("Begona go'sht", 'kg', null, 'raw', $other);
        $theirs = StockReceipt::create(['store_id' => $other->id, 'branch_id' => $theirBranch->id, 'idempotency_key' => (string) Str::uuid(), 'received_at' => now()]);
        app(StockLedger::class)->locked($other->id, fn () => app(StockLedger::class)->post($other->id, [StockPosting::in($theirBranch->id, $theirMeat->id, '50', '5000000', $theirs->id, now())]));

        $switched = \App\Domain\Realtime\RevisionPostgresConnection::$tenantTransactions;
        app(TenantContext::class)->runAs($this->store->id, function () use ($other, $theirBranch, $theirMeat, $theirs) {
            $receipt = $this->receipt();
            $rows = $this->ledger()->locked($this->store->id, fn () => $this->ledger()->post($this->store->id, [
                StockPosting::in($this->branch->id, $this->meat->id, '10', '950000', $receipt->id, now()),
                StockPosting::sale($this->branch->id, $this->meat->id, '0.5', 1, now()),
            ]), 3000);
            $this->assertSame('9.500000', $rows[1]->quantity_after);
            $this->assertSame(['rows' => 1, 'changed' => 0], app(StockBalances::class)->rebuild($this->store->id));

            // Their rows are not there for this store's request
            $this->assertSame([$this->store->id], StockMovement::distinct()->pluck('store_id')->all());
            $this->assertNull(StockReceipt::find($theirs->id));
            $this->assertSame(0, IngredientStock::where('ingredient_id', $theirMeat->id)->count());
            $this->assertSame([], app(StockBalances::class)->of($this->store->id, $theirBranch->id));
            $this->assertTrue($this->ledger()->receiptRows($this->store->id, $theirs->id)->isEmpty());

            if (TenantRls::enabled()) {
                // The policy itself: a row for their store cannot be written from here, whatever the code says
                try {
                    $this->ledger()->locked($other->id, fn () => $this->ledger()->post($other->id, [StockPosting::sale($theirBranch->id, $theirMeat->id, '1', 2, now())]));
                    $this->fail('A tenant request wrote another store\'s ledger.');
                } catch (QueryException $e) {
                    $this->assertSame('42501', $e->getCode());
                }
                // Nor read, inside a transaction of the request (a read outside one is the reads mode's: T5)
                $this->assertSame(0, DB::transaction(fn () => DB::table('stock_movements')->where('store_id', $other->id)->count()));
                $this->assertSame(0, DB::transaction(fn () => DB::table('ingredient_stocks')->where('store_id', $other->id)->count()));
                $this->assertSame(0, DB::transaction(fn () => DB::table('stock_receipts')->where('store_id', $other->id)->count()));
            }
        });

        $this->assertSame('50.000000', DB::table('ingredient_stocks')->where('store_id', $other->id)->value('quantity'));
        $this->assertSame(1, DB::table('stock_movements')->where('store_id', $other->id)->count());
        if (TenantRls::enabled()) {
            $this->assertGreaterThan($switched, \App\Domain\Realtime\RevisionPostgresConnection::$tenantTransactions, 'the postings ran as the tenant role');
        }
    }
}
