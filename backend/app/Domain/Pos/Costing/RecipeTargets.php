<?php

namespace App\Domain\Pos\Costing;

use App\Enums\MenuUnit;
use App\Enums\RecipeTarget;
use App\Models\Ingredient;
use App\Models\Modifier;
use App\Models\Product;
use App\Models\ProductVariant;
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
