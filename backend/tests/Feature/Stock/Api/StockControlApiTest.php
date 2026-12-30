<?php

namespace Tests\Feature\Stock\Api;

use App\Domain\Pos\Stock\StockPosting;
use App\Enums\OrderStatus;
use App\Enums\Permission;
use App\Enums\RecipeTarget;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\Ingredient;
use App\Models\MenuBatch;
use App\Models\MenuBatchWriteOff;
use App\Models\OrderItem;
use App\Models\OrderItemCost;
use App\Models\ProductVariant;
use App\Models\StockMovement;
use App\Models\StockWriteoff;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * A3 (design 3.3, 3.5, 3.6, 3.8 and 4): thresholds and the "kam qoldi" fields of the balances page, the manual
 * write-off with its void, the waste report with its two sections, and the dishes sold without a recipe.
 */
class StockControlApiTest extends TestCase
{
    use RefreshDatabase;
    use StockControlApiFixtures;

    private Ingredient $rice;

    private Ingredient $meat;

    private Ingredient $oil;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpLifecycleStore();
        $this->rice = $this->ingredient('Guruch', 'kg');
        $this->meat = $this->ingredient("Go'sht", 'kg');
        $this->oil = $this->ingredient("Yog'", 'l');
        // 20 kg of rice for 300 000 (15 000 a kg), 10 kg of meat for 900 000 (90 000 a kg)
        $this->received($this->receive([[$this->rice, '20', 'kg', '300000'], [$this->meat, '10', 'kg', '900000']]));
    }

    /**
     * @return array<string, array<string, mixed>> the balance rows by name
     */
    private function balances(string $query = '', mixed $as = null): array
    {
        return collect($this->stock('GET', "/balances?branch_id={$this->branch->id}{$query}", [], $as)->assertOk()->json('data.balances'))->keyBy('name')->all();
    }

    public function test_thresholds_are_set_in_bulk_and_the_balances_say_what_is_low(): void
    {
        $rows = $this->balances();
        $this->assertSame([null, false, null], [$rows['Guruch']['min_quantity'], $rows['Guruch']['low'], $rows['Guruch']['days_left']]);

        $set = $this->stock('PUT', '/thresholds', ['branch_id' => $this->branch->id, 'items' => [
            ['ingredient_id' => $this->rice->id, 'min_quantity' => '20000', 'unit' => 'g'],
            ['ingredient_id' => $this->meat->id, 'min_quantity' => '9.5', 'unit' => 'kg'],
            ['ingredient_id' => $this->oil->id, 'min_quantity' => '2', 'unit' => 'l'],
        ]])->assertOk();
        $this->assertSame([
            ['ingredient_id' => $this->rice->id, 'min_quantity' => '20.000000', 'previous' => null],
            ['ingredient_id' => $this->meat->id, 'min_quantity' => '9.500000', 'previous' => null],
            ['ingredient_id' => $this->oil->id, 'min_quantity' => '2.000000', 'previous' => null],
        ], $set->json('data.changed'));

        // At the threshold is low; above it is not; never stocked counts as nothing held
        $rows = $this->balances();
        $this->assertSame(['20.000000', true], [$rows['Guruch']['min_quantity'], $rows['Guruch']['low']]);
        $this->assertSame(['9.500000', false], [$rows["Go'sht"]['min_quantity'], $rows["Go'sht"]['low']]);
        $this->assertSame(['2.000000', true, false, '0.000000'], [$rows["Yog'"]['min_quantity'], $rows["Yog'"]['low'], $rows["Yog'"]['moved'], $rows["Yog'"]['quantity']]);

        $response = $this->stock('GET', "/balances?branch_id={$this->branch->id}")->assertOk();
        $response->assertJsonPath('meta.low_count', 2)->assertJsonPath('data.summary.count', 3);
        $low = $this->stock('GET', "/balances?branch_id={$this->branch->id}&low=1")->assertOk()->assertJsonPath('meta.low_count', 2)->assertJsonPath('data.summary.count', 2);
        $this->assertSame(['Guruch', "Yog'"], array_column($low->json('data.balances'), 'name'));
        // Another branch has its own thresholds: none
        $this->stock('GET', "/balances?branch_id={$this->otherBranch->id}")->assertOk()->assertJsonPath('meta.low_count', 0)->assertJsonPath('data.balances.0.min_quantity', null);

        // The hint: 7 kg of meat sold, 3 kg left. The branch's ledger went live today, so that is a day's use (never
        // a week's, money review NIT1): under half a day is left
        $this->sell($this->meat, '7');
        $rows = $this->balances();
        $this->assertSame(['3.000000', true, '0.4'], [$rows["Go'sht"]['quantity'], $rows["Go'sht"]['low'], $rows["Go'sht"]['days_left']]);
        $this->assertNull($rows['Guruch']['days_left']);

        // Changing, clearing, and what did not change is not answered
        $again = $this->stock('PUT', '/thresholds', ['branch_id' => $this->branch->id, 'items' => [
            ['ingredient_id' => $this->rice->id, 'min_quantity' => '5', 'unit' => 'kg'],
            ['ingredient_id' => $this->meat->id, 'min_quantity' => '9.5', 'unit' => 'kg'],
            ['ingredient_id' => $this->oil->id, 'min_quantity' => null],
        ]])->assertOk();
        $this->assertSame([
            ['ingredient_id' => $this->rice->id, 'min_quantity' => '5.000000', 'previous' => '20.000000'],
            ['ingredient_id' => $this->oil->id, 'min_quantity' => null, 'previous' => '2.000000'],
        ], $again->json('data.changed'));
        $this->assertSame(2, AuditLog::where('action', 'stock.threshold_changed')->count());
        $rows = $this->balances();
        $this->assertSame([false, null, false], [$rows['Guruch']['low'], $rows["Yog'"]['min_quantity'], $rows["Yog'"]['low']]);

        // Refusals
        $bad = fn (array $item) => $this->stock('PUT', '/thresholds', ['branch_id' => $this->branch->id, 'items' => [$item]])->assertStatus(422);
        $bad(['ingredient_id' => $this->rice->id, 'min_quantity' => '0', 'unit' => 'kg'])->assertJsonValidationErrors('items.0.min_quantity');
        $bad(['ingredient_id' => $this->rice->id, 'min_quantity' => '1', 'unit' => 'l'])->assertJsonValidationErrors('items.0.unit');
        $bad(['ingredient_id' => $this->rice->id, 'min_quantity' => '-1', 'unit' => 'kg'])->assertJsonValidationErrors('items.0.min_quantity');
        $bad(['ingredient_id' => 999999, 'min_quantity' => '1', 'unit' => 'kg'])->assertJsonValidationErrors('items.0.ingredient_id');
        $this->stock('PUT', '/thresholds', ['branch_id' => $this->branch->id, 'items' => []])->assertStatus(422)->assertJsonValidationErrors('items');
        // The thresholds page is quantities: no so'm key was added by it for somebody without a cost permission
        $this->assertSame([], $this->keysMatching($this->stock('GET', "/balances?branch_id={$this->branch->id}", [], $this->manager), self::SOM_KEY));
    }

    public function test_writing_off_needs_a_key_a_reason_and_confirms_a_slipped_unit(): void
    {
        $body = fn (array $extra = []) => $extra + ['branch_id' => $this->branch->id, 'reason' => 'spoiled', 'lines' => [['ingredient_id' => $this->rice->id, 'quantity' => '1500', 'unit' => 'g']]];
        $this->stock('POST', '/writeoffs', $body())->assertStatus(428)->assertJsonPath('data.reason', 'idempotency_key_required');
        $this->writeOff([[$this->rice, '1', 'kg']], 'voided_cooked')->assertStatus(422)->assertJsonValidationErrors('reason');
        $this->writeOff([[$this->rice, '1', 'kg']], 'other')->assertStatus(422)->assertJsonValidationErrors('note');
        $this->stock('POST', '/writeoffs', ['branch_id' => $this->branch->id, 'lines' => $body()['lines']], null, ['Idempotency-Key' => (string) Str::uuid()])->assertStatus(422)->assertJsonValidationErrors('reason');
        $this->writeOff([], 'spoiled')->assertStatus(422)->assertJsonValidationErrors('lines');
        $this->writeOff([[$this->rice, '1', 'l']])->assertStatus(422)->assertJsonValidationErrors('lines.0.unit');
        $this->writeOff([[$this->rice, '0', 'kg']])->assertStatus(422)->assertJsonValidationErrors('lines.0.quantity');
        $this->assertSame(0, StockWriteoff::count());

        $key = (string) Str::uuid();
        $saved = $this->stock('POST', '/writeoffs', $body(['note' => 'Nam tortgan']), null, ['Idempotency-Key' => $key])->assertCreated()->assertJsonPath('data.replayed', false);
        $writeoff = $saved->json('data.writeoff');
        $this->assertSame(
            ['uuid', 'branch_id', 'reason', 'reason_label', 'note', 'written_at', 'created_by_name', 'voided_at', 'voided_by_name', 'void_reason', 'lines', 'total_amount', 'total_amount_partial'],
            array_keys($writeoff),
        );
        $this->assertSame(['spoiled', 'Buzildi', 'Nam tortgan', $this->owner->name, null, '22500.00'], [$writeoff['reason'], $writeoff['reason_label'], $writeoff['note'], $writeoff['created_by_name'], $writeoff['voided_at'], $writeoff['total_amount']]);
        $this->assertSame([['ingredient_id' => $this->rice->id, 'name' => 'Guruch', 'base_unit' => 'kg', 'quantity' => '1.500000', 'amount' => '22500.00']], $writeoff['lines']);
        // Quantity moved at the average; the average did not
        $this->assertSame(['18.500000', '15000.0000'], $this->held($this->rice));

        // A retry (also with the key in the body): the first answer, nothing written
        $this->stock('POST', '/writeoffs', $body(), null, ['Idempotency-Key' => $key])->assertOk()->assertJsonPath('data.replayed', true)->assertJsonPath('data.writeoff.uuid', $writeoff['uuid']);
        $this->stock('POST', '/writeoffs', $body(['idempotency_key' => $key]))->assertOk()->assertJsonPath('data.replayed', true);
        $this->stock('POST', '/writeoffs', $body(['branch_id' => $this->otherBranch->id]), null, ['Idempotency-Key' => $key])->assertStatus(409)->assertJsonPath('data.reason', 'idempotency_key_reused');
        $this->assertSame(1, StockWriteoff::count());
        $this->assertSame('18.500000', $this->held($this->rice)[0]);

        // More than the branch holds: the lines are named, never the balance; confirmed, it goes below zero
        $large = $this->writeOff([[$this->meat, '2', 'kg'], [$this->rice, '185', 'kg'], [$this->oil, '1', 'l']], 'expired')->assertStatus(422)->assertJsonPath('data.reason', 'large_writeoff');
        $this->assertSame([['index' => 1, 'name' => 'Guruch']], $large->json('data.lines'));
        $this->assertStringNotContainsString('18.5', (string) $large->getContent());
        $this->assertSame(1, StockWriteoff::count());
        $this->writeOff([[$this->meat, '2', 'kg'], [$this->rice, '185', 'kg'], [$this->oil, '1', 'l']], 'expired', null, ['confirm' => true])->assertCreated()
            ->assertJsonPath('data.writeoff.lines.2.amount', null)->assertJsonPath('data.writeoff.total_amount', '2955000.00');
        $this->assertSame(['-166.500000', '-1.000000'], [$this->held($this->rice)[0], $this->held($this->oil)[0]]);
        $this->assertSame(['stock.written_off', 'stock.written_off'], AuditLog::where('action', 'like', 'stock.writ%')->pluck('action')->all());
    }

    public function test_the_list_the_void_and_the_ledgers_source(): void
    {
        $first = $this->writtenOff($this->writeOff([[$this->rice, '2', 'kg'], [$this->meat, '0.5', 'kg']], 'staff_meal', $this->manager));
        $second = $this->writtenOff($this->writeOff([[$this->rice, '1', 'kg']], 'other', null, ['note' => 'Sichqon']));
        $query = "branch_id={$this->branch->id}";

        $list = $this->stock('GET', "/writeoffs?{$query}")->assertOk()->assertJsonPath('data.sees_money', true)->assertJsonPath('data.next_cursor', null)->assertJsonPath('meta.next_cursor', null);
        $this->assertSame([(string) $second->uuid, (string) $first->uuid], array_column($list->json('data.writeoffs'), 'uuid'));
        $list->assertJsonPath('data.writeoffs.1.total_amount', '75000.00')->assertJsonPath('data.writeoffs.1.created_by_name', $this->manager->name)->assertJsonPath('data.writeoffs.0.note', 'Sichqon');
        $this->assertSame(['Guruch', "Go'sht"], array_column($list->json('data.writeoffs.1.lines'), 'name'));
        $page = $this->stock('GET', "/writeoffs?{$query}&per_page=1")->assertOk();
        $this->assertSame([(string) $second->uuid], array_column($page->json('data.writeoffs'), 'uuid'));
        $this->assertSame([(string) $first->uuid], array_column($this->stock('GET', "/writeoffs?{$query}&per_page=1&cursor={$page->json('data.next_cursor')}")->json('data.writeoffs'), 'uuid'));
        $this->assertSame([], $this->stock('GET', "/writeoffs?branch_id={$this->otherBranch->id}")->assertOk()->json('data.writeoffs'));
        $this->stock('GET', "/writeoffs?{$query}&from=2026-01-01&to=2026-12-31")->assertStatus(422)->assertJsonValidationErrors('to');

        // The void: a reason, the approver's; the exact reversal; safe to repeat
        $this->stock('POST', "/writeoffs/{$first->uuid}/void", [], $this->manager)->assertStatus(422)->assertJsonValidationErrors('reason');
        $voided = $this->stock('POST', "/writeoffs/{$first->uuid}/void", ['reason' => 'Ikki marta kiritilgan'], $this->manager)->assertOk()->assertJsonPath('data.already', false);
        $voided->assertJsonPath('data.writeoff.void_reason', 'Ikki marta kiritilgan')->assertJsonPath('data.writeoff.voided_by_name', $this->manager->name);
        $this->assertNotNull($voided->json('data.writeoff.voided_at'));
        // The lines of a voided write-off are still what was written off
        $this->assertSame(['2.000000', '0.500000'], array_column($voided->json('data.writeoff.lines'), 'quantity'));
        $this->stock('POST', "/writeoffs/{$first->uuid}/void", ['reason' => 'Yana'], null, ['Idempotency-Key' => (string) Str::uuid()])->assertOk()->assertJsonPath('data.already', true)->assertJsonPath('data.writeoff.void_reason', 'Ikki marta kiritilgan');
        $this->assertSame(['19.000000', '15000.0000'], $this->held($this->rice));
        $this->assertSame(['10.000000', '90000.0000'], $this->held($this->meat));
        $this->stock('POST', '/writeoffs/' . Str::uuid() . '/void', ['reason' => 'Yo\'q'])->assertStatus(404);

        $this->assertSame([(string) $first->uuid], array_column($this->stock('GET', "/writeoffs?{$query}&voided=1")->json('data.writeoffs'), 'uuid'));
        $this->assertSame([(string) $second->uuid], array_column($this->stock('GET', "/writeoffs?{$query}&voided=0")->json('data.writeoffs'), 'uuid'));

        // Harakatlar: the kind, the reason and the write-off's uuid
        $moves = collect($this->stock('GET', "/movements?{$query}&kind=waste")->assertOk()->json('data.movements'));
        $this->assertCount(5, $moves);
        $this->assertSame(['Hisobdan chiqarildi'], $moves->pluck('kind_label')->unique()->values()->all());
        $this->assertSame(['writeoff'], $moves->pluck('source_type')->unique()->values()->all());
        $this->assertEqualsCanonicalizing(['Hisobdan chiqarildi: Boshqa sabab', 'Hisobdan chiqarildi: Xodimlar ovqati (bekor qilingan)'], $moves->pluck('source_label')->unique()->values()->all());
        $this->assertEqualsCanonicalizing([(string) $first->uuid, (string) $second->uuid], $moves->pluck('source_uuid')->unique()->values()->all());
    }

    public function test_the_waste_report_keeps_its_two_sections_apart(): void
    {
        $day = now()->addDays(2)->toDateString();
        Carbon::setTestNow("{$day} 10:00:00");
        // What left the store room: two reasons, a voided write-off, and a line cooked and voided before payment
        $this->writtenOff($this->writeOff([[$this->rice, '1.5', 'kg'], [$this->meat, '0.25', 'kg']]));
        $this->writtenOff($this->writeOff([[$this->rice, '0.5', 'kg']]));
        $this->writtenOff($this->writeOff([[$this->rice, '3', 'kg']], 'staff_meal'));
        $wrong = $this->writtenOff($this->writeOff([[$this->meat, '4', 'kg']], 'dropped'));
        $this->stock('POST', "/writeoffs/{$wrong->uuid}/void", ['reason' => 'Xato'])->assertOk();
        $this->writtenOff($this->writeOff([[$this->oil, '1', 'l']], 'expired'));
        $this->ledgerPost([StockPosting::cookedVoid($this->branch->id, $this->meat->id, '0.3', 555001, now(), '90000')]);
        // Another branch's and another day's are not this report's
        $this->received($this->receive([[$this->rice, '5', 'kg']], null, [], null, $this->otherBranch));
        $this->writtenOff($this->writeOff([[$this->rice, '1', 'kg']], 'spoiled', null, [], null, $this->otherBranch));

        // Ready food taken off a qozon: a dish with a recipe (0.3 kg rice + 0.1 kg meat a portion: 13 500 so'm) and one without
        $this->saveRecipe(RecipeTarget::VARIANT, $this->variant->id, [[$this->rice, 300, 'g'], [$this->meat, 100, 'g']]);
        $plain = ProductVariant::create(['product_id' => $this->product->id, 'name' => 'Katta', 'price' => 70000, 'stock' => 10, 'is_active' => true, 'uuid' => (string) Str::uuid()]);
        $takeOff = function (ProductVariant $variant, string $quantity, string $reason, string $unit = 'piece') use ($day): void {
            $batch = MenuBatch::create([
                'store_id' => $this->store->id, 'branch_id' => $this->branch->id, 'product_id' => $variant->product_id, 'product_variant_id' => $variant->id,
                'quantity_produced' => '40', 'quantity_left' => '10', 'started_at' => now(), 'closed_at' => now(),
            ]);
            MenuBatchWriteOff::create([
                'store_id' => $this->store->id, 'branch_id' => $this->branch->id, 'menu_batch_id' => $batch->id, 'product_id' => $variant->product_id,
                'product_variant_id' => $variant->id, 'quantity' => $quantity, 'unit' => $unit, 'reason' => $reason, 'business_date' => $day,
            ]);
        };
        $takeOff($this->variant, '4', 'unsold');
        $takeOff($this->variant, '2', 'spoiled');
        $takeOff($this->variant, '1', 'spoiled');
        $takeOff($plain, '2.5', 'dropped', 'kg');
        $ledger = StockMovement::count();

        $report = $this->stock('GET', "/waste?branch_id={$this->branch->id}&from={$day}&to={$day}")->assertOk();
        $report->assertJsonPath('data.sees_money', true)->assertJsonPath('data.from', $day)->assertJsonPath('data.to', $day);
        $row = fn (string $reason, string $label, Ingredient $ingredient, string $quantity, ?string $amount) => [
            'reason' => $reason, 'reason_label' => $label, 'ingredient_id' => $ingredient->id, 'name' => $ingredient->name, 'base_unit' => $ingredient->base_unit->value, 'quantity' => $quantity, 'amount' => $amount, 'amount_partial' => false,
        ];
        $this->assertSame([
            $row('spoiled', 'Buzildi', $this->meat, '0.250000', '22500.00'),
            $row('spoiled', 'Buzildi', $this->rice, '2.000000', '30000.00'),
            $row('expired', "Muddati o'tdi", $this->oil, '1.000000', null),
            $row('staff_meal', 'Xodimlar ovqati', $this->rice, '3.000000', '45000.00'),
            $row('voided_cooked', 'Pishgan taom bekor qilindi', $this->meat, '0.300000', '27000.00'),
        ], $report->json('data.ingredients'));
        $dish = fn (ProductVariant $variant, string $reason, string $label, string $quantity, string $unit, ?string $amount) => [
            'product_id' => $variant->product_id, 'product_variant_id' => $variant->id, 'product_name' => 'Cheeseburger', 'variant_name' => $variant->name,
            'reason' => $reason, 'reason_label' => $label, 'quantity' => $quantity, 'unit' => $unit, 'amount' => $amount, 'amount_partial' => false,
        ];
        $this->assertSame([
            $dish($plain, 'dropped', "To'kildi yoki tushib ketdi", '2.500', 'kg', null),
            $dish($this->variant, 'unsold', 'Sotilmay qoldi', '4.000', 'portion', '54000.00'),
            $dish($this->variant, 'spoiled', 'Buzildi', '3.000', 'portion', '40500.00'),
        ], $report->json('data.dishes'));
        // Three totals side by side: the store room's, the qozons' losses, and the leftovers on their own
        $this->assertSame(['124500.00', '40500.00', '54000.00'], [$report->json('data.ingredients_amount'), $report->json('data.dishes_amount'), $report->json('data.unsold_amount')]);
        $this->assertSame(['branch_id', 'sees_money', 'from', 'to', 'ingredients', 'dishes', 'ingredients_amount', 'ingredients_amount_partial', 'dishes_amount', 'dishes_amount_partial', 'unsold_amount', 'unsold_amount_partial'], array_keys($report->json('data')));
        // The dish without a recipe is in no total: the losses say so, the leftovers are whole
        $this->assertSame([true, false], [$report->json('data.dishes_amount_partial'), $report->json('data.unsold_amount_partial')]);
        // The oil was written off without a price: the store room's total lacks it and says so
        $this->assertTrue($report->json('data.ingredients_amount_partial'));
        // Reading it moved nothing: a qozon's write-off is not deducted again
        $this->assertSame($ledger, StockMovement::count());

        // The day before: nothing; the default period reaches today
        $before = now()->subDay()->toDateString();
        $empty = $this->stock('GET', "/waste?branch_id={$this->branch->id}&from={$before}&to={$before}")->assertOk();
        $this->assertSame([[], [], '0.00', '0.00', '0.00'], [$empty->json('data.ingredients'), $empty->json('data.dishes'), $empty->json('data.ingredients_amount'), $empty->json('data.dishes_amount'), $empty->json('data.unsold_amount')]);
        $this->assertCount(5, $this->stock('GET', "/waste?branch_id={$this->branch->id}")->assertOk()->assertJsonPath('data.to', $day)->json('data.ingredients'));
        $this->stock('GET', "/waste?branch_id={$this->branch->id}&from=2026-01-01&to=2026-12-31")->assertStatus(422)->assertJsonValidationErrors('to');

        // Without a cost permission: the same quantities, no so'm key at all
        $plainReport = $this->stock('GET', "/waste?branch_id={$this->branch->id}&from={$day}&to={$day}", [], $this->manager)->assertOk()->assertJsonPath('data.sees_money', false);
        $this->assertSame(['branch_id', 'sees_money', 'from', 'to', 'ingredients', 'dishes'], array_keys($plainReport->json('data')));
        $this->assertSame(['2.000000', '3.000'], [$plainReport->json('data.ingredients.1.quantity'), $plainReport->json('data.dishes.2.quantity')]);
        $this->assertSame([], $this->keysMatching($plainReport, self::SOM_KEY));
        $writeoffs = $this->stock('GET', "/writeoffs?branch_id={$this->branch->id}", [], $this->manager)->assertOk()->assertJsonPath('data.sees_money', false);
        $this->assertSame([], $this->keysMatching($writeoffs, self::SOM_KEY));
        Carbon::setTestNow();
    }

    public function test_dishes_sold_without_a_recipe(): void
    {
        $query = "branch_id={$this->branch->id}";
        $big = ProductVariant::create(['product_id' => $this->product->id, 'name' => 'Katta', 'price' => 70000, 'stock' => 10, 'is_active' => true, 'uuid' => (string) Str::uuid()]);
        $today = now()->toDateString();
        $sold = function (?ProductVariant $variant, string $quantity, string $total, string $status, ?string $date = null, ?int $branchId = null) use ($today): OrderItem {
            $order = $this->makeOrder(OrderStatus::DELIVERED, ['branch_id' => $branchId ?? $this->branch->id]);
            $item = OrderItem::create(['order_id' => $order->id, 'product_variant_id' => $variant?->id, 'product_name' => 'Cheeseburger', 'variant_name' => $variant?->name, 'quantity' => $quantity, 'unit_price' => 1, 'total_price' => $total]);
            OrderItemCost::query()->create([
                'order_item_id' => $item->id, 'order_id' => $order->id, 'store_id' => $this->store->id, 'branch_id' => $order->branch_id, 'product_variant_id' => $variant?->id,
                'business_date' => $date ?? $today, 'sold_at' => now(), 'quantity' => $quantity, 'status' => $status, 'computed_at' => now(),
            ]);

            return $item;
        };
        $sold($this->variant, '2', '100000', OrderItemCost::NO_RECIPE);
        $sold($this->variant, '1', '50000', OrderItemCost::NO_RECIPE);
        $sold($big, '5', '350000', OrderItemCost::NO_RECIPE);
        $sold($big, '1', '70000', OrderItemCost::PARTIAL);
        $sold($big, '1', '70000', OrderItemCost::NO_RECIPE, now()->subDays(40)->toDateString());
        $sold($big, '9', '630000', OrderItemCost::NO_RECIPE, null, $this->otherBranch->id);
        $sold(null, '1', '90000', OrderItemCost::NO_RECIPE);
        $sold($this->variant, '7', '350000', OrderItemCost::NO_RECIPE)->forceFill(['voided_at' => now()])->save();
        // A qozon that took nothing from the store room
        MenuBatch::create(['store_id' => $this->store->id, 'branch_id' => $this->branch->id, 'product_id' => $this->product->id, 'product_variant_id' => $big->id, 'quantity_produced' => '40', 'quantity_left' => '40', 'started_at' => now()->subHour()]);
        MenuBatch::create(['store_id' => $this->store->id, 'branch_id' => $this->branch->id, 'product_id' => $this->product->id, 'product_variant_id' => $big->id, 'quantity_produced' => '40', 'quantity_left' => '0', 'started_at' => now()->subHours(2), 'closed_at' => now()->subHour()]);

        // Nobody wrote a recipe yet: the sweeper never looked at this store
        $none = $this->stock('GET', "/no-recipe?{$query}")->assertOk()->assertJsonPath('data.store_has_recipes', false);
        $this->assertSame([[], []], [$none->json('data.dishes'), $none->json('data.batches')]);

        // The first recipe (of another dish's ingredient): from now on the list is real
        $this->saveRecipe(RecipeTarget::INGREDIENT, $this->ingredient('Zirvak', 'kg', null, 'prepared')->id, [[$this->meat, 1, 'kg']]);
        $list = $this->stock('GET', "/no-recipe?{$query}")->assertOk()->assertJsonPath('data.store_has_recipes', true)->assertJsonPath('data.sees_money', true);
        $dishes = $list->json('data.dishes');
        $this->assertSame(
            [[$big->id, 'Cheeseburger', 'Katta', '5.000', 1, '350000.00'], [$this->variant->id, 'Cheeseburger', 'Regular', '3.000', 2, '150000.00']],
            array_map(fn (array $dish) => [$dish['product_variant_id'], $dish['product_name'], $dish['variant_name'], $dish['quantity'], $dish['lines'], $dish['revenue']], $dishes),
        );
        $this->assertNotNull($dishes[0]['last_sold_at']);
        $this->assertSame([['product_id' => $this->product->id, 'product_variant_id' => $big->id, 'product_name' => 'Cheeseburger', 'variant_name' => 'Katta', 'batches' => 2]], $list->json('data.batches'));
        // A longer period reaches the old line
        $from = now()->subDays(60)->toDateString();
        $this->assertSame('6.000', $this->stock('GET', "/no-recipe?{$query}&from={$from}&to={$today}")->assertOk()->json('data.dishes.0.quantity'));
        $this->stock('GET', "/no-recipe?{$query}&from=2026-01-01&to=2026-12-31")->assertStatus(422);

        // Once the dish has a recipe its qozons are the sweep's to deduct: no longer "without a recipe"
        $this->saveRecipe(RecipeTarget::PRODUCT, $this->product->id, [[$this->rice, 300, 'g']]);
        $this->assertSame([], $this->stock('GET', "/no-recipe?{$query}")->assertOk()->json('data.batches'));

        // Quantities for those who read the stock, the revenue only with a cost permission
        $plain = $this->stock('GET', "/no-recipe?{$query}", [], $this->manager)->assertOk()->assertJsonPath('data.sees_money', false)->assertJsonPath('data.dishes.0.quantity', '5.000');
        $this->assertSame(['product_variant_id', 'product_name', 'variant_name', 'quantity', 'lines', 'last_sold_at'], array_keys($plain->json('data.dishes.0')));
        $this->assertSame([], $this->keysMatching($plain, self::SOM_KEY));
        // A manager who reads the profit report but not the stock pages reaches it too
        $this->grant(UserRole::MANAGER, Permission::STOCK_VIEW, false);
        $this->grant(UserRole::MANAGER, Permission::STOCK_MANAGE, false);
        $this->stock('GET', "/no-recipe?{$query}", [], $this->manager)->assertStatus(403);
        $this->grant(UserRole::MANAGER, Permission::COSTS_VIEW);
        $this->stock('GET', "/no-recipe?{$query}", [], $this->manager)->assertOk()->assertJsonPath('data.dishes.0.revenue', '350000.00');
        $this->stock('GET', "/waste?{$query}", [], $this->manager)->assertStatus(403);
    }
}
