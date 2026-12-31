<?php

namespace App\Domain\StockPhoto;

use App\Domain\PhotoImport\NameKey;
use App\Domain\Pos\Costing\CostingIngredients;
use App\Domain\StockPhoto\Printed\Goods;
use App\Enums\IngredientKind;
use App\Enums\MenuUnit;
use App\Enums\StockPackUnit;
use App\Enums\StockRowUnit;
use App\Models\Ingredient;
use App\Models\StockPaperName;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * A store's ingredients as a paper names them: what the reader is given, what this store said of a printed name, and the new
 * ingredients an applied paper brings.
 *
 * @phpstan-import-type Known from Goods
 * @phpstan-import-type Remembered from Goods
 * @phpstan-type Said array{ingredient_id: int, unit: StockRowUnit, pack_each?: string, pack_unit?: StockPackUnit, piece_each?: string, piece_unit?: StockRowUnit}
 */
final class StoreGoods
{
    /** The most names a reader is given */
    private const OFFERED_MAX = 1500;

    public function __construct(private readonly CostingIngredients $ingredients) {}

    /**
     * What a paper can be read into: what the kitchen buys, as the receipt form offers it.
     *
     * @return array<int, string>
     */
    public static function offered(int $storeId): array
    {
        return Ingredient::query()->where('store_id', $storeId)->active()->where('kind', IngredientKind::RAW)->orderBy('name')->limit(self::OFFERED_MAX)->pluck('name', 'id')
            ->mapWithKeys(fn (mixed $name, int|string $id) => [(int) $id => (string) $name])->all();
    }

    /**
     * @param  list<string>  $printed  the names on the paper
     */
    public function of(int $storeId, array $printed): Goods
    {
        // Of two with one name the one in use, then the older
        $known = Ingredient::query()->where('store_id', $storeId)->orderByRaw('archived_at IS NOT NULL')->orderBy('id')->get(['id', 'name', 'base_unit', 'kind', 'archived_at'])
            ->map(fn (Ingredient $one) => ['id' => $one->id, 'name' => (string) $one->name, 'base' => $one->base_unit, 'prepared' => $one->isPrepared(), 'archived' => $one->isArchived()]);
        $remembered = StockPaperName::query()->where('store_id', $storeId)->whereIn('name_key', array_values(array_unique(array_map(NameKey::of(...), $printed))))->get()
            ->mapWithKeys(fn (StockPaperName $one) => [$one->name_key => ['ingredient_id' => $one->ingredient_id, 'unit' => $one->unit, 'pack_each' => $one->pack_each, 'pack_unit' => $one->pack_unit, 'piece_each' => $one->piece_each, 'piece_unit' => $one->piece_unit]]);

        return new Goods(array_values($known->all()), $remembered->all());
    }

    /**
     * The ingredient an applied line names, ready to be received: an archived one comes back.
     *
     * @throws ValidationException
     */
    public function existing(int $storeId, int $id, string $field): Ingredient
    {
        $ingredient = $this->ingredients->find($storeId, $id) ?? throw ValidationException::withMessages([$field => 'Masalliq topilmadi.']);

        return $this->ingredients->restore($ingredient);
    }

    /**
     * A new ingredient, name and unit alone; one of that name that is there already, whoever made it and when, is that one.
     *
     * @return array{Ingredient, bool} whether it was made here
     *
     * @throws ValidationException
     */
    public function named(int $storeId, string $name, MenuUnit $base, string $field): array
    {
        $ingredient = $this->byName($storeId, $name);
        if ($ingredient === null) {
            try {
                // Of its own (a savepoint): somebody may write the same name this very moment
                return [DB::transaction(fn () => $this->ingredients->create($storeId, ['name' => $name, 'base_unit' => $base])), true];
            } catch (UniqueConstraintViolationException|ValidationException $e) {
                $ingredient = $this->byName($storeId, $name) ?? throw $e;
            }
        }
        if ($ingredient->isPrepared()) {
            throw ValidationException::withMessages([$field => "{$ingredient->name}: buni oshxona o'zi tayyorlaydi, kirim qilinmaydi. Boshqa nom yozing yoki boshqa masalliqni tanlang."]);
        }
        $ingredient = $this->ingredients->restore($ingredient);

        // Made for the stop-list, without a unit: gets it now
        return [$ingredient->base_unit === null ? $this->ingredients->update($ingredient, ['base_unit' => $base]) : $ingredient, false];
    }

    private function byName(int $storeId, string $name): ?Ingredient
    {
        $key = NameKey::of($name);
        $same = Ingredient::query()->where('store_id', $storeId)->orderByRaw('archived_at IS NOT NULL')->orderBy('id')->get(['id', 'name'])
            ->first(fn (Ingredient $one) => mb_strtolower((string) $one->name) === mb_strtolower($name) || ($key !== '' && NameKey::of((string) $one->name) === $key));

        return $same === null ? null : $this->ingredients->find($storeId, $same->id);
    }

    /**
     * What this store said of the names on an applied paper; the last word counts.
     *
     * @param  list<array{printed: string, said: Said}>  $names
     */
    public function remember(int $storeId, array $names): void
    {
        foreach ($names as ['printed' => $printed, 'said' => $said]) {
            $key = NameKey::of($printed);
            if ($key === '') {
                continue;
            }
            $kept = StockPaperName::query()->firstOrNew(['store_id' => $storeId, 'name_key' => $key]);
            if ($kept->exists && $kept->ingredient_id !== $said['ingredient_id']) {
                $kept->fill(['pack_each' => null, 'pack_unit' => null, 'piece_each' => null, 'piece_unit' => null]); // of another ingredient
            }
            $kept->fill($said)->save();
        }
    }
}
