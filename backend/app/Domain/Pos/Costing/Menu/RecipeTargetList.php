<?php

namespace App\Domain\Pos\Costing\Menu;

use App\Enums\IngredientKind;
use App\Enums\RecipeTarget;
use Illuminate\Support\Facades\DB;

/**
 * A1: what a recipe can be written for, as the recipe editor's picker lists it ("O'xshashidan nusxa", "retsept
 * yozish"): the store's dishes with their variants, its modifiers and its prepared ingredients, each with whether it
 * has a recipe now. Reads only, and only what the picker shows: a caller with costs.view alone (no menu permission)
 * gets names and selling prices here, nothing else of the menu. Deleted items are not listed; inactive ones are
 * (`is_active` false): a dish may get its recipe before it goes on sale.
 */
final class RecipeTargetList
{
    public const MAX = 1000;

    /**
     * Each row: {target, id, name, category_id, category_name, group_name, price, unit, is_active, has_recipe,
     * variants[]}.
     * - product: `price` null, `variants`: [{id, name, price, unit, is_active, has_recipe}] (has_recipe: its own);
     * - variant: `name` "Dish (Variant)", `price`, `unit`; `has_recipe`: its own recipe (not the dish's);
     * - modifier: `group_name`, `price` = its price delta, unit piece;
     * - ingredient: the prepared ingredients (not archived), `unit` = base unit, `price` null.
     *
     * @return list<array<string, mixed>>
     */
    public function list(int $storeId, RecipeTarget $target, ?string $search = null, int $limit = 500): array
    {
        $limit = max(1, min(self::MAX, $limit));
        $like = $search === null || trim($search) === '' ? null : '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], mb_strtolower(trim($search))) . '%';
        $has = DB::table('recipes')->where('store_id', $storeId)->whereNull('valid_to')->whereNotNull($target->column())->pluck($target->column())
            ->mapWithKeys(fn ($id) => [(int) $id => true])->all();

        return match ($target) {
            RecipeTarget::PRODUCT => $this->products($storeId, $like, $limit, $has),
            RecipeTarget::VARIANT => $this->variants($storeId, $like, $limit, $has),
            RecipeTarget::MODIFIER => $this->modifiers($storeId, $like, $limit, $has),
            RecipeTarget::INGREDIENT => $this->prepared($storeId, $like, $limit, $has),
        };
    }

    /**
     * @param  array<int, bool>  $has
     * @return list<array<string, mixed>>
     */
    private function products(int $storeId, ?string $like, int $limit, array $has): array
    {
        $products = DB::table('products')->leftJoin('categories', 'categories.id', '=', 'products.category_id')
            ->where('products.store_id', $storeId)->whereNull('products.deleted_at')
            ->when($like !== null, fn ($query) => $query->whereRaw('LOWER(products.name) LIKE ?', [$like]))
            ->orderBy('products.name')->orderBy('products.id')->limit($limit)
            ->get(['products.id', 'products.name', 'products.status', 'products.category_id', 'categories.name as category_name']);
        if ($products->isEmpty()) {
            return [];
        }
        $own = DB::table('recipes')->where('store_id', $storeId)->whereNull('valid_to')->whereNotNull('product_variant_id')->pluck('product_variant_id')
            ->mapWithKeys(fn ($id) => [(int) $id => true])->all();
        /** @var array<int, list<array{id: int, name: string|null, price: string, unit: string, is_active: bool, has_recipe: bool}>> $variants */
        $variants = [];
        foreach (DB::table('product_variants')->whereIn('product_id', $products->pluck('id')->all())->whereNull('deleted_at')
            ->orderBy('price')->orderBy('id')->get(['id', 'product_id', 'name', 'price', 'unit', 'is_active']) as $variant) {
            $variants[(int) $variant->product_id][] = [
                'id' => (int) $variant->id,
                'name' => $variant->name === null ? null : (string) $variant->name,
                'price' => (string) $variant->price,
                'unit' => (string) $variant->unit,
                'is_active' => (bool) $variant->is_active,
                'has_recipe' => isset($own[(int) $variant->id]),
            ];
        }

        $rows = [];
        foreach ($products as $product) {
            $of = $variants[(int) $product->id] ?? [];
            $rows[] = self::row(RecipeTarget::PRODUCT, (int) $product->id, (string) $product->name, [
                'category_id' => $product->category_id === null ? null : (int) $product->category_id,
                'category_name' => $product->category_name,
                'unit' => $of[0]['unit'] ?? 'piece',
                'is_active' => $product->status === 'active',
                'has_recipe' => isset($has[(int) $product->id]),
                'variants' => $of,
            ]);
        }

        return $rows;
    }

