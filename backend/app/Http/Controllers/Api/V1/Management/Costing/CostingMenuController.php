<?php

namespace App\Http\Controllers\Api\V1\Management\Costing;

use App\Domain\Pos\Costing\Menu\MenuCostTable;
use App\Enums\CostStatus;
use App\Http\Controllers\Api\V1\Management\ManagementController;
use Brick\Math\BigDecimal;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\QueryParameter;
use Dedoc\Scramble\Attributes\Response as ApiDocResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * A1 (tannarx kartasi, docs/COSTING.md): "Taomlar foydasi", the menu as a margin table at today's recipes and prices,
 * and "Nima bo'lsa" (the same table with other ingredient prices; nothing stored, nothing audited). costs.view or
 * costs.manage; the web panel only. Money is decimal strings (2 decimals), percents 1 decimal, computed by the server.
 */
#[Group('Owner: costing', "Tannarx kartasi: masalliqlar va narxlari, retseptlar, taomlar foydasi (A1).")]
class CostingMenuController extends ManagementController
{
    /**
     * The menu's margin table ("Taomlar foydasi")
     *
     * - `rows[]`, one per variant on sale: `product_id`, `product_name`, `category_id`, `category_name`,
     *   `variant_id`, `variant_name`, `unit`, `price`, `status` (ok | no_recipe | price_missing), `unit_cost`,
     *   `food_cost_percent` (cost / price x 100), `margin` (price - cost), `margin_percent`, `loss_making`
     *   (margin < 0), `missing` (ingredient ids without a price), `inherited` (costed by the dish's recipe x
     *   batch_consumption), `recipe_target` (variant | product | null) with `recipe_target_id` (where the recipe is
     *   written), `version_no`, `shared_recipe_warning`. The figures are null unless `status` is ok.
     * - `modifiers[]` (those with a recipe): `modifier_id`, `name`, `group_id`, `group_name`, `price_delta`, `status`,
     *   `unit_cost` (may be negative), `margin`, `missing`, `version_no`.
     * - `summary` (the whole store, whatever the filters): `dishes`, `with_recipe`, `no_recipe`, `price_missing`,
     *   `loss_making`, `avg_food_cost_percent`.
     * - `missing_ingredients[]`: {id, name}.
     *
     * Combos and daily sets are not listed (they cost what their parts cost). Remembered for a minute; a price or a
     * recipe write shows at once.
     */
    #[QueryParameter('category_id', description: 'Only the dishes of this category.', type: 'int', required: false)]
    #[QueryParameter('status', description: 'ok | no_recipe | price_missing | loss (margin below 0).', type: 'string', required: false)]
    #[QueryParameter('sort', description: 'name (default: the menu order) | price | unit_cost | food_cost_percent | margin | margin_percent.', type: 'string', required: false)]
    #[QueryParameter('direction', description: 'asc | desc (default: desc for a figure). Rows without the figure come last.', type: 'string', required: false)]
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . CostingShapes::MENU . '}')]
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'category_id' => 'nullable|integer|min:1',
            'status' => ['nullable', 'string', Rule::in(['ok', 'no_recipe', 'price_missing', 'loss'])],
            'sort' => ['nullable', 'string', Rule::in(['name', 'price', 'unit_cost', 'food_cost_percent', 'margin', 'margin_percent'])],
            'direction' => ['nullable', 'string', Rule::in(['asc', 'desc'])],
        ]);

        $table = app(MenuCostTable::class)->table($this->storeId($request));
        $rows = $table['rows'];

        if (isset($data['category_id'])) {
            $rows = array_filter($rows, fn (array $row) => $row['category_id'] === (int) $data['category_id']);
        }
        if (isset($data['status'])) {
            $rows = array_filter($rows, fn (array $row) => $data['status'] === 'loss'
                ? $row['loss_making']
                : $row['status'] === CostStatus::from($data['status'])->value);
        }
        $rows = array_values($rows);

        $sort = $data['sort'] ?? 'name';
        if ($sort !== 'name') {
            $descending = ($data['direction'] ?? 'desc') === 'desc';
            usort($rows, function (array $a, array $b) use ($sort, $descending): int {
                if ($a[$sort] === null || $b[$sort] === null) {
                    return ($a[$sort] === null ? 1 : 0) <=> ($b[$sort] === null ? 1 : 0);
                }
                $order = BigDecimal::of($a[$sort])->compareTo($b[$sort]);

                return $descending ? -$order : $order;
            });
        } elseif (($data['direction'] ?? 'asc') === 'desc') {
            $rows = array_reverse($rows);
        }

        return $this->success(['rows' => $rows] + $table);
    }

    /**
     * What if an ingredient's price changes ("Nima bo'lsa")
     *
     * "Go'sht 95 000 emas, 110 000 bo'lsa": up to 20 raw ingredients with another price. Nothing is stored.
     * - `prices[]`: `ingredient_id`, `name`, `base_unit`, `price_now`, `price_if`.
     * - `rows[]`: as the margin table's, with `status_now` / `status_if`, `unit_cost_now` / `unit_cost_if`,
     *   `food_cost_percent_now` / `_if`, `margin_now` / `margin_if`, `margin_percent_now` / `_if`, `delta`
     *   (unit_cost_if - unit_cost_now; null unless both are known) and `affected`.
     * - `modifiers[]`: with `status_now` / `status_if`, `unit_cost_now` / `unit_cost_if`, `delta`, `affected`.
     * - `summary`: `now` and `if` (each as the margin table's summary), `affected` (rows that change).
     *
     * 422 `prices.N.ingredient_id` (not the store's, twice, prepared, without a base unit), `prices.N.price`.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . CostingShapes::WHAT_IF . '}')]
    public function whatIf(Request $request): JsonResponse
    {
        $data = $request->validate([
            'prices' => 'required|array|min:1|max:20',
            'prices.*.ingredient_id' => 'required|integer|min:1',
            // So'm per base unit, a decimal string
            'prices.*.price' => ['required', 'regex:/^\d{1,10}(\.\d{1,4})?\z/'],
        ], ['prices.*.price.regex' => "Narx 0 yoki undan katta son bo'lsin (ko'pi bilan 4 xona kasr)."]);

        $prices = array_map(fn (array $row) => ['ingredient_id' => (int) $row['ingredient_id'], 'price' => (string) $row['price']], $data['prices']);

        return $this->success(app(MenuCostTable::class)->whatIf($this->storeId($request), $prices));
    }
}
