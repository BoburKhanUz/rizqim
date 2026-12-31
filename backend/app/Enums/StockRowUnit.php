<?php

namespace App\Enums;

/** What the quantity of a line read from a paper is counted in: the base units of an ingredient, and the bunch of greens. */
enum StockRowUnit: string
{
    case KG = MenuUnit::KG->value;
    case LITRE = MenuUnit::LITRE->value;
    case PIECE = MenuUnit::PIECE->value;
    case BUNCH = 'bunch';

    public static function ofBase(MenuUnit $base): self
    {
        return self::from($base->value);
    }

    /** The base unit of an ingredient counted in it */
    public function base(): MenuUnit
    {
        return $this === self::BUNCH ? MenuUnit::PIECE : MenuUnit::from($this->value);
    }

    public function label(): string
    {
        return $this === self::BUNCH ? "bog'lam" : $this->base()->label();
    }
}
