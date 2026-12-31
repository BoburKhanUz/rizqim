<?php

namespace App\Enums;

/** Why a price read from a photo is left empty for a person to type. */
enum MenuPriceDoubt: string
{
    /** Not legible; or read, but hardly this size's price: a bare "2024", or "/kg" behind a size of another name */
    case UNREADABLE = 'unreadable';

    /** Corrected by hand, or two prices for one thing */
    case CORRECTED = 'corrected';

    /** Zeros too many or too few against its neighbours, or "25" on a photo that also writes prices in full */
    case ZEROS = 'zeros';
}
