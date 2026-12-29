<?php

namespace App\Domain\Pos\Menu;

use App\Domain\Pos\Ingredients\IngredientStops;
use App\Enums\StopListSubject;
use App\Models\Branch;
use App\Models\Modifier;
use App\Models\StopListEntry;
use App\Services\Order\OrderLineBuilder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Phase 8, H2-F (docs/PHASE8_PLAN.md 6.8, "Stop-list"): which dishes cannot be sold because of each entry of a branch's
 * stop-list, for the pages that list the menu with a switch per dish: without it a dish whose ingredient is stopped
 * looks as if it were on sale. By the rules of the till and of checkout, asked of each entry by itself:
 *
 *  - an ingredient closes the dishes critically linked to it (IngredientStops);
 *  - an extra closes the dishes that ask for a choice from its group when what is left there is not enough
 *    (OrderLineBuilder::resolveModifiers);
 *  - those dishes, and a dish or a size stopped itself, close the kompleks they are a part of (MealSets::closedByParts)
 *    and the kombo that is closed now and one of whose choices they are (Combos::closedBySlots).
 *
 * A dish that several entries close is named by each of them; the dish an entry is about is not named by it. The number
 * of queries does not depend on the number of entries.
 */
final class StopCloses
{
    /**
     * @param  Collection<int, StopListEntry>  $entries  all entries in force on the branch
     * @return array<int, array{products: list<int>, variants: list<int>}> by entry id. `variants` are sizes closed while
     *                                                                     others of their dish are not: no rule does that today
     */
    public static function of(Branch $branch, Collection $entries): array
    {
        if ($entries->isEmpty()) {
            return [];
        }

        $ids = fn (StopListSubject $type): array => $entries->filter(fn (StopListEntry $entry) => $entry->subject_type === $type)
            ->map(fn (StopListEntry $entry) => (int) $entry->subject_id)->unique()->values()->all();
        $byIngredient = IngredientStops::closedByEach($ids(StopListSubject::INGREDIENT));
        $byModifier = self::withoutAChoice((int) $branch->store_id, $ids(StopListSubject::MODIFIER));

        // What each entry takes out of the menu, for what is made of it (the till closes no kompleks for a missing extra)
        $causes = [];
        foreach ($entries as $entry) {
            $id = (int) $entry->subject_id;
            $causes[(int) $entry->id] = [
                'products' => match ($entry->subject_type) {
                    StopListSubject::PRODUCT => [$id => null],
                    StopListSubject::INGREDIENT => array_fill_keys($byIngredient[$id] ?? [], null),
                    default => [],
                },
                'variants' => $entry->subject_type === StopListSubject::VARIANT ? [$id => null] : [],
                'modifiers' => $entry->subject_type === StopListSubject::MODIFIER ? [$id => null] : [],
            ];
        }
        $sets = app(MealSets::class)->closedByEach((int) $branch->store_id, $causes);
        $combos = app(Combos::class);
        $closedCombos = $combos->hasCombos((int) $branch->store_id)
            ? $combos->closedByEach((int) $branch->store_id, fn () => $combos->blockedFor($branch, app(OrderLineBuilder::class)->stopList($branch)), $causes)
            : [];

        $closes = [];
        foreach ($entries as $entry) {
            $id = (int) $entry->id;
            $own = $entry->subject_type === StopListSubject::PRODUCT ? [(int) $entry->subject_id] : [];
            $products = array_merge(
                array_keys($causes[$id]['products']),
                $entry->subject_type === StopListSubject::MODIFIER ? $byModifier[(int) $entry->subject_id] ?? [] : [],
                $sets[$id] ?? [],
                $closedCombos[$id] ?? [],
            );
            $closes[$id] = ['products' => array_values(array_unique(array_diff($products, $own))), 'variants' => []];
        }

        return $closes;
    }

    /**
     * The dishes that ask for a choice which the stopped extras leave no way to make, by extra. A group that could not
     * give enough with nothing stopped either is a mistake of the menu, not of the stop-list.
     *
     * @param  list<int>  $stopped  modifier ids
     * @return array<int, list<int>>
     */
    private static function withoutAChoice(int $storeId, array $stopped): array
    {
        if ($stopped === []) {
            return [];
        }
        $products = DB::table('product_modifier_groups')
            ->join('products', 'products.id', '=', 'product_modifier_groups.product_id')
            ->join('modifiers', 'modifiers.modifier_group_id', '=', 'product_modifier_groups.modifier_group_id')
            ->where('products.store_id', $storeId)
            ->whereNull('products.deleted_at')
            ->whereIn('modifiers.id', $stopped)
            ->orderBy('products.id')
            ->distinct()
            ->pluck('products.id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $closed = [];
        $can = fn (Collection $modifiers): int => (int) $modifiers->sum(fn (Modifier $modifier) => max(1, (int) $modifier->max_quantity));
        foreach (app(OrderLineBuilder::class)->modifierRules($products) as $productId => $rules) {
            foreach ($rules as $rule) {
                [$gone, $left] = $rule['modifiers']->partition(fn (Modifier $modifier) => in_array((int) $modifier->id, $stopped, true));
                if ($can($left) < $rule['min'] && $can($rule['modifiers']) >= $rule['min']) {
                    foreach ($gone as $modifier) {
                        $closed[(int) $modifier->id][] = (int) $productId;
                    }
                }
            }
        }

        return $closed;
    }
}
