<?php

namespace Tests\Feature\Costing\Domain;

use App\Domain\Pos\Banquet\Ops\BanquetOpsSettings;
use App\Domain\Pos\Costing\OshRecipeImport;
use App\Enums\MenuUnit;
use App\Enums\RecipeSource;
use App\Enums\RecipeTarget;
use App\Models\BanquetOpsSetting;
use App\Models\Ingredient;
use App\Models\Recipe;
use App\Models\RecipeLine;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * A1 (design D7): the one-way import of the banquet osh calculator's norms into a dish's recipe. The calculator's
 * settings are read and never written.
 */
class OshRecipeImportTest extends TestCase
{
    use RefreshDatabase;
    use CostingFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpLifecycleStore();
    }

    private function import(): OshRecipeImport
    {
        return app(OshRecipeImport::class);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function settings(array $data): void
    {
        app(BanquetOpsSettings::class)->update($this->store->id, $data, null, $this->owner);
    }

    public function test_a_piece_sold_osh_takes_the_default_norms_with_the_portions_one_kg_feeds(): void
    {
        // The store never opened the calculator: its defaults apply (5 persons per kg, nine ingredients)
        $preview = $this->import()->preview($this->store->id, $this->product->id);
        $this->assertSame(
            [$this->product->id, 'Cheeseburger', false, '5.0', '5.000', 'piece', false, null, 0],
            [$preview['product_id'], $preview['product_name'], $preview['in_calculator'], $preview['persons_per_kg'], $preview['yield_quantity'], $preview['yield_unit'], $preview['yield_missing'], $preview['portion_grams'], $preview['current_version']],
        );
        $this->assertSame(['Guruch', "Go'sht", 'Sabzi', "Yog'", 'Piyoz', "No'xat", 'Sarimsoq', 'Tuz', 'Zira'], array_column($preview['lines'], 'name'));
        $this->assertSame(
            ['name' => "Yog'", 'ingredient_id' => null, 'exists' => false, 'quantity' => '0.250', 'unit' => 'l', 'base_unit' => 'l', 'unit_conflict' => false],
            $preview['lines'][3],
        );
        $this->assertSame(['piece', 'piece'], [$preview['lines'][6]['unit'], $preview['lines'][6]['base_unit']], 'dona');
        // The preview wrote nothing
        $this->assertSame([0, 0, 0], [Ingredient::count(), Recipe::count(), BanquetOpsSetting::count()]);

        // An ingredient the store already has is reused (case-insensitive), one without a unit gets the calculator's,
        // an archived one comes back
        $rice = $this->ingredient('GURUCH', 'kg', '18000');
        $bare = $this->ingredient('sabzi', null);
        $archived = $this->ingredient('Tuz', 'kg', '2000');
        $this->costingIngredients()->remove($archived, $this->owner);

        $recipe = $this->import()->import($this->store->id, $this->product->id, null, 0, $this->owner);
        $this->assertSame([1, '5.000', MenuUnit::PIECE, RecipeSource::OSH_CALCULATOR, $this->product->id, $this->owner->id], [$recipe->version_no, $recipe->yield_quantity, $recipe->yield_unit, $recipe->source, $recipe->product_id, $recipe->created_by]);
        $this->assertSame(
            [['Guruch', '1.000', 'kg'], ["Go'sht", '1.000', 'kg'], ['Sabzi', '1.000', 'kg'], ["Yog'", '0.250', 'l'], ['Piyoz', '0.200', 'kg'], ["No'xat", '0.100', 'kg'], ['Sarimsoq', '1.000', 'piece'], ['Tuz', '0.030', 'kg'], ['Zira', '0.010', 'kg']],
            $recipe->lines->map(fn (RecipeLine $line) => [ucfirst(mb_strtolower($line->ingredient->name)), $line->quantity, $line->unit->value])->all(),
        );
        $this->assertSame($rice->id, $recipe->lines[0]->ingredient_id);
        $this->assertSame(9, Ingredient::count(), 'six created, three reused');
        $this->assertSame(MenuUnit::KG, $bare->fresh()->base_unit);
        $this->assertFalse($archived->fresh()->isArchived());
        $created = Ingredient::where('name', 'Sarimsoq')->firstOrFail();
        $this->assertSame([MenuUnit::PIECE, 'dona', 'raw'], [$created->base_unit, $created->unit, $created->kind->value]);

        // Costed like any recipe: rice and salt are priced, the rest is still missing
        $cost = $this->books()->calculator($this->store->id)->variant($this->variant->id);
        $this->assertFalse($cost->isComplete());
        $this->assertSame('3612.0000', $cost->unitCost(), '(18000 + 0.03 x 2000) / 5');

        // Nothing was written back to the calculator; importing the same norms again makes no version
        $this->assertSame(0, BanquetOpsSetting::count());
        $again = $this->import()->import($this->store->id, $this->product->id, null, 1, $this->owner);
        $this->assertFalse($again->wasRecentlyCreated);
        $this->assertSame(1, Recipe::count());
        $this->assertSame(1, $this->import()->preview($this->store->id, $this->product->id)['current_version']);
        $this->assertRefused('version_conflict', 409, fn () => $this->import()->import($this->store->id, $this->product->id, '6', 0, $this->owner));
    }

    public function test_a_kg_sold_osh_needs_the_portion_weight_or_the_owners_yield(): void
    {
        $osh = $this->makeProduct("To'y oshi");
        $this->makeVariant($osh, '90000', ['unit' => 'kg', 'quantity_step' => '0.1']);
        $this->settings(['osh' => [
            'persons_per_kg' => '6',
            'product_ids' => [$osh->id],
            'ingredients' => [
                ['key' => 'rice', 'name' => 'Guruch', 'unit' => 'kg', 'per_kg' => '1'],
                ['key' => 'oil', 'name' => "Yog'", 'unit' => 'l', 'per_kg' => '0.3'],
                ['key' => 'raisin', 'name' => 'Mayiz', 'unit' => 'kg', 'per_kg' => '0'],
            ],
            'kazans' => [20],
        ]]);
        $before = BanquetOpsSetting::firstOrFail()->getAttributes();

        // No portion weight: the yield cannot be derived
        $preview = $this->import()->preview($this->store->id, $osh->id);
        $this->assertSame([true, '6.0', null, 'kg', true, null], [$preview['in_calculator'], $preview['persons_per_kg'], $preview['yield_quantity'], $preview['yield_unit'], $preview['yield_missing'], $preview['portion_grams']]);
        $this->assertSame(['Guruch', "Yog'"], array_column($preview['lines'], 'name'), 'a zero norm is left out');
        $this->assertInvalid('yield_quantity', fn () => $this->import()->import($this->store->id, $osh->id, null, 0, $this->owner));
        $this->assertSame(0, Ingredient::count(), 'a refused import creates nothing');

        // The owner types it
        $typed = $this->import()->import($this->store->id, $osh->id, '2.4', 0, $this->owner);
        $this->assertSame(['2.400', MenuUnit::KG], [$typed->yield_quantity, $typed->yield_unit]);

        // With the portion weight (350 g): 6 persons x 0.35 kg = 2.1 kg of osh from 1 kg of rice
        $this->settings(['portion_weights' => [['product_id' => $osh->id, 'grams' => 350]]]);
        $preview = $this->import()->preview($this->store->id, $osh->id);
        $this->assertSame(['2.100', false, 350, 1], [$preview['yield_quantity'], $preview['yield_missing'], $preview['portion_grams'], $preview['current_version']]);
        $this->assertSame([true, true], array_column($preview['lines'], 'exists'));
        $derived = $this->import()->import($this->store->id, $osh->id, null, 1, $this->owner);
        $this->assertSame([2, '2.100'], [$derived->version_no, $derived->yield_quantity]);
        $this->assertSame(2, Ingredient::count());

        // The calculator's row is as the owner left it (only their own portion-weight save changed it)
        $after = BanquetOpsSetting::firstOrFail()->getAttributes();
        $this->assertSame($before['osh'], $after['osh']);
        $this->assertSame((int) $before['version'] + 1, (int) $after['version']);
    }

    public function test_a_unit_conflict_or_another_stores_dish_is_refused(): void
    {
        // The store keeps "Yog'" by the kilogram; the calculator counts it in litres
        $this->ingredient("Yog'", 'kg', '30000');
        $preview = $this->import()->preview($this->store->id, $this->product->id);
        $this->assertSame([3 => true], array_filter(array_column($preview['lines'], 'unit_conflict')));
        $this->assertInvalid('lines', fn () => $this->import()->import($this->store->id, $this->product->id, null, 0, $this->owner), "Yog'");
        $this->assertSame([1, 0], [Ingredient::count(), Recipe::count()]);

        $other = $this->makeStore('Other');
        $theirs = \App\Models\Product::create(['store_id' => $other->id, 'category_id' => $this->product->category_id, 'name' => 'Begona osh', 'slug' => 'begona-osh', 'status' => 'active']);
        $this->assertRefused('target_not_found', 404, fn () => $this->import()->preview($this->store->id, $theirs->id));
        $this->assertRefused('target_not_found', 404, fn () => $this->import()->import($this->store->id, $theirs->id, '5', 0, $this->owner));
        $this->assertSame(0, Recipe::where('store_id', $other->id)->count());
        $this->assertSame(0, Ingredient::where('store_id', $other->id)->count());
    }
}
