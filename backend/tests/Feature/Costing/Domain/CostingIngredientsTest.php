<?php

namespace Tests\Feature\Costing\Domain;

use App\Domain\Pos\Ingredients\IngredientService;
use App\Domain\Pos\Setup\FormatProfile;
use App\Domain\Pos\Setup\PosSettings;
use App\Enums\IngredientKind;
use App\Enums\MenuUnit;
use App\Enums\RecipeTarget;
use App\Enums\StopListSubject;
use App\Models\Ingredient;
use App\Models\IngredientPrice;
use App\Models\StopListEntry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * A1: the masalliq list (CostingIngredients) on top of the stop-list's ingredients: base unit and kind with their
 * lock, the costing list, archive instead of delete (IngredientService::delete), and the stop-list endpoints, which
 * stay as they were: no price, no cost, no archived rows.
 */
class CostingIngredientsTest extends TestCase
{
    use RefreshDatabase;
    use CostingFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpLifecycleStore();
        // The ingredient stop-list module is on (the dark kitchen profile)
        foreach ([$this->branch, $this->otherBranch] as $branch) {
            $branch->forceFill(['pos_settings' => PosSettings::withFormat($branch->pos_settings, FormatProfile::DARK_KITCHEN, [])])->save();
        }
    }

    public function test_creating_and_editing_a_masalliq(): void
    {
        $meat = $this->costingIngredients()->create($this->store->id, ['name' => " Go'sht ", 'base_unit' => 'kg', 'supplier_note' => ' Chorsu, Akmal aka ']);
        $this->assertSame(["Go'sht", MenuUnit::KG, IngredientKind::RAW, 'Chorsu, Akmal aka', 'kg'], [$meat->name, $meat->base_unit, $meat->kind, $meat->supplier_note, $meat->unit]);
        $sauce = $this->costingIngredients()->create($this->store->id, ['name' => 'Sous', 'base_unit' => MenuUnit::LITRE, 'kind' => 'prepared']);
        $this->assertSame([IngredientKind::PREPARED, 'l'], [$sauce->kind, $sauce->unit]);
        $bare = $this->costingIngredients()->create($this->store->id, ['name' => 'Zira']);
        $this->assertSame([null, IngredientKind::RAW, null], [$bare->base_unit, $bare->kind, $bare->unit]);

        // The name is unique in the store, whatever the case (the stop-list's rule)
        $this->assertInvalid('name', fn () => $this->costingIngredients()->create($this->store->id, ['name' => "GO'SHT", 'base_unit' => 'kg']));
        $this->assertInvalid('name', fn () => $this->costingIngredients()->update($sauce, ['name' => "go'sht"]));
        $this->assertInvalid('base_unit', fn () => $this->costingIngredients()->update($bare, ['base_unit' => 'g']));
        $this->assertInvalid('kind', fn () => $this->costingIngredients()->update($bare, ['kind' => 'cooked']));

        $edited = $this->costingIngredients()->update($bare, ['name' => 'Zira (qora)', 'base_unit' => 'kg', 'supplier_note' => '']);
        $this->assertSame(['Zira (qora)', MenuUnit::KG, null, 'kg'], [$edited->name, $edited->base_unit, $edited->supplier_note, $edited->unit]);
        // A free-text unit the stop-list already shows is kept
        $old = Ingredient::create(['store_id' => $this->store->id, 'name' => 'Tuxum', 'unit' => 'quti']);
        $this->assertSame(['quti', MenuUnit::PIECE], [($set = $this->costingIngredients()->update($old, ['base_unit' => 'piece']))->unit, $set->base_unit]);

        $this->assertSame(
            ['ingredient.created', 'ingredient.updated', 'ingredient.created', 'ingredient.updated', 'ingredient.created', 'ingredient.updated', 'ingredient.updated', 'ingredient.updated'],
            $this->auditActions('ingredient.'),
        );
        $log = \App\Models\AuditLog::where('action', 'ingredient.updated')->orderBy('id')->first();
        $this->assertEquals(['base_unit' => 'kg', 'supplier_note' => 'Chorsu, Akmal aka', 'unit' => 'kg'], $log->after);

        // Nothing changed: nothing audited
        $this->costingIngredients()->update($edited, ['base_unit' => 'kg', 'name' => 'Zira (qora)']);
        $this->assertCount(8, $this->auditActions('ingredient.'));
    }

    public function test_the_base_unit_and_kind_are_locked_once_the_ingredient_is_used(): void
    {
        $priced = $this->ingredient("Go'sht", 'kg', '95000');
        $inRecipe = $this->ingredient('Piyoz', 'kg');
        $sauce = $this->ingredient('Sous', 'l', null, 'prepared');
        $free = $this->ingredient('Zira', 'kg');
        $this->saveRecipe(RecipeTarget::INGREDIENT, $sauce->id, [[$inRecipe, 100, 'g']]);

        foreach ([$priced, $inRecipe, $sauce] as $used) {
            $this->assertTrue($used->isReferenced());
            $this->assertInvalid('base_unit', fn () => $this->costingIngredients()->update($used, ['base_unit' => 'piece']), "o'zgartirib bo'lmaydi");
            $this->assertInvalid('kind', fn () => $this->costingIngredients()->update($used, ['kind' => $used->isPrepared() ? 'raw' : 'prepared']));
            // The same value, the name and the note are free
            $this->assertSame('x', $this->costingIngredients()->update($used, ['base_unit' => $used->base_unit->value, 'kind' => $used->kind, 'supplier_note' => 'x'])->supplier_note);
        }

        $this->assertFalse($free->isReferenced());
        $changed = $this->costingIngredients()->update($free, ['base_unit' => 'piece', 'kind' => 'prepared']);
        $this->assertSame([MenuUnit::PIECE, IngredientKind::PREPARED], [$changed->base_unit, $changed->kind]);
    }

    public function test_the_costing_list(): void
    {
        $this->travelTo(Carbon::parse('2026-12-01 09:00:00'));
        $meat = $this->ingredient("Go'sht", 'kg', '95000');
        $onion = $this->ingredient('Piyoz', 'kg', '4000');
        $unpriced = $this->ingredient('Zira', 'kg');
        $sauce = $this->ingredient('Sous', 'l', null, 'prepared');
        $dough = $this->ingredient('Xamir', 'kg', null, 'prepared');
        $half = $this->ingredient('Marinad', 'l', null, 'prepared');
        $gone = $this->ingredient('Arxiv', 'kg', '10');
        $this->travelTo(Carbon::parse('2026-12-05 09:00:00'));
        $this->prices()->set($meat, '100000');
        $this->saveRecipe(RecipeTarget::INGREDIENT, $sauce->id, [[$onion, 500, 'g']], 0, 2);
        $this->saveRecipe(RecipeTarget::INGREDIENT, $half->id, [[$onion, 500, 'g'], [$unpriced, 10, 'g']]);
        $this->saveRecipe(RecipeTarget::VARIANT, $this->variant->id, [[$meat, 100, 'g'], [$onion, 10, 'g'], [$sauce, 10, 'ml']]);
        // An older version does not count in used_in
        $this->saveRecipe(RecipeTarget::VARIANT, $this->variant->id, [[$meat, 120, 'g'], [$sauce, 10, 'ml']], 1);
        $this->costingIngredients()->remove($gone, $this->owner);
        $this->ingredient('Begona', 'kg', '1', 'raw', $this->makeStore('Other'));

        $list = collect($this->costingIngredients()->list($this->store->id))->keyBy('name');
        $this->assertSame(["Go'sht", 'Marinad', 'Piyoz', 'Sous', 'Xamir', 'Zira'], $list->keys()->all());
        $this->assertSame([
            'id' => $meat->id, 'uuid' => $meat->uuid, 'name' => "Go'sht", 'base_unit' => 'kg', 'kind' => 'raw', 'supplier_note' => null, 'archived' => false,
            'price' => '100000.0000', 'price_since' => Carbon::parse('2026-12-05 09:00:00')->toJSON(), 'price_missing' => false, 'has_recipe' => false, 'used_in' => 1, 'locked' => true,
        ], $list["Go'sht"]);
        $pick = fn (string $name) => array_values(array_intersect_key($list[$name], array_flip(['kind', 'price', 'price_missing', 'has_recipe', 'used_in', 'locked'])));
        $this->assertSame(['raw', '4000.0000', false, false, 2, true], $pick('Piyoz'));
        $this->assertSame(['raw', null, true, false, 1, true], $pick('Zira'));
        // Prepared: priced by its recipe (2000 / 2 l), since the recipe's date
        $this->assertSame(['prepared', '1000.0000', false, true, 1, true], $pick('Sous'));
        $this->assertSame(Carbon::parse('2026-12-05 09:00:00')->toJSON(), $list['Sous']['price_since']);
        $this->assertSame(['prepared', null, true, false, 0, false], $pick('Xamir'));
        // A prepared ingredient with an unpriced line: the known part, marked incomplete
        $this->assertSame(['prepared', '2000.0000', true, true, 0, true], $pick('Marinad'));

        $this->assertSame(['Marinad', 'Sous', 'Xamir'], array_column($this->costingIngredients()->list($this->store->id, false, IngredientKind::PREPARED), 'name'));
        $archived = $this->costingIngredients()->list($this->store->id, true);
        $this->assertSame([['Arxiv', true, '10.0000']], array_map(fn (array $row) => [$row['name'], $row['archived'], $row['price']], $archived));

        // One ingredient, presented on its own (after a create or an update): the same row
        $this->assertSame($list["Go'sht"], $this->costingIngredients()->present($meat->fresh()));
        $this->assertSame($list['Sous'], $this->costingIngredients()->present($sauce->fresh()));
        $this->assertSame($list['Zira'], $this->costingIngredients()->present($unpriced->fresh()));
        $this->assertNull($this->costingIngredients()->find($this->makeStore('Third')->id, $meat->id));
    }

    public function test_an_ingredient_in_use_is_archived_and_an_unused_one_is_deleted(): void
    {
        $priced = $this->ingredient("Go'sht", 'kg', '95000');
        $inRecipe = $this->ingredient('Piyoz', 'kg');
        $unused = $this->ingredient('Zira', 'kg');
        $this->saveRecipe(RecipeTarget::VARIANT, $this->variant->id, [[$inRecipe, 10, 'g']]);
        // Stop-list state: linked to a dish and stopped on a branch
        $priced->products()->attach($this->product->id, ['is_critical' => true]);
        app(IngredientService::class)->stop($this->branch, $priced, null, null, $this->owner);
        $this->assertSame(1, StopListEntry::where('subject_type', StopListSubject::INGREDIENT->value)->count());

        // The stop-list's own delete: no 500 from the RESTRICT keys, the row is archived
        $this->assertFalse(app(IngredientService::class)->delete($priced, $this->owner));
        $priced->refresh();
        $this->assertTrue($priced->isArchived());
        $this->assertSame(0, $priced->products()->count());
        $this->assertSame(0, StopListEntry::where('subject_type', StopListSubject::INGREDIENT->value)->count(), 'its dishes reopen');
        $this->assertSame(1, IngredientPrice::where('ingredient_id', $priced->id)->count(), 'history is kept');

        $this->assertFalse($this->costingIngredients()->remove($inRecipe, $this->owner));
        $this->assertTrue($inRecipe->fresh()->isArchived());
        // Archiving twice is quiet
        $this->assertFalse($this->costingIngredients()->remove($inRecipe->fresh(), $this->owner));

        $this->assertTrue($this->costingIngredients()->remove($unused, $this->owner));
        $this->assertNull(Ingredient::find($unused->id));

        $this->assertSame(['ingredient.archived', 'ingredient.archived', 'ingredient.deleted'], array_values(array_filter($this->auditActions('ingredient.'), fn (string $action) => in_array($action, ['ingredient.archived', 'ingredient.deleted'], true))));

        // The recipe still costs with the archived ingredient (and says what it lacks)
        $this->assertSame([$inRecipe->id], $this->books()->calculator($this->store->id)->variant($this->variant->id)->missing);

        // The name of an archived ingredient brings it back, from the costing screen or from the stop-list
        $back = $this->costingIngredients()->create($this->store->id, ['name' => "go'sht", 'supplier_note' => 'yangi']);
        $this->assertSame([$priced->id, false, 'yangi', '95000.0000'], [$back->id, $back->isArchived(), $back->supplier_note, $this->prices()->current($back)->price]);
        $again = app(IngredientService::class)->create($this->store->id, ['name' => 'PIYOZ', 'unit' => 'kg']);
        $this->assertSame([$inRecipe->id, false], [$again->id, $again->isArchived()]);
        $this->assertSame($inRecipe->id, $this->costingIngredients()->restore($again)->id);
    }

    public function test_the_stop_list_endpoints_stay_as_they_were_and_show_no_price(): void
    {
        $meat = $this->ingredient("Go'sht", 'kg', '95000');
        $meat->forceFill(['unit' => 'kg', 'supplier_note' => 'Chorsu'])->save();
        $this->saveRecipe(RecipeTarget::VARIANT, $this->variant->id, [[$meat, 100, 'g']]);
        $plain = Ingredient::create(['store_id' => $this->store->id, 'name' => 'Tovuq']);
        $archived = $this->ingredient('Arxiv', 'kg', '5');
        $this->costingIngredients()->remove($archived, $this->owner);

        $index = $this->actingAs($this->owner, 'sanctum')->getJson('/api/v1/owner/ingredients')->assertOk();
        $this->assertSame(["Go'sht", 'Tovuq'], array_column($index->json('data.ingredients'), 'name'), 'archived rows are hidden');
        // The explicit field list, exactly as before A1
        foreach ($index->json('data.ingredients') as $row) {
            $this->assertSame(['id', 'uuid', 'name', 'unit', 'links', 'stopped', 'stopped_here'], array_keys($row));
        }
        $body = $index->getContent();
        foreach (['price', 'cost', 'margin', 'base_unit', 'supplier', 'kind', 'archived', '95000', 'Chorsu'] as $leak) {
            $this->assertStringNotContainsString($leak, $body);
        }

        // An archived ingredient is gone for the stop-list
        $this->patchJson("/api/v1/owner/ingredients/{$archived->id}", ['name' => 'X'])->assertNotFound();
        $this->postJson("/api/v1/owner/ingredients/{$archived->id}/stop", ['branch_id' => $this->branch->id])->assertNotFound();

        // Deleting through the stop-list: an ingredient in use is archived (200, not a 500), an unused one is deleted
        $this->deleteJson("/api/v1/owner/ingredients/{$meat->id}")->assertOk();
        $this->assertTrue($meat->fresh()->isArchived());
        $this->deleteJson("/api/v1/owner/ingredients/{$plain->id}")->assertOk();
        $this->assertNull(Ingredient::find($plain->id));
        $this->assertSame([], $this->getJson('/api/v1/owner/ingredients')->assertOk()->json('data.ingredients'));

        // Created again under the archived name: the same row comes back, still without cost fields
        $created = $this->postJson('/api/v1/owner/ingredients', ['name' => "Go'sht", 'unit' => 'kg'])->assertCreated();
        $this->assertSame($meat->id, $created->json('data.id'));
        $this->assertSame(['id', 'uuid', 'name', 'unit', 'links', 'stopped', 'stopped_here'], array_keys($created->json('data')));
    }
}
