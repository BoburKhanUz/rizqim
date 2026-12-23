<?php

namespace Tests\Feature\Stock\Api;

use App\Enums\Permission;
use App\Enums\RecipeTarget;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\CashMovement;
use App\Models\Ingredient;
use App\Models\IngredientPrice;
use App\Models\StockMovement;
use App\Models\StockReceipt;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * A2 (design 3): stock-in through POST /owner/stock/receipts, its void, and the bozorlik expenses a receipt may be
 * entered from. The ledger's own math is F1's (tests/Unit/Stock, tests/Feature/Stock/Domain): here, what the API takes,
 * refuses, stores and answers.
 */
class StockReceiptApiTest extends TestCase
{
    use RefreshDatabase;
    use StockApiFixtures;

    private Ingredient $meat;

    private Ingredient $rice;

    private Ingredient $oil;

    private Ingredient $eggs;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpLifecycleStore();
        $this->meat = $this->ingredient("Go'sht", 'kg', '90000');
        $this->rice = $this->ingredient('Guruch', 'kg');
        $this->oil = $this->ingredient("Yog'", 'l');
        $this->eggs = $this->ingredient('Tuxum', 'piece');
    }

    public function test_a_receipt_posts_its_lines_in_base_units_and_prices_them(): void
    {
        $response = $this->receive([
            [$this->meat, '10', 'kg', '950000'],
            [$this->rice, '2500', 'g', '45000.50'],
            [$this->oil, '500', 'ml'],
            [$this->eggs, '30', 'piece', '42000'],
        ], null, ['note' => '  Chorsu bozori  ']);
        $receipt = $this->received($response);

        $response->assertJsonPath('data.replayed', false)
            ->assertJsonPath('data.receipt.branch_id', $this->branch->id)
            ->assertJsonPath('data.receipt.note', 'Chorsu bozori')
            ->assertJsonPath('data.receipt.created_by_name', $this->owner->name)
            ->assertJsonPath('data.receipt.voided_at', null)
            ->assertJsonPath('data.receipt.total_amount', '1037000.50')
            ->assertJsonPath('data.receipt.lines.0', ['ingredient_id' => $this->meat->id, 'name' => "Go'sht", 'base_unit' => 'kg', 'quantity' => '10.000000', 'amount' => '950000.00', 'unit_cost' => '95000.0000'])
            ->assertJsonPath('data.receipt.lines.1.quantity', '2.500000')
            ->assertJsonPath('data.receipt.lines.1.unit_cost', '18000.2000')
            ->assertJsonPath('data.receipt.lines.2', ['ingredient_id' => $this->oil->id, 'name' => "Yog'", 'base_unit' => 'l', 'quantity' => '0.500000', 'amount' => null, 'unit_cost' => null])
            ->assertJsonPath('data.receipt.lines.3.quantity', '30.000000');

        // The header, stamped by the server
        $this->assertSame([$this->store->id, $this->branch->id, $this->owner->id, '1037000.50', null], [$receipt->store_id, $receipt->branch_id, $receipt->created_by, (string) $receipt->total_amount, $receipt->cash_movement_id]);
        $this->assertTrue($receipt->received_at->diffInSeconds(now()) < 10);

        // The ledger and the balances
        $rows = StockMovement::where('source_type', 'receipt')->where('source_id', $receipt->id)->orderBy('seq')->get();
        $this->assertSame([0, 1, 2, 3], $rows->pluck('seq')->all());
        $this->assertSame(['in'], $rows->pluck('kind')->map->value->unique()->values()->all());
        $this->assertSame([$this->owner->id], $rows->pluck('created_by')->unique()->values()->all());
        $this->assertSame(['10.000000', '95000.0000'], $this->held($this->meat));
        $this->assertSame(['2.500000', '18000.2000'], $this->held($this->rice));
        $this->assertSame(['0.500000', null], $this->held($this->oil));
        $this->assertSame(['30.000000', '1400.0000'], $this->held($this->eggs));
        $this->assertSame([null, null], $this->held($this->meat, $this->otherBranch));

        // Owner decision 3: a priced line sets the ingredient's price, source receipt; an unpriced line does not
        $price = fn (Ingredient $ingredient) => IngredientPrice::where('ingredient_id', $ingredient->id)->orderByDesc('id')->first();
        $this->assertSame(['95000.0000', 'receipt', $this->owner->id], [(string) $price($this->meat)->price, $price($this->meat)->source, $price($this->meat)->created_by]);
        $this->assertSame(['18000.2000', 'receipt'], [(string) $price($this->rice)->price, $price($this->rice)->source]);
        $this->assertNull($price($this->oil));
        $this->costing('GET', '/ingredients')->assertOk()->assertJsonFragment(['id' => $this->meat->id, 'price' => '95000.0000']);

        // Audited, with what was entered
        $audit = AuditLog::where('store_id', $this->store->id)->where('action', 'stock.received')->sole();
        $this->assertSame([$this->owner->id, $this->branch->id, $receipt->id], [$audit->user_id, $audit->branch_id, $audit->model_id]);
        $this->assertSame((string) $receipt->uuid, $audit->payload_json['receipt']);
        $this->assertCount(4, $audit->payload_json['lines']);
        $this->assertSame(["Go'sht", '10.000000', 'kg', '950000.00'], array_values($audit->payload_json['lines'][0]));
        $this->assertContains('ingredient.price_changed', $this->auditActions('ingredient.'));
    }

    public function test_a_second_receipt_moves_the_average_and_an_unpriced_line_adopts_the_journal_price(): void
    {
        $this->received($this->receive([[$this->meat, '10', 'kg', '900000']]));
        $this->received($this->receive([[$this->meat, '10', 'kg', '1000000']]));
        $this->assertSame(['20.000000', '95000.0000'], $this->held($this->meat));

        // An opening balance of an ingredient the journal prices: worth that price until a receipt says otherwise
        $salt = $this->ingredient('Tuz', 'kg', '3000');
        $this->received($this->receive([[$salt, '5', 'kg']]));
        $this->assertSame(['5.000000', '3000.0000'], $this->held($salt));
        $this->assertSame(1, IngredientPrice::where('ingredient_id', $salt->id)->count());

        // The same ingredient twice in one receipt (two bags, two prices)
        $this->received($this->receive([[$this->rice, '10', 'kg', '150000'], [$this->rice, '10', 'kg', '170000']]));
        $this->assertSame(['20.000000', '16000.0000'], $this->held($this->rice));
        $this->assertSame('17000.0000', (string) IngredientPrice::where('ingredient_id', $this->rice->id)->orderByDesc('id')->first()->price);
    }

    public function test_the_same_key_answers_the_first_receipt_and_writes_nothing(): void
    {
        $key = (string) Str::uuid();
        $first = $this->receive([[$this->meat, '10', 'kg', '950000']], null, [], $key);
        $uuid = $this->received($first)->uuid;
        $before = [StockReceipt::count(), StockMovement::count(), IngredientPrice::count(), AuditLog::count()];

        // A retry, even with another body, and the key in upper case in the header
        $again = $this->receive([[$this->meat, '99', 'kg', '1']], null, [], $key)->assertOk();
        $again->assertJsonPath('data.replayed', true)->assertJsonPath('data.receipt.uuid', $uuid)->assertJsonPath('data.receipt.lines.0.quantity', '10.000000');
        $body = ['branch_id' => $this->branch->id, 'lines' => [['ingredient_id' => $this->meat->id, 'quantity' => '1', 'unit' => 'kg']]];
        $this->stock('POST', '/receipts', $body, null, ['Idempotency-Key' => strtoupper($key)])->assertOk()->assertJsonPath('data.receipt.uuid', $uuid);
        $this->assertSame($before, [StockReceipt::count(), StockMovement::count(), IngredientPrice::count(), AuditLog::count()]);
        $this->assertSame(['10.000000', '95000.0000'], $this->held($this->meat));

        // The same key for another branch is a client bug, not a replay
        $this->receive([[$this->meat, '1', 'kg']], null, [], $key, $this->otherBranch)->assertStatus(409)->assertJsonPath('data.reason', 'idempotency_key_reused');

        // No key: 428; a key that is not a UUID: 422. Nothing written
        $this->stock('POST', '/receipts', $body)->assertStatus(428)->assertJsonPath('data.reason', 'idempotency_key_required');
        $this->stock('POST', '/receipts', $body, null, ['Idempotency-Key' => 'kirim-1'])->assertStatus(422)->assertJsonPath('data.reason', 'idempotency_key_invalid');
        $this->stock('POST', '/receipts', $body + ['idempotency_key' => 'kirim-1'])->assertStatus(422)->assertJsonValidationErrors('idempotency_key');
        $this->assertSame($before[0], StockReceipt::count());

        // Another store may use the same key: it is unique per store
        $stranger = $this->makeStore('Begona');
        $strangerBranch = $this->makeBranch($stranger, 'Begona filial');
        $strangerOwner = $this->makeStaff(UserRole::OWNER, null, $stranger);
        $theirs = $this->ingredient('Sabzi', 'kg', null, 'raw', $stranger);
        $this->received($this->receive([[$theirs, '3', 'kg']], $strangerOwner, [], $key, $strangerBranch));
        $this->assertSame(2, StockReceipt::count());
    }

    public function test_what_a_receipt_refuses(): void
    {
        $prepared = $this->ingredient('Marinad', 'kg', null, 'prepared');
        $this->saveRecipe(RecipeTarget::INGREDIENT, $prepared->id, [[$this->meat, 1, 'kg']]);
        $archived = $this->ingredient('Eski', 'kg');
        $archived->forceFill(['archived_at' => now()])->save();
        $unitless = $this->ingredient('Birliksiz', null);
        $foreign = $this->ingredient('Begona sabzi', 'kg', null, 'raw', $this->makeStore('Begona'));

        $cases = [
            'lines.0.ingredient_id' => [
                [[$prepared, '1', 'kg']], [[$archived, '1', 'kg']], [[$unitless, '1', 'kg']], [[$foreign, '1', 'kg']],
            ],
            'lines.0.unit' => [
                [[$this->meat, '1', 'l']], [[$this->oil, '1', 'kg']], [[$this->eggs, '1', 'g']],
            ],
            'lines.0.quantity' => [
                [[$this->meat, '0', 'kg']], [[$this->meat, '-1', 'kg']], [[$this->meat, '1,5', 'kg']], [[$this->meat, '0.0000001', 'kg']],
                // 0.0005 g is below a millionth of a kilogram; 100 000.001 kg is above the typing guard
                [[$this->meat, '0.0005', 'g']], [[$this->meat, '100000.001', 'kg']], [[$this->meat, '100000001', 'g']],
            ],
            'lines.0.amount' => [
                [[$this->meat, '1', 'kg', '0']], [[$this->meat, '1', 'kg', '-5']], [[$this->meat, '1', 'kg', '10.123']], [[$this->meat, '1', 'kg', 'ming']],
                // A sum that rounds to a unit price of zero
                [[$this->meat, '100000', 'kg', '0.01']],
            ],
        ];
        foreach ($cases as $field => $bodies) {
            foreach ($bodies as $i => $lines) {
                $this->receive($lines, null, ['confirm' => true])->assertStatus(422)->assertJsonValidationErrors($field);
            }
        }
        // The edge that is allowed: a thousandth of a gram, and exactly 100 000 kg
        $this->received($this->receive([[$this->rice, '0.001', 'g'], [$this->oil, '100000', 'l']]));
        $this->assertSame('0.000001', $this->held($this->rice)[0]);

        $this->receive([])->assertStatus(422)->assertJsonValidationErrors('lines');
        $this->receive(array_fill(0, 51, [$this->rice, '1', 'kg']))->assertStatus(422)->assertJsonValidationErrors('lines');
        $this->received($this->receive(array_fill(0, 50, [$this->eggs, '1', 'piece'])));
        $this->receive([[$this->meat, '1', 'kg']], null, ['branch_id' => 999999])->assertStatus(404);
        $this->stock('POST', '/receipts', ['idempotency_key' => (string) Str::uuid(), 'lines' => [['ingredient_id' => $this->meat->id, 'quantity' => '1', 'unit' => 'kg']]])->assertStatus(422);

        // All or nothing: one bad line and nothing of the receipt is kept
        $before = [StockReceipt::count(), StockMovement::count()];
        $this->receive([[$this->meat, '1', 'kg', '95000'], [$prepared, '1', 'kg']])->assertStatus(422)->assertJsonValidationErrors('lines.1.ingredient_id');
        $this->assertSame($before, [StockReceipt::count(), StockMovement::count()]);
        $this->assertSame('90000.0000', (string) IngredientPrice::where('ingredient_id', $this->meat->id)->orderByDesc('id')->first()->price);
    }

    public function test_a_price_jump_has_to_be_confirmed(): void
    {
        // 90 000 a kilogram is known. A slip of a zero: 10 kg for 9 500 000, or 10 g typed as kg
        foreach ([[[$this->meat, '10', 'kg', '9500000']], [[$this->rice, '1', 'kg', '15000'], [$this->meat, '10', 'kg', '95000']]] as $lines) {
            $key = (string) Str::uuid();
            $refused = $this->receive($lines, null, [], $key)->assertStatus(422)->assertJsonPath('data.reason', 'price_jump');
            $jump = $refused->json('data.lines.0');
            $this->assertSame([$this->meat->id, "Go'sht", '90000.0000'], [$jump['ingredient_id'], $jump['name'], $jump['current_price']]);
            $this->assertSame(count($lines) - 1, $jump['index']);
            $this->assertCount(1, $refused->json('data.lines'));
            $this->assertStringContainsString("Go'sht", (string) $refused->json('message'));
            $this->assertSame(0, StockReceipt::count());
        }

        // Three times and a third are still inside; an ingredient without a price is never asked about
        $this->received($this->receive([[$this->meat, '1', 'kg', '270000'], [$this->rice, '1', 'kg', '999999']]));
        $this->received($this->receive([[$this->meat, '3', 'kg', '270000']]));
        $this->receive([[$this->meat, '1', 'kg', '29999']])->assertStatus(422)->assertJsonPath('data.reason', 'price_jump')->assertJsonPath('data.lines.0.new_price', '29999.0000');

        // Confirmed: saved as typed, with the same key as the refused try
        $key = (string) Str::uuid();
        $this->receive([[$this->meat, '10', 'kg', '9500000']], null, [], $key)->assertStatus(422);
        $this->received($this->receive([[$this->meat, '10', 'kg', '9500000']], null, ['confirm' => true], $key));
        $this->assertSame('950000.0000', (string) IngredientPrice::where('ingredient_id', $this->meat->id)->orderByDesc('id')->first()->price);
    }

    public function test_a_receipt_from_a_bozorlik_expense(): void
    {
        $bazaar = $this->expense('bazaar', '850000', null, 'Chorsu');
        $meat = $this->expense('meat', '1200000');
        $supplies = $this->expense('supplies', '60000', null, 'Salfetka');
        $elsewhere = $this->expense('bazaar', '300000', $this->otherBranch);
        $old = $this->expense('bread', '40000', null, null, now()->subDays(20)->toDateTimeString());
        $wage = CashMovement::create(['store_id' => $this->store->id, 'branch_id' => $this->branch->id, 'shift_id' => $bazaar->shift_id, 'type' => 'wage', 'category' => 'advance', 'amount' => '50000', 'user_id' => $this->owner->id]);

        $list = $this->stock('GET', "/purchases?branch_id={$this->branch->id}")->assertOk();
        $this->assertEqualsCanonicalizing([$bazaar->uuid, $meat->uuid], array_column($list->json('data.purchases'), 'uuid'));
        $row = collect($list->json('data.purchases'))->firstWhere('uuid', $bazaar->uuid);
        $this->assertSame(['bazaar', 'Chorsu', $this->owner->name, 0, false, null, '850000.00', '0.00', '850000.00'], [
            $row['category'], $row['note'], $row['user_name'], $row['receipts'], $row['received'], $row['suggested_ingredient_id'], $row['amount'], $row['received_amount'], $row['remaining_amount'],
        ]);

        // Two receipts share the expense; the sum may pass it (part was paid from the pocket): shown, never refused
        $first = $this->received($this->receive([[$this->rice, '20', 'kg', '300000']], null, ['cash_movement_uuid' => $bazaar->uuid]));
        $this->assertSame($bazaar->id, $first->cash_movement_id);
        $this->received($this->receive([[$this->oil, '10', 'l', '600000']], null, ['cash_movement_uuid' => $bazaar->uuid]));
        $this->received($this->receive([[$this->meat, '12', 'kg', '1140000']], null, ['cash_movement_uuid' => $meat->uuid]));
        $voided = $this->received($this->receive([[$this->rice, '1', 'kg', '15000']], null, ['cash_movement_uuid' => $meat->uuid]));
        $this->stock('POST', "/receipts/{$voided->uuid}/void", ['reason' => 'Xato kiritildi'])->assertOk();

        $list = $this->stock('GET', "/purchases?branch_id={$this->branch->id}")->assertOk();
        $rows = collect($list->json('data.purchases'))->keyBy('uuid');
        $this->assertSame([2, true, '900000.00', '-50000.00'], [$rows[$bazaar->uuid]['receipts'], $rows[$bazaar->uuid]['received'], $rows[$bazaar->uuid]['received_amount'], $rows[$bazaar->uuid]['remaining_amount']]);
        // A voided receipt no longer counts; the category hint is the ingredient last received under a meat expense
        $this->assertSame([1, '1140000.00', '60000.00', $this->meat->id], [$rows[$meat->uuid]['receipts'], $rows[$meat->uuid]['received_amount'], $rows[$meat->uuid]['remaining_amount'], $rows[$meat->uuid]['suggested_ingredient_id']]);
        $this->stock('GET', "/receipts/{$first->uuid}")->assertOk()->assertJsonPath('data.cash_movement_uuid', $bazaar->uuid)->assertJsonPath('data.cash_movement_category', 'bazaar');

        // The cash movement itself is never changed
        $this->assertSame(['850000.00', 'Chorsu'], [(string) $bazaar->refresh()->amount, $bazaar->note]);

        // Not received first; a wider period brings the old one
        $third = $this->expense('other', '10000', null, 'Limon');
        $list = $this->stock('GET', "/purchases?branch_id={$this->branch->id}&from=" . now()->subDays(30)->toDateString() . '&to=' . now()->addDay()->toDateString())->assertOk();
        $uuids = array_column($list->json('data.purchases'), 'uuid');
        $this->assertEqualsCanonicalizing([$third->uuid, $old->uuid], array_slice($uuids, 0, 2));
        $this->assertCount(4, $uuids);
        $this->stock('GET', "/purchases?branch_id={$this->branch->id}&from=2026-01-01&to=2026-12-01")->assertStatus(422)->assertJsonValidationErrors('to');

        // Not an expense of this branch, not food, not a purchase, another store's, or no such row: refused, nothing kept
        $foreign = $this->makeStore('Begona');
        $theirs = $this->expense('bazaar', '5000', $this->makeBranch($foreign, 'Begona filial'));
        $before = StockReceipt::count();
        foreach ([$supplies->uuid, $elsewhere->uuid, $wage->uuid, $theirs->uuid, (string) Str::uuid()] as $uuid) {
            $this->receive([[$this->rice, '1', 'kg']], null, ['cash_movement_uuid' => $uuid])->assertStatus(422)->assertJsonValidationErrors('cash_movement_uuid');
        }
        $this->assertSame($before, StockReceipt::count());
    }

    public function test_a_void_reverses_the_receipt_and_puts_the_price_back(): void
    {
        $this->received($this->receive([[$this->meat, '10', 'kg', '900000'], [$this->rice, '5', 'kg', '80000']]));
        $wrong = $this->received($this->receive([[$this->meat, '10', 'kg', '1100000'], [$this->oil, '2', 'l'], [$this->rice, '5', 'kg', '90000']]));
        $this->assertSame(['20.000000', '100000.0000'], $this->held($this->meat));
        $this->assertSame('110000.0000', (string) $this->prices()->current($this->meat)->price);
        // The rice price was changed by hand after the receipt: a void leaves it alone
        $this->prices()->set($this->rice, '17500');

        $this->stock('POST', "/receipts/{$wrong->uuid}/void", [])->assertStatus(422)->assertJsonValidationErrors('reason');
        $response = $this->stock('POST', "/receipts/{$wrong->uuid}/void", ['reason' => 'Summa xato yozilgan'])->assertOk();
        $response->assertJsonPath('data.already', false)
            ->assertJsonPath('data.receipt.uuid', $wrong->uuid)
            ->assertJsonPath('data.receipt.void_reason', 'Summa xato yozilgan')
            ->assertJsonPath('data.receipt.voided_by_name', $this->owner->name)
            ->assertJsonPath('data.receipt.total_amount', '1190000.00')
            ->assertJsonCount(3, 'data.receipt.lines');
        $this->assertNotNull($response->json('data.receipt.voided_at'));

        // The header is marked, nothing of it is edited; the ledger got the reversal rows
        $wrong->refresh();
        $this->assertSame([$this->owner->id, 'Summa xato yozilgan', '1190000.00'], [$wrong->voided_by, $wrong->void_reason, (string) $wrong->total_amount]);
        $rows = StockMovement::where('source_type', 'receipt')->where('source_id', $wrong->id)->orderBy('id')->get();
        $this->assertSame([0, 1, 2, 100, 101, 102], $rows->pluck('seq')->all());
        $this->assertSame(['10.000000', '2.000000', '5.000000', '-10.000000', '-2.000000', '-5.000000'], $rows->pluck('quantity')->map(fn ($q) => (string) $q)->all());
        $this->assertSame(['-1100000.00', null, '-90000.00'], $rows->slice(3)->pluck('amount')->map(fn ($a) => $a === null ? null : (string) $a)->values()->all());
        $this->assertSame(['10.000000', '90000.0000'], $this->held($this->meat));
        $this->assertSame('0.000000', $this->held($this->oil)[0]);
        $this->assertSame(['5.000000', '16000.0000'], $this->held($this->rice));

        // The meat price was still this receipt's: the price before it is back (a new journal row). Rice is left alone
        $current = $this->prices()->current($this->meat);
        $this->assertSame(['90000.0000', 'receipt'], [(string) $current->price, $current->source]);
        $this->assertStringContainsString('bekor qilindi', (string) $current->note);
        $this->assertSame('17500.0000', (string) $this->prices()->current($this->rice)->price);

        $audit = AuditLog::where('store_id', $this->store->id)->where('action', 'stock.receipt_voided')->sole();
        $this->assertSame([$wrong->id, 'Summa xato yozilgan', ["Go'sht"]], [$audit->model_id, $audit->payload_json['reason'], $audit->payload_json['prices_restored']]);

        // Again: answered as it is, nothing written twice
        $before = [StockMovement::count(), AuditLog::count(), IngredientPrice::count()];
        $this->stock('POST', "/receipts/{$wrong->uuid}/void", ['reason' => 'Yana'], null, ['Idempotency-Key' => (string) Str::uuid()])->assertOk()
            ->assertJsonPath('data.already', true)->assertJsonPath('data.receipt.void_reason', 'Summa xato yozilgan');
        $this->assertSame($before, [StockMovement::count(), AuditLog::count(), IngredientPrice::count()]);

        $this->stock('POST', '/receipts/' . Str::uuid() . '/void', ['reason' => 'Yo\'q'])->assertStatus(404);
        $this->stock('POST', '/receipts/abc/void', ['reason' => 'Yo\'q'])->assertStatus(404);
    }

    public function test_a_void_may_leave_the_balance_below_zero_and_never_blocks(): void
    {
        $only = $this->received($this->receive([[$this->eggs, '30', 'piece', '42000']]));
        // Twenty were used meanwhile (posted as the sweeper posts a sale)
        $ledger = app(\App\Domain\Pos\Stock\StockLedger::class);
        $ledger->locked($this->store->id, fn () => $ledger->post($this->store->id, [
            \App\Domain\Pos\Stock\StockPosting::sale($this->branch->id, $this->eggs->id, '20', 7001, now(), '1400'),
        ]));

        $this->stock('POST', "/receipts/{$only->uuid}/void", ['reason' => 'Boshqa filialga kelgan ekan'])->assertOk();
        $this->assertSame('-20.000000', $this->held($this->eggs)[0]);
        // It had no price before the receipt: the journal keeps the receipt's
        $this->assertSame('1400.0000', (string) $this->prices()->current($this->eggs)->price);
        $this->stock('GET', "/balances?branch_id={$this->branch->id}&only=negative")->assertOk()->assertJsonPath('data.balances.0.ingredient_id', $this->eggs->id)->assertJsonPath('data.balances.0.negative', true);
    }

    public function test_an_ingredient_the_ledger_holds_keeps_its_unit_and_is_archived_not_deleted(): void
    {
        // An unpriced line: no price row and no recipe names the ingredient, only the ledger does
        $this->received($this->receive([[$this->rice, '5', 'kg']]));

        $this->costing('PATCH', "/ingredients/{$this->rice->id}", ['base_unit' => 'piece'])->assertStatus(422)->assertJsonValidationErrors('base_unit');
        $this->costing('DELETE', "/ingredients/{$this->rice->id}")->assertOk()->assertJsonPath('data.archived', true);
        $this->assertNotNull($this->rice->refresh()->archived_at);
        $this->assertSame('kg', $this->rice->base_unit->value);

        // Still on the balance list (the shelf has it), no longer received
        $row = collect($this->stock('GET', "/balances?branch_id={$this->branch->id}")->assertOk()->json('data.balances'))->firstWhere('ingredient_id', $this->rice->id);
        $this->assertSame([true, '5.000000'], [$row['archived'], $row['quantity']]);
        $this->receive([[$this->rice, '1', 'kg']])->assertStatus(422)->assertJsonValidationErrors('lines.0.ingredient_id');
    }

    public function test_a_branch_bound_manager_enters_and_voids_for_their_branch_only(): void
    {
        $this->assertTrue(app(\App\Services\Auth\PermissionService::class)->has($this->manager, Permission::STOCK_MANAGE));
        $elsewhere = $this->received($this->receive([[$this->rice, '4', 'kg']], null, [], null, $this->otherBranch));

        // Without a branch_id: their own branch. Another branch of the store: 403, nothing written
        $body = ['idempotency_key' => (string) Str::uuid(), 'lines' => [['ingredient_id' => $this->rice->id, 'quantity' => '3', 'unit' => 'kg']]];
        $mine = $this->stock('POST', '/receipts', $body, $this->manager)->assertCreated()->assertJsonPath('data.receipt.branch_id', $this->branch->id)->json('data.receipt.uuid');
        $this->receive([[$this->rice, '1', 'kg']], $this->manager, [], null, $this->otherBranch)->assertStatus(403);
        $this->assertSame(['4.000000', null], $this->held($this->rice, $this->otherBranch));

        $this->stock('POST', "/receipts/{$elsewhere->uuid}/void", ['reason' => 'Begona'], $this->manager)->assertStatus(403);
        $this->stock('GET', "/receipts/{$elsewhere->uuid}", [], $this->manager)->assertStatus(403);
        $this->assertNull($elsewhere->refresh()->voided_at);
        foreach (['/balances', '/movements', '/receipts', '/purchases'] as $uri) {
            $this->stock('GET', "{$uri}?branch_id={$this->otherBranch->id}", [], $this->manager)->assertStatus(403);
            $this->stock('GET', $uri, [], $this->manager)->assertOk()->assertJsonPath('data.branch_id', $this->branch->id);
        }
        $this->assertSame([$mine], array_column($this->stock('GET', '/receipts', [], $this->manager)->json('data.receipts'), 'uuid'));
        $this->stock('POST', "/receipts/{$mine}/void", ['reason' => 'Sinov'], $this->manager)->assertOk();

        // The owner and a store-wide manager name the branch (422 without one) and reach both
        $storeWide = $this->makeStaff(UserRole::MANAGER);
        foreach ([$this->owner, $storeWide] as $user) {
            $this->stock('GET', '/balances', [], $user)->assertStatus(422);
            $this->stock('GET', "/balances?branch_id={$this->otherBranch->id}", [], $user)->assertOk();
            $this->received($this->receive([[$this->rice, '1', 'kg']], $user, [], null, $this->otherBranch));
        }
    }
}
