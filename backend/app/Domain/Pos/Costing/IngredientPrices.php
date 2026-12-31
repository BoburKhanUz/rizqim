<?php

namespace App\Domain\Pos\Costing;

use App\Models\Ingredient;
use App\Models\IngredientPrice;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Brick\Math\BigDecimal;
use Brick\Math\Exception\MathException;
use Brick\Math\RoundingMode;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * A1: the price journal of raw ingredients (ingredient_prices): so'm per base unit, 4 decimals, as a decimal string.
 *
 * Append-only. Setting a price adds a row that is in force from now (no backdating); a price equal to the current one
 * adds nothing and audits nothing. A wrong price is corrected by a new row: the lines already costed keep the price
 * that was in force when they were sold. The price at an instant t is the latest row with effective_from <= t.
 * A prepared ingredient has no price here: its recipe prices it.
 */
final class IngredientPrices
{
    public const SCALE = 4;

    /** decimal(14,4) */
    public const MAX = '9999999999.9999';

    /** "Bugungi bozor narxlari": the most rows of one bulk save */
    public const MAX_BULK = 200;

    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * Sets the ingredient's price from now on. Returns the new journal row, or null when the price is what it already
     * was (nothing written, nothing audited).
     *
     * 422 (ValidationException, key `price`): not a decimal >= 0 with at most 4 decimals; a prepared or archived
     * ingredient; an ingredient whose base unit is not chosen yet.
     *
     * `$source` (A2): IngredientPrice::SOURCE_MANUAL, or SOURCE_RECEIPT when a stock-in line set the price (what was
     * paid / what was bought, given with at most 4 decimals: AverageCost::unitPrice()).
     *
     * `$at` (A2 money review B2): the instant the row is in force from, for a stock-in only: the receipt's own
     * moment, so that its journal row and its ledger rows carry one timestamp. Default: now. Never a way to backdate.
     */
    public function set(Ingredient $ingredient, int|string $price, ?string $note = null, ?User $actor = null, string $field = 'price', string $source = IngredientPrice::SOURCE_MANUAL, ?CarbonInterface $at = null): ?IngredientPrice
    {
        $price = self::parse($price, $field);
        if (!in_array($source, IngredientPrice::SOURCES, true)) {
            throw new \InvalidArgumentException("Unknown price source: {$source}");
        }

        return DB::transaction(function () use ($ingredient, $price, $note, $actor, $field, $source, $at) {
            // One writer per ingredient at a time: the journal's order is the order of the saves
            $ingredient = Ingredient::where('store_id', $ingredient->store_id)->whereKey($ingredient->id)->lockForUpdate()->firstOrFail();
            if ($ingredient->isArchived()) {
                throw ValidationException::withMessages([$field => "{$ingredient->name}: arxivdagi masalliqqa narx qo'yib bo'lmaydi."]);
            }
            if ($ingredient->isPrepared()) {
                throw ValidationException::withMessages([$field => "{$ingredient->name}: yarim tayyor mahsulot narxi uning retseptidan hisoblanadi."]);
            }
            if ($ingredient->base_unit === null) {
                throw ValidationException::withMessages([$field => "{$ingredient->name}: avval o'lchov birligini tanlang (kg, l yoki dona)."]);
            }

            $last = $this->current($ingredient);
            if ($last !== null && BigDecimal::of((string) $last->price)->isEqualTo($price)) {
                return null;
            }

            $row = IngredientPrice::create([
                'store_id' => $ingredient->store_id,
                'ingredient_id' => $ingredient->id,
                'price' => $price->__toString(),
                'effective_from' => $at ?? now(),
                'source' => $source,
                'note' => $note === null || trim($note) === '' ? null : mb_substr(trim($note), 0, 255),
                'created_by' => $actor?->id,
            ]);
            $this->audit->record(
                'ingredient.price_changed',
                $ingredient,
                ['price' => $last === null ? null : (string) $last->price],
                ['price' => (string) $row->price],
                ['ingredient' => $ingredient->name, 'unit' => $ingredient->base_unit->value] + ($source === IngredientPrice::SOURCE_MANUAL ? [] : ['source' => $source]),
                $actor === null ? [] : ['actor' => $actor],
            );
            CostingRevision::bump((int) $ingredient->store_id);

            return $row;
        });
    }

