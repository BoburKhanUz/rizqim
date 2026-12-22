<?php

namespace App\Domain\Pos\Costing;

use App\Enums\MenuUnit;
use App\Enums\RecipeTarget;
use App\Models\Ingredient;
use App\Models\Modifier;
use App\Models\Product;
use App\Models\ProductVariant;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Model;

/**
 * A1: what a recipe can be written for, looked up inside ONE store: a dish, a variant (through its dish), a modifier
 * (through its group) or an ingredient. Deleted menu items are not found: nobody writes a recipe for them (their old
 * versions stay).
 */
final class RecipeTargets
{
    public function find(int $storeId, RecipeTarget $target, int $id): Product|ProductVariant|Modifier|Ingredient|null
    {
        return match ($target) {
            RecipeTarget::PRODUCT => Product::where('store_id', $storeId)->find($id),
            RecipeTarget::VARIANT => ProductVariant::whereHas('product', fn ($product) => $product->where('store_id', $storeId))->find($id),
            RecipeTarget::MODIFIER => Modifier::whereHas('group', fn ($group) => $group->where('store_id', $storeId))->find($id),
            RecipeTarget::INGREDIENT => Ingredient::where('store_id', $storeId)->find($id),
        };
    }

    /**
     * The unit a recipe's yield is counted in: the sale unit of a dish (its first variant's) or a variant, one take
     * of a modifier, the base unit of a prepared ingredient.
     *
     * For a dish that is sold by the batch this unit is only a NAME: see yieldInBatchUnits().
     */
    public function yieldUnit(Model $target): MenuUnit
    {
        return match (true) {
            $target instanceof Product => $target->variants()->first()->unit ?? MenuUnit::PIECE,
            $target instanceof ProductVariant => $target->unit ?? MenuUnit::PIECE,
            $target instanceof Ingredient => $target->base_unit ?? MenuUnit::PIECE,
            default => MenuUnit::PIECE,
        };
    }

    /**
     * Whether a recipe written for $target counts its yield in BATCH units, not in what the till sells (money review
     * S6). A dish-level recipe is divided by its yield and then multiplied by each variant's batch_consumption
     * (CostCalculator::variant): for a dish tracked by batches (a qozon) or with a variant that takes a part of a
     * batch unit ("0.7 porsiya"), the yield is how many batch units the recipe gives, whatever the variants' sale unit
     * says. An editor that labels it with the sale unit ("dona") invites a yield typed in sold pieces and a cost that
     * is too low, so the editor is told. A variant's own recipe is always per unit sold.
     */
    public function yieldInBatchUnits(Model $target): bool
    {
        if (!$target instanceof Product) {
            return false;
        }

        return (bool) $target->batch_tracked
            || $target->variants()->get(['batch_consumption'])->contains(fn (ProductVariant $variant) => !BigDecimal::of((string) ($variant->batch_consumption ?? '1'))->isEqualTo(1));
    }

    public function name(Model $target): string
    {
        if ($target instanceof ProductVariant) {
            $dish = (string) ($target->product()->withTrashed()->value('name') ?? '');
            $own = trim((string) $target->getAttribute('name'));

            return trim($dish . ($own !== '' ? " ({$own})" : ''));
        }

        return (string) $target->getAttribute('name');
    }
}
