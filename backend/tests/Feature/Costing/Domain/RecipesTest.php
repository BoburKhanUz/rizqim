<?php

namespace Tests\Feature\Costing\Domain;

use App\Domain\Pos\Costing\CostingRevision;
use App\Domain\Pos\Costing\Recipes;
use App\Enums\MenuUnit;
use App\Enums\RecipeSource;
use App\Enums\RecipeTarget;
use App\Models\AuditLog;
use App\Models\Ingredient;
use App\Models\Recipe;
use App\Models\RecipeLine;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * A1: recipe versioning (Recipes): the chain of versions, the optimistic version, an identical save, the line rules,
 * removing, copying, and what the tables themselves refuse.
 */
class RecipesTest extends TestCase
{
    use RefreshDatabase;
    use CostingFixtures;

    private Ingredient $meat;

    private Ingredient $bun;

    private Ingredient $oil;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpLifecycleStore();
        $this->meat = $this->ingredient("Go'sht", 'kg', '95000');
        $this->bun = $this->ingredient('Bulochka', 'piece', '2000');
        $this->oil = $this->ingredient("Yog'", 'l', '21000');
    }

    public function test_saving_makes_a_chain_of_versions_that_are_never_edited(): void
    {
        $target = [RecipeTarget::VARIANT, $this->variant->id];
        $this->assertNull($this->recipes()->current($this->store->id, ...$target));

        $this->travelTo(Carbon::parse('2026-12-01 10:00:00'));
        $v1 = $this->saveRecipe(...[...$target, [[$this->meat, 120, 'g', 10], [$this->bun, 1, 'piece']]]);
        $this->assertTrue($v1->wasRecentlyCreated);
        $this->assertSame([1, '1.000', MenuUnit::PIECE, RecipeSource::MANUAL, $this->owner->id], [$v1->version_no, $v1->yield_quantity, $v1->yield_unit, $v1->source, $v1->created_by]);
        $this->assertSame(RecipeTarget::VARIANT, $v1->target());
        $this->assertSame($this->variant->id, $v1->targetId());
        $this->assertSame([['120.000', 'g', '10.00', 0], ['1.000', 'piece', '0.00', 1]], $v1->lines->map(fn (RecipeLine $line) => [$line->quantity, $line->unit->value, $line->loss_percent, $line->sort_order])->all());
        $this->assertSame("Go'sht", $v1->lines[0]->ingredient->name);

        $this->travelTo(Carbon::parse('2026-12-05 10:00:00'));
        $v2 = $this->saveRecipe(...[...$target, [[$this->meat, 150, 'g', 10], [$this->bun, 1, 'piece'], [$this->oil, 10, 'ml']], 1, 1, 'kattaroq kotlet']);
        $this->travelTo(Carbon::parse('2026-12-09 10:00:00'));
        $v3 = $this->saveRecipe(...[...$target, [[$this->meat, 150, 'g', 12.5], [$this->bun, 1, 'piece']], 2]);

        $versions = $this->recipes()->versions($this->store->id, ...$target);
        $this->assertSame([3, 2, 1], $versions->pluck('version_no')->all());
        // Continuity: each version ends exactly where the next one starts; only the last is open
        $this->assertSame(
            [['2026-12-09 10:00:00', null], ['2026-12-05 10:00:00', '2026-12-09 10:00:00'], ['2026-12-01 10:00:00', '2026-12-05 10:00:00']],
            $versions->map(fn (Recipe $recipe) => [$recipe->valid_from->toDateTimeString(), $recipe->valid_to?->toDateTimeString()])->all(),
        );
        $this->assertSame(1, Recipe::ofTarget(...$target)->current()->count());
        $this->assertTrue($v3->is($this->recipes()->current($this->store->id, ...$target)));
        $this->assertSame('kattaroq kotlet', $v2->fresh()->note);
        $this->assertSame($this->owner->name, $versions[0]->author->name);

        // The old versions keep their lines
        $this->assertSame(['120.000', '1.000'], $v1->fresh()->lines->pluck('quantity')->all());
        $this->assertSame(['150.000', '1.000', '10.000'], $v2->fresh()->lines->pluck('quantity')->all());
        $this->assertSame('12.50', $v3->lines[0]->loss_percent);

        // The version in force at an instant
        $at = fn (string $time) => $this->recipes()->at($this->store->id, RecipeTarget::VARIANT, $this->variant->id, Carbon::parse($time))?->version_no;
        $this->assertNull($at('2026-12-01 09:59:59'));
        $this->assertSame(1, $at('2026-12-01 10:00:00'));
        $this->assertSame(1, $at('2026-12-05 09:59:59'));
        $this->assertSame(2, $at('2026-12-05 10:00:00'));
        $this->assertSame(3, $at('2026-12-31 00:00:00'));

        $logs = AuditLog::where('action', 'recipe.saved')->orderBy('id')->get();
        $this->assertCount(3, $logs);
        $this->assertSame(['version_no' => 1, 'yield' => '1 dona', 'lines' => ["Go'sht: 120 g (yo'qotish 10 %)", 'Bulochka: 1 dona']], $logs[0]->after);
        $this->assertSame(2, $logs[1]->after['version_no']);
        $this->assertSame(["Go'sht: 120 g (yo'qotish 10 %)", 'Bulochka: 1 dona'], $logs[1]->before['lines']);
        $this->assertSame(['variant', $this->variant->id, 'Cheeseburger (Regular)', 'manual'], [$logs[0]->payload_json['target'], $logs[0]->payload_json['target_id'], $logs[0]->payload_json['name'], $logs[0]->payload_json['source']]);
        $this->assertSame([$this->store->id, $this->owner->id], [$logs[0]->store_id, $logs[0]->user_id]);
    }

    public function test_a_stale_version_is_a_conflict_and_only_one_current_version_can_exist(): void
    {
        $lines = [[$this->meat, 120, 'g']];
        $this->saveRecipe(RecipeTarget::VARIANT, $this->variant->id, $lines);

        // Two editors opened version 1; the first saved, the second gets the conflict with the version in force
        $this->saveRecipe(RecipeTarget::VARIANT, $this->variant->id, [[$this->meat, 130, 'g']], 1);
        $conflict = $this->assertRefused('version_conflict', 409, fn () => $this->saveRecipe(RecipeTarget::VARIANT, $this->variant->id, [[$this->meat, 140, 'g']], 1));
        $this->assertSame(['reason' => 'version_conflict', 'version' => 2], $conflict->data());
        // Somebody who thinks there is no recipe yet
        $this->assertRefused('version_conflict', 409, fn () => $this->saveRecipe(RecipeTarget::VARIANT, $this->variant->id, $lines, 0));
        // A first save that expects a version
        $this->assertRefused('version_conflict', 409, fn () => $this->saveRecipe(RecipeTarget::PRODUCT, $this->product->id, $lines, 3));

        $this->assertSame(2, Recipe::count());
        $this->assertSame('130.000', $this->recipes()->current($this->store->id, RecipeTarget::VARIANT, $this->variant->id)->lines[0]->quantity);

        // The table's own guard (a writer that got past the service's lock): a second open version is refused
        try {
            DB::transaction(fn () => Recipe::create(['store_id' => $this->store->id, 'product_variant_id' => $this->variant->id, 'version_no' => 3, 'valid_from' => now(), 'yield_quantity' => 1, 'yield_unit' => 'piece']));
            $this->fail('Two current versions of one target.');
        } catch (QueryException $e) {
            $this->assertSame('23505', (string) $e->getCode());
        }
    }

    public function test_an_identical_save_makes_no_version(): void
    {
        $first = $this->saveRecipe(RecipeTarget::VARIANT, $this->variant->id, [[$this->meat, 120, 'g', 10], [$this->bun, 1, 'piece']], 0, 1, 'izoh');
        $revision = CostingRevision::of($this->store->id);

        // The same form, typed differently (a number, a string with zeros, an enum)
        $again = $this->recipes()->save($this->store->id, RecipeTarget::VARIANT, $this->variant->id, [
            'yield_quantity' => '1.000',
            'note' => ' izoh ',
            'lines' => [
                ['ingredient_id' => (string) $this->meat->id, 'quantity' => '120.0', 'unit' => \App\Enums\RecipeUnit::G, 'loss_percent' => '10'],
                ['ingredient_id' => $this->bun->id, 'quantity' => 1.0, 'unit' => 'piece', 'loss_percent' => 0],
            ],
        ], 1, $this->owner);

        $this->assertFalse($again->wasRecentlyCreated);
        $this->assertTrue($again->is($first));
        $this->assertSame(1, Recipe::count());
        $this->assertSame(1, AuditLog::where('action', 'recipe.saved')->count());
        $this->assertSame($revision, CostingRevision::of($this->store->id));

        // Any difference is a version: the order of the lines, the yield, the note
        $this->assertSame(2, $this->saveRecipe(RecipeTarget::VARIANT, $this->variant->id, [[$this->bun, 1, 'piece'], [$this->meat, 120, 'g', 10]], 1, 1, 'izoh')->version_no);
        $this->assertSame(3, $this->saveRecipe(RecipeTarget::VARIANT, $this->variant->id, [[$this->bun, 1, 'piece'], [$this->meat, 120, 'g', 10]], 2, 2, 'izoh')->version_no);
        $this->assertSame(4, $this->saveRecipe(RecipeTarget::VARIANT, $this->variant->id, [[$this->bun, 1, 'piece'], [$this->meat, 120, 'g', 10]], 3, 2)->version_no);
        $this->assertGreaterThan($revision, CostingRevision::of($this->store->id));
    }

    public function test_the_line_rules(): void
    {
        $variant = [RecipeTarget::VARIANT, $this->variant->id];
        $save = fn (array $lines, int|float|string|null $yield = 1) => fn () => $this->saveRecipe(...[...$variant, $lines, 0, $yield]);

        // The unit must be of the ingredient's family
        $this->assertInvalid('lines.0.unit', $save([[$this->meat, 100, 'ml']]), 'g, kg');
        $this->assertInvalid('lines.0.unit', $save([[$this->meat, 1, 'piece']]));
        $this->assertInvalid('lines.1.unit', $save([[$this->meat, 100, 'g'], [$this->oil, 10, 'g']]), 'ml, l');
        $this->assertInvalid('lines.0.unit', $save([[$this->bun, 1, 'kg']]), 'dona');
        $this->assertInvalid('lines.0.unit', $save([[$this->meat, 1, 'funt']]));

        // Quantity: not zero, at most 3 decimals, negative only for a modifier
        foreach ([0, '0.000', '1.2345', 'abc', null, -5] as $bad) {
            $this->assertInvalid('lines.0.quantity', $save([[$this->meat, $bad, 'g']]));
        }
        // Loss 0..95
        foreach ([-1, 95.01, 100, 'x', '1.234'] as $bad) {
            $this->assertInvalid('lines.0.loss_percent', $save([[$this->meat, 100, 'g', $bad]]));
        }
        // Yield > 0
        foreach ([0, -1, '0.0001', 'x'] as $bad) {
            $this->assertInvalid('yield_quantity', $save([[$this->meat, 100, 'g']], $bad));
        }

        $this->assertInvalid('lines', $save([]));
        $this->assertInvalid('lines', $save(array_fill(0, Recipes::MAX_LINES + 1, [$this->meat, 1, 'g'])));
        $this->assertInvalid('lines.1.ingredient_id', $save([[$this->meat, 100, 'g'], [$this->meat, 50, 'g']]), 'ikki marta');

        // Not the store's, never given a unit, archived
        $foreign = $this->ingredient('Begona', 'kg', '1', 'raw', $this->makeStore('Other'));
        $this->assertInvalid('lines.0.ingredient_id', $save([[$foreign, 100, 'g']]), 'topilmadi');
        $this->assertInvalid('lines.0.ingredient_id', $save([[$this->ingredient('Eski', null), 100, 'g']]), "o'lchov birligini");
        $archived = $this->ingredient('Arxiv');
        $archived->forceFill(['archived_at' => now()])->save();
        $this->assertInvalid('lines.0.ingredient_id', $save([[$archived, 100, 'g']]), 'arxivda');

        $this->assertSame(0, Recipe::count());
        $this->assertSame(0, RecipeLine::count());

        // The edges that are allowed
        $ok = $this->saveRecipe(...[...$variant, [[$this->meat, '0.001', 'kg', 95], [$this->oil, 1.5, 'l', '0.01']], 0, '0.001']);
        $this->assertSame([['0.001', '95.00'], ['1.500', '0.01']], $ok->lines->map(fn (RecipeLine $line) => [$line->quantity, $line->loss_percent])->all());

        // An archived ingredient that the current version already has may stay in the next one
        $this->meat->forceFill(['archived_at' => now()])->save();
        $this->assertSame(2, $this->saveRecipe(...[...$variant, [[$this->meat, '0.002', 'kg', 95]], 1])->version_no);
    }

    public function test_a_negative_line_only_in_a_modifiers_recipe(): void
    {
        $group = $this->makeGroup("Qo'shimchalar", ['Piyozsiz' => 0, "Qo'shimcha kotlet" => 15000]);
        $without = $this->modifier($group, 'Piyozsiz');
        $onion = $this->ingredient('Piyoz', 'kg', '4000');

        $recipe = $this->saveRecipe(RecipeTarget::MODIFIER, $without->id, [[$onion, -20, 'g']]);
        $this->assertSame(['-20.000', MenuUnit::PIECE], [$recipe->lines[0]->quantity, $recipe->yield_unit]);
        $this->assertSame(RecipeTarget::MODIFIER, $recipe->target());

        $this->assertInvalid('lines.0.quantity', fn () => $this->saveRecipe(RecipeTarget::VARIANT, $this->variant->id, [[$onion, -20, 'g']]), 'manfiy');
        $this->assertInvalid('lines.0.quantity', fn () => $this->saveRecipe(RecipeTarget::PRODUCT, $this->product->id, [[$onion, -20, 'g']]));
        $sauce = $this->ingredient('Sous', 'l', null, 'prepared');
        $this->assertInvalid('lines.0.quantity', fn () => $this->saveRecipe(RecipeTarget::INGREDIENT, $sauce->id, [[$onion, -20, 'g']]));
    }

    public function test_a_prepared_ingredient_takes_raw_ingredients_only(): void
    {
        $sauce = $this->ingredient('Sous', 'l', null, 'prepared');
        $dough = $this->ingredient('Xamir', 'kg', null, 'prepared');

        $recipe = $this->saveRecipe(RecipeTarget::INGREDIENT, $sauce->id, [[$this->oil, 1, 'l'], [$this->meat, 200, 'g']], 0, 3);
        $this->assertSame(['3.000', MenuUnit::LITRE, $sauce->id], [$recipe->yield_quantity, $recipe->yield_unit, $recipe->ingredient_id]);

        // No prepared ingredient inside a prepared one (one level; a cycle cannot be written), not even itself
        $this->assertInvalid('lines.0.ingredient_id', fn () => $this->saveRecipe(RecipeTarget::INGREDIENT, $dough->id, [[$sauce, 100, 'ml']]), 'yarim tayyor');
        $this->assertInvalid('lines.1.ingredient_id', fn () => $this->saveRecipe(RecipeTarget::INGREDIENT, $sauce->id, [[$this->oil, 1, 'l'], [$sauce, 1, 'l']], 1));
        // A raw ingredient has no recipe
        $this->assertInvalid('target', fn () => $this->saveRecipe(RecipeTarget::INGREDIENT, $this->meat->id, [[$this->oil, 1, 'l']]), 'yarim tayyor');

        // A dish may use the prepared ingredient
        $dish = $this->saveRecipe(RecipeTarget::VARIANT, $this->variant->id, [[$this->meat, 100, 'g'], [$sauce, 30, 'ml']]);
        $this->assertSame([$this->meat->id, $sauce->id], $dish->lines->pluck('ingredient_id')->all());
    }

    public function test_the_yield_unit_follows_the_target(): void
    {
        $weighed = $this->makeProduct('Shashlik');
        $perKg = $this->makeVariant($weighed, '120000', ['unit' => 'kg', 'quantity_step' => '0.1']);

        $this->assertSame(MenuUnit::KG, $this->saveRecipe(RecipeTarget::VARIANT, $perKg->id, [[$this->meat, '1.4', 'kg']])->yield_unit);
        $this->assertSame(MenuUnit::KG, $this->saveRecipe(RecipeTarget::PRODUCT, $weighed->id, [[$this->meat, 25, 'kg']], 0, 18)->yield_unit);
        $qozon = $this->saveRecipe(RecipeTarget::PRODUCT, $this->product->id, [[$this->meat, 8, 'kg']], 0, 50);
        $this->assertSame([MenuUnit::PIECE, '50.000', $this->product->id], [$qozon->yield_unit, $qozon->yield_quantity, $qozon->product_id]);
    }

    public function test_removing_closes_the_recipe_without_a_successor(): void
    {
        $target = [$this->store->id, RecipeTarget::VARIANT, $this->variant->id];
        $this->assertRefused('recipe_not_found', 404, fn () => $this->recipes()->remove(...[...$target, 0, $this->owner]));

        $this->travelTo(Carbon::parse('2026-12-01 10:00:00'));
        $this->saveRecipe(RecipeTarget::VARIANT, $this->variant->id, [[$this->meat, 120, 'g']]);
        $this->travelTo(Carbon::parse('2026-12-03 10:00:00'));
        $this->assertRefused('version_conflict', 409, fn () => $this->recipes()->remove(...[...$target, 5, $this->owner]));

        $closed = $this->recipes()->remove(...[...$target, 1, $this->owner]);
        $this->assertSame([1, '2026-12-03 10:00:00'], [$closed->version_no, $closed->valid_to->toDateTimeString()]);
        $this->assertNull($this->recipes()->current(...$target));
        $this->assertSame(1, $this->recipes()->at(...[...$target, Carbon::parse('2026-12-02 00:00:00')])->version_no, 'history stays');
        $this->assertSame(1, RecipeLine::count());
        $this->assertSame(['recipe.saved', 'recipe.removed'], $this->auditActions('recipe.'));

        // Written again later: there is no current version (expected 0), the numbering goes on
        $this->travelTo(Carbon::parse('2026-12-04 10:00:00'));
        $this->assertSame(2, $this->saveRecipe(RecipeTarget::VARIANT, $this->variant->id, [[$this->meat, 100, 'g']])->version_no);
        $this->assertNull($this->recipes()->at(...[...$target, Carbon::parse('2026-12-03 12:00:00')]), 'the gap had no recipe');
    }

    public function test_targets_are_looked_up_inside_the_store(): void
    {
        $other = $this->makeStore('Other');
        $theirs = \App\Models\Product::create(['store_id' => $other->id, 'category_id' => $this->product->category_id, 'name' => 'Begona', 'slug' => 'begona-x', 'status' => 'active']);
        $theirVariant = $this->makeVariant($theirs, '1000');
        $lines = [[$this->meat, 100, 'g']];

        $this->assertRefused('target_not_found', 404, fn () => $this->saveRecipe(RecipeTarget::PRODUCT, $theirs->id, $lines));
        $this->assertRefused('target_not_found', 404, fn () => $this->saveRecipe(RecipeTarget::VARIANT, $theirVariant->id, $lines));
        $this->assertRefused('target_not_found', 404, fn () => $this->saveRecipe(RecipeTarget::MODIFIER, 999999, $lines));
        $this->assertRefused('target_not_found', 404, fn () => $this->recipes()->remove($this->store->id, RecipeTarget::PRODUCT, $theirs->id, 0));

        // A deleted dish takes no new recipe; its versions stay (the menu's delete is a soft delete, never blocked)
        $this->saveRecipe(RecipeTarget::VARIANT, $this->variant->id, $lines);
        $this->saveRecipe(RecipeTarget::PRODUCT, $this->product->id, $lines);
        $this->variant->delete();
        $this->product->delete();
        $this->assertRefused('target_not_found', 404, fn () => $this->saveRecipe(RecipeTarget::VARIANT, $this->variant->id, $lines, 1));
        $this->assertSame(2, Recipe::current()->count());
        $this->assertSame(0, Recipe::where('store_id', $other->id)->count());
    }

    public function test_copying_a_recipe_to_other_targets(): void
    {
        $this->saveRecipe(RecipeTarget::VARIANT, $this->variant->id, [[$this->meat, 120, 'g', 10], [$this->bun, 1, 'piece']], 0, 2, 'asl');
        $double = $this->makeVariant($this->product, '70000', ['name' => 'Double']);
        $other = $this->makeProduct('Gamburger');
        $has = $this->makeVariant($other, '40000');
        $this->saveRecipe(RecipeTarget::VARIANT, $has->id, [[$this->bun, 2, 'piece']]);
        $sauce = $this->ingredient('Sous', 'l', null, 'prepared');

        $result = $this->recipes()->copy($this->store->id, RecipeTarget::VARIANT, $this->variant->id, [
            ['target' => 'variant', 'id' => $double->id],
            ['target' => RecipeTarget::PRODUCT, 'id' => $other->id],
            ['target' => 'variant', 'id' => $has->id],
            ['target' => 'variant', 'id' => $this->variant->id],
            ['target' => 'variant', 'id' => 999999],
            // Pieces of bun do not fit a litre sauce... they do (any raw ingredient); so this one is copied too
            ['target' => 'ingredient', 'id' => $sauce->id],
        ], false, $this->owner);

        $this->assertSame([
            ['target' => 'variant', 'id' => $double->id, 'version_no' => 1],
            ['target' => 'product', 'id' => $other->id, 'version_no' => 1],
            ['target' => 'ingredient', 'id' => $sauce->id, 'version_no' => 1],
        ], $result['copied']);
        $this->assertSame([[$has->id, 'has_recipe'], [$this->variant->id, 'same'], [999999, 'not_found']], array_map(fn (array $skip) => [$skip['id'], $skip['reason']], $result['skipped']));

        $copy = $this->recipes()->current($this->store->id, RecipeTarget::VARIANT, $double->id);
        $this->assertSame([RecipeSource::COPY, '2.000', null], [$copy->source, $copy->yield_quantity, $copy->note]);
        $this->assertSame([['120.000', 'g', '10.00'], ['1.000', 'piece', '0.00']], $copy->lines->map(fn (RecipeLine $line) => [$line->quantity, $line->unit->value, $line->loss_percent])->all());
        $this->assertSame('2.000', $this->recipes()->current($this->store->id, RecipeTarget::VARIANT, $has->id)->lines[0]->quantity, 'not replaced');
        $this->assertSame(1, AuditLog::where('action', 'recipe.copied')->count());

        // replace = true makes the next version on a target that has one
        $replaced = $this->recipes()->copy($this->store->id, RecipeTarget::VARIANT, $this->variant->id, [['target' => 'variant', 'id' => $has->id]], true, $this->owner);
        $this->assertSame([['target' => 'variant', 'id' => $has->id, 'version_no' => 2]], $replaced['copied']);
        $this->assertSame(['120.000', '1.000'], $this->recipes()->current($this->store->id, RecipeTarget::VARIANT, $has->id)->lines->pluck('quantity')->all());

        // A modifier's negative line cannot be copied onto a dish: skipped with the reason, the others go on
        $group = $this->makeGroup('G', ['Piyozsiz' => 0]);
        $this->saveRecipe(RecipeTarget::MODIFIER, $this->modifier($group, 'Piyozsiz')->id, [[$this->meat, -20, 'g']]);
        $third = $this->makeVariant($this->product, '1000');
        $fromModifier = $this->recipes()->copy($this->store->id, RecipeTarget::MODIFIER, $this->modifier($group, 'Piyozsiz')->id, [['target' => 'variant', 'id' => $third->id]]);
        $this->assertSame([], $fromModifier['copied']);
        $this->assertSame('invalid', $fromModifier['skipped'][0]['reason']);
        $this->assertStringContainsString('manfiy', $fromModifier['skipped'][0]['message']);

        $this->assertRefused('recipe_not_found', 404, fn () => $this->recipes()->copy($this->store->id, RecipeTarget::VARIANT, $third->id, [['target' => 'variant', 'id' => $double->id]]));
        $this->assertInvalid('to', fn () => $this->recipes()->copy($this->store->id, RecipeTarget::VARIANT, $this->variant->id, array_fill(0, Recipes::MAX_COPY_TARGETS + 1, ['target' => 'variant', 'id' => $double->id])));
    }

    public function test_what_the_tables_themselves_refuse(): void
    {
        $recipe = $this->saveRecipe(RecipeTarget::VARIANT, $this->variant->id, [[$this->meat, 120, 'g']]);
        $code = function (callable $write): string {
            try {
                DB::transaction($write);
            } catch (QueryException $e) {
                return (string) $e->getCode();
            }

            return 'accepted';
        };
        $row = fn (array $with) => fn () => DB::table('recipes')->insert($with + ['uuid' => (string) \Illuminate\Support\Str::uuid(), 'store_id' => $this->store->id, 'version_no' => 9, 'valid_from' => now(), 'valid_to' => now(), 'yield_quantity' => 1, 'yield_unit' => 'piece']);
        $line = fn (array $with) => fn () => DB::table('recipe_lines')->insert($with + ['store_id' => $this->store->id, 'recipe_id' => $recipe->id, 'ingredient_id' => $this->bun->id, 'quantity' => 1, 'unit' => 'piece']);

        // Exactly one target
        $this->assertSame('23514', $code($row([])));
        $this->assertSame('23514', $code($row(['product_id' => $this->product->id, 'product_variant_id' => $this->variant->id])));
        $this->assertSame('23514', $code($row(['product_id' => $this->product->id, 'yield_quantity' => 0])));
        $this->assertSame('23514', $code($row(['product_id' => $this->product->id, 'yield_unit' => 'g'])));
        $this->assertSame('accepted', $code($row(['product_id' => $this->product->id])));
        // No version number twice
        $this->assertSame('23505', $code($row(['product_id' => $this->product->id])));

        $this->assertSame('23514', $code($line(['quantity' => 0])));
        $this->assertSame('23514', $code($line(['loss_percent' => '95.01'])));
        $this->assertSame('23514', $code($line(['unit' => 'funt'])));
        $this->assertSame('23505', $code($line(['ingredient_id' => $this->meat->id])));
        $this->assertSame('accepted', $code($line([])));

        // Nothing a version names disappears from under it (the foreign key refuses)
        $this->assertContains($code(fn () => DB::table('ingredients')->where('id', $this->bun->id)->delete()), ['23503']);
        $this->assertContains($code(fn () => DB::table('product_variants')->where('id', $this->variant->id)->delete()), ['23503']);
        $this->assertContains($code(fn () => DB::table('products')->where('id', $this->product->id)->delete()), ['23503']);
    }
}
