<?php

namespace App\Enums;

/** What a paper counts goods in when it does not say how much one of them holds. */
enum StockPackUnit: string
{
    case SACK = 'sack';
    case BOX = 'box';
    case PACK = 'pack';
    case BOTTLE = 'bottle';
    case PIECE = 'piece';
    case BUNCH = 'bunch';
    case KG = MenuUnit::KG->value;
    case LITRE = MenuUnit::LITRE->value;
}
