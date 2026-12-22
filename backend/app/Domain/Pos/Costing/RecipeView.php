<?php

namespace App\Domain\Pos\Costing;

use App\Domain\Pos\Billing\PosActionException;
use App\Enums\RecipeTarget;
use App\Models\ProductVariant;
use App\Models\Recipe;
use App\Models\RecipeLine;
use App\Support\Quantity;
use Illuminate\Support\Carbon;

/**
 * A1: a target's recipe as the recipe editor shows it: the version in force with each line's cost at today's prices,
 * the unit cost, and the list of versions with what each one cost when it came into force. Reads only; every money
 * figure is a decimal string computed by CostCalculator (nothing is computed in a controller or in the browser).
 */
final class RecipeView
{
    public function __construct(
        private readonly Recipes $recipes,
        private readonly RecipeTargets $targets,
        private readonly CostBooks $books,
    ) {}

    /**
     * - `yield_unit`: the unit a recipe of this target is counted in (set by the server).
     * - `yield_in_batch_units`: true for a dish sold by the batch (batch_tracked, or a variant whose batch_consumption
     *   is not 1): the yield is then how many BATCH units ("partiya birligi") the recipe gives, and each variant costs
     *   its batch_consumption of one; the editor must not label it with the sale unit (RecipeTargets).
     * - `recipe`: null when the target has no recipe now; else the version in force (version()).
     * - `inherited`: only for a VARIANT without a recipe of its own whose dish has one: what the variant costs through
     *   the dish's recipe x batch_consumption ({product_id, version_no, batch_consumption, unit_cost, status,
     *   missing}); else null.
     * - `versions`: newest first, {version_no, valid_from, valid_to, source, note, author, unit_cost_then,
     *   status_then}: the cost at the prices in force when the version started.
     *
     * @return array{target: string, target_id: int, name: string, yield_unit: string, yield_in_batch_units: bool, recipe: array<string, mixed>|null, inherited: array<string, mixed>|null, versions: list<array<string, mixed>>}
     *
     * @throws PosActionException 404 `target_not_found`
     */
    public function show(int $storeId, RecipeTarget $target, int $targetId, int $versions = 20): array
    {
        $model = $this->targets->find($storeId, $target, $targetId);
        if ($model === null) {
            throw new PosActionException('target_not_found', 'Topilmadi.', 404);
        }

        $calculator = $this->books->calculator($storeId);
        $current = $this->recipes->current($storeId, $target, $targetId);

        $inherited = null;
        if ($current === null && $model instanceof ProductVariant) {
            $cost = $calculator->variant($targetId);
            if ($cost->hasRecipe()) {
                $inherited = [
                    'product_id' => (int) $model->product_id,
                    'version_no' => $cost->versionNo,
                    'batch_consumption' => (string) $model->batch_consumption,
                    'unit_cost' => $cost->unitCost(),
                    'status' => $cost->status->value,
                    'missing' => $cost->missing,
                ];
            }
        }

        return [
            'target' => $target->value,
            'target_id' => $targetId,
            'name' => $this->targets->name($model),
            'yield_unit' => $this->targets->yieldUnit($model)->value,
            'yield_in_batch_units' => $this->targets->yieldInBatchUnits($model),
            'recipe' => $current === null ? null : $this->version($current, $calculator),
            'inherited' => $inherited,
            'versions' => $this->versions($storeId, $target, $targetId, $versions),
        ];
    }

    /**
     * One version with its lines costed by $calculator's book: {id, uuid, version_no, valid_from, valid_to,
     * yield_quantity, yield_unit, source, note, unit_cost (4 decimals), status, missing, lines[]}; a line:
     * {ingredient_id, name, base_unit, kind, archived, quantity, unit, loss_percent, gross_quantity, unit_price, cost,
     * price_missing} (LineCost::toArray plus the ingredient).
     *
     * @return array<string, mixed>
     */
    public function version(Recipe $recipe, CostCalculator $calculator): array
    {
        $recipe->loadMissing('lines.ingredient');
        $data = RecipeData::fromModel($recipe);
        $cost = $calculator->recipe($data);
        $costs = $calculator->lines($data);

        return [
            'id' => (int) $recipe->id,
            'uuid' => (string) $recipe->uuid,
            'version_no' => (int) $recipe->version_no,
            'valid_from' => $recipe->valid_from->toJSON(),
            'valid_to' => $recipe->valid_to?->toJSON(),
            'yield_quantity' => Quantity::of((string) $recipe->yield_quantity)->toString(),
            'yield_unit' => $recipe->yield_unit->value,
            'source' => $recipe->source->value,
            'note' => $recipe->note,
            'unit_cost' => $cost->unitCost(),
            'status' => $cost->status->value,
            'missing' => $cost->missing,
            'lines' => $recipe->lines->values()->map(fn (RecipeLine $line, int $i) => [
                'name' => (string) ($line->ingredient->name ?? ''),
                'base_unit' => $line->ingredient?->base_unit?->value,
                'kind' => $line->ingredient?->kind->value,
                'archived' => (bool) $line->ingredient?->isArchived(),
            ] + $costs[$i]->toArray())->all(),
        ];
    }

    /**
     * @return list<array{version_no: int, valid_from: string|null, valid_to: string|null, source: string, note: string|null, author: string|null, unit_cost_then: string|null, status_then: string}>
     */
    private function versions(int $storeId, RecipeTarget $target, int $targetId, int $limit): array
    {
        $versions = $this->recipes->versions($storeId, $target, $targetId, $limit);
        if ($versions->isEmpty()) {
            return [];
        }
        // One window from the oldest listed version to now: each version is costed at the prices of its first moment
        $history = $this->books->history($storeId, Carbon::instance($versions->min('valid_from')), now());

        return $versions->map(function (Recipe $version) use ($history) {
            $then = (new CostCalculator($history->at($version->valid_from)))->recipe(RecipeData::fromModel($version));

            return [
                'version_no' => (int) $version->version_no,
                'valid_from' => $version->valid_from->toJSON(),
                'valid_to' => $version->valid_to?->toJSON(),
                'source' => $version->source->value,
                'note' => $version->note,
                'author' => $version->author?->name,
                'unit_cost_then' => $then->unitCost(),
                'status_then' => $then->status->value,
            ];
        })->values()->all();
    }
}
