<?php

namespace Tests\Feature\Costing\Api;

use App\Domain\Pos\Setup\FormatProfile;
use App\Domain\Pos\Setup\PosSettings;
use App\Enums\RecipeTarget;
use App\Models\AuditLog;
use App\Models\Ingredient;
use App\Models\IngredientPrice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * A1: /owner/costing/ingredients: the masalliq list, its price journal, today's prices in bulk, archive and restore.
 */
class CostingIngredientApiTest extends TestCase
{
    use RefreshDatabase;
    use CostingApiFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpLifecycleStore();
    }

    public function test_the_list_shows_each_ingredient_with_its_price_now(): void
    {
        $meat = $this->ingredient("Go'sht", 'kg', '95000');
        $oil = $this->ingredient("Yog'", 'l');
        $old = $this->ingredient('Eski', 'kg', '100');
        $this->saveRecipe(RecipeTarget::PRODUCT, $this->product->id, [[$meat, 150, 'g'], [$old, 1, 'kg']]);
        $this->costing('DELETE', "/ingredients/{$old->id}")->assertOk()->assertJsonPath('data.archived', true)->assertJsonPath('data.deleted', false);

        $rows = collect($this->costing('GET', '/ingredients')->assertOk()->json('data.ingredients'))->keyBy('name');
        $this->assertSame(["Go'sht", "Yog'"], $rows->keys()->sort()->values()->all());
        $this->assertSame(['id', 'uuid', 'name', 'base_unit', 'kind', 'supplier_note', 'archived', 'price', 'price_since', 'price_missing', 'has_recipe', 'used_in', 'locked'], array_keys($rows["Go'sht"]));
        $this->assertSame(['95000.0000', false, 1, true, 'kg', 'raw'], [$rows["Go'sht"]['price'], $rows["Go'sht"]['price_missing'], $rows["Go'sht"]['used_in'], $rows["Go'sht"]['locked'], $rows["Go'sht"]['base_unit'], $rows["Go'sht"]['kind']]);
        $this->assertNotNull($rows["Go'sht"]['price_since']);
        $this->assertSame([null, true, 0, false], [$rows["Yog'"]['price'], $rows["Yog'"]['price_missing'], $rows["Yog'"]['used_in'], $rows["Yog'"]['locked']]);

        $archived = $this->costing('GET', '/ingredients?archived=1')->assertOk()->json('data.ingredients');
        $this->assertSame(['Eski'], array_column($archived, 'name'));
        $this->assertTrue($archived[0]['archived']);

        $prepared = $this->ingredient('Sous', 'l', null, 'prepared');
        $this->assertSame(['Sous'], array_column($this->costing('GET', '/ingredients?kind=prepared')->assertOk()->json('data.ingredients'), 'name'));
        $this->assertNotContains($prepared->id, array_column($this->costing('GET', '/ingredients?kind=raw')->json('data.ingredients'), 'id'));
        $this->costing('GET', '/ingredients?kind=cooked')->assertStatus(422);
    }

    public function test_an_ingredient_is_added_edited_and_audited(): void
    {
        $created = $this->costing('POST', '/ingredients', ['name' => 'Guruch', 'base_unit' => 'kg', 'supplier_note' => 'Chorsu, Akmal aka'])
            ->assertCreated()
            ->assertJsonPath('data.name', 'Guruch')->assertJsonPath('data.base_unit', 'kg')->assertJsonPath('data.kind', 'raw')
            ->assertJsonPath('data.supplier_note', 'Chorsu, Akmal aka')->assertJsonPath('data.price', null)->assertJsonPath('data.price_missing', true)
            ->json('data');

        $this->costing('PATCH', "/ingredients/{$created['id']}", ['name' => 'Guruch lazer', 'supplier_note' => null, 'base_unit' => 'kg'])
            ->assertOk()->assertJsonPath('data.name', 'Guruch lazer')->assertJsonPath('data.supplier_note', null);
        $this->assertSame('Guruch lazer', Ingredient::findOrFail($created['id'])->name);
        $this->assertSame(['ingredient.created', 'ingredient.updated'], array_values(array_unique($this->auditActions('ingredient.'))));

        // The same name again, a missing unit, an unknown unit or kind
        $this->costing('POST', '/ingredients', ['name' => 'guruch LAZER', 'base_unit' => 'kg'])->assertStatus(422)->assertJsonValidationErrors('name');
        $this->costing('POST', '/ingredients', ['name' => 'Tuz'])->assertStatus(422)->assertJsonValidationErrors('base_unit');
        $this->costing('POST', '/ingredients', ['name' => 'Tuz', 'base_unit' => 'qop'])->assertStatus(422)->assertJsonValidationErrors('base_unit');
        $this->costing('POST', '/ingredients', ['name' => 'Tuz', 'base_unit' => 'kg', 'kind' => 'cooked'])->assertStatus(422)->assertJsonValidationErrors('kind');
        $this->costing('PATCH', '/ingredients/999999', ['name' => 'X'])->assertNotFound();
    }

    public function test_the_base_unit_and_kind_lock_once_the_ingredient_is_priced(): void
    {
        $meat = $this->ingredient("Go'sht", 'kg');
        $this->costing('PATCH', "/ingredients/{$meat->id}", ['base_unit' => 'piece'])->assertOk()->assertJsonPath('data.base_unit', 'piece')->assertJsonPath('data.locked', false);
        $this->costing('PATCH', "/ingredients/{$meat->id}", ['base_unit' => 'kg'])->assertOk();

        $this->costing('PUT', "/ingredients/{$meat->id}/price", ['price' => '95000'])->assertOk()->assertJsonPath('data.ingredient.locked', true);
        $refused = $this->costing('PATCH', "/ingredients/{$meat->id}", ['base_unit' => 'l'])->assertStatus(422)->assertJsonValidationErrors('base_unit');
        $this->assertStringContainsString("o'lchov birligini o'zgartirib bo'lmaydi", (string) $refused->getContent());
        $this->costing('PATCH', "/ingredients/{$meat->id}", ['kind' => 'prepared'])->assertStatus(422)->assertJsonValidationErrors('kind');
        // The same values and the other fields still save
        $this->costing('PATCH', "/ingredients/{$meat->id}", ['base_unit' => 'kg', 'kind' => 'raw', 'supplier_note' => 'Bozor'])->assertOk()->assertJsonPath('data.supplier_note', 'Bozor');
    }

    public function test_a_price_is_a_new_journal_row_and_the_same_price_writes_nothing(): void
    {
        $meat = $this->ingredient("Go'sht", 'kg');

        $this->costing('PUT', "/ingredients/{$meat->id}/price", ['price' => '95000', 'note' => 'Chorsu'])
            ->assertOk()->assertJsonPath('data.changed', true)->assertJsonPath('data.ingredient.price', '95000.0000')->assertJsonPath('data.ingredient.price_missing', false);
        $this->costing('PUT', "/ingredients/{$meat->id}/price", ['price' => '95000.00'])->assertOk()->assertJsonPath('data.changed', false);
        $this->travel(2)->seconds();
        // A JSON number is taken as typed, too
        $this->costing('PUT', "/ingredients/{$meat->id}/price", ['price' => 110000])->assertOk()->assertJsonPath('data.changed', true)->assertJsonPath('data.ingredient.price', '110000.0000');
        $this->travel(2)->seconds();
        $this->costing('PUT', "/ingredients/{$meat->id}/price", ['price' => '110000.1234'])->assertOk()->assertJsonPath('data.ingredient.price', '110000.1234');

        $this->assertSame(3, IngredientPrice::where('ingredient_id', $meat->id)->count());
        $this->assertSame(3, AuditLog::where('store_id', $this->store->id)->where('action', 'ingredient.price_changed')->count());
        $audit = AuditLog::where('action', 'ingredient.price_changed')->orderBy('id')->get();
        $this->assertSame($this->owner->id, (int) $audit[0]->user_id);
        $this->assertSame(['95000.0000', '110000.0000'], [$audit[1]->before['price'], $audit[1]->after['price']]);

        $history = $this->costing('GET', "/ingredients/{$meat->id}/prices")->assertOk()->assertJsonPath('data.ingredient.name', "Go'sht")->json('data.prices');
        $this->assertSame(['110000.1234', '110000.0000', '95000.0000'], array_column($history, 'price'));
        $this->assertSame(['id', 'price', 'effective_from', 'source', 'note', 'author'], array_keys($history[0]));
        $this->assertSame(['Chorsu', 'manual', $this->owner->name], [$history[2]['note'], $history[2]['source'], $history[2]['author']]);
        $this->assertCount(1, $this->costing('GET', "/ingredients/{$meat->id}/prices?limit=1")->json('data.prices'));

        foreach (['-1', 'abc', '1.23456', '12345678901', ''] as $bad) {
            $this->costing('PUT', "/ingredients/{$meat->id}/price", ['price' => $bad])->assertStatus(422)->assertJsonValidationErrors('price');
        }
        // A prepared ingredient is priced by its recipe, an ingredient without a unit is not priced yet
        $sauce = $this->ingredient('Sous', 'l', null, 'prepared');
        $this->costing('PUT', "/ingredients/{$sauce->id}/price", ['price' => '100'])->assertStatus(422)->assertJsonValidationErrors('price');
        $unitless = $this->ingredient('Ziravor', null);
        $this->costing('PUT', "/ingredients/{$unitless->id}/price", ['price' => '100'])->assertStatus(422)->assertJsonValidationErrors('price');
        $this->costing('PUT', '/ingredients/999999/price', ['price' => '100'])->assertNotFound();
        $this->assertSame(3, IngredientPrice::count());
    }

    public function test_todays_prices_are_saved_together_or_not_at_all(): void
    {
        $meat = $this->ingredient("Go'sht", 'kg', '95000');
        $rice = $this->ingredient('Guruch', 'kg');
        $oil = $this->ingredient("Yog'", 'l', '18000');
        $foreign = $this->ingredient('Begona', 'kg', null, 'raw', $this->makeStore('Other Store'));

        $this->costing('POST', '/ingredients/prices', ['prices' => [
            ['ingredient_id' => $meat->id, 'price' => '110000'],
            ['ingredient_id' => $rice->id, 'price' => '14000.5'],
            ['ingredient_id' => $oil->id, 'price' => '18000'],
        ]])->assertOk()->assertJsonPath('data.changed', [$meat->id, $rice->id])->assertJsonPath('data.unchanged', [$oil->id]);
        $this->assertSame(4, IngredientPrice::where('store_id', $this->store->id)->count());
        $this->assertSame('14000.5000', (string) $this->prices()->current($rice)->price);

        // Another store's ingredient, or a bad price, anywhere in the list: nothing is saved
        $this->costing('POST', '/ingredients/prices', ['prices' => [['ingredient_id' => $meat->id, 'price' => '120000'], ['ingredient_id' => $foreign->id, 'price' => '1']]])
            ->assertStatus(422)->assertJsonValidationErrors('prices.1.ingredient_id');
        $this->costing('POST', '/ingredients/prices', ['prices' => [['ingredient_id' => $meat->id, 'price' => '120000'], ['ingredient_id' => $rice->id, 'price' => '-5']]])
            ->assertStatus(422)->assertJsonValidationErrors('prices.1.price');
        $this->costing('POST', '/ingredients/prices', ['prices' => [['ingredient_id' => $meat->id, 'price' => '1'], ['ingredient_id' => $meat->id, 'price' => '2']]])->assertStatus(422);
        $this->costing('POST', '/ingredients/prices', ['prices' => []])->assertStatus(422)->assertJsonValidationErrors('prices');
        $this->costing('POST', '/ingredients/prices', ['prices' => array_fill(0, 201, ['ingredient_id' => $meat->id, 'price' => '1'])])->assertStatus(422);
        $this->assertSame('110000.0000', (string) $this->prices()->current($meat)->price);
        $this->assertSame(0, IngredientPrice::where('ingredient_id', $foreign->id)->count());
    }

    public function test_an_unused_ingredient_is_deleted_and_a_used_one_is_archived_and_restored(): void
    {
        $unused = $this->ingredient('Tuz', 'kg');
        $this->costing('DELETE', "/ingredients/{$unused->id}")->assertOk()->assertJsonPath('data.deleted', true)->assertJsonPath('data.archived', false);
        $this->assertNull(Ingredient::find($unused->id));

        $meat = $this->ingredient("Go'sht", 'kg', '95000');
        $this->costing('DELETE', "/ingredients/{$meat->id}")->assertOk()->assertJsonPath('data.deleted', false);
        $this->assertTrue(Ingredient::findOrFail($meat->id)->isArchived());
        $this->costing('PUT', "/ingredients/{$meat->id}/price", ['price' => '1'])->assertStatus(422)->assertJsonValidationErrors('price');
        // The journal of an archived ingredient is still readable
        $this->assertCount(1, $this->costing('GET', "/ingredients/{$meat->id}/prices")->assertOk()->json('data.prices'));

        $this->costing('POST', "/ingredients/{$meat->id}/restore")->assertOk()->assertJsonPath('data.archived', false)->assertJsonPath('data.price', '95000.0000');
        $this->assertFalse(Ingredient::findOrFail($meat->id)->isArchived());
        $this->assertContains('ingredient.archived', $this->auditActions('ingredient.'));
        $this->assertContains('ingredient.restored', $this->auditActions('ingredient.'));
        $this->costing('DELETE', '/ingredients/999999')->assertNotFound();
        $this->costing('POST', '/ingredients/999999/restore')->assertNotFound();
    }

    public function test_another_stores_ingredient_is_not_found(): void
    {
        $foreign = $this->ingredient('Begona', 'kg', '77000', 'raw', $this->makeStore('Other Store'));

        $this->costing('PATCH', "/ingredients/{$foreign->id}", ['name' => 'Meniki'])->assertNotFound();
        $this->costing('PUT', "/ingredients/{$foreign->id}/price", ['price' => '1'])->assertNotFound();
        $this->costing('GET', "/ingredients/{$foreign->id}/prices")->assertNotFound();
        $this->costing('DELETE', "/ingredients/{$foreign->id}")->assertNotFound();
        $this->costing('POST', "/ingredients/{$foreign->id}/restore")->assertNotFound();
        $this->assertSame([], $this->costing('GET', '/ingredients')->assertOk()->json('data.ingredients'));

        $foreign->refresh();
        $this->assertSame(['Begona', false, '77000.0000'], [$foreign->name, $foreign->isArchived(), (string) $this->prices()->current($foreign)->price]);
    }

    public function test_the_stop_list_endpoint_still_shows_no_costing_field(): void
    {
        $this->ingredient("Go'sht", 'kg', '95000');
        $this->branch->forceFill(['pos_settings' => PosSettings::withFormat($this->branch->pos_settings, FormatProfile::DARK_KITCHEN, [])])->save();

        $this->app['auth']->forgetGuards();
        $rows = $this->actingAs($this->owner, 'sanctum')->getJson("/api/v1/owner/ingredients?branch_id={$this->branch->id}")->assertOk()->json('data.ingredients');
        $this->assertCount(1, $rows);
        $this->assertSame(['id', 'uuid', 'name', 'unit', 'links', 'stopped', 'stopped_here'], array_keys($rows[0]));
    }
}