    /**
     * "Bugungi bozor narxlari": several prices in one transaction (all or nothing). Unchanged prices are skipped.
     *
     * 422: more than MAX_BULK rows, an ingredient twice, an ingredient that is not the store's
     * (`prices.N.ingredient_id`), or a price set() refuses (`prices.N.price`).
     *
     * @param  array<int, array{ingredient_id: int|string, price: int|string, note?: string|null}>  $prices
     * @return array{changed: list<int>, unchanged: list<int>} ingredient ids
     */
    public function setMany(int $storeId, array $prices, ?User $actor = null): array
    {
        $prices = array_values($prices);
        if (count($prices) > self::MAX_BULK) {
            throw ValidationException::withMessages(['prices' => 'Bir martada ko\'pi bilan ' . self::MAX_BULK . ' ta narx saqlanadi.']);
        }
        $ids = array_map(fn (array $row) => (int) $row['ingredient_id'], $prices);
        if (count($ids) !== count(array_unique($ids))) {
            throw ValidationException::withMessages(['prices' => 'Bitta masalliq ikki marta kiritilgan.']);
        }
        $ingredients = Ingredient::where('store_id', $storeId)->whereIn('id', $ids)->get()->keyBy('id');

        // The row locks (set() locks its ingredient) are taken in id order, whatever order the rows came in: two
        // saves of the same list in different orders wait for each other instead of deadlocking. A refused row is
        // still named by its place in the request ($i)
        uasort($prices, fn (array $a, array $b) => (int) $a['ingredient_id'] <=> (int) $b['ingredient_id']);

        return DB::transaction(function () use ($prices, $ingredients, $actor) {
            $result = ['changed' => [], 'unchanged' => []];
            foreach ($prices as $i => $row) {
                $ingredient = $ingredients->get((int) $row['ingredient_id']);
                if (!$ingredient instanceof Ingredient) {
                    throw ValidationException::withMessages(["prices.{$i}.ingredient_id" => 'Masalliq topilmadi.']);
                }
                $saved = $this->set($ingredient, $row['price'], $row['note'] ?? null, $actor, "prices.{$i}.price");
                $result[$saved === null ? 'unchanged' : 'changed'][] = (int) $ingredient->id;
            }

            return $result;
        });
    }

    /** The row in force now; null: never priced. */
    public function current(Ingredient $ingredient): ?IngredientPrice
    {
        return IngredientPrice::where('store_id', $ingredient->store_id)->where('ingredient_id', $ingredient->id)
            ->orderByDesc('effective_from')->orderByDesc('id')->first();
    }

    /**
     * The prices in force now (current()) of many ingredients at once.
     *
     * @param  list<int>  $ids
     * @return array<int, string> ingredient id => price; not there: never priced
     */
    public function currentMany(int $storeId, array $ids): array
    {
        return $ids === [] ? [] : IngredientPrice::where('store_id', $storeId)->whereIn('ingredient_id', $ids)
            ->selectRaw('DISTINCT ON (ingredient_id) ingredient_id, price')
            ->orderBy('ingredient_id')->orderByDesc('effective_from')->orderByDesc('id')
            ->pluck('price', 'ingredient_id')->map(fn ($price) => (string) $price)->all();
    }

    /** The row that was in force at $instant; null: not priced yet then. */
    public function at(Ingredient $ingredient, CarbonInterface $instant): ?IngredientPrice
    {
        return IngredientPrice::where('store_id', $ingredient->store_id)->where('ingredient_id', $ingredient->id)
            ->where('effective_from', '<=', $instant)
            ->orderByDesc('effective_from')->orderByDesc('id')->first();
    }

    /**
     * The journal, newest first, with who set each price (`author`).
     *
     * @return Collection<int, IngredientPrice>
     */
    public function history(Ingredient $ingredient, int $limit = 50): Collection
    {
        return IngredientPrice::where('store_id', $ingredient->store_id)->where('ingredient_id', $ingredient->id)
            ->with('author:id,name')
            ->orderByDesc('effective_from')->orderByDesc('id')
            ->limit(max(1, min(500, $limit)))
            ->get();
    }

    /**
     * A price as typed, exactly: a decimal >= 0 with at most 4 decimals, at most MAX. Never through a float.
     */
    public static function parse(int|string $price, string $field = 'price'): BigDecimal
    {
        $text = is_int($price) ? (string) $price : trim($price);
        if (preg_match('/^\d{1,10}(\.\d{1,4})?\z/', $text) !== 1) {
            throw ValidationException::withMessages([$field => "Narx 0 yoki undan katta son bo'lsin (ko'pi bilan 4 xona kasr)."]);
        }

        try {
            return BigDecimal::of($text)->toScale(self::SCALE, RoundingMode::Unnecessary);
        } catch (MathException) {
            throw ValidationException::withMessages([$field => "Narx noto'g'ri."]);
        }
    }
}
