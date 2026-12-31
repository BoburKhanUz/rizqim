<?php

namespace App\Enums;

/** How a dish read from a photo is sold: by the piece or by the kilogram. Two of MenuUnit's: nothing is read as sold by the litre. */
enum MenuImportUnit: string
{
    case PIECE = MenuUnit::PIECE->value;
    case KG = MenuUnit::KG->value;
}
