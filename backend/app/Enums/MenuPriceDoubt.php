<?php

namespace App\Enums;

/** Why a price read from a photo is left empty for a person to type. */
enum MenuPriceDoubt: string
{
    /** Not legible */
    case UNREADABLE = 'unreadable';

    /** Corrected by hand, or two prices for one thing */
    case CORRECTED = 'corrected';

    /** A zero too many or too few against its neighbours (App\Domain\MenuPhoto\Printed\PriceZeros) */
    case ZEROS = 'zeros';
}
