<?php

namespace App\Http\Controllers\Api\V1\Management\Stock;

use App\Domain\Pos\Stock\Control\NoRecipeDishes;
use App\Domain\Pos\Stock\Control\StockThresholds;
use App\Domain\Pos\Stock\Control\WasteReport;
use App\Domain\Pos\Stock\StockView;
use App\Enums\Permission;
use App\Enums\RecipeUnit;
use App\Models\Branch;
use App\Support\StoreTimezone;
use Carbon\CarbonImmutable;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\QueryParameter;
use Dedoc\Scramble\Attributes\Response as ApiDocResponse;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * A3 (nazorat, docs/STOCK.md): the "kam qoldi" thresholds of a branch, the waste report and the list of dishes sold
 * without a recipe. On every plan and in every format; the web panel and the Mini App login only. Always one branch
 * (`branch_id`; a branch-bound caller: their own).
 *
 * So'm figures (the waste report's amounts, the no-recipe list's `revenue`) are present only for the owner or a
 * manager who holds costs.view or costs.manage: for anybody else those keys are absent.
 */
#[Group('Owner: stock', "Ombor daftari: qoldiq, harakatlar, kirim (A2).")]
class StockControlController extends StockController
{
    /**
     * Chegaralar: set the "kam qoldi" thresholds of a branch
     *
     * `items[]` (1–200): `ingredient_id`, `min_quantity` (a decimal string above zero; null: clear the threshold) and
     * `unit` (g | kg | ml | l | piece, of the ingredient's family; converted to the base unit; not needed to clear).
     * Only an active raw ingredient with a base unit takes a threshold. Ingredients not named are left as they are.
     * An ingredient is low when the branch holds its threshold or less (GET /owner/stock/balances: `low`); the
     * nightly Telegram report lists them. stock.manage. Audited (`stock.threshold_changed`, old → new).
     *
     * Answers `changed[]`: only what changed, in the order sent (`ingredient_id`, `min_quantity` and `previous` in
     * the base unit, null: none). 422: `items`, `items.N.ingredient_id`, `items.N.min_quantity`, `items.N.unit`.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: array{branch_id: int, changed: list<' . StockShapes::THRESHOLD_CHANGE . '>}}')]
    public function thresholds(Request $request): JsonResponse
    {
        $data = $request->validate([
            'branch_id' => 'nullable|integer|min:1',
            'items' => 'required|array|min:1|max:' . StockThresholds::MAX_ITEMS,
            'items.*.ingredient_id' => 'required|integer|min:1',
            'items.*.min_quantity' => ['nullable', 'regex:/^\d{1,9}(\.\d{1,6})?$/'],
            'items.*.unit' => ['nullable', 'string', Rule::enum(RecipeUnit::class)],
        ], [
            'items.required' => 'Kamida bitta masalliq kiriting.',
            'items.max' => "Bir martada ko'pi bilan " . StockThresholds::MAX_ITEMS . " ta masalliq chegarasi o'zgartiriladi.",
            'items.*.min_quantity.regex' => "Chegara 0 dan katta son bo'lsin (ko'pi bilan 6 xona kasr).",
        ]);
        $branch = $this->branch($request, Permission::STOCK_MANAGE);

        $items = [];
        foreach ($data['items'] as $item) {
            $items[] = [
                'ingredient_id' => (int) $item['ingredient_id'],
                'min_quantity' => isset($item['min_quantity']) && $item['min_quantity'] !== '' ? (string) $item['min_quantity'] : null,
                'unit' => isset($item['unit']) ? (string) $item['unit'] : null,
            ];
        }
        $changed = app(StockThresholds::class)->set($branch, $items, $this->actor($request));

        return $this->success(
            ['branch_id' => (int) $branch->id, 'changed' => array_map(fn (array $change) => [
                'ingredient_id' => $change['ingredient_id'],
                'min_quantity' => $change['min_quantity'] === null ? null : StockView::quantity($change['min_quantity']),
                'previous' => $change['previous'] === null ? null : StockView::quantity($change['previous']),
            ], $changed)],
            $changed === [] ? "O'zgarish yo'q." : 'Chegaralar saqlandi.',
        );
    }

    /**
     * Chiqit hisoboti: the waste of a branch in a period
     *
     * `from` / `to`: days of the store's time zone, at most 93 apart (default: the last 30 days). Two sections that
     * are NEVER added together:
     *
     * `ingredients[]` (what left the store room): by reason and ingredient: `reason` (spoiled | expired | dropped |
     * staff_meal | other: the manual write-offs that are not voided; voided_cooked: lines that reached the kitchen
     * and were voided before payment), `reason_label`, `ingredient_id`, `name`, `base_unit`, `quantity` (base unit,
     * above zero).
     *
     * `dishes[]` (ready food taken off a qozon; its ingredients left the store room when the qozon was started, so
     * nothing is deducted again): by dish and reason: `product_id`, `product_variant_id`, `product_name`,
     * `variant_name`, `reason` (unsold | spoiled | staff_meal | dropped | expired | other), `reason_label`,
     * `quantity` (3 decimals) and `unit` (portion | kg | l).
     *
     * With a cost permission (`sees_money`) also `amount` per row (ingredients: quantity × what a unit was worth
     * when written off; dishes: portions × the dish's cost by the recipe and prices in force when the qozon was
     * started; null where unknown), `ingredients_amount`, `dishes_amount` (the losses, without `unsold`) and
     * `unsold_amount` (the leftovers, on their own). An ingredient row also has `amount_partial`: true when some of
     * what the row adds up was written off while the ingredient had no price, so `amount` is the priced part only;
     * `ingredients_amount_partial` is true when `ingredients_amount` lacks any such quantity (show the figure as
     * approximate: "≈ qisman"). The same for the qozon section: a dish row's `amount_partial` is true when some of
     * the write-offs it adds up could not be costed (no recipe, or an ingredient without a price), and
     * `dishes_amount_partial` / `unsold_amount_partial` are true when that total lacks any write-off.
     */
    #[QueryParameter('branch_id', description: 'The branch (a branch-bound caller: their own).', type: 'int', required: false)]
    #[QueryParameter('from', description: 'First day (YYYY-MM-DD).', type: 'string', required: false)]
    #[QueryParameter('to', description: 'Last day (YYYY-MM-DD), included.', type: 'string', required: false)]
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: array{branch_id: int, sees_money: bool, from: string, to: string, ingredients: list<' . StockShapes::WASTE_INGREDIENT . '>, dishes: list<' . StockShapes::WASTE_DISH . '>, ingredients_amount?: string, ingredients_amount_partial?: bool, dishes_amount?: string, dishes_amount_partial?: bool, unsold_amount?: string, unsold_amount_partial?: bool}}')]
    public function waste(Request $request): JsonResponse
    {
        $branch = $this->stockBranch($request);
        [$from, $to, $timezone] = $this->period($request);
        $money = app(StockView::class)->seesMoney($request->user());

        return $this->success(
            ['branch_id' => (int) $branch->id, 'sees_money' => $money, 'from' => $from, 'to' => $to]
            + app(WasteReport::class)->report($this->storeId($request), (int) $branch->id, $from, $to, $timezone, $money),
        );
    }

    /**
     * Retseptsiz taomlar: dishes sold without a recipe
     *
     * `from` / `to`: business days, at most 93 apart (default: the last 30 days). Nothing was deducted for these
     * and they have no cost, so the stock and the profit figures miss them.
     *
     * `dishes[]`: the sold lines the costing marked "no recipe", by dish, the most sold first:
     * `product_variant_id`, `product_name`, `variant_name`, `quantity` (3 decimals), `lines`, `last_sold_at`. With a
     * cost permission (`sees_money`) also `revenue` (what they were sold for, before discount). `batches[]`: the
     * qozons started in the period that took nothing from the store room and whose dish still has no recipe:
     * `product_id`, `product_variant_id`, `product_name`, `variant_name`, `batches`. `store_has_recipes` false:
     * nobody wrote a recipe yet, so nothing is listed (write the first recipe in Tannarx).
     *
     * stock.view or stock.manage; or the owner or a manager holding costs.view or costs.manage.
     */
    #[QueryParameter('branch_id', description: 'The branch (a branch-bound caller: their own).', type: 'int', required: false)]
    #[QueryParameter('from', description: 'First day (YYYY-MM-DD).', type: 'string', required: false)]
    #[QueryParameter('to', description: 'Last day (YYYY-MM-DD), included.', type: 'string', required: false)]
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: array{branch_id: int, sees_money: bool, from: string, to: string, store_has_recipes: bool, dishes: list<' . StockShapes::NO_RECIPE_DISH . '>, batches: list<' . StockShapes::NO_RECIPE_BATCH . '>}}')]
    public function noRecipe(Request $request): JsonResponse
    {
        $branch = $this->noRecipeBranch($request);
        [$from, $to, $timezone] = $this->period($request);
        $money = app(StockView::class)->seesMoney($request->user());

        return $this->success(
            ['branch_id' => (int) $branch->id, 'sees_money' => $money, 'from' => $from, 'to' => $to]
            + app(NoRecipeDishes::class)->list($this->storeId($request), (int) $branch->id, $from, $to, $timezone, $money),
        );
    }

    /**
     * `from` and `to` of a report (default: the last NoRecipeDishes::DEFAULT_DAYS days up to today in the store's
     * time zone) and that time zone.
     *
     * @return array{0: string, 1: string, 2: string}
     */
    private function period(Request $request): array
    {
        $data = $request->validate([
            'branch_id' => 'nullable|integer|min:1',
            'from' => 'nullable|date_format:Y-m-d',
            'to' => 'nullable|date_format:Y-m-d',
        ]);
        $timezone = StoreTimezone::of($this->currentStore($request));
        $to = $data['to'] ?? CarbonImmutable::now($timezone)->toDateString();
        $from = $data['from'] ?? CarbonImmutable::parse($to, $timezone)->subDays(NoRecipeDishes::DEFAULT_DAYS - 1)->toDateString();
        self::assertPeriod($from, $to);

        return [$from, $to, $timezone];
    }

    /**
     * The branch of the no-recipe list, on whichever of its four permissions the caller holds. The cost permissions
     * count only for the owner and a manager (as the costing pages: a stray override gives a floor role nothing).
     */
    private function noRecipeBranch(Request $request): Branch
    {
        $user = $this->actor($request);
        $allowed = [Permission::STOCK_MANAGE, Permission::STOCK_VIEW];
        if (Permission::roleMaySeeCosts($user->role)) {
            $allowed = [...$allowed, ...Permission::costReaders()];
        }
        foreach ($allowed as $permission) {
            if ($this->permissions->has($user, $permission)) {
                return $this->branch($request, $permission);
            }
        }

        throw new HttpResponseException($this->error('Ruxsat etilmagan', [], 403));
    }
}
