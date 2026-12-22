<?php

namespace App\Http\Controllers\Api\V1\Management\Costing;

use App\Domain\Pos\Costing\CostingIngredients;
use App\Domain\Pos\Costing\IngredientPrices;
use App\Enums\IngredientKind;
use App\Enums\MenuUnit;
use App\Http\Controllers\Api\V1\Management\ManagementController;
use App\Models\Ingredient;
use App\Models\IngredientPrice;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\QueryParameter;
use Dedoc\Scramble\Attributes\Response as ApiDocResponse;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * A1 (tannarx kartasi, docs/COSTING.md): masalliqlar, the store's ingredients as the costing screens see them (base
 * unit, raw or prepared, the price now and its journal). The same dictionary as the stop-list's /owner/ingredients,
 * which never shows a price. On every plan and in every format (no module). Reading: costs.view or costs.manage;
 * writing: costs.manage (the owner; a manager only when the owner granted it), and store-wide only: a manager bound
 * to one branch reads but every write answers 403 `store_wide_only`. The web panel only (no PIN session of a
 * till). Prices are decimal STRINGS, so'm per base unit, up to 4 decimals. Another store's ingredient: 404. Every
 * write is audited.
 */
#[Group('Owner: costing', "Tannarx kartasi: masalliqlar va narxlari, retseptlar, taomlar foydasi (A1).")]
class CostingIngredientController extends ManagementController
{
    /**
     * Masalliqlar
     *
     * `ingredients[]`: `id`, `uuid`, `name`, `base_unit` (kg | l | piece; null: an old stop-list ingredient whose unit
     * is not chosen yet), `kind` (raw | prepared), `supplier_note`, `archived`, `price` (so'm per base unit, 4
     * decimals: a raw ingredient's journal price, a prepared one's recipe cost; null: none), `price_since`,
     * `price_missing`, `has_recipe` (a prepared ingredient with a recipe), `used_in` (recipes in force that name it),
     * `locked` (its base unit and kind cannot change any more).
     */
    #[QueryParameter('archived', description: '1: the archived ingredients instead of the active ones.', type: 'bool', required: false)]
    #[QueryParameter('kind', description: 'raw | prepared.', type: 'string', required: false)]
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . 'array{ingredients: list<' . CostingShapes::INGREDIENT . '>}' . '}')]
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'archived' => 'nullable|boolean',
            'kind' => ['nullable', 'string', Rule::enum(IngredientKind::class)],
        ]);

        return $this->success([
            'ingredients' => app(CostingIngredients::class)->list(
                $this->storeId($request),
                (bool) ($data['archived'] ?? false),
                isset($data['kind']) ? IngredientKind::from($data['kind']) : null,
            ),
        ]);
    }

    /**
     * Add an ingredient
     *
     * `name` is unique in the store (case-insensitive); an archived ingredient of that name comes back instead.
     * `kind` prepared: a semi-finished product whose price is its own recipe's cost
     * (PUT /owner/costing/recipes/ingredient/{id}).
     */
    #[ApiDocResponse(201, type: 'array{success: true, message: string, data: ' . CostingShapes::INGREDIENT . '}')]
    public function store(Request $request): JsonResponse
    {
        $this->assertStoreWide($request, CostingShapes::STORE_WIDE);
        $data = $request->validate([
            'name' => 'required|string|max:120',
            'base_unit' => ['required', 'string', Rule::enum(MenuUnit::class)],
            'kind' => ['nullable', 'string', Rule::enum(IngredientKind::class)],
            'supplier_note' => 'nullable|string|max:255',
        ]);

        $service = app(CostingIngredients::class);

        return $this->success($service->present($service->create($this->storeId($request), $data)), "Masalliq qo'shildi.", 201);
    }

    /**
     * Edit an ingredient
     *
     * `base_unit` and `kind` cannot change once a price, a recipe line or a recipe of its own names the ingredient
     * (`locked`): 422 on that field.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . CostingShapes::INGREDIENT . '}')]
    public function update(Request $request, int $id): JsonResponse
    {
        $this->assertStoreWide($request, CostingShapes::STORE_WIDE);
        $ingredient = $this->ingredient($request, $id);
        $data = $request->validate([
            'name' => 'sometimes|required|string|max:120',
            'base_unit' => ['sometimes', 'required', 'string', Rule::enum(MenuUnit::class)],
            'kind' => ['sometimes', 'required', 'string', Rule::enum(IngredientKind::class)],
            'supplier_note' => 'sometimes|nullable|string|max:255',
        ]);

        $service = app(CostingIngredients::class);

        return $this->success($service->present($service->update($ingredient, $data)), 'Masalliq saqlandi.');
    }

    /**
     * Delete or archive an ingredient
     *
     * An ingredient that a price or a recipe names is archived (`archived` true: kept for the history, gone from the
     * lists and from the stop-list); an unused one is deleted (`deleted` true).
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . 'array{deleted: bool, archived: bool}' . '}')]
    public function destroy(Request $request, int $id): JsonResponse
    {
        $this->assertStoreWide($request, CostingShapes::STORE_WIDE);
        $deleted = app(CostingIngredients::class)->remove($this->ingredient($request, $id), $request->user());

        return $this->success(['deleted' => $deleted, 'archived' => !$deleted], $deleted ? "Masalliq o'chirildi." : 'Masalliq arxivga olindi.');
    }

    /**
     * Bring an archived ingredient back
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . CostingShapes::INGREDIENT . '}')]
    public function restore(Request $request, int $id): JsonResponse
    {
        $this->assertStoreWide($request, CostingShapes::STORE_WIDE);
        $service = app(CostingIngredients::class);

        return $this->success($service->present($service->restore($this->ingredient($request, $id))), 'Masalliq qaytarildi.');
    }

    /**
     * Set an ingredient's price
     *
     * In force from now (no backdating); the old prices stay in the journal and what was sold keeps its cost. The
     * same price as now writes nothing (`changed` false). 422 `price`: not a decimal >= 0 with up to 4 decimals, a
     * prepared or archived ingredient, or one whose base unit is not chosen.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . 'array{changed: bool, ingredient: ' . CostingShapes::INGREDIENT . '}' . '}')]
    public function setPrice(Request $request, int $id): JsonResponse
    {
        $this->assertStoreWide($request, CostingShapes::STORE_WIDE);
        $ingredient = $this->ingredient($request, $id);
        $data = $request->validate([
            // So'm per base unit, a decimal string: "95000" or "14000.5"
            'price' => ['required', 'regex:/^\d{1,10}(\.\d{1,4})?\z/'],
            'note' => 'nullable|string|max:255',
        ], ['price.regex' => "Narx 0 yoki undan katta son bo'lsin (ko'pi bilan 4 xona kasr)."]);

        $row = app(IngredientPrices::class)->set($ingredient, (string) $data['price'], $data['note'] ?? null, $request->user());

        return $this->success([
            'changed' => $row !== null,
            'ingredient' => app(CostingIngredients::class)->present($ingredient->refresh()),
        ], $row === null ? "Narx o'zgarmadi." : 'Narx saqlandi.');
    }

    /**
     * Today's market prices ("Bugungi bozor narxlari")
     *
     * Up to 200 prices in one save, all or nothing; unchanged prices are skipped. `changed` and `unchanged`:
     * ingredient ids. 422 `prices.N.ingredient_id` (not the store's, or twice) / `prices.N.price`.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . 'array{changed: list<int>, unchanged: list<int>}' . '}')]
    public function setPrices(Request $request): JsonResponse
    {
        $this->assertStoreWide($request, CostingShapes::STORE_WIDE);
        $data = $request->validate([
            'prices' => 'required|array|min:1|max:200',
            'prices.*.ingredient_id' => 'required|integer|min:1|distinct',
            // So'm per base unit, a decimal string
            'prices.*.price' => ['required', 'regex:/^\d{1,10}(\.\d{1,4})?\z/'],
            'prices.*.note' => 'nullable|string|max:255',
        ], ['prices.*.price.regex' => "Narx 0 yoki undan katta son bo'lsin (ko'pi bilan 4 xona kasr)."]);

        $prices = array_map(fn (array $row) => ['ingredient_id' => (int) $row['ingredient_id'], 'price' => (string) $row['price'], 'note' => $row['note'] ?? null], $data['prices']);
        $result = app(IngredientPrices::class)->setMany($this->storeId($request), $prices, $request->user());

        return $this->success($result, count($result['changed']) . ' ta narx saqlandi.');
    }

    /**
     * An ingredient's price journal
     *
     * Newest first. `prices[]`: `id`, `price` (4 decimals), `effective_from`, `source` (manual), `note`, `author`
     * (who set it). A prepared ingredient has none (its recipe prices it).
     */
    #[QueryParameter('limit', description: 'How many rows (1..500, default 50).', type: 'int', required: false)]
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . 'array{ingredient: array{id: int, name: string, base_unit: string|null, kind: string}, prices: list<' . CostingShapes::PRICE . '>}' . '}')]
    public function prices(Request $request, int $id): JsonResponse
    {
        $ingredient = $this->ingredient($request, $id);
        $data = $request->validate(['limit' => 'nullable|integer|min:1|max:500']);

        return $this->success([
            'ingredient' => ['id' => (int) $ingredient->id, 'name' => (string) $ingredient->name, 'base_unit' => $ingredient->base_unit?->value, 'kind' => $ingredient->kind->value],
            'prices' => app(IngredientPrices::class)->history($ingredient, (int) ($data['limit'] ?? 50))->map(fn (IngredientPrice $price) => [
                'id' => (int) $price->id,
                'price' => (string) $price->price,
                'effective_from' => $price->effective_from->toJSON(),
                'source' => (string) $price->source,
                'note' => $price->note,
                'author' => $price->author?->name,
            ])->values()->all(),
        ]);
    }

    private function ingredient(Request $request, int $id): Ingredient
    {
        $ingredient = app(CostingIngredients::class)->find($this->storeId($request), $id);
        if (!$ingredient instanceof Ingredient) {
            throw new HttpResponseException($this->error('Masalliq topilmadi.', [], 404));
        }

        return $ingredient;
    }
}
