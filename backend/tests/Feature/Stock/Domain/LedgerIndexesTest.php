<?php

namespace Tests\Feature\Stock\Domain;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Wave S: the indexes of the stock ledger and of the cost rows after the index review (docs/STOCK.md section 16).
 * A new index on these tables is a cost every sold line pays: this list is changed on purpose, with the query it is
 * for, never by the way.
 */
class LedgerIndexesTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_ledger_and_the_cost_rows_carry_exactly_the_reviewed_indexes(): void
    {
        $indexes = fn (string $table) => DB::table('pg_indexes')->where('schemaname', DB::raw('current_schema()'))->where('tablename', $table)->orderBy('indexname')->pluck('indexdef', 'indexname')->all();

        $ledger = $indexes('stock_movements');
        $this->assertSame([
            'stock_movements_average_index',
            'stock_movements_branch_history_index',
            'stock_movements_ingredient_history_index',
            'stock_movements_occurred_index',
            'stock_movements_other_kinds_index',
            'stock_movements_pkey',
            'stock_movements_source_unique',
            'stock_movements_store_id_branch_id_posted_at_index',
            'stock_movements_waste_index',
        ], array_keys($ledger));
        $this->assertStringContainsString('(ingredient_id, id)', $ledger['stock_movements_ingredient_history_index']);
        // Wave V: "Harakatlar" of a branch without an ingredient, newest first, and the newest id of a branch that
        // bounds the page, from the index alone (docs/scale/RESULTS_A.md section 10)
        $this->assertStringEndsWith('USING btree (store_id, branch_id, id)', $ledger['stock_movements_branch_history_index']);
        $this->assertStringContainsString("(store_id, branch_id, occurred_at) WHERE ((kind)::text = 'waste'::text)", $ledger['stock_movements_waste_index']);
        $this->assertStringContainsString("(store_id, branch_id, id) WHERE ((kind)::text <> 'sale'::text)", $ledger['stock_movements_other_kinds_index']);

        $this->assertSame(['order_item_costs_pkey', 'order_item_costs_store_id_business_date_index'], array_keys($indexes('order_item_costs')));
        $this->assertSame(
            ['ingredient_stocks_ingredient_id_index', 'ingredient_stocks_pkey', 'ingredient_stocks_store_id_branch_id_index'],
            array_keys($indexes('ingredient_stocks')),
        );

        // None of them is an INVALID leftover of an interrupted concurrent build
        $this->assertSame(0, DB::table('pg_index as i')->join('pg_class as c', 'c.oid', '=', 'i.indexrelid')
            ->whereIn('c.relname', array_keys($ledger))->where('i.indisvalid', false)->count());

        // The planner knows that an ingredient and a branch name their store (the one-ingredient page of Harakatlar
        // reads one page of the history index instead of every row of the ingredient)
        $this->assertSame('f', DB::table('pg_statistic_ext')->where('stxname', 'stock_movements_scope_statistics')->selectRaw('array_to_string(stxkind, \'\') as kinds')->value('kinds'));
    }
}
