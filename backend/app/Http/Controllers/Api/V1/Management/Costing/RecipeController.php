<?php

namespace App\Http\Controllers\Api\V1\Management\Costing;

use App\Domain\Pos\Costing\Menu\RecipeTargetList;
use App\Domain\Pos\Costing\OshRecipeImport;
use App\Domain\Pos\Costing\Recipes;
use App\Domain\Pos\Costing\RecipeTargets;
use App\Domain\Pos\Costing\RecipeView;
use App\Enums\RecipeTarget;
use App\Enums\RecipeUnit;
use App\Http\Controllers\Api\V1\Management\ManagementController;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\PathParameter;
use Dedoc\Scramble\Attributes\QueryParameter;
use Dedoc\Scramble\Attributes\Response as ApiDocResponse;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * A1 (tannarx kartasi, docs/COSTING.md): recipes. A recipe is written for a dish (`product`: serves every variant
 * without a recipe of its own, x the variant's batch_consumption; also the qozon recipe), a `variant`, a `modifier`
 * (one take; the only one whose lines may be negative) or a prepared `ingredient` (raw ingredients only). Every save
 * is a new VERSION; what was sold keeps the cost of the version in force then. Optimistic: the caller sends the
 * `version_no` it edited as `expected_version` (0: no recipe), another value is a 409 `version_conflict`
 * (`data.version`: the current one). Reading: costs.view or costs.manage; writing: costs.manage, and store-wide only
 * (a recipe serves every branch: a manager bound to one branch reads, every write answers 403 `store_wide_only`). The web panel only.
 * Another store's dish or ingredient: 404 `target_not_found`. Every write is audited.
 */
#[Group('Owner: costing', "Tannarx kartasi: masalliqlar va narxlari, retseptlar, taomlar foydasi (A1).")]
class RecipeController extends ManagementController
{
    /**
     * What a recipe can be written for (the editor's picker)
     *
     * The store's dishes with their variants (`type` product), its variants (variant), modifiers (modifier) or
     * prepared ingredients (ingredient), by name, each with whether it has a recipe now. Only what the picker shows:
     * `target`, `id`, `name`, `category_id`, `category_name`, `group_name` (a modifier's group), `price` (a variant's
     * selling price, a modifier's price delta; null otherwise), `unit`, `is_active`, `has_recipe`, `variants[]` (of a
     * dish: `id`, `name`, `price`, `unit`, `is_active`, `has_recipe`). Deleted items are not listed. A caller with
     * costs.view alone reads it (no menu permission needed).
     */
    #[QueryParameter('type', description: 'product (default) | variant | modifier | ingredient (the prepared ones).', type: 'string', required: false)]
    #[QueryParameter('search', description: 'A part of the name (case-insensitive).', type: 'string', required: false)]
    #[QueryParameter('limit', description: 'How many rows (1..1000, default 500).', type: 'int', required: false)]
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . CostingShapes::TARGETS . '}')]
    public function targets(Request $request): JsonResponse
    {
        $data = $request->validate([
            'type' => ['nullable', 'string', Rule::enum(RecipeTarget::class)],
            'search' => 'nullable|string|max:120',
            'limit' => 'nullable|integer|min:1|max:1000',
        ]);

        return $this->success(['targets' => app(RecipeTargetList::class)->list(
            $this->storeId($request),
            RecipeTarget::tryFrom((string) ($data['type'] ?? '')) ?? RecipeTarget::PRODUCT,
            $data['search'] ?? null,
            (int) ($data['limit'] ?? 500),
        )]);
    }

    /**
     * A recipe
     *
     * - `target`, `target_id`, `name`, `yield_unit` (the unit the yield is counted in: set by the server).
     * - `recipe` (null: none now): `id`, `uuid`, `version_no`, `valid_from`, `valid_to`, `yield_quantity`,
     *   `yield_unit`, `source` (manual | copy | osh_calculator), `note`, `unit_cost` (one unit of the yield at today's
     *   prices, 4 decimals), `status` (ok | price_missing), `missing` (ingredient ids without a price), `lines[]`:
     *   `ingredient_id`, `name`, `base_unit`, `kind`, `archived`, `quantity`, `unit` (g | kg | ml | l | piece),
     *   `loss_percent`, `gross_quantity` (quantity / (1 - loss / 100)), `unit_price` (so'm per base unit), `cost`
     *   (2 decimals), `price_missing`.
     * - `inherited` (a variant without a recipe of its own whose dish has one, else null): `product_id`,
     *   `version_no`, `batch_consumption`, `unit_cost`, `status`, `missing`.
     * - `versions[]` (newest first): `version_no`, `valid_from`, `valid_to`, `source`, `note`, `author`,
     *   `unit_cost_then`, `status_then` (at the prices in force when the version started).
     */
    #[PathParameter('target', description: 'product | variant | modifier | ingredient.', type: 'string')]
    #[QueryParameter('versions', description: 'How many versions to list (1..100, default 20).', type: 'int', required: false)]
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . CostingShapes::RECIPE . '}')]
    public function show(Request $request, string $target, int $id): JsonResponse
    {
        $data = $request->validate(['versions' => 'nullable|integer|min:1|max:100']);

        return $this->success(app(RecipeView::class)->show($this->storeId($request), $this->target($target), $id, (int) ($data['versions'] ?? 20)));
    }

    /**
     * Save a recipe (a new version)
     *
     * A save identical to the version in force writes nothing (`saved` false). Answers as GET, plus `saved`.
     * 422: `lines.N.ingredient_id` (not the store's, twice, archived, no base unit, a prepared one inside a prepared
     * ingredient's recipe), `lines.N.unit` (not of the ingredient's family: g/kg for kg, ml/l for l, piece),
     * `lines.N.quantity` (0, more than 3 decimals, negative outside a modifier's recipe), `lines.N.loss_percent`
     * (0..95), `yield_quantity` (> 0), `target` (an ingredient that is not prepared). 409 `version_conflict`.
     */
    #[PathParameter('target', description: 'product | variant | modifier | ingredient.', type: 'string')]
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . CostingShapes::RECIPE_SAVED . '}')]
    public function save(Request $request, string $target, int $id): JsonResponse
    {
        $this->assertStoreWide($request, CostingShapes::STORE_WIDE);
        $target = $this->target($target);
        $data = $request->validate([
            // The version_no this form was loaded with; 0: the target had no recipe
            'expected_version' => 'required|integer|min:0',
            // What the lines make, in `yield_unit`: 1 portion, 1 kg, 50 portions of a qozon (default 1)
            'yield_quantity' => 'nullable|numeric',
            'note' => 'nullable|string|max:255',
            'lines' => 'required|array|min:1|max:100',
            'lines.*.ingredient_id' => 'required|integer|min:1',
            // As the cook says it: 150 (g); up to 3 decimals; negative only in a modifier's recipe
            'lines.*.quantity' => 'required|numeric',
            'lines.*.unit' => ['required', 'string', Rule::enum(RecipeUnit::class)],
            // Cleaning and cooking loss, 0..95 %
            'lines.*.loss_percent' => 'nullable|numeric|min:0|max:95',
        ]);

        $storeId = $this->storeId($request);
        $recipe = app(Recipes::class)->save($storeId, $target, $id, $data, (int) $data['expected_version'], $request->user());

        return $this->success(
            ['saved' => $recipe->wasRecentlyCreated] + app(RecipeView::class)->show($storeId, $target, $id),
            $recipe->wasRecentlyCreated ? 'Retsept saqlandi.' : "Retsept o'zgarmadi.",
        );
    }

    /**
     * Remove a recipe
     *
     * Closes the version in force without a successor: the target has no recipe from now on (its versions stay, and
     * what was sold keeps its cost). Answers as GET. 404 `recipe_not_found`, 409 `version_conflict`.
     */
    #[PathParameter('target', description: 'product | variant | modifier | ingredient.', type: 'string')]
    #[QueryParameter('expected_version', description: 'The version_no in force that the caller saw.', type: 'int', required: true)]
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . CostingShapes::RECIPE . '}')]
    public function destroy(Request $request, string $target, int $id): JsonResponse
    {
        $this->assertStoreWide($request, CostingShapes::STORE_WIDE);
        $target = $this->target($target);
        $data = $request->validate(['expected_version' => 'required|integer|min:1']);

        $storeId = $this->storeId($request);
        app(Recipes::class)->remove($storeId, $target, $id, (int) $data['expected_version'], $request->user());

        return $this->success(app(RecipeView::class)->show($storeId, $target, $id), "Retsept o'chirildi.");
    }

    /**
     * Copy a recipe to other dishes ("O'xshashidan nusxa")
     *
     * The recipe in force of `from` (lines and yield) becomes a new version on each of `to` (up to 50). A target that
     * already has a recipe is skipped unless `replace`. `copied[]`: {target, id, version_no}; `skipped[]`: {target,
     * id, reason (same | has_recipe | invalid), message}. An unknown or foreign `to` target: 422 `to.N.id`, nothing copied. 404 `target_not_found` / `recipe_not_found`
     * about `from`.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . CostingShapes::COPY . '}')]
    public function copy(Request $request): JsonResponse
    {
        $this->assertStoreWide($request, CostingShapes::STORE_WIDE);
        $data = $request->validate([
            'from' => 'required|array',
            'from.target' => ['required', 'string', Rule::enum(RecipeTarget::class)],
            'from.id' => 'required|integer|min:1',
            'to' => 'required|array|min:1|max:50',
            'to.*.target' => ['required', 'string', Rule::enum(RecipeTarget::class)],
            'to.*.id' => 'required|integer|min:1',
            'replace' => 'nullable|boolean',
        ]);

        // A target that is not this store's (or does not exist) refuses the whole request: nothing is copied
        $unknown = [];
        foreach ($data['to'] as $index => $to) {
            if (app(RecipeTargets::class)->find($this->storeId($request), RecipeTarget::from($to['target']), (int) $to['id']) === null) {
                $unknown["to.{$index}.id"] = ['Bunday taom, variant, modifikator yoki yarim tayyor mahsulot topilmadi.'];
            }
        }
        if ($unknown !== []) {
            throw ValidationException::withMessages($unknown);
        }

        $result = app(Recipes::class)->copy(
            $this->storeId($request),
            RecipeTarget::from($data['from']['target']),
            (int) $data['from']['id'],
            $data['to'],
            (bool) ($data['replace'] ?? false),
            $request->user(),
        );

        return $this->success($result, count($result['copied']) . ' ta retsept nusxalandi.');
    }

    /**
     * Osh norms as a recipe: the proposal ("Osh me'yorlaridan")
     *
     * Reads the banquet osh calculator's norms (per 1 kg of rice) and proposes a recipe of the dish; writes nothing.
     * `product_id`, `product_name`, `in_calculator`, `persons_per_kg`, `yield_quantity` (null with `yield_missing`
     * true: the owner types it), `yield_unit`, `portion_grams`, `current_version` (send it back as
     * `expected_version`), `lines[]`: `name`, `ingredient_id` (null: will be created), `exists`, `quantity`, `unit`,
     * `base_unit`, `unit_conflict` (the store has this ingredient in another unit family: fix it first).
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . CostingShapes::OSH_PREVIEW . '}')]
    public function oshPreview(Request $request): JsonResponse
    {
        $data = $request->validate(['product_id' => 'required|integer|min:1']);

        return $this->success(app(OshRecipeImport::class)->preview($this->storeId($request), (int) $data['product_id']));
    }

    /**
     * Osh norms as a recipe: save
     *
     * Creates the ingredients the store does not have yet and saves the dish's recipe from the calculator's norms
     * (source osh_calculator), in one transaction. The calculator itself is not changed. Answers as GET of the dish's
     * recipe, plus `saved`. 422 `yield_quantity` (none given and none derivable), `lines` (no norms, or a unit
     * conflict); 409 `version_conflict`.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . CostingShapes::RECIPE_SAVED . '}')]
    public function oshImport(Request $request): JsonResponse
    {
        $this->assertStoreWide($request, CostingShapes::STORE_WIDE);
        $data = $request->validate([
            'product_id' => 'required|integer|min:1',
            'expected_version' => 'required|integer|min:0',
            // What the norms of 1 kg of rice make, in the dish's sale unit; omitted: the proposal's yield
            'yield_quantity' => 'nullable|numeric',
        ]);

        $storeId = $this->storeId($request);
        $recipe = app(OshRecipeImport::class)->import($storeId, (int) $data['product_id'], $data['yield_quantity'] ?? null, (int) $data['expected_version'], $request->user());

        return $this->success(
            ['saved' => $recipe->wasRecentlyCreated] + app(RecipeView::class)->show($storeId, RecipeTarget::PRODUCT, (int) $data['product_id']),
            $recipe->wasRecentlyCreated ? 'Retsept saqlandi.' : "Retsept o'zgarmadi.",
        );
    }

    private function target(string $target): RecipeTarget
    {
        $found = RecipeTarget::tryFrom($target);
        if ($found === null) {
            throw new HttpResponseException($this->error('Topilmadi.', ['reason' => 'target_not_found'], 404));
        }

        return $found;
    }
}