    /**
     * @param  array<int, bool>  $has
     * @return list<array<string, mixed>>
     */
    private function variants(int $storeId, ?string $like, int $limit, array $has): array
    {
        return DB::table('product_variants')->join('products', 'products.id', '=', 'product_variants.product_id')
            ->leftJoin('categories', 'categories.id', '=', 'products.category_id')
            ->where('products.store_id', $storeId)->whereNull('products.deleted_at')->whereNull('product_variants.deleted_at')
            ->when($like !== null, fn ($query) => $query->where(fn ($name) => $name
                ->whereRaw('LOWER(products.name) LIKE ?', [$like])->orWhereRaw("LOWER(COALESCE(product_variants.name, '')) LIKE ?", [$like])))
            ->orderBy('products.name')->orderBy('product_variants.price')->orderBy('product_variants.id')->limit($limit)
            ->get(['product_variants.id', 'product_variants.name', 'product_variants.price', 'product_variants.unit', 'product_variants.is_active',
                'products.name as product_name', 'products.status', 'products.category_id', 'categories.name as category_name'])
            ->map(fn (object $variant) => self::row(RecipeTarget::VARIANT, (int) $variant->id, trim($variant->product_name . (trim((string) $variant->name) !== '' ? " ({$variant->name})" : '')), [
                'category_id' => $variant->category_id === null ? null : (int) $variant->category_id,
                'category_name' => $variant->category_name,
                'price' => (string) $variant->price,
                'unit' => (string) $variant->unit,
                'is_active' => $variant->status === 'active' && (bool) $variant->is_active,
                'has_recipe' => isset($has[(int) $variant->id]),
            ]))->all();
    }

    /**
     * @param  array<int, bool>  $has
     * @return list<array<string, mixed>>
     */
    private function modifiers(int $storeId, ?string $like, int $limit, array $has): array
    {
        return DB::table('modifiers')->join('modifier_groups', 'modifier_groups.id', '=', 'modifiers.modifier_group_id')
            ->where('modifier_groups.store_id', $storeId)->whereNull('modifiers.deleted_at')->whereNull('modifier_groups.deleted_at')
            ->when($like !== null, fn ($query) => $query->where(fn ($name) => $name
                ->whereRaw('LOWER(modifiers.name) LIKE ?', [$like])->orWhereRaw('LOWER(modifier_groups.name) LIKE ?', [$like])))
            ->orderBy('modifier_groups.name')->orderBy('modifiers.sort_order')->orderBy('modifiers.id')->limit($limit)
            ->get(['modifiers.id', 'modifiers.name', 'modifiers.price_delta', 'modifiers.is_active', 'modifier_groups.name as group_name', 'modifier_groups.is_active as group_active'])
            ->map(fn (object $modifier) => self::row(RecipeTarget::MODIFIER, (int) $modifier->id, (string) $modifier->name, [
                'group_name' => (string) $modifier->group_name,
                'price' => (string) $modifier->price_delta,
                'is_active' => (bool) $modifier->is_active && (bool) $modifier->group_active,
                'has_recipe' => isset($has[(int) $modifier->id]),
            ]))->all();
    }

    /**
     * @param  array<int, bool>  $has
     * @return list<array<string, mixed>>
     */
    private function prepared(int $storeId, ?string $like, int $limit, array $has): array
    {
        return DB::table('ingredients')->where('store_id', $storeId)->where('kind', IngredientKind::PREPARED->value)->whereNull('archived_at')
            ->when($like !== null, fn ($query) => $query->whereRaw('LOWER(name) LIKE ?', [$like]))
            ->orderBy('name')->orderBy('id')->limit($limit)->get(['id', 'name', 'base_unit'])
            ->map(fn (object $ingredient) => self::row(RecipeTarget::INGREDIENT, (int) $ingredient->id, (string) $ingredient->name, [
                'unit' => (string) ($ingredient->base_unit ?? 'piece'),
                'has_recipe' => isset($has[(int) $ingredient->id]),
            ]))->all();
    }

    /**
     * @param  array<string, mixed>  $fields
     * @return array<string, mixed>
     */
    private static function row(RecipeTarget $target, int $id, string $name, array $fields): array
    {
        return array_merge([
            'target' => $target->value, 'id' => $id, 'name' => $name, 'category_id' => null, 'category_name' => null, 'group_name' => null,
            'price' => null, 'unit' => 'piece', 'is_active' => true, 'has_recipe' => false, 'variants' => [],
        ], $fields);
    }
}
