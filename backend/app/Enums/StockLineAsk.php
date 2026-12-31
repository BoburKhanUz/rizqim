<?php

namespace App\Enums;

/** The one thing about a line read from a paper that nobody could work out. */
enum StockLineAsk: string
{
    /** How much came */
    case QUANTITY = 'quantity';

    /** How much one sack, box, piece or bunch holds */
    case PACK = 'pack';
}
