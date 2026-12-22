<?php

namespace App\Enums;

use Brick\Math\BigRational;

/**
 * A1: the unit a recipe line is typed in (recipe_lines.unit). The cook writes "150 g", the ingredient is bought and
 * priced per its base unit (MenuUnit: kg, l, piece). A line converts only inside its family: g and kg to kg, ml and l
 * to l, piece to piece. No density (g to ml) and no packs.
 */
enum RecipeUnit: string
{
    case G = 'g';
    case KG = 'kg';
    case ML = 'ml';
    case L = 'l';
    case PIECE = 'piece';

    public function label(): string
    {
        return match ($this) {
            self::G => 'g',
            self::KG => 'kg',
            self::ML => 'ml',
            self::L => 'l',
            self::PIECE => 'dona',
        };
    }

    /** The base unit of the family this unit belongs to. */
    public function base(): MenuUnit
    {
        return match ($this) {
            self::G, self::KG => MenuUnit::KG,
            self::ML, self::L => MenuUnit::LITRE,
            self::PIECE => MenuUnit::PIECE,
        };
    }

    /** How many base units one of this unit is: 1 g = 1/1000 kg. Exact. */
    public function toBase(): BigRational
    {
        return match ($this) {
            self::G, self::ML => BigRational::ofFraction(1, 1000),
            self::KG, self::L, self::PIECE => BigRational::of(1),
        };
    }

    public function fits(MenuUnit $base): bool
    {
        return $this->base() === $base;
    }

    /**
     * The units a line of an ingredient with this base unit may be typed in, smallest first.
     *
     * @return list<self>
     */
    public static function forBase(MenuUnit $base): array
    {
        return array_values(array_filter(self::cases(), fn (self $unit) => $unit->base() === $base));
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $unit) => $unit->value, self::cases());
    }
}
