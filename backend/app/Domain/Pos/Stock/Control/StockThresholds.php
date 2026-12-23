<?php

namespace App\Domain\Pos\Stock\Control;

use App\Enums\MenuUnit;
use App\Models\Branch;
use App\Models\Ingredient;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Wave A3 (nazorat, design 3.6; owner decision 2, 23.12.2026): the "kam qoldi" line of an ingredient in a branch: a
 * fixed quantity in the ingredient's base unit ("warn me when rice is 5 kg or less"). A plain setting: set, changed
 * and cleared in bulk for one branch, every change audited (old → new). Being low is never stored: LowStock reads it.
 *
 * Who may: stock.manage; the caller checks. Nothing here is asked on the sale path.
 */
final class StockThresholds
{
    /** The most ingredients one request sets */
    public const MAX_ITEMS = 200;

    /** The largest threshold, in base units: a typing guard */
    public const MAX_QUANTITY = StockQuantity::MAX;

    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * Sets the thresholds of $branch: each {ingredient_id, min_quantity, unit} puts the ingredient's line at
     * `min_quantity` (the string the client sent, in `unit`; above zero), `min_quantity` null clears it. Ingredients
     * not named are left alone. Only an active raw ingredient with a base unit takes a threshold; any ingredient of
     * the store may be cleared.
     *
     * Answers what changed, in the order sent: an item that already was what was asked is not in it, and when
     * nothing changed nothing is audited.
     *
     * 422 (ValidationException): `items`, `items.N.ingredient_id | min_quantity | unit`.
     *
     * @param  array<array-key, mixed>  $items
     * @return list<array{ingredient_id: int, min_quantity: numeric-string|null, previous: numeric-string|null}>
     */
    public function set(Branch $branch, array $items, User $actor): array
    {
        $storeId = (int) $branch->store_id;
        $branchId = (int) $branch->id;
        $rows = array_values($items);
        if (count($rows) > self::MAX_ITEMS) {
            throw ValidationException::withMessages(['items' => 'Bir martada ko\'pi bilan ' . self::MAX_ITEMS . ' ta masalliq chegarasi o\'zgartiriladi.']);
        }
        $ids = [];
        foreach ($rows as $row) {
            $ids[] = is_array($row) ? (int) ($row['ingredient_id'] ?? 0) : 0;
        }
        $ingredients = Ingredient::where('store_id', $storeId)->whereIn('id', array_unique($ids))->get()->keyBy('id');

        /** @var array<int, numeric-string|null> $wanted */
        $wanted = [];
        foreach ($rows as $i => $row) {
            $row = is_array($row) ? $row : [];
            $ingredient = $ingredients->get((int) ($row['ingredient_id'] ?? 0));
            if (!$ingredient instanceof Ingredient) {
                throw ValidationException::withMessages(["items.{$i}.ingredient_id" => 'Masalliq topilmadi.']);
            }
            if (array_key_exists((int) $ingredient->id, $wanted)) {
                throw ValidationException::withMessages(["items.{$i}.ingredient_id" => "{$ingredient->name}: ikki marta kiritilgan."]);
            }
            if (($row['min_quantity'] ?? null) === null) {
                $wanted[(int) $ingredient->id] = null;

                continue;
            }
            StockQuantity::stockable($ingredient, "items.{$i}.ingredient_id", 'uchun chegara qo\'yilmaydi');
            /** @var numeric-string $minimum */
            $minimum = StockQuantity::toBase($row['min_quantity'], StockQuantity::unit($ingredient, $row['unit'] ?? null, "items.{$i}.unit"), "items.{$i}.min_quantity", false, self::MAX_QUANTITY);
            $wanted[(int) $ingredient->id] = $minimum;
        }
        if ($wanted === []) {
            return [];
        }

        return DB::transaction(function () use ($storeId, $branchId, $wanted, $ingredients, $actor) {
            $current = [];
            // Locked: two people setting the same lines take turns, and each audit line says what it really replaced
            $held = DB::table('stock_thresholds')->where('store_id', $storeId)->where('branch_id', $branchId)->whereIn('ingredient_id', array_keys($wanted))
                ->orderBy('ingredient_id')->lockForUpdate()->get(['ingredient_id', 'min_quantity']);
            foreach ($held as $row) {
                $current[(int) $row->ingredient_id] = (string) $row->min_quantity;
            }

            $now = now();
            $changed = [];
            $upserts = [];
            $cleared = [];
            $audit = [];
            foreach ($wanted as $ingredientId => $minimum) {
                /** @var numeric-string|null $previous */
                $previous = $current[$ingredientId] ?? null;
                if ($previous === $minimum) {
                    continue;
                }
                if ($minimum === null) {
                    $cleared[] = $ingredientId;
                } else {
                    $upserts[] = [
                        'branch_id' => $branchId, 'ingredient_id' => $ingredientId, 'store_id' => $storeId, 'min_quantity' => $minimum,
                        'updated_by' => $actor->id, 'created_at' => $now, 'updated_at' => $now,
                    ];
                }
                $changed[] = ['ingredient_id' => $ingredientId, 'min_quantity' => $minimum, 'previous' => $previous];
                $ingredient = $ingredients->get($ingredientId);
                $audit[] = [
                    'ingredient' => (string) $ingredient?->name,
                    'unit' => $ingredient?->base_unit instanceof MenuUnit ? $ingredient->base_unit->value : null,
                    'from' => $previous,
                    'to' => $minimum,
                ];
            }
            if ($changed === []) {
                return [];
            }

            if ($cleared !== []) {
                DB::table('stock_thresholds')->where('store_id', $storeId)->where('branch_id', $branchId)->whereIn('ingredient_id', $cleared)->delete();
            }
            if ($upserts !== []) {
                DB::table('stock_thresholds')->upsert($upserts, ['branch_id', 'ingredient_id'], ['min_quantity', 'updated_by', 'updated_at']);
            }
            $this->audit->record('stock.threshold_changed', null, [], [], ['changes' => $audit], ['actor' => $actor, 'store_id' => $storeId, 'branch_id' => $branchId]);

            return $changed;
        });
    }

    /**
     * The thresholds of a branch by ingredient id; an ingredient without one is absent.
     *
     * @param  array<int, int>|null  $ingredientIds  null: every ingredient that has one
     * @return array<int, numeric-string>
     */
    public function of(int $storeId, int $branchId, ?array $ingredientIds = null): array
    {
        if ($ingredientIds === []) {
            return [];
        }
        $thresholds = [];
        $rows = DB::table('stock_thresholds')->where('store_id', $storeId)->where('branch_id', $branchId)
            ->when($ingredientIds !== null, fn ($query) => $query->whereIn('ingredient_id', array_values(array_unique($ingredientIds))))
            ->orderBy('ingredient_id')
            ->get(['ingredient_id', 'min_quantity']);
        foreach ($rows as $row) {
            /** @var numeric-string $minimum */
            $minimum = (string) $row->min_quantity;
            $thresholds[(int) $row->ingredient_id] = $minimum;
        }

        return $thresholds;
    }
}
