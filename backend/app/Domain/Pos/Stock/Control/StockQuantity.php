<?php

namespace App\Domain\Pos\Stock\Control;

use App\Domain\Pos\Stock\AverageCost;
use App\Enums\MenuUnit;
use App\Enums\RecipeUnit;
use App\Models\Ingredient;
use Brick\Math\BigRational;
use Brick\Math\Exception\MathException;
use Brick\Math\RoundingMode;
use Illuminate\Validation\ValidationException;

/**
 * Wave A3 (nazorat): how a typed quantity of an ingredient becomes a ledger quantity, for every stock form (stock-in,
 * count, write-off, threshold): which ingredients may be on a stock form at all, which units fit, and the conversion
 * to the ingredient's base unit with six decimals. Pure checks: each refusal is a 422 on the field named.
 */
final class StockQuantity
{
    /** The most base units (kg, l, pieces) one line may hold: a typing guard (as StockReceipts::MAX_QUANTITY) */
    public const MAX = '100000';

    /**
     * "500" g → "0.500000" kg. A plain decimal with at most six decimals, exact to six decimals of the base unit, at
     * most $max base units. Above zero, unless $zeroAllowed (a count of nothing is a count).
     */
    public static function toBase(mixed $value, RecipeUnit $unit, string $field, bool $zeroAllowed = false, string $max = self::MAX): string
    {
        $refusal = $zeroAllowed ? "Miqdor 0 yoki undan katta son bo'lsin." : "Miqdor 0 dan katta son bo'lsin.";
        $text = is_int($value) ? (string) $value : (is_string($value) ? trim($value) : '');
        if (preg_match('/^\d{1,9}(\.\d{1,6})?\z/', $text) !== 1) {
            throw ValidationException::withMessages([$field => $refusal]);
        }
        try {
            $quantity = BigRational::of($text)->multipliedBy($unit->toBase())->toScale(AverageCost::QUANTITY_SCALE, RoundingMode::Unnecessary);
        } catch (MathException) {
            throw ValidationException::withMessages([$field => 'Miqdor juda mayda: ' . $unit->label() . ' uchun kasr xonalarini kamaytiring.']);
        }
        if ($quantity->isNegative() || ($quantity->isZero() && !$zeroAllowed)) {
            throw ValidationException::withMessages([$field => $refusal]);
        }
        if ($quantity->isGreaterThan($max)) {
            throw ValidationException::withMessages([$field => 'Miqdor juda katta: bitta qatorda ko\'pi bilan ' . $max . ' birlik. Birlikni tekshiring.']);
        }

        return (string) $quantity;
    }

    /**
     * The ingredient of a line of a stock form: one of the store's, active, raw, with a base unit chosen.
     *
     * @param  string  $refused  how the form says no, after the ingredient's name: "kirim qilinmaydi", "sanalmaydi"
     */
    public static function stockable(?Ingredient $ingredient, string $field, string $refused): Ingredient
    {
        if (!$ingredient instanceof Ingredient) {
            throw ValidationException::withMessages([$field => 'Masalliq topilmadi.']);
        }
        if ($ingredient->isArchived()) {
            throw ValidationException::withMessages([$field => "{$ingredient->name}: arxivdagi masalliq {$refused}."]);
        }
        if ($ingredient->isPrepared()) {
            throw ValidationException::withMessages([$field => "{$ingredient->name}: yarim tayyor mahsulot {$refused}, uning masalliqlarini kiriting."]);
        }
        if (!$ingredient->base_unit instanceof MenuUnit) {
            throw ValidationException::withMessages([$field => "{$ingredient->name}: avval o'lchov birligini tanlang (Tannarx → Masalliqlar)."]);
        }

        return $ingredient;
    }

    /** The unit a line was typed in: one of the family of the ingredient's base unit (g and kg for kg, ...). */
    public static function unit(Ingredient $ingredient, mixed $unit, string $field): RecipeUnit
    {
        $base = $ingredient->base_unit;
        $typed = is_string($unit) ? RecipeUnit::tryFrom($unit) : null;
        if (!$base instanceof MenuUnit || $typed === null || !$typed->fits($base)) {
            $allowed = $base instanceof MenuUnit ? implode(', ', array_map(fn (RecipeUnit $unit) => $unit->label(), RecipeUnit::forBase($base))) : '';
            throw ValidationException::withMessages([$field => "{$ingredient->name}: birlik mos emas ({$allowed})."]);
        }

        return $typed;
    }

    /**
     * One line {ingredient_id, quantity, unit} of a stock form in the ingredient's base unit: stockable(), unit() and
     * toBase() with the fields "{$prefix}.ingredient_id", "{$prefix}.unit" and "{$prefix}.quantity".
     *
     * @param  array<array-key, mixed>  $row
     */
    public static function line(?Ingredient $ingredient, array $row, string $prefix, string $refused, bool $zeroAllowed = false, string $max = self::MAX): string
    {
        $ingredient = self::stockable($ingredient, "{$prefix}.ingredient_id", $refused);

        return self::toBase($row['quantity'] ?? null, self::unit($ingredient, $row['unit'] ?? null, "{$prefix}.unit"), "{$prefix}.quantity", $zeroAllowed, $max);
    }
}
