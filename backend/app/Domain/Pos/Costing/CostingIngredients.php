<?php

namespace App\Domain\Pos\Costing;

use App\Domain\Pos\Ingredients\IngredientService;
use App\Enums\CostStatus;
use App\Enums\IngredientKind;
use App\Enums\MenuUnit;
use App\Models\Ingredient;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * A1: the masalliq list of the costing screens. The rows are the stop-list's `ingredients` (one dictionary for the
 * stop-list, recipes and, later, the warehouse); this service adds what costing needs: the base unit, the kind (raw or
 * prepared), the supplier note, the current price, archiving.
 *
 * - The base unit and the kind are LOCKED once a price row, a recipe line or a recipe of its own names the ingredient
 *   (a kilogram price cannot silently become a litre price; a priced raw ingredient cannot become a prepared one).
 * - remove(): an ingredient in use is archived, an unused one is deleted (IngredientService::delete does both).
 * - Creating an ingredient whose name an archived one has brings that one back.
 */
final class CostingIngredients
{
    private const FIELDS = ['name', 'unit', 'base_unit', 'kind', 'supplier_note'];

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly IngredientService $ingredients,
        private readonly CostBooks $books,
    ) {}

    /**
     * @param  array{name: string, base_unit?: MenuUnit|string|null, kind?: IngredientKind|string|null, supplier_note?: string|null}  $data
     *
     * @throws ValidationException 422 `name` (taken), `base_unit` / `kind` (locked on a restored ingredient)
     */
    public function create(int $storeId, array $data): Ingredient
    {
        $archived = Ingredient::where('store_id', $storeId)->whereNotNull('archived_at')
            ->whereRaw('LOWER(name) = ?', [mb_strtolower(trim($data['name']))])->first();
        if ($archived instanceof Ingredient) {
            return DB::transaction(fn () => $this->update($this->ingredients->restore($archived), array_diff_key($data, ['name' => true])));
        }

        return DB::transaction(function () use ($storeId, $data) {
            $ingredient = $this->ingredients->create($storeId, ['name' => $data['name']]);

            return $this->update($ingredient, array_diff_key($data, ['name' => true]));
        });
    }

    /**
     * @param  array{name?: string, base_unit?: MenuUnit|string|null, kind?: IngredientKind|string|null, supplier_note?: string|null}  $data
     *
     * @throws ValidationException 422 `name` (taken), `base_unit` / `kind` (locked: `Ingredient::isReferenced()`)
     */
    public function update(Ingredient $ingredient, array $data): Ingredient
    {
        $fill = [];
        if (array_key_exists('base_unit', $data)) {
            $unit = $data['base_unit'] instanceof MenuUnit || $data['base_unit'] === null ? $data['base_unit'] : MenuUnit::tryFrom((string) $data['base_unit']);
            if ($unit === null && $data['base_unit'] !== null) {
                throw ValidationException::withMessages(['base_unit' => "O'lchov birligi kg, l yoki dona bo'lsin."]);
            }
            $fill['base_unit'] = $unit;
        }
        if (array_key_exists('kind', $data) && $data['kind'] !== null) {
            $kind = $data['kind'] instanceof IngredientKind ? $data['kind'] : IngredientKind::tryFrom((string) $data['kind']);
            if ($kind === null) {
                throw ValidationException::withMessages(['kind' => "Turi noto'g'ri."]);
            }
            $fill['kind'] = $kind;
        }
        if (array_key_exists('supplier_note', $data)) {
            $note = trim((string) ($data['supplier_note'] ?? ''));
            $fill['supplier_note'] = $note === '' ? null : mb_substr($note, 0, 255);
        }

        return DB::transaction(function () use ($ingredient, $data, $fill) {
            $ingredient = Ingredient::where('store_id', $ingredient->store_id)->whereKey($ingredient->id)->lockForUpdate()->firstOrFail();
            $before = $ingredient->only(self::FIELDS);

            $unitChanges = array_key_exists('base_unit', $fill) && $fill['base_unit'] !== $ingredient->base_unit;
            $kindChanges = array_key_exists('kind', $fill) && $fill['kind'] !== $ingredient->kind;
            if (($unitChanges || $kindChanges) && $ingredient->isReferenced()) {
                throw ValidationException::withMessages([$unitChanges ? 'base_unit' : 'kind' => $unitChanges
                    ? "{$ingredient->name}: o'lchov birligini o'zgartirib bo'lmaydi, chunki unga narx qo'yilgan yoki u retseptda ishlatilgan. Yangi masalliq qo'shing."
                    : "{$ingredient->name}: turini o'zgartirib bo'lmaydi, chunki unga narx qo'yilgan yoki u retseptda ishlatilgan. Yangi masalliq qo'shing."]);
            }

            if (isset($data['name']) && trim((string) $data['name']) !== $ingredient->name) {
                // The name check (unique in the store, case-insensitive) and its audit line are the stop-list's
                $ingredient = $this->ingredients->update($ingredient, ['name' => (string) $data['name']]);
                $before['name'] = $ingredient->name;
            }
            $ingredient->fill($fill);
            // The stop-list shows the free-text unit: an ingredient that has none takes the base unit's label
            if (($ingredient->unit === null || $ingredient->unit === '') && $ingredient->base_unit !== null) {
                $ingredient->unit = $ingredient->base_unit->label();
            }
            $ingredient->save();

            $after = $ingredient->only(self::FIELDS);
            if ($before != $after) {
                $this->audit->record('ingredient.updated', $ingredient, self::plain($before), self::plain($after), ['ingredient' => $ingredient->name]);
            }
            if ($unitChanges || $kindChanges) {
                CostingRevision::bump((int) $ingredient->store_id);
            }

            return $ingredient;
        });
    }

    /**
     * Archives the ingredient when a price or a recipe names it, deletes it otherwise. Either way the stop-list
     * forgets it (links and stops removed). Returns true: deleted, false: archived.
     */
    public function remove(Ingredient $ingredient, ?User $actor = null): bool
    {
        $deleted = $this->ingredients->delete($ingredient, $actor);
        CostingRevision::bump((int) $ingredient->store_id);

        return $deleted;
    }

    /** Brings an archived ingredient back. */
    public function restore(Ingredient $ingredient): Ingredient
    {
        return $ingredient->isArchived() ? $this->ingredients->restore($ingredient) : $ingredient;
    }

    public function find(int $storeId, int $id): ?Ingredient
    {
        return Ingredient::where('store_id', $storeId)->find($id);
    }

    /**
     * The costing list: every ingredient of the store with its price now. Each row is present()'s.
     *
     * @return list<array<string, mixed>>
     */
    public function list(int $storeId, bool $archived = false, ?IngredientKind $kind = null): array
    {
        $ingredients = Ingredient::where('store_id', $storeId)
            ->when($archived, fn ($query) => $query->whereNotNull('archived_at'), fn ($query) => $query->whereNull('archived_at'))
            ->when($kind !== null, fn ($query) => $query->where('kind', $kind->value))
            ->orderBy('name')->get();
        if ($ingredients->isEmpty()) {
            return [];
        }
        $ids = $ingredients->pluck('id')->all();

        $since = DB::table('ingredient_prices')->where('store_id', $storeId)->whereIn('ingredient_id', $ids)
            ->selectRaw('DISTINCT ON (ingredient_id) ingredient_id, effective_from')
            ->orderBy('ingredient_id')->orderByDesc('effective_from')->orderByDesc('id')
            ->pluck('effective_from', 'ingredient_id');
        $made = DB::table('recipes')->where('store_id', $storeId)->whereNull('valid_to')->whereIn('ingredient_id', $ids)->pluck('valid_from', 'ingredient_id');
        // In how many recipes in force now it is a line
        $usedIn = DB::table('recipe_lines')->join('recipes', 'recipes.id', '=', 'recipe_lines.recipe_id')
            ->where('recipes.store_id', $storeId)->whereNull('recipes.valid_to')->whereIn('recipe_lines.ingredient_id', $ids)
            ->groupBy('recipe_lines.ingredient_id')
            ->selectRaw('recipe_lines.ingredient_id, count(*) AS used')
            ->pluck('used', 'ingredient_id');
        // Named by any price row, any version's line or a recipe of its own: unit and kind are locked
        $locked = array_flip(array_merge(
            DB::table('ingredient_prices')->where('store_id', $storeId)->whereIn('ingredient_id', $ids)->distinct()->pluck('ingredient_id')->all(),
            DB::table('recipe_lines')->where('store_id', $storeId)->whereIn('ingredient_id', $ids)->distinct()->pluck('ingredient_id')->all(),
            DB::table('recipes')->where('store_id', $storeId)->whereIn('ingredient_id', $ids)->distinct()->pluck('ingredient_id')->all(),
            // A2: it has moved in the stock ledger (a balance row exists for every ingredient that ever did)
            DB::table('ingredient_stocks')->where('store_id', $storeId)->whereIn('ingredient_id', $ids)->distinct()->pluck('ingredient_id')->all(),
        ));

        $calculator = $this->books->calculator($storeId);

        return $ingredients->map(function (Ingredient $ingredient) use ($calculator, $since, $made, $usedIn, $locked) {
            $from = $ingredient->isPrepared() ? ($made[$ingredient->id] ?? null) : ($since[$ingredient->id] ?? null);

            return $this->present(
                $ingredient,
                $calculator,
                $from === null ? null : \Illuminate\Support\Carbon::parse($from)->toJSON(),
                (int) ($usedIn[$ingredient->id] ?? 0),
                isset($locked[$ingredient->id]),
            );
        })->values()->all();
    }

    /**
     * One ingredient as the costing screens show it. `price`: so'm per base unit now, a decimal string with 4
     * decimals (a raw ingredient: its journal price; a prepared one: the unit cost of its recipe); null when there is
     * none. `price_missing`: a raw ingredient without a price, or a prepared one without a recipe or with an
     * unpriced line. `locked`: its base unit and kind cannot change any more.
     *
     * Called without the last three arguments (after a create or an update) it looks them up itself.
     *
     * @return array{id: int, uuid: string, name: string, base_unit: string|null, kind: string, supplier_note: string|null, archived: bool, price: string|null, price_since: string|null, price_missing: bool, has_recipe: bool, used_in: int, locked: bool}
     */
    public function present(Ingredient $ingredient, ?CostCalculator $calculator = null, ?string $priceSince = null, ?int $usedIn = null, ?bool $locked = null): array
    {
        $calculator ??= $this->books->calculator((int) $ingredient->store_id);
        $cost = $calculator->ingredient((int) $ingredient->id);
        if ($usedIn === null) {
            $usedIn = (int) DB::table('recipe_lines')->join('recipes', 'recipes.id', '=', 'recipe_lines.recipe_id')
                ->whereNull('recipes.valid_to')->where('recipe_lines.ingredient_id', $ingredient->id)->count();
            $locked = $ingredient->isReferenced();
            $from = $ingredient->isPrepared()
                ? DB::table('recipes')->whereNull('valid_to')->where('ingredient_id', $ingredient->id)->value('valid_from')
                : DB::table('ingredient_prices')->where('ingredient_id', $ingredient->id)->max('effective_from');
            $priceSince = $from === null ? null : \Illuminate\Support\Carbon::parse($from)->toJSON();
        }

        return [
            'id' => (int) $ingredient->id,
            'uuid' => (string) $ingredient->uuid,
            'name' => (string) $ingredient->name,
            'base_unit' => $ingredient->base_unit?->value,
            'kind' => $ingredient->kind->value,
            'supplier_note' => $ingredient->supplier_note,
            'archived' => $ingredient->isArchived(),
            'price' => $cost->status === CostStatus::NO_RECIPE || ($cost->status === CostStatus::PRICE_MISSING && !$ingredient->isPrepared()) ? null : $cost->unitCost(),
            'price_since' => $priceSince,
            'price_missing' => !$cost->isComplete(),
            'has_recipe' => $ingredient->isPrepared() && $cost->hasRecipe(),
            'used_in' => $usedIn,
            'locked' => (bool) $locked,
        ];
    }

    /**
     * @param  array<string, mixed>  $fields
     * @return array<string, mixed>
     */
    private static function plain(array $fields): array
    {
        return array_map(fn ($value) => $value instanceof \BackedEnum ? $value->value : $value, $fields);
    }
}
