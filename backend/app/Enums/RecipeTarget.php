<?php

namespace App\Enums;

/**
 * A1: what a recipe is written for (exactly one of the four target columns of `recipes` is set).
 *
 * - PRODUCT: the dish as a whole; serves every variant that has no recipe of its own, multiplied by the variant's
 *   batch_consumption ("0.7 porsiya"). Also the qozon recipe (yield = what one qozon gives).
 * - VARIANT: one variant (small / large) with its own recipe.
 * - MODIFIER: one take of a modifier; the only target whose lines may be negative ("piyozsiz" takes 20 g away).
 * - INGREDIENT: a prepared (semi-finished) ingredient; raw ingredients only.
 */
enum RecipeTarget: string
{
    case PRODUCT = 'product';
    case VARIANT = 'variant';
    case MODIFIER = 'modifier';
    case INGREDIENT = 'ingredient';

    /** The column of `recipes` that holds this target's id. */
    public function column(): string
    {
        return match ($this) {
            self::PRODUCT => 'product_id',
            self::VARIANT => 'product_variant_id',
            self::MODIFIER => 'modifier_id',
            self::INGREDIENT => 'ingredient_id',
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::PRODUCT => 'Taom',
            self::VARIANT => 'Variant',
            self::MODIFIER => "Qo'shimcha",
            self::INGREDIENT => 'Yarim tayyor',
        };
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $target) => $target->value, self::cases());
    }
}
