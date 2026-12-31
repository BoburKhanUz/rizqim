<?php

namespace App\Enums;

/** Why a line of a paper is left out of the receipt until a person says otherwise. */
enum StockLineOut: string
{
    /** The goods went back: a receipt only takes in */
    case RETURN = 'return';

    /** None of it came */
    case NOTHING = 'nothing';

    /** It came and cost nothing: a gift, or a price nobody wrote */
    case FREE = 'free';
}
