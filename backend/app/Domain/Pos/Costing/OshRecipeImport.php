<?php

namespace App\Domain\Pos\Costing;

use App\Domain\Pos\Banquet\Ops\BanquetOpsSettings;
use App\Domain\Pos\Billing\PosActionException;
use App\Domain\Pos\Ingredients\IngredientService;
use App\Enums\MenuUnit;
use App\Enums\RecipeSource;
use App\Enums\RecipeTarget;
use App\Enums\RecipeUnit;
use App\Models\Ingredient;
use App\Models\Product;
use App\Models\Recipe;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * A1 (design D7): "Osh me'yorlaridan retsept yaratish". A ONE-WAY import of the banquet osh calculator's norms
 * (banquet_ops_settings.osh, read through BanquetOpsSettings::of: per 1 kg of rice, each ingredient's per_kg and
 * persons_per_kg) into a dish-level recipe. The calculator, its settings and the POS client are not changed and nothing
 * is ever written back to them.
 *
 *   lines            = the calculator's ingredients with their per_kg (zero ones left out), units kg / l / dona
 *   yield, piece dish = persons_per_kg portions (what 1 kg of rice feeds)
 *   yield, kg dish    = persons_per_kg x portion grams of this dish / 1000 kg, when the portion weight is set in the
 *                       banquet settings; otherwise the owner types it (`yield_missing`)
 *
 * preview() only reads (the form the owner confirms). import() finds or creates the raw ingredients by name
 * (case-insensitive; an archived one comes back; one without a base unit takes the calculator's) and saves the recipe
 * through Recipes::save with source osh_calculator.
 */
final class OshRecipeImport
{
    public function __construct(
        private readonly BanquetOpsSettings $settings,
        private readonly Recipes $recipes,
        private readonly IngredientService $ingredients,
        private readonly RecipeTargets $targets,
        private readonly CostingIngredients $costingIngredients,
    ) {}

    /**
     * The proposed recipe. Writes nothing.
     *
     * - `yield_quantity`: a decimal string, or null when it cannot be derived (`yield_missing` true): the owner types it.
     * - `lines[]`: {name, ingredient_id (null: will be created), exists, quantity, unit, base_unit, unit_conflict}.
     *   `unit_conflict`: the store already has this ingredient in a unit of another family (kg against l): the line
     *   cannot be imported until the owner renames one of them.
     * - `in_calculator`: the dish is one of the calculator's osh dishes (osh.product_ids).
     * - `current_version`: the version_no of the dish's recipe now (0: none), to send back as expected_version.
     *
     * @return array{product_id: int, product_name: string, in_calculator: bool, persons_per_kg: string, yield_quantity: string|null, yield_unit: string, yield_missing: bool, portion_grams: int|null, current_version: int, lines: list<array{name: string, ingredient_id: int|null, exists: bool, quantity: string, unit: string, base_unit: string, unit_conflict: bool}>}
     *
     * @throws PosActionException 404 `target_not_found`
     */
    public function preview(int $storeId, int $productId): array
    {
        $product = $this->product($storeId, $productId);
        $settings = $this->settings->of($storeId);
        $osh = $settings['osh'];
        $unit = $this->targets->yieldUnit($product);

        $grams = null;
        foreach ($settings['portion_weights'] as $weight) {
            if ((int) $weight['product_id'] === (int) $product->id && (int) $weight['grams'] > 0) {
                $grams = (int) $weight['grams'];
            }
        }
        $persons = BigDecimal::of($osh['persons_per_kg']);
        $yield = match (true) {
            $unit === MenuUnit::PIECE => $persons,
            $unit === MenuUnit::KG && $grams !== null => $persons->multipliedBy($grams)->dividedBy(1000, 3, RoundingMode::HalfUp),
            default => null,
        };

        $names = array_map(fn (array $ingredient) => mb_strtolower(trim($ingredient['name'])), $osh['ingredients']);
        $existing = $names === [] ? collect() : Ingredient::where('store_id', $storeId)
            ->whereIn(DB::raw('LOWER(name)'), $names)->get()->keyBy(fn (Ingredient $ingredient) => mb_strtolower($ingredient->name));

        $lines = [];
        foreach ($osh['ingredients'] as $ingredient) {
            $quantity = BigDecimal::of($ingredient['per_kg'])->toScale(3, RoundingMode::HalfUp);
            if (!$quantity->isPositive()) {
                continue;
            }
            $base = self::baseUnit($ingredient['unit']);
            $found = $existing->get(mb_strtolower(trim($ingredient['name'])));
            $lines[] = [
                'name' => trim($ingredient['name']),
                'ingredient_id' => $found === null ? null : (int) $found->id,
                'exists' => $found !== null,
                'quantity' => $quantity->__toString(),
                'unit' => self::lineUnit($base)->value,
                'base_unit' => $base->value,
                'unit_conflict' => $found !== null && $found->base_unit !== null && $found->base_unit !== $base,
            ];
        }

        return [
            'product_id' => (int) $product->id,
            'product_name' => (string) $product->name,
            'in_calculator' => in_array((int) $product->id, $osh['product_ids'], true),
            'persons_per_kg' => $osh['persons_per_kg'],
            'yield_quantity' => $yield?->toScale(3, RoundingMode::HalfUp)->__toString(),
            'yield_unit' => $unit->value,
            'yield_missing' => $yield === null,
            'portion_grams' => $grams,
            'current_version' => (int) ($this->recipes->current($storeId, RecipeTarget::PRODUCT, (int) $product->id)->version_no ?? 0),
            'lines' => $lines,
        ];
    }

    /**
     * Creates the missing ingredients and saves the dish's recipe from the calculator's norms, in one transaction.
     * `$yieldQuantity`: what the owner confirmed; null takes the derived yield (422 `yield_quantity` when there is
     * none). Returns the recipe in force (Recipes::save).
     *
     * @throws PosActionException 404 `target_not_found`, 409 `version_conflict`
     * @throws ValidationException 422 `yield_quantity`; `lines` (nothing to import, or a unit conflict)
     */
    public function import(int $storeId, int $productId, int|float|string|null $yieldQuantity, int $expectedVersion, ?User $actor = null): Recipe
    {
        $preview = $this->preview($storeId, $productId);
        $yield = $yieldQuantity ?? $preview['yield_quantity'];
        if ($yield === null) {
            throw ValidationException::withMessages(['yield_quantity' => "Bu retsept necha kg osh berishini kiriting (porsiya og'irligi banket sozlamalarida ko'rsatilmagan)."]);
        }
        if ($preview['lines'] === []) {
            throw ValidationException::withMessages(['lines' => "Osh kalkulyatorida masalliq yo'q."]);
        }
        $conflicts = array_column(array_filter($preview['lines'], fn (array $line) => $line['unit_conflict']), 'name');
        if ($conflicts !== []) {
            throw ValidationException::withMessages(['lines' => implode(', ', $conflicts) . ": restoranda bu masalliq boshqa o'lchov birligida. Avval nomini yoki birligini to'g'rilang."]);
        }

        return DB::transaction(function () use ($storeId, $productId, $preview, $yield, $expectedVersion, $actor) {
            $lines = [];
            foreach ($preview['lines'] as $line) {
                $base = MenuUnit::from($line['base_unit']);
                $ingredient = $line['ingredient_id'] === null
                    ? $this->ingredients->create($storeId, ['name' => $line['name'], 'unit' => $base->label()])
                    : Ingredient::where('store_id', $storeId)->findOrFail($line['ingredient_id']);
                if ($ingredient->isArchived()) {
                    $ingredient = $this->ingredients->restore($ingredient);
                }
                if ($ingredient->base_unit === null) {
                    // Through the costing service, as the costing screen sets it: the lock check (a unit that a
                    // price or a recipe already uses does not change) and the audit line ingredient.updated
                    $ingredient = $this->costingIngredients->update($ingredient, ['base_unit' => $base]);
                }
                $lines[] = ['ingredient_id' => (int) $ingredient->id, 'quantity' => $line['quantity'], 'unit' => $line['unit']];
            }

            return $this->recipes->save($storeId, RecipeTarget::PRODUCT, $productId, [
                'yield_quantity' => $yield,
                'lines' => $lines,
                'note' => 'Osh kalkulyatori me\'yorlaridan',
            ], $expectedVersion, $actor, RecipeSource::OSH_CALCULATOR);
        });
    }

    private function product(int $storeId, int $productId): Product
    {
        $product = Product::where('store_id', $storeId)->find($productId);
        if (!$product instanceof Product) {
            throw new PosActionException('target_not_found', 'Taom topilmadi.', 404);
        }

        return $product;
    }

    /** The calculator's units are kg, l and dona. */
    private static function baseUnit(string $unit): MenuUnit
    {
        return match ($unit) {
            'l' => MenuUnit::LITRE,
            'dona' => MenuUnit::PIECE,
            default => MenuUnit::KG,
        };
    }

    private static function lineUnit(MenuUnit $base): RecipeUnit
    {
        return match ($base) {
            MenuUnit::KG => RecipeUnit::KG,
            MenuUnit::LITRE => RecipeUnit::L,
            MenuUnit::PIECE => RecipeUnit::PIECE,
        };
    }
}
