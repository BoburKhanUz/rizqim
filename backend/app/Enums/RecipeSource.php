<?php

namespace App\Enums;

/**
 * A1: how a recipe version came to be (recipes.source).
 */
enum RecipeSource: string
{
    case MANUAL = 'manual';
    case COPY = 'copy';
    case OSH_CALCULATOR = 'osh_calculator';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $source) => $source->value, self::cases());
    }
}
