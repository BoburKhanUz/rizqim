<?php

namespace App\Enums;

/**
 * A1 (tannarx kartasi): what an ingredient is (ingredients.kind).
 *
 * - RAW: bought; its price per base unit is the latest row of the price journal (ingredient_prices).
 * - PREPARED: a semi-finished product made in the kitchen (sous, xamir); it has no price rows, its price per base unit
 *   is the cost of its own recipe divided by the recipe's yield. Its recipe may name RAW ingredients only: exactly one
 *   nesting level, so a cycle cannot be written.
 */
enum IngredientKind: string
{
    case RAW = 'raw';
    case PREPARED = 'prepared';

    public function label(): string
    {
        return match ($this) {
            self::RAW => 'Masalliq',
            self::PREPARED => 'Yarim tayyor',
        };
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $kind) => $kind->value, self::cases());
    }
}
