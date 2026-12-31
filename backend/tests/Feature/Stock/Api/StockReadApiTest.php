<?php

namespace Tests\Feature\Stock\Api;

use App\Domain\Pos\Stock\StockLedger;
use App\Domain\Pos\Stock\StockPosting;
use App\Enums\OrderStatus;
use App\Enums\RecipeTarget;
use App\Models\Ingredient;
use App\Models\MenuBatch;
use App\Models\OrderItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * A2 (design 4): the stock pages' reads: Qoldiq (balances of a branch), Harakatlar (the ledger, by cursor) and the
 * receipts list.
 */
class StockReadApiTest extends TestCase
{
    use RefreshDatabase;
    use StockApiFixtures;

    private Ingredient $meat;

    private Ingredient $rice;

    private Ingredient $oil;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpLifecycleStore();
        $this->meat = $this->ingredient("Go'sht", 'kg');
        $this->rice = $this->ingredient('Guruch', 'kg');
        $this->oil = $this->ingredient("Yog'", 'l');
    }

    /**
     * @param  list<StockPosting>  $postings
     */
    private function ledgerPost(array $postings): void
    {
        $ledger = app(StockLedger::class);
        $ledger->locked($this->store->id, fn () => $ledger->post($this->store->id, $postings));
    }

    public function test_balances_of_a_branch(): void
    {
        $prepared = $this->ingredient('Marinad', 'kg', null, 'prepared');
        $this->saveRecipe(RecipeTarget::INGREDIENT, $prepared->id, [[$this->meat, 1, 'kg']]);
        $unitless = $this->ingredient('Birliksiz', null);
        $archived = $this->ingredient('Arxiv', 'kg');
        $archived->forceFill(['archived_at' => now()])->save();
        $gone = $this->ingredient('Eski piyoz', 'kg');
        $this->ingredient('Begona', 'kg', null, 'raw', $this->makeStore('Begona'));

        $this->received($this->receive([[$this->meat, '10', 'kg', '950000'], [$gone, '2', 'kg', '10000'], [$this->oil, '3', 'l']]));
        $this->received($this->receive([[$this->rice, '7', 'kg', '105000']], null, [], null, $this->otherBranch));
        $gone->forceFill(['archived_at' => now()])->save();
        // Sold more rice than was ever entered here; a little meat
        $this->ledgerPost([
            StockPosting::sale($this->branch->id, $this->rice->id, '1.2505', 9001, now(), null),
            StockPosting::sale($this->branch->id, $this->meat->id, '0.333456', 9001, now(), '95000'),
        ]);

        $response = $this->stock('GET', "/balances?branch_id={$this->branch->id}")->assertOk();
        $response->assertJsonPath('data.branch_id', $this->branch->id)->assertJsonPath('data.sees_money', true);
        $rows = collect($response->json('data.balances'))->keyBy('name');
        // Every raw, active ingredient with a base unit, and the archived one the ledger holds; by name
        $this->assertSame(['Eski piyoz', "Go'sht", 'Guruch', "Yog'"], $rows->keys()->all());
        $this->assertSame(
            ['ingredient_id' => $this->meat->id, 'name' => "Go'sht", 'base_unit' => 'kg', 'archived' => false, 'quantity' => '9.666544', 'negative' => false, 'moved' => true],
            array_slice($rows["Go'sht"], 0, 7, true),
        );
        $this->assertNotNull($rows["Go'sht"]['last_in_at']);
        $this->assertNotNull($rows["Go'sht"]['last_movement_at']);
        $this->assertSame(['95000.0000', '918321.68'], [$rows["Go'sht"]['avg_cost'], $rows["Go'sht"]['value']]);
        $this->assertSame(['-1.250500', true, true, null, null, null], [$rows['Guruch']['quantity'], $rows['Guruch']['negative'], $rows['Guruch']['moved'], $rows['Guruch']['last_in_at'], $rows['Guruch']['avg_cost'], $rows['Guruch']['value']]);
        $this->assertSame(['3.000000', null, null], [$rows["Yog'"]['quantity'], $rows["Yog'"]['avg_cost'], $rows["Yog'"]['value']]);
        $this->assertSame([true, '2.000000', '10000.00'], [$rows['Eski piyoz']['archived'], $rows['Eski piyoz']['quantity'], $rows['Eski piyoz']['value']]);
        $this->assertSame(['count' => 4, 'negative' => 1, 'value' => '928321.68', 'unpriced' => 1], $response->json('data.summary'));

        // The other branch: its own rice, the rest never moved there
        $other = collect($this->stock('GET', "/balances?branch_id={$this->otherBranch->id}")->assertOk()->json('data.balances'))->keyBy('name');
        $this->assertSame(["Go'sht", 'Guruch', "Yog'"], $other->keys()->all());
        $this->assertSame(['7.000000', true, '15000.0000', '105000.00'], [$other['Guruch']['quantity'], $other['Guruch']['moved'], $other['Guruch']['avg_cost'], $other['Guruch']['value']]);
        $this->assertSame(['0.000000', false, false, null, null], [$other["Go'sht"]['quantity'], $other["Go'sht"]['moved'], $other["Go'sht"]['negative'], $other["Go'sht"]['last_movement_at'], $other["Go'sht"]['avg_cost']]);

        // Filters
        $names = fn (string $query) => array_column($this->stock('GET', "/balances?branch_id={$this->branch->id}&{$query}")->assertOk()->json('data.balances'), 'name');
        $this->assertSame(['Guruch'], $names('only=negative'));
        $this->assertSame(["Go'sht", 'Guruch', "Yog'"], $names('search=G'));
        $this->assertSame(["Go'sht"], $names('search=SHT'));
        $this->assertSame(['Guruch'], $names('search=URU'));
        $this->assertSame([], $names('search=%25'));
        $this->assertSame(['Eski piyoz', "Go'sht", 'Guruch', "Yog'"], $names('only=moved'));
    }

    public function test_only_moved_lists_what_the_ledger_holds(): void
    {
        $this->received($this->receive([[$this->oil, '3', 'l']]));
        $response = $this->stock('GET', "/balances?branch_id={$this->branch->id}&only=moved")->assertOk();
        $this->assertSame(["Yog'"], array_column($response->json('data.balances'), 'name'));
        $this->assertSame(['count' => 1, 'negative' => 0, 'value' => '0.00', 'unpriced' => 1], $response->json('data.summary'));
        $this->stock('GET', "/balances?branch_id={$this->branch->id}&only=all")->assertStatus(422)->assertJsonValidationErrors('only');
    }

    public function test_movements_newest_first_with_their_sources(): void
    {
        $receipt = $this->received($this->receive([[$this->meat, '10', 'kg', '950000'], [$this->rice, '20', 'kg', '300000']], null, ['note' => 'Chorsu']));
        $order = $this->makeOrder(OrderStatus::DELIVERED, ['branch_id' => $this->branch->id]);
        $item = OrderItem::create(['order_id' => $order->id, 'product_variant_id' => $this->variant->id, 'product_name' => 'Cheeseburger', 'variant_name' => 'Regular', 'quantity' => 2, 'unit_price' => 25000, 'total_price' => 50000]);
        $batch = MenuBatch::create([
            'store_id' => $this->store->id, 'branch_id' => $this->branch->id, 'product_id' => $this->product->id, 'quantity_produced' => '40', 'quantity_left' => '40',
            'started_at' => now()->subHour(),
        ]);
        $this->ledgerPost([
            StockPosting::sale($this->branch->id, $this->meat->id, '0.2', (int) $item->id, now()->subMinutes(30), '95000'),
            StockPosting::batchOpen($this->branch->id, $this->rice->id, '8', (int) $batch->id, now()->subHour(), 0, '40.000', '15000'),
        ]);
        $this->received($this->receive([[$this->rice, '1', 'kg']], null, [], null, $this->otherBranch));

        $response = $this->stock('GET', "/movements?branch_id={$this->branch->id}")->assertOk();
        $response->assertJsonPath('data.next_cursor', null)->assertJsonPath('meta.next_cursor', null)->assertJsonPath('data.sees_money', true);
        $rows = $response->json('data.movements');
        $this->assertSame(['batch_open', 'sale', 'in', 'in'], array_column($rows, 'kind'));
        $this->assertSame(['-8.000000', '-0.200000', '20.000000', '10.000000'], array_column($rows, 'quantity'));
        $this->assertSame(['12.000000', '9.800000', '20.000000', '10.000000'], array_column($rows, 'quantity_after'));

        [$qozon, $sale, , $in] = $rows;
        $this->assertSame(['Guruch', 'kg', 'menu_batch', $batch->id, (string) $batch->uuid, 'Qozon: Cheeseburger', null, '15000.0000', null, null], [
            $qozon['ingredient_name'], $qozon['base_unit'], $qozon['source_type'], $qozon['source_id'], $qozon['source_uuid'], $qozon['source_label'], $qozon['created_by_name'],
            $qozon['unit_cost'], $qozon['amount'], $qozon['avg_cost_after'],
        ]);
        $this->assertSame(['order_item', $item->id, (string) $order->uuid, '95000.0000'], [$sale['source_type'], $sale['source_id'], $sale['source_uuid'], $sale['unit_cost']]);
        $this->assertStringContainsString($item->product_name, (string) $sale['source_label']);
        $this->assertStringContainsString('#' . $order->short_code, (string) $sale['source_label']);
        $this->assertSame(["Go'sht", 'in', 'receipt', $receipt->id, (string) $receipt->uuid, 'Kirim', $this->owner->name, '95000.0000', '950000.00', '95000.0000'], [
            $in['ingredient_name'], $in['kind'], $in['source_type'], $in['source_id'], $in['source_uuid'], $in['source_label'], $in['created_by_name'],
            $in['unit_cost'], $in['amount'], $in['avg_cost_after'],
        ]);
        $this->assertNotSame('', (string) $in['kind_label']);
        $this->assertNotNull($in['occurred_at']);
        $this->assertNotNull($in['posted_at']);

        // One ingredient, one kind
        $only = fn (string $query) => array_column($this->stock('GET', "/movements?branch_id={$this->branch->id}&{$query}")->assertOk()->json('data.movements'), 'quantity');
        $this->assertSame(['-0.200000', '10.000000'], $only("ingredient_id={$this->meat->id}"));
        $this->assertSame(['20.000000', '10.000000'], $only('kind=in'));
        $this->assertSame([], $only('kind=waste'));
        $this->assertSame(['-8.000000'], $only("kind=batch_open&ingredient_id={$this->rice->id}"));
        $this->stock('GET', "/movements?branch_id={$this->branch->id}&kind=theft")->assertStatus(422)->assertJsonValidationErrors('kind');

        // By the day it was posted (the store's days), at most 93 days
        $today = now('Asia/Tashkent')->toDateString();
        $yesterday = now('Asia/Tashkent')->subDay()->toDateString();
        $this->assertCount(4, $only("from={$today}&to={$today}"));
        $this->assertCount(0, $only("from={$yesterday}&to={$yesterday}"));
        $this->assertCount(4, $only("from={$yesterday}"));
        $this->stock('GET', "/movements?branch_id={$this->branch->id}&from=2026-01-01&to=2026-04-05")->assertStatus(422)->assertJsonValidationErrors('to');
        $this->stock('GET', "/movements?branch_id={$this->branch->id}&from=2026-01-01&to=2026-04-04")->assertOk();
        $this->stock('GET', "/movements?branch_id={$this->branch->id}&from=2026-02-01&to=2026-01-01")->assertStatus(422);
        $this->stock('GET', "/movements?branch_id={$this->branch->id}&from=bugun")->assertStatus(422);

        // A voided receipt's rows say so
        $this->stock('POST', "/receipts/{$receipt->uuid}/void", ['reason' => 'Xato'])->assertOk();
        $rows = $this->stock('GET', "/movements?branch_id={$this->branch->id}&ingredient_id={$this->meat->id}")->json('data.movements');
        $this->assertSame(['-10.000000', 'Kirim (bekor qilingan)', 'Xato', '-950000.00'], [$rows[0]['quantity'], $rows[0]['source_label'], $rows[0]['note'], $rows[0]['amount']]);
    }

    public function test_movements_and_receipts_come_in_cursor_pages(): void
    {
        foreach (range(1, 5) as $i) {
            $this->received($this->receive([[$this->rice, (string) $i, 'kg', (string) ($i * 15000)]]));
        }
        $seen = [];
        $cursor = null;
        $pages = 0;
        do {
            $response = $this->stock('GET', "/movements?branch_id={$this->branch->id}&per_page=2" . ($cursor === null ? '' : "&cursor={$cursor}"))->assertOk();
            $seen = [...$seen, ...array_column($response->json('data.movements'), 'quantity')];
            $cursor = $response->json('data.next_cursor');
            $this->assertSame($cursor, $response->json('meta.next_cursor'));
            $pages++;
        } while ($cursor !== null && $pages < 10);
        $this->assertSame(3, $pages);
        $this->assertSame(['5.000000', '4.000000', '3.000000', '2.000000', '1.000000'], $seen);

        $seen = [];
        $cursor = null;
        $pages = 0;
        do {
            $response = $this->stock('GET', "/receipts?branch_id={$this->branch->id}&per_page=2" . ($cursor === null ? '' : "&cursor={$cursor}"))->assertOk();
            $seen = [...$seen, ...array_column($response->json('data.receipts'), 'total_amount')];
            $cursor = $response->json('data.next_cursor');
            $this->assertSame($cursor, $response->json('meta.next_cursor'));
            $pages++;
        } while ($cursor !== null && $pages < 10);
        $this->assertSame(3, $pages);
        $this->assertSame(['75000.00', '60000.00', '45000.00', '30000.00', '15000.00'], $seen);
        $this->stock('GET', "/movements?branch_id={$this->branch->id}&per_page=201")->assertStatus(422);
        $this->stock('GET', "/receipts?branch_id={$this->branch->id}&per_page=0")->assertStatus(422);
    }

    /**
     * Wave V: the page is bounded by the branch's newest ledger id, read from stock_movements_branch_history_index
     * (store_id, branch_id, id). Without the bound, a branch that holds a large share of the ledger and has been quiet
     * sent PostgreSQL backwards along the primary key through everything the other stores wrote since
     * (docs/scale/RESULTS_A.md section 10). The bound changes no result.
     */
    public function test_movements_are_bounded_by_the_newest_row_of_the_branch(): void
    {
        $statements = [];
        \Illuminate\Support\Facades\DB::listen(function ($query) use (&$statements) {
            if (str_contains($query->sql, 'from "stock_movements"') && str_contains($query->sql, 'order by "id" desc')) {
                $statements[] = [$query->sql, $query->bindings];
            }
        });

        $this->stock('GET', "/movements?branch_id={$this->branch->id}")->assertOk();

        $this->assertCount(1, $statements);
        [$sql, $bindings] = $statements[0];
        $this->assertStringContainsString(
            '"id" <= (select max(id) from "stock_movements" where "store_id" = ? and "branch_id" = ?)',
            $sql,
        );
        $this->assertSame([$this->store->id, $this->branch->id, $this->store->id, $this->branch->id], array_slice($bindings, 0, 4));
    }

    public function test_the_bound_changes_no_page_of_any_filter(): void
    {
        // Two branches and another store write in turns, so no branch's rows are neighbours in the ledger
        $other = $this->makeStore('Begona');
        $foreign = $this->ingredient('Begona un', 'kg', null, 'raw', $other);
        $foreignBranch = $this->makeBranch($other, 'Begona filial');
        $ledger = app(StockLedger::class);
        foreach (range(1, 6) as $i) {
            $this->received($this->receive([[$this->rice, (string) $i, 'kg', (string) ($i * 15000)], [$this->meat, '1', 'kg', '95000']]));
            $this->received($this->receive([[$this->rice, '1', 'kg']], null, [], null, $this->otherBranch));
            $ledger->locked($other->id, fn () => $ledger->post($other->id, [
                StockPosting::sale($foreignBranch->id, $foreign->id, '0.5', 900000 + $i, now(), '1000'),
            ]));
            $this->ledgerPost([StockPosting::sale($this->branch->id, $this->meat->id, '0.2', 800000 + $i, now()->subMinutes($i), '95000')]);
        }
        // The newest rows of the ledger are not this branch's
        $this->received($this->receive([[$this->oil, '2', 'l']], null, [], null, $this->otherBranch));

        $today = now()->timezone('Asia/Tashkent')->toDateString();
        $yesterday = now()->timezone('Asia/Tashkent')->subDay()->toDateString();
        $filters = [
            '' => [],
            'kind=sale' => ['kind' => 'sale'],
            'kind=in' => ['kind' => 'in'],
            'kind=waste' => ['kind' => 'waste'],
            "ingredient_id={$this->meat->id}" => ['ingredient_id' => $this->meat->id],
            "ingredient_id={$this->rice->id}&kind=in" => ['ingredient_id' => $this->rice->id, 'kind' => 'in'],
            "from={$today}&to={$today}" => [],
            "from={$yesterday}&to={$yesterday}" => null,
        ];
        $compared = 0;
        foreach ([$this->branch, $this->otherBranch] as $branch) {
            foreach ($filters as $query => $where) {
                // What the ledger holds for the filter, asked plainly (no bound, no page)
                $expected = $where === null ? [] : \Illuminate\Support\Facades\DB::table('stock_movements')
                    ->where('store_id', $this->store->id)->where('branch_id', $branch->id)->where($where)
                    ->orderByDesc('id')->pluck('id')->map(fn ($id) => (int) $id)->all();

                $seen = [];
                $cursor = null;
                $pages = 0;
                do {
                    $response = $this->stock('GET', "/movements?branch_id={$branch->id}&per_page=4" . ($query === '' ? '' : "&{$query}") . ($cursor === null ? '' : "&cursor={$cursor}"))->assertOk();
                    $page = array_column($response->json('data.movements'), 'id');
                    $this->assertLessThanOrEqual(4, count($page));
                    $seen = [...$seen, ...$page];
                    $cursor = $response->json('data.next_cursor');
                    $pages++;
                } while ($cursor !== null && $pages < 20);

                $this->assertSame($expected, $seen, "branch {$branch->id}, filter '{$query}'");
                $compared += $expected === [] ? 0 : 1;
            }
        }
        $this->assertGreaterThanOrEqual(10, $compared);

        // A branch that has no ledger row at all: an empty page, not an error
        $empty = $this->makeBranch($this->store, 'Yangi filial');
        $this->stock('GET', "/movements?branch_id={$empty->id}")->assertOk()
            ->assertJsonPath('data.movements', [])->assertJsonPath('data.next_cursor', null);
        $this->stock('GET', "/movements?branch_id={$empty->id}&cursor=5&kind=sale")->assertOk()->assertJsonPath('data.movements', []);
    }

    public function test_the_receipts_of_a_branch(): void
    {
        $expense = $this->expense('meat', '1000000');
        $first = $this->received($this->receive([[$this->meat, '10', 'kg', '950000'], [$this->oil, '500', 'ml']], null, ['note' => 'Qassob', 'cash_movement_uuid' => $expense->uuid]));
        $second = $this->received($this->receive([[$this->rice, '20', 'kg', '300000']]));
        $elsewhere = $this->received($this->receive([[$this->rice, '1', 'kg']], null, [], null, $this->otherBranch));
        $this->stock('POST', "/receipts/{$second->uuid}/void", ['reason' => 'Ikki marta kiritilgan'])->assertOk();

        $response = $this->stock('GET', "/receipts?branch_id={$this->branch->id}")->assertOk()->assertJsonPath('data.sees_money', true);
        $rows = $response->json('data.receipts');
        $this->assertSame([$second->uuid, $first->uuid], array_column($rows, 'uuid'));
        $this->assertSame(
            [
                'uuid' => (string) $first->uuid, 'branch_id' => $this->branch->id, 'note' => 'Qassob', 'created_by_name' => $this->owner->name,
                'cash_movement_uuid' => (string) $expense->uuid, 'cash_movement_category' => 'meat', 'voided_at' => null, 'voided_by_name' => null, 'void_reason' => null,
                'document_number' => null, 'document_date' => null, 'supplier' => null, // typed by hand
                'lines' => [
                    ['ingredient_id' => $this->meat->id, 'name' => "Go'sht", 'base_unit' => 'kg', 'quantity' => '10.000000', 'amount' => '950000.00', 'unit_cost' => '95000.0000'],
                    ['ingredient_id' => $this->oil->id, 'name' => "Yog'", 'base_unit' => 'l', 'quantity' => '0.500000', 'amount' => null, 'unit_cost' => null],
                ],
                'total_amount' => '950000.00',
            ],
            array_diff_key($rows[1], ['received_at' => 1]),
        );
        // A voided receipt keeps its lines as they were entered
        $this->assertSame(['Ikki marta kiritilgan', $this->owner->name, '300000.00', 1], [$rows[0]['void_reason'], $rows[0]['voided_by_name'], $rows[0]['total_amount'], count($rows[0]['lines'])]);
        $this->assertSame('20.000000', $rows[0]['lines'][0]['quantity']);

        $uuids = fn (string $query) => array_column($this->stock('GET', "/receipts?branch_id={$this->branch->id}&{$query}")->assertOk()->json('data.receipts'), 'uuid');
        $this->assertSame([$second->uuid], $uuids('voided=1'));
        $this->assertSame([$first->uuid], $uuids('voided=0'));
        $this->assertSame([], $uuids('from=2026-01-01&to=2026-01-31'));
        $this->assertCount(2, $uuids('from=' . now('Asia/Tashkent')->toDateString()));
        $this->assertSame([$elsewhere->uuid], array_column($this->stock('GET', "/receipts?branch_id={$this->otherBranch->id}")->json('data.receipts'), 'uuid'));

        $this->stock('GET', "/receipts/{$first->uuid}")->assertOk()->assertJsonPath('data.uuid', $first->uuid)->assertJsonPath('data.lines.0.amount', '950000.00');
        $this->stock('GET', '/receipts/' . \Illuminate\Support\Str::uuid())->assertStatus(404);
    }
}
