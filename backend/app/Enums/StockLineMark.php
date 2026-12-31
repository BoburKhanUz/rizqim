<?php

namespace App\Enums;

/** Why a line read from a paper is yellow: what was worked out or guessed about it, for a person to look at. */
enum StockLineMark: string
{
    /** A number was changed by hand on the paper: the handwritten one is taken */
    case CORRECTED = 'corrected';

    /** How much a sack or a box holds was worked out from the last price */
    case PACK_FROM_PRICE = 'pack_from_price';

    /** How much a sack holds is what this store said last time, and the last price speaks of another size */
    case PACK_DIFFERS = 'pack_differs';

    /** The count times the price is not the paper's sum: the paper's sum is taken */
    case SUM = 'sum';

    /** More than 3 times, or less than a third of, the known price (the `price_jump` rule of a receipt) */
    case PRICE = 'price';

    /** An ingredient that never had a price, and a quantity the system worked out: nothing to compare with */
    case FIRST_PRICE = 'first_price';

    /** It stands at the foot of the photo before too: photos of a long paper overlap */
    case REPEATED = 'repeated';

    /** The reader is not sure of the ingredient, a digit or the unit; or part of the quantity's text says nothing to us */
    case UNSURE = 'unsure';
}
